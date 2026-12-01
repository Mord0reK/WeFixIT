<?php
declare(strict_types=1);

/*
    Wspólny moduł wysyłki maili przez zewnętrzny serwer SMTP.

    Nie dodaje żadnej zależności — to minimalny klient SMTP na fsockopen
    z STARTTLS i AUTH LOGIN, bo funkcja mail() PHP potrafi korzystać
    wyłącznie z lokalnego sendmaila i nie uwierzytelnia się w Proton Mail.
    Serwer i dane logowania pochodzą z .env (zobacz .env.example), więc
    aplikacja bez zmiany kodu działa z Proton Bridge lub tokenem SMTP.

    Wysyłka maila jest opcjonalna: MAIL_ENABLED=false wyłącza ją, a błąd
    połączenia nie przerywa operacji biznesowej — trafia do error_log().
*/

require_once __DIR__ . '/../public/config.php';

// Próba połączenia i wymiana komend nie mogą zawiesić żądania na długo.
const MAIL_CONNECT_TIMEOUT = 10;
const MAIL_STREAM_TIMEOUT = 15;

function mail_config(): array
{
    return [
        'enabled' => strtoupper(env_value('MAIL_ENABLED', 'false')) === 'TRUE',
        'host' => env_value('MAIL_HOST', '127.0.0.1'),
        'port' => (int) env_value('MAIL_PORT', '1025'),
        'encryption' => strtolower(env_value('MAIL_ENCRYPTION', 'starttls')),
        'username' => env_value('MAIL_USERNAME', ''),
        'password' => env_value('MAIL_PASSWORD', ''),
        'from_email' => env_value('MAIL_FROM_EMAIL', 'noreply@wefixit.pl'),
        'from_name' => env_value('MAIL_FROM_NAME', 'WeFixIT'),
    ];
}

function mail_enabled(): bool
{
    $config = mail_config();

    return $config['enabled'] === true;
}

/*
    Wysyła mail HTML o jednym odbiorcy. Zwraca false zamiast rzucać wyjątek,
    żeby potwierdzenie rejestracji lub rezerwacji nie blokowało żądania.
    Treść i temat są kodowane base64, więc polskie znaki i HTML przejdą
    przez każdy serwer bez zniekształceń.
*/
function mail_send(string $to, string $subject, string $htmlBody): bool
{
    $config = mail_config();

    if ($config['enabled'] !== true) {
        return false;
    }

    if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
        error_log('Pominięto wysyłkę maila na nieprawidłowy adres.');
        return false;
    }

    return smtp_send(
        $config['host'],
        $config['port'],
        $config['encryption'],
        $config['username'],
        $config['password'],
        $config['from_email'],
        $config['from_name'],
        $to,
        $subject,
        $htmlBody
    );
}

function smtp_encode_header(string $value): string
{
    return '=?UTF-8?B?' . base64_encode($value) . '?=';
}

function smtp_body(string $htmlBody): string
{
    return chunk_split(base64_encode($htmlBody), 76, "\r\n");
}

/*
    Czysta konwersacja SMTP: EHLO, STARTTLS, AUTH LOGIN, MAIL FROM, RCPT TO,
    DATA, QUIT. Sekrety nigdy nie trafiają do logów — zapisujemy wyłącznie
    fazę, w której połączenie się nie powiodło.
*/
function smtp_send(
    string $host,
    int $port,
    string $encryption,
    string $username,
    string $password,
    string $fromEmail,
    string $fromName,
    string $to,
    string $subject,
    string $htmlBody
): bool
{
    $remote = $encryption === 'ssl' ? 'ssl://' . $host : $host;

    $socket = @fsockopen($remote, $port, $errorNumber, $errorMessage, MAIL_CONNECT_TIMEOUT);

    if ($socket === false) {
        error_log('Mail: nie udało się połączyć z serwerem SMTP.');
        return false;
    }

    stream_set_timeout($socket, MAIL_STREAM_TIMEOUT);

    if (!smtp_finish($socket, $host, $encryption, $username, $password, $fromEmail, $fromName, $to, $subject, $htmlBody)) {
        @fclose($socket);
        return false;
    }

    @fclose($socket);

    return true;
}

function smtp_finish(
    $socket,
    string $host,
    string $encryption,
    string $username,
    string $password,
    string $fromEmail,
    string $fromName,
    string $to,
    string $subject,
    string $htmlBody
): bool
{
    if (!smtp_expect($socket, 220, 'powitanie')) {
        return false;
    }

    if (!smtp_command($socket, 'EHLO wefixit.local', 250, 'EHLO')) {
        return false;
    }

    if ($encryption === 'starttls') {
        if (!smtp_command($socket, 'STARTTLS', 220, 'STARTTLS')) {
            return false;
        }

        if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            error_log('Mail: nie udało się ustanowić szyfrowania STARTTLS.');
            return false;
        }

        if (!smtp_command($socket, 'EHLO wefixit.local', 250, 'EHLO po STARTTLS')) {
            return false;
        }
    }

    if ($username !== '' && $password !== '') {
        if (!smtp_command($socket, 'AUTH LOGIN', 334, 'AUTH LOGIN')) {
            return false;
        }

        if (!smtp_command($socket, base64_encode($username), 334, 'login SMTP')) {
            return false;
        }

        if (!smtp_command($socket, base64_encode($password), 235, 'hasło SMTP')) {
            return false;
        }
    }

    if (!smtp_command($socket, 'MAIL FROM:<' . $fromEmail . '>', 250, 'MAIL FROM')) {
        return false;
    }

    if (!smtp_command($socket, 'RCPT TO:<' . $to . '>', 250, 'RCPT TO')) {
        return false;
    }

    if (!smtp_command($socket, 'DATA', 354, 'DATA')) {
        return false;
    }

    $headers = 'From: ' . smtp_encode_header($fromName) . ' <' . $fromEmail . ">\r\n"
        . 'To: <' . $to . ">\r\n"
        . 'Subject: ' . smtp_encode_header($subject) . "\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n";

    $body = $headers . "\r\n" . smtp_body($htmlBody);

    if (!smtp_command($socket, $body . "\r\n.", 250, 'zakończenie DATA')) {
        return false;
    }

    smtp_command($socket, 'QUIT', 221, 'QUIT');

    return true;
}

// Wysyła komendę i sprawdza, czy odpowiedź zaczyna się od oczekiwanego kodu.
function smtp_command($socket, string $command, int $expectedCode, string $stage): bool
{
    if (@fwrite($socket, $command . "\r\n") === false) {
        error_log('Mail: nie udało się wysłać komendy w fazie ' . $stage . '.');
        return false;
    }

    return smtp_expect($socket, $expectedCode, $stage);
}

function smtp_expect($socket, int $expectedCode, string $stage): bool
{
    // Odpowiedzi wieloliniowe (np. EHLO) mają w czwartej pozycji myślnik,
    // dopóki nie nadejdzie wiersz kończący — czytamy do niego, żeby kolejne
    // komendy nie odczytały pozostałości jako własnych odpowiedzi.
    do {
        $response = @fgets($socket, 1024);

        if ($response === false) {
            error_log('Mail: brak odpowiedzi serwera w fazie ' . $stage . '.');
            return false;
        }
    } while (strlen($response) >= 4 && $response[3] === '-');

    if ((int) substr($response, 0, 3) !== $expectedCode) {
        error_log('Mail: serwer odrzucił żądanie w fazie ' . $stage . '.');
        return false;
    }

    return true;
}
