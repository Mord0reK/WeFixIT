<?php
declare(strict_types=1);

/*
    Logika domeny resetu hasła.

    Token powstaje z 32 losowych bajtów, ale do bazy trafia wyłącznie jego
    SHA-256 — wykradzenie zrzutu bazy nie pozwala złożyć działającego linku.
    Token jest jednorazowy i wygasa po godzinie; czas liczy serwer bazy
    (NOW()), więc strojenie stref czasowych PHP nie wpływa na ważność.

    Nie zawiera HTML, nagłówków HTTP ani exit.
*/

require_once __DIR__ . '/../public/config.php';
require_once __DIR__ . '/auth.php';

// Nowy token można poprosić najwcześniej po takim czasie od poprzedniego,
// żeby strona nie stała się bramą do zasypywania skrzynki mailami.
const HASLO_RESET_MINUT_MIEDZY_ZADANIAMI = 2;

// Token resetu działa godzinę; czas liczy serwer bazy jednego zegara,
// żeby strefy czasowe PHP nie wpływały na ważność.
const HASLO_RESET_TTL_MINUT = 60;

function hasla_reset_db(): ?PDO
{
    $pdo = $GLOBALS['pdo'] ?? null;

    if (!$pdo instanceof PDO) {
        error_log('Brak połączenia z bazą w module resetu hasła.');
        return null;
    }

    return $pdo;
}

function haslo_reset_token_hash(string $token): string
{
    return hash('sha256', mb_strtolower(trim($token)));
}

function haslo_reset_token_value(mixed $value): ?string
{
    if (!is_string($value)) {
        return null;
    }

    $token = trim($value);

    // Token to 64 znaki hex z bin2hex(random_bytes(32)).
    if (preg_match('/^[0-9a-f]{64}$/D', $token) !== 1) {
        return null;
    }

    return $token;
}

