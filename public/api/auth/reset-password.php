<?php
declare(strict_types=1);

/*
    Endpoint POST /api/auth/reset-password.

    Ustawia nowe hasło na podstawie tokenu z maila. Zły, zużyty lub wygasły
    token dostaje ten sam komunikat 409, żeby odpowiedź nie zdradzała stanu
    konta ani przyczyny odmowy.
*/
require_once __DIR__ . '/../../../app/json.php';
require_once __DIR__ . '/../../../app/csrf.php';
require_once __DIR__ . '/../../../app/session.php';
require_once __DIR__ . '/../../../app/users.php';
require_once __DIR__ . '/../../../app/hasla_reset.php';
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
    error_log('Nie udało się uruchomić sesji podczas ustawiania hasła.');
    json_response(500, ['error' => 'Nie udało się ustawić hasła. Wystąpił problem z serwerem.']);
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

$dataArray = (array) $data;

$token = haslo_reset_token_value($dataArray['token'] ?? null);
$password = user_field($dataArray, 'password', false);
$passwordPowtorzenie = user_field($dataArray, 'password_powtorzenie', false);

$errors = [];

if ($token === null) {
    $errors['token'] = 'Link resetujący jest nieprawidłowy. Skorzystaj z linku otrzymanego w wiadomości.';
}

// Reguły hasła są wspólne z rejestracją, żeby obie ścieżki je identycznie.
$errors = array_merge($errors, user_password_errors($password, $passwordPowtorzenie));

if ($errors !== []) {
    json_response(422, ['error' => 'Nieprawidłowe dane resetu hasła.', 'errors' => $errors]);
}

$result = haslo_reset_apply($token, $password);

// Zły, zużyty, wygasły token i nieaktywne konto dostają jeden komunikat,
// żeby z odpowiedzi nie dało się wywnioskować, który przypadek zajdzie.
if (in_array($result['status'], ['not_found', 'used', 'expired', 'inactive'], true)) {
    json_response(409, ['error' => 'Link resetujący jest nieprawidłowy lub wygasł. Poproś o nowy.']);
}

if ($result['status'] !== 'ok') {
    json_response(500, ['error' => 'Nie udało się ustawić hasła. Wystąpił problem z serwerem.']);
}

$userId = (int) $result['uzytkownik_id'];

log_event(
    $userId,
    'haslo_zresetowane',
    'Ustawiono nowe hasło przez link resetujący.',
    'info',
    'uzytkownik',
    $userId
);

json_response(200, [
    'success' => true,
    'message' => 'Hasło zostało zmienione. Możesz się teraz zalogować.',
]);
