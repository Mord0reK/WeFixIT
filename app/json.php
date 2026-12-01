<?php
declare(strict_types=1);

/*
    Wspólny helper odpowiedzi JSON dla endpointów API.

    Ustawia nagłówki i kończy skrypt, więc każde wywołanie kończy żądanie.
    Dodatkowo wymusza dozwolone metody HTTP, sprawdza Content-Type żądań
    z ciałem JSON oraz dekoduje body bez duplikowania tych mechanizmów
    w poszczególnych endpointach.
*/
function json_response(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

/*
    Wysyła odpowiedź JSON i zwraca sterowanie do dalszych prac serwera
    (np. wysyłki maila), żeby ich czas nie wpływał na czas odpowiedzi.
    Content-Length zamyka transfer z punktu widzenia klienta, więc testy
    i przeglądarki odbierają odpowiedź od razu; ignore_user_abort chroni
    dokończenie po rozłączeniu. Bez FPM (php -S, mod_php) flush wysyła
    bufor, a w najgorszym razie zachowanie wraca do zwykłej odpowiedzi.
*/
function json_respond_and_continue(int $status, array $body): void
{
    ignore_user_abort(true);

    $payload = (string) json_encode($body, JSON_UNESCAPED_UNICODE);
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('Content-Length: ' . strlen($payload));

    echo $payload;

    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
        return;
    }

    // Bufory wyjścia PHP (output_buffering w php.ini) trzymałyby payload do
    // końca skryptu, czyli do końca wysyłki maila — opróżniamy je przed
    // flush, żeby odpowiedź faktycznie opuściła serwer od razu. Gałąź
    // fastcgi_finish_request() powyżej nie wymaga tej operacji.
    while (ob_get_level() > 0 && ob_end_flush()) {
    }

    flush();
}

// Poza listą metod odpowiadamy 405 i nagłówkiem Allow zgodnym z obsługą endpointu.
function json_require_method(array $methods): void
{
    $current = $_SERVER['REQUEST_METHOD'] ?? '';

    if (in_array($current, $methods, true)) {
        return;
    }

    header('Allow: ' . implode(', ', $methods));
    json_response(405, ['error' => 'Nieprawidłowe żądanie.']);
}

/*
    Nagłówek sprawdzamy tylko dla metod z ciałem JSON (POST i PATCH).
    DELETE nie opisuje reprezentacji zasobu, więc nie wymaga Content-Type;
    endpoint nadal może odczytać opcjonalne body JSON z identyfikatorem.
*/
function json_require_content_type(): void
{
    $contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));

    if ($contentType !== 'application/json') {
        json_response(415, ['error' => 'Oczekiwano zawartości w formacie JSON.']);
    }
}

// Zwraca body jako tablicę pól. Uszkodzony JSON lub inna struktura daje 400.
function json_read_body(): array
{
    try {
        $data = json_decode(file_get_contents('php://input'), false, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        json_response(400, ['error' => 'Nieprawidłowe żądanie.']);
    }

    if (!$data instanceof stdClass) {
        json_response(400, ['error' => 'Nieprawidłowe żądanie.']);
    }

    return (array) $data;
}