// Konto szukamy tak jak przy logowaniu: po adresie po samym trim.
function haslo_reset_user_by_email(string $email): ?array
{
    $pdo = hasla_reset_db();

    if ($pdo === null) {
        return null;
    }

    try {
        $statement = $pdo->prepare(
            'SELECT id, imie, email, aktywny
             FROM uzytkownicy
             WHERE email = :email
             LIMIT 1'
        );
        // Tak jak przy logowaniu dopasowujemy adres po trim, bez zmiany
        // wielkości liter, żeby reguły obu ścieżek były identyczne.
        $statement->execute(['email' => trim($email)]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Nie udało się znaleźć konta po e-mailu: ' . $e->getMessage());
        return null;
    }

    return is_array($row) ? $row : null;
}

/*
    Zapisuje nowy token dla konta i zwraca jego jawną wartość do linku.

    Wcześniejsze nieużyte tokeny konta są kasowane, więc w obiegu jest zawsze
    najwyżej jeden aktywny link. Jeżeli poprzednie żądanie było w ciągu dwóch
    minut, funkcja zwraca 'sthrottled' i nic nie zapisuje — limitem maili
    zarządza endpoint, nie baza.

    Całość działa w jednej transakcji pod blokadą wiersza konta (FOR UPDATE):
    kontrola limitu, kasowanie starych tokenów i zapis nowego widzą jeden
    spójny stan. Bez tego dwa równoległe żądania przeszłyby kontrolę limitu
    naraz i każde zapisałoby własny token, a nieudany INSERT po DELETE
    gubiłby poprzedni ważny token.
*/
function haslo_reset_create(int $userId): array
{
    $pdo = hasla_reset_db();

    if ($userId <= 0 || $pdo === null) {
        return ['status' => 'error'];
    }

    try {
        $pdo->beginTransaction();

        $statement = $pdo->prepare('SELECT id FROM uzytkownicy WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $userId]);

        if ($statement->fetch(PDO::FETCH_ASSOC) === false) {
            $pdo->rollBack();
            return ['status' => 'error'];
        }

        $statement = $pdo->prepare(
            'SELECT id
             FROM tokeny_resetu_hasla
             WHERE uzytkownik_id = :uzytkownik_id
               AND uzyty = FALSE
               AND utworzono >= DATE_SUB(NOW(), INTERVAL :minuty MINUTE)
             LIMIT 1'
        );
        $statement->execute([
            'uzytkownik_id' => $userId,
            'minuty' => HASLO_RESET_MINUT_MIEDZY_ZADANIAMI,
        ]);

        if (is_array($statement->fetch(PDO::FETCH_ASSOC))) {
            $pdo->rollBack();
            return ['status' => 'throttled'];
        }

        $token = bin2hex(random_bytes(32));
        $tokenHash = haslo_reset_token_hash($token);

        // Wygasa i utworzono liczy serwer bazy jednym zegarem, dzięki czemu
        // CHECK wygasa > utworzono oraz kontrola ważności są spójne.
        $statement = $pdo->prepare(
            'DELETE FROM tokeny_resetu_hasla
             WHERE uzytkownik_id = :uzytkownik_id AND uzyty = FALSE'
        );
        $statement->execute(['uzytkownik_id' => $userId]);

        $statement = $pdo->prepare(
            'INSERT INTO tokeny_resetu_hasla (uzytkownik_id, token_hash, wygasa)
             VALUES (:uzytkownik_id, :token_hash, DATE_ADD(NOW(), INTERVAL :minuty MINUTE))'
        );
        $statement->execute([
            'uzytkownik_id' => $userId,
            'token_hash' => $tokenHash,
            'minuty' => HASLO_RESET_TTL_MINUT,
        ]);

        $pdo->commit();

        return ['status' => 'ok', 'token' => $token];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('Nie udało się zapisać tokenu resetu hasła: ' . $e->getMessage());
        return ['status' => 'error'];
    }
}

// Bazowy adres aplikacji do linków wysyłanych mailem. Hosta z nagłówka
// żądania nie bierzemy: zatruty Host skierowałby link z tokenem na serwer
// atakującego (host header poisoning → przejęcie konta po kliknięciu).
// Ścieżkę podkatalogu dokleja auth_app_base_path(), więc APP_URL to sam
// origin (schemat + host + port), np. http://localhost:8080.
function haslo_reset_app_origin(): ?string
{
    $raw = rtrim(trim(env_value('APP_URL', '')), '/');

    if ($raw === '') {
        return null;
    }

    $parts = parse_url($raw);

    if (!is_array($parts)) {
        return null;
    }

    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = strtolower((string) ($parts['host'] ?? ''));
    $port = $parts['port'] ?? null;

    if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
        return null;
    }

    // Origin to sam schemat, host i port — bez danych logowania, ścieżki,
    // zapytania ani fragmentu. Niepełną wartość odrzucamy zamiast zgadywać.
    if (
        isset($parts['user']) || isset($parts['pass'])
        || isset($parts['path']) || isset($parts['query']) || isset($parts['fragment'])
    ) {
        return null;
    }

    if ($port !== null && ((int) $port <= 0 || (int) $port > 65535)) {
        return null;
    }

    $origin = $scheme . '://' . $host;

    if ($port !== null) {
        $origin .= ':' . (int) $port;
    }

    return $origin;
}

// Link do strony resetu: origin z zaufanej konfiguracji APP_URL plus ścieżka
// aplikacji. Bez APP_URL link jest względny i reset mailem nie zadziała,
// dlatego brak wartości wymusza jej ustawienie (zobacz .env.example).
function haslo_reset_link(string $token): string
{
    $path = auth_app_base_path() . '/reset-hasla?token=' . $token;
    $origin = haslo_reset_app_origin();

    return $origin === null ? $path : $origin . $path;
}

/*
    Ustawia nowe hasło na podstawie tokenu w jednej transakcji.

    Wiersz token blokujemy FOR UPDATE razem z wierszem konta, sprawdzamy
    ponownie ważność i aktywność, a potem zapisujemy hasło i unieważniamy
    wszystkie pozostałe tokeny konta — nawet te utworzone po otwarciu linku.
*/
function haslo_reset_apply(string $token, string $password): array
{
    $pdo = hasla_reset_db();

    if ($pdo === null) {
        return ['status' => 'error'];
    }

    $tokenHash = haslo_reset_token_hash($token);

    try {
        $pdo->beginTransaction();

        $statement = $pdo->prepare(
            'SELECT t.id, t.uzytkownik_id, t.uzyty, (t.wygasa <= NOW()) AS wygasl,
                    u.aktywny
             FROM tokeny_resetu_hasla t
             JOIN uzytkownicy u ON u.id = t.uzytkownik_id
             WHERE t.token_hash = :token_hash
             FOR UPDATE'
        );
        $statement->execute(['token_hash' => $tokenHash]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            $pdo->rollBack();
            return ['status' => 'not_found'];
        }

        if ((int) $row['uzyty'] === 1) {
            $pdo->rollBack();
            return ['status' => 'used'];
        }

        if ((int) $row['wygasl'] === 1) {
            $pdo->rollBack();
            return ['status' => 'expired'];
        }

        if ((int) $row['aktywny'] !== 1) {
            $pdo->rollBack();
            return ['status' => 'inactive'];
        }

        $userId = (int) $row['uzytkownik_id'];

        $statement = $pdo->prepare(
            'UPDATE uzytkownicy SET haslo_hash = :haslo_hash WHERE id = :id'
        );
        $statement->execute([
            'haslo_hash' => password_hash($password, PASSWORD_DEFAULT),
            'id' => $userId,
        ]);

        $statement = $pdo->prepare(
            'UPDATE tokeny_resetu_hasla SET uzyty = TRUE WHERE uzytkownik_id = :uzytkownik_id'
        );
        $statement->execute(['uzytkownik_id' => $userId]);

        $pdo->commit();

        return ['status' => 'ok', 'uzytkownik_id' => $userId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('Nie udało się zastosować tokenu resetu hasła: ' . $e->getMessage());
        return ['status' => 'error'];
    }
}
