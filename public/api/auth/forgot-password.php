<?php
declare(strict_types=1);

/*
    Endpoint POST /api/auth/forgot-password.

    Przyjmuje adres e-mail i wysyła link resetujący, jeżeli istnieje aktywne
    konto. Odpowiedź jest zawsze taka sama, żeby po odpowiedzi nie dało się
    rozpoznać, czy adres jest zarejestrowany (ochrona przed wyliczaniem).
*/
require_once __DIR__ . '/../../../app/json.php';
require_once __DIR__ . '/../../../app/auth.php';
require_once __DIR__ . '/../../../app/csrf.php';
require_once __DIR__ . '/../../../app/session.php';
require_once __DIR__ . '/../../../app/hasla_reset.php';
require_once __DIR__ . '/../../../app/powiadomienia.php';
require_once __DIR__ . '/../../../app/log.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_response(405, ['error' => 'Nieprawidłowe żądanie.']);
}

// Sprawdzenie czy zapytanie w formacie JSON
$contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));

if ($contentType !== 'application/json') {
    json_response(415, ['error' => 'Oczekiwano zawartości w formacie JSON.']);
}

if (!session_start_secure()) {
    error_log('Nie udało się uruchomić sesji podczas resetu hasła.');
    json_response(500, ['error' => 'Nie udało się wysłać linku. Wystąpił problem z serwerem.']);
}

if (!csrf_verify(csrf_token_from_request())) {
    json_response(403, ['error' => 'Sesja formularza wygasła. Odśwież stronę i spróbuj ponownie.']);
}

// Zamiana danych JSON na obiekt stdClass
try {
    $data = json_decode(file_get_contents('php://input'), false, 512, JSON_THROW_ON_ERROR);
} catch (JsonException) {
    json_response(400, ['error' => 'Nieprawidłowe żądanie.']);
}

if (!$data instanceof stdClass) {
    json_response(400, ['error' => 'Nieprawidłowe żądanie.']);
}

$email = isset($data->email) && is_string($data->email) ? trim($data->email) : '';

if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    json_response(422, [
        'error' => 'Nieprawidłowy adres e-mail.',
        'errors' => ['email' => 'Podaj prawidłowy adres e-mail.'],
    ]);
}

// Komunikat jest identyczny dla istniejących i nieistniejących adresów,
// żeby odpowiedź nie ujawniała, kto ma konto w serwisie.
$odpowiedz = 'Jeśli konto z tym adresem istnieje, wysłaliśmy link resetujący hasło.';

try {
    require_once __DIR__ . '/../../config.php';

    if ($bazaErr || !isset($pdo)) {
        json_response(500, ['error' => 'Nie udało się wysłać linku. Wystąpił problem z serwerem.']);
    }

    $user = haslo_reset_user_by_email($email);
    $mail = null;

    if (is_array($user) && (int) $user['aktywny'] === 1) {
        $created = haslo_reset_create((int) $user['id']);

        if ($created['status'] === 'ok') {
            $mail = [
                'uzytkownik_id' => (int) $user['id'],
                'imie' => (string) $user['imie'],
                'link' => haslo_reset_link((string) $created['token']),
            ];
        }
    }

    // Odpowiedź wysyłamy przed ewentualną wysyłką maila, żeby przy
    // MAIL_ENABLED=true czas odpowiedzi nie zdradzał istnienia konta.
    // Sam token nie wraca w odpowiedzi — istnieje wyłącznie w mailu.
    json_respond_and_continue(200, ['success' => true, 'message' => $odpowiedz]);

    // Blokada pliku sesji trzymana do końca skryptu serializowałaby
    // równoległe żądania z tym samym cookie: drugie czekałoby w starcie
    // sesji na koniec wysyłki SMTP i jego czas odpowiedziałby, czy konto
    // istnieje. Zamykamy sesję przed wysyłką; dalej sesji nie zapisujemy.
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    if (is_array($mail)) {
        if (!mail_enabled()) {
            // Tokenu celowo nie zapisujemy: baza trzyma wyłącznie jego SHA-256.
            error_log(
                'Reset hasła: pominięto wysyłkę maila, bo MAIL_ENABLED=false. '
                . 'Ustaw MAIL_ENABLED=true, żeby linki resetujące docierały do użytkowników.'
            );
        } elseif (!powiadomienie_resetu_hasla($mail['imie'], $email, $mail['link'])) {
            log_event(
                null,
                'reset_mail_nieudany',
                'Nie udało się wysłać maila resetującego hasło.',
                'warning',
                'uzytkownik',
                (int) $mail['uzytkownik_id'],
                ['faza' => 'smtp']
            );
        }
    }

    exit;
} catch (Throwable $e) {
    error_log('Forgot password endpoint: ' . $e->getMessage());
    json_response(500, ['error' => 'Nie udało się wysłać linku. Wystąpił problem z serwerem.']);
}
