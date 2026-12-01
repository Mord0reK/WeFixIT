<?php
declare(strict_types=1);

/*
    Testy resetu hasła oraz dodatkowych obiektów bazy: widoków, funkcji
    i wyzwalaczy. Tokeny wstawiane bezpośrednio do bazy mają znane wartości,
    więc testy nie potrzebują prawdziwej wysyłki maili (MAIL_ENABLED=false).
*/

test_group('Reset hasła i obiekty SQL', 'database/database.sql');

// Czyści tokeny resetu, żeby przypadki wewnątrz grupy były niezależne.
function haslo_reset_clean(): void
{
    test_db()->exec('DELETE FROM tokeny_resetu_hasla');
}

// Wstawia token o znanej wartości; wygasanie wyrażamy w SQL, żeby token
// zawsze był spójny z zegarem bazy (CHECK wygasa > utworzono).
function haslo_reset_insert_token(int $userId, string $token, string $wygasaSql, bool $uzyty = false): int
{
    $statement = test_db()->prepare(
        'INSERT INTO tokeny_resetu_hasla (uzytkownik_id, token_hash, wygasa, uzyty, utworzono)
         VALUES (
            :uzytkownik_id,
            :token_hash,
            ' . $wygasaSql . ',
            :uzyty,
            DATE_SUB(NOW(), INTERVAL 2 HOUR)
         )'
    );
    $statement->execute([
        'uzytkownik_id' => $userId,
        'token_hash' => hash('sha256', $token),
        'uzyty' => $uzyty ? 1 : 0,
    ]);

    return (int) test_db()->lastInsertId();
}

function haslo_reset_token_count(int $userId): int
{
    $statement = test_db()->prepare(
        'SELECT COUNT(*) FROM tokeny_resetu_hasla WHERE uzytkownik_id = :uzytkownik_id'
    );
    $statement->execute(['uzytkownik_id' => $userId]);

    return (int) $statement->fetchColumn();
}

// Sesja strony resetu: cookies plus token CSRF z /reset-hasla.php.
function haslo_reset_session(): array
{
    $cookies = [];
    $csrf = csrf_from_page($cookies, '/reset-hasla.php');

    return ['cookies' => $cookies, 'csrf' => $csrf];
}

test('254. nieprawidłowa metoda na forgot-password daje 405 z Allow', function (): void {
    $cookies = [];
    $response = http_request($cookies, 'GET', '/api/auth/forgot-password.php');

    assert_status(405, $response, 'GET na forgot-password powinien dać 405');
    assert_same('POST', header_value($response, 'allow'), 'Nagłówek Allow powinien wskazywać POST');
});

test('255. nieprawidłowa metoda na reset-password daje 405 z Allow', function (): void {
    $cookies = [];
    $response = http_request($cookies, 'GET', '/api/auth/reset-password.php');

    assert_status(405, $response, 'GET na reset-password powinien dać 405');
    assert_same('POST', header_value($response, 'allow'), 'Nagłówek Allow powinien wskazywać POST');
});

test('256. nieobsługiwany Content-Type na forgot-password daje 415', function (): void {
    $session = haslo_reset_session();

    $response = http_request($session['cookies'], 'POST', '/api/auth/forgot-password.php', [
        'body' => '{"email":"jan.kowalski@example.com"}',
        'content_type' => 'text/plain',
        'headers' => ['X-CSRF-Token' => $session['csrf']],
    ]);

    assert_status(415, $response, 'Content-Type text/plain powinien dać 415');
});

test('257. brak tokenu CSRF na forgot-password daje 403', function (): void {
    $cookies = [];
    csrf_from_page($cookies, '/reset-hasla.php');

    $response = post_json($cookies, '/api/auth/forgot-password.php', [
        'email' => 'jan.kowalski@example.com',
    ]);

    assert_status(403, $response, 'Brak tokenu CSRF powinien dać 403');
});

test('258. nieprawidłowy e-mail na forgot-password daje 422', function (): void {
    haslo_reset_clean();
    $session = haslo_reset_session();

    $response = post_json($session['cookies'], '/api/auth/forgot-password.php', [
        'email' => 'to-nie-jest-email',
    ], $session['csrf']);

    assert_status(422, $response, 'Nieprawidłowy e-mail powinien dać 422');
    $body = json_body($response);
    assert_array_key($body['errors'] ?? [], 'email', 'Odpowiedź powinna zawierać errors.email');
});

test('259. nieznany e-mail daje 200 i nie tworzy tokenów', function (): void {
    haslo_reset_clean();
    $session = haslo_reset_session();

    $response = post_json($session['cookies'], '/api/auth/forgot-password.php', [
        'email' => 'nie-istnieje@example.com',
    ], $session['csrf']);

    assert_status(200, $response, 'Nieznany e-mail też powinien dać 200');
    $body = json_body($response);
    assert_true(($body['success'] ?? null) === true, 'Odpowiedź powinna zawierać success=true');

    $total = (int) test_db()->query('SELECT COUNT(*) FROM tokeny_resetu_hasla')->fetchColumn();
    assert_same(0, $total, 'Dla nieznanego adresu nie może powstać token');
});

test('260. znany e-mail tworzy jeden ważny token', function (): void {
    haslo_reset_clean();
    $session = haslo_reset_session();

    $response = post_json($session['cookies'], '/api/auth/forgot-password.php', [
        'email' => 'jan.kowalski@example.com',
    ], $session['csrf']);

    assert_status(200, $response, 'Znany e-mail powinien dać 200');
    assert_same(1, haslo_reset_token_count(4), 'Dla konta Jana powinien powstać dokładnie jeden token');

    $row = test_db()->query('SELECT uzyty, wygasa > utworzono AS wazny FROM tokeny_resetu_hasla')->fetch(PDO::FETCH_ASSOC);
    assert_same(0, (int) $row['uzyty'], 'Nowy token nie może być zużyty');
    assert_same(1, (int) $row['wazny'], 'Token musi wygasać po utworzeniu');
});

test('261. odpowiedź nie zdradza, czy adres istnieje', function (): void {
    haslo_reset_clean();
    $session = haslo_reset_session();

    $known = post_json($session['cookies'], '/api/auth/forgot-password.php', [
        'email' => 'jan.kowalski@example.com',
    ], $session['csrf']);
    $unknown = post_json($session['cookies'], '/api/auth/forgot-password.php', [
        'email' => 'nikt@example.com',
    ], $session['csrf']);

    assert_same(
        json_body($known)['message'] ?? null,
        json_body($unknown)['message'] ?? null,
        'Komunikat nie może zależeć od istnienia konta'
    );
});

test('262. druga prośba w ciągu dwóch minut nie tworzy kolejnego tokena', function (): void {
    haslo_reset_clean();
    $session = haslo_reset_session();

    $first = post_json($session['cookies'], '/api/auth/forgot-password.php', [
        'email' => 'anna.nowak@example.com',
    ], $session['csrf']);
    assert_status(200, $first, 'Pierwsza prośba powinna dać 200');

    $second = post_json($session['cookies'], '/api/auth/forgot-password.php', [
        'email' => 'anna.nowak@example.com',
    ], $session['csrf']);
    assert_status(200, $second, 'Kolejna prośba wciąż powinna dać 200');

    assert_same(1, haslo_reset_token_count(5), 'Throttle ma zablokować tworzenie drugiego tokenu');
});

test('263. nieaktywne konto nie dostaje tokenu', function (): void {
    haslo_reset_clean();
    test_db()->exec(
        "INSERT INTO uzytkownicy (imie, nazwisko, email, telefon, haslo_hash, rola, aktywny)
         SELECT 'Nieaktywny', 'Testowy', 'nieaktywny-reset@test.local', '+48999000222', haslo_hash, 'klient', 0
         FROM uzytkownicy WHERE email = 'jan.kowalski@example.com'"
    );
    $inactiveId = (int) test_db()->lastInsertId();

    $session = haslo_reset_session();
    $response = post_json($session['cookies'], '/api/auth/forgot-password.php', [
        'email' => 'nieaktywny-reset@test.local',
    ], $session['csrf']);

    assert_status(200, $response, 'Odpowiedź dla nieaktywnego konta musi być taka sama jak dla braku konta');
    assert_same(0, haslo_reset_token_count($inactiveId), 'Nieaktywne konto nie może dostać tokenu');
});

test('264. nowa prośba zastępuje nieużyty, wygasły token', function (): void {
    haslo_reset_clean();
    haslo_reset_insert_token(4, str_repeat('d', 64), 'DATE_SUB(NOW(), INTERVAL 1 HOUR)');

    $session = haslo_reset_session();
    $response = post_json($session['cookies'], '/api/auth/forgot-password.php', [
        'email' => 'jan.kowalski@example.com',
    ], $session['csrf']);

    assert_status(200, $response, 'Prośba o nowy token powinna dać 200');
    assert_same(1, haslo_reset_token_count(4), 'Stary nieużyty token powinien zostać zastąpiony nowym');

    $row = test_db()->query('SELECT wygasa > NOW() AS wazny FROM tokeny_resetu_hasla WHERE uzytkownik_id = 4')->fetch(PDO::FETCH_ASSOC);
    assert_same(1, (int) $row['wazny'], 'Pozostać może tylko nowy, ważny token');
});

test('265. brak tokenu CSRF na reset-password daje 403', function (): void {
    $cookies = [];
    csrf_from_page($cookies, '/reset-hasla.php');

    $response = post_json($cookies, '/api/auth/reset-password.php', [
        'token' => str_repeat('a', 64),
        'password' => 'nowe-haslo-123',
        'password_powtorzenie' => 'nowe-haslo-123',
    ]);

    assert_status(403, $response, 'Brak tokenu CSRF powinien dać 403');
});

test('266. token w złym formacie daje 422', function (): void {
    $session = haslo_reset_session();

    $response = post_json($session['cookies'], '/api/auth/reset-password.php', [
        'token' => 'krótki-token',
        'password' => 'nowe-haslo-123',
        'password_powtorzenie' => 'nowe-haslo-123',
    ], $session['csrf']);

    assert_status(422, $response, 'Token w złym formacie powinien dać 422');
    $body = json_body($response);
    assert_array_key($body['errors'] ?? [], 'token', 'Odpowiedź powinna zawierać errors.token');
});

test('267. za krótkie hasło daje 422 z błędem password', function (): void {
    $session = haslo_reset_session();

    $response = post_json($session['cookies'], '/api/auth/reset-password.php', [
        'token' => str_repeat('b', 64),
        'password' => 'krotkie',
        'password_powtorzenie' => 'krotkie',
    ], $session['csrf']);

    assert_status(422, $response, 'Za krótkie hasło powinno dać 422');
    $body = json_body($response);
    assert_array_key($body['errors'] ?? [], 'password', 'Odpowiedź powinna zawierać errors.password');
});

test('267a. niezgodne powtórzenie hasła daje 422 z błędem password_powtorzenie', function (): void {
    $session = haslo_reset_session();

    $response = post_json($session['cookies'], '/api/auth/reset-password.php', [
        'token' => str_repeat('b', 64),
        'password' => 'nowe-haslo-123',
        'password_powtorzenie' => 'inne-haslo-123',
    ], $session['csrf']);

    assert_status(422, $response, 'Niezgodne powtórzenie powinno dać 422');
    $body = json_body($response);
    assert_array_key($body['errors'] ?? [], 'password_powtorzenie', 'Odpowiedź powinna zawierać errors.password_powtorzenie');
});

test('268. nieznany token daje 409', function (): void {
    haslo_reset_clean();
    $session = haslo_reset_session();

    $response = post_json($session['cookies'], '/api/auth/reset-password.php', [
        'token' => str_repeat('c', 64),
        'password' => 'nowe-haslo-123',
        'password_powtorzenie' => 'nowe-haslo-123',
    ], $session['csrf']);

    assert_status(409, $response, 'Nieznany token powinien dać 409');
});

test('269. wygasły token daje 409', function (): void {
    haslo_reset_clean();
    haslo_reset_insert_token(4, str_repeat('e', 64), 'DATE_SUB(NOW(), INTERVAL 1 HOUR)');

    $session = haslo_reset_session();
    $response = post_json($session['cookies'], '/api/auth/reset-password.php', [
        'token' => str_repeat('e', 64),
        'password' => 'nowe-haslo-123',
        'password_powtorzenie' => 'nowe-haslo-123',
    ], $session['csrf']);

    assert_status(409, $response, 'Wygasły token powinien dać 409');
});

test('270. zużyty token daje 409', function (): void {
    haslo_reset_clean();
    haslo_reset_insert_token(4, str_repeat('f', 64), 'DATE_ADD(NOW(), INTERVAL 1 HOUR)', true);

    $session = haslo_reset_session();
    $response = post_json($session['cookies'], '/api/auth/reset-password.php', [
        'token' => str_repeat('f', 64),
        'password' => 'nowe-haslo-123',
        'password_powtorzenie' => 'nowe-haslo-123',
    ], $session['csrf']);

    assert_status(409, $response, 'Zużyty token powinien dać 409');
});

test('271. token konta nieaktywnego daje 409', function (): void {
    haslo_reset_clean();
    test_db()->exec(
        "INSERT INTO uzytkownicy (imie, nazwisko, email, telefon, haslo_hash, rola, aktywny)
         SELECT 'Zablokowany', 'Reset', 'zablokowany-reset@test.local', '+48999000333', haslo_hash, 'klient', 0
         FROM uzytkownicy WHERE email = 'jan.kowalski@example.com'"
    );
    $inactiveId = (int) test_db()->lastInsertId();
    haslo_reset_insert_token($inactiveId, str_repeat('0', 64), 'DATE_ADD(NOW(), INTERVAL 1 HOUR)');

    $session = haslo_reset_session();
    $response = post_json($session['cookies'], '/api/auth/reset-password.php', [
        'token' => str_repeat('0', 64),
        'password' => 'nowe-haslo-123',
        'password_powtorzenie' => 'nowe-haslo-123',
    ], $session['csrf']);

    assert_status(409, $response, 'Token nieaktywnego konta powinien dać 409');
});

test('272. udany reset zmienia hasło i pozwala się zalogować', function (): void {
    haslo_reset_clean();
    haslo_reset_insert_token(4, str_repeat('1', 64), 'DATE_ADD(NOW(), INTERVAL 1 HOUR)');

    $session = haslo_reset_session();
    $response = post_json($session['cookies'], '/api/auth/reset-password.php', [
        'token' => str_repeat('1', 64),
        'password' => 'nowe-haslo-123',
        'password_powtorzenie' => 'nowe-haslo-123',
    ], $session['csrf']);

    assert_status(200, $response, 'Poprawny token powinien dać 200');
    $body = json_body($response);
    assert_true(($body['success'] ?? null) === true, 'Odpowiedź powinna zawierać success=true');

    $fresh = login_as('jan.kowalski@example.com', 'nowe-haslo-123');
    assert_status(200, $fresh['response'], 'Nowe hasło powinno działać przy logowaniu');

    $oldPassword = [];
    $oldCsrf = csrf_from_page($oldPassword, '/login.php');
    $oldResponse = post_json($oldPassword, '/api/auth/login.php', [
        'email' => 'jan.kowalski@example.com',
        'password' => 'haslo123',
    ], $oldCsrf);
    assert_status(401, $oldResponse, 'Stare hasło musi przestać działać');
});

test('273. udany reset zużywa token i unieważnia pozostałe', function (): void {
    haslo_reset_clean();
    haslo_reset_insert_token(4, str_repeat('2', 64), 'DATE_ADD(NOW(), INTERVAL 1 HOUR)');
    haslo_reset_insert_token(4, str_repeat('3', 64), 'DATE_ADD(NOW(), INTERVAL 1 HOUR)');

    $session = haslo_reset_session();
    $response = post_json($session['cookies'], '/api/auth/reset-password.php', [
        'token' => str_repeat('2', 64),
        'password' => 'inne-nowe-haslo',
        'password_powtorzenie' => 'inne-nowe-haslo',
    ], $session['csrf']);
    assert_status(200, $response, 'Reset powinien się udać');

    $statement = test_db()->prepare(
        'SELECT COUNT(*) FROM tokeny_resetu_hasla WHERE uzytkownik_id = :id AND uzyty = FALSE'
    );
    $statement->execute(['id' => 4]);

    assert_same(0, (int) $statement->fetchColumn(), 'Reset musi unieważnić wszystkie tokeny konta');
});

test('274. strona resetu jest publiczna, a zalogowany jest przekierowywany', function (): void {
    // Testy 272-273 zmieniły hasło Jana, więc przywracamy hasło testowe
    // kopiując hash z konta Anny, które nie było modyfikowane.
    $seedHash = test_db()
        ->query("SELECT haslo_hash FROM uzytkownicy WHERE email = 'anna.nowak@example.com'")
        ->fetchColumn();
    $statement = test_db()->prepare('UPDATE uzytkownicy SET haslo_hash = :haslo_hash WHERE id = 4');
    $statement->execute(['haslo_hash' => $seedHash]);

    $guest = [];
    $page = http_request($guest, 'GET', '/reset-hasla.php');
    assert_status(200, $page, 'Strona resetu powinna być publiczna');
    assert_true(strpos($page['body'], 'reset-form') !== false, 'Strona powinna renderować formularz resetu');

    $session = login_as('jan.kowalski@example.com', 'haslo123');
    assert_status(200, $session['response'], 'Przywrócone hasło testowe powinno działać');
    $redirect = http_request($session['cookies'], 'GET', '/reset-hasla.php');
    assert_same(302, $redirect['status'], 'Zalogowany powinien zostać przekierowany ze strony resetu');
    assert_same('/panel', (string) parse_url((string) header_value($redirect, 'location'), PHP_URL_PATH), 'Przekierowanie powinno prowadzić do panelu klienta');
});

test('275. strona logowania prowadzi do resetu hasła', function (): void {
    $cookies = [];
    $page = http_request($cookies, 'GET', '/login.php');

    assert_status(200, $page, 'Strona logowania powinna się otwierać');
    assert_true(strpos($page['body'], 'reset-hasla') !== false, 'Logowanie powinno mieć link do resetu hasła');
});

test('276. funkcje SQL składają czas trwania i nazwy dni', function (): void {
    $statement = test_db()->query("SELECT fn_czas_trwania_tekst(90), fn_czas_trwania_tekst(45), fn_czas_trwania_tekst(60)");
    $row = $statement->fetch(PDO::FETCH_NUM);

    assert_same('1 godz. 30 min', (string) $row[0], 'fn_czas_trwania_tekst(90) powinna zwracać 1 godz. 30 min');
    assert_same('45 min', (string) $row[1], 'fn_czas_trwania_tekst(45) powinna zwracać 45 min');
    assert_same('1 godz.', (string) $row[2], 'fn_czas_trwania_tekst(60) powinna zwracać 1 godz.');

    $name = (string) test_db()->query('SELECT fn_dzien_tygodnia_nazwa(3)')->fetchColumn();
    assert_same('Środa', $name, 'fn_dzien_tygodnia_nazwa(3) powinna zwracać Środa');
});

test('277. widok oferty pokazuje aktywne usługi z czasem tekstowym', function (): void {
    $rows = test_db()->query(
        'SELECT nazwa, kategoria_nazwa, czas_trwania_tekst FROM widok_oferta ORDER BY id'
    )->fetchAll(PDO::FETCH_ASSOC);

    assert_true(count($rows) >= 6, 'Widok oferty powinien zawierać aktywne usługi danych testowych');
    assert_same('Diagnostyka i Konserwacja', (string) $rows[0]['kategoria_nazwa'], 'Widok powinien zwracać kategorię usługi');
    assert_same('1 godz.', (string) $rows[0]['czas_trwania_tekst'], 'Widok powinien składać czas trwania funkcją SQL');

    $inactive = (int) test_db()->query(
        "SELECT COUNT(*) FROM widok_oferta WHERE nazwa = 'Wycofana usługa naprawy napędów DVD'"
    )->fetchColumn();
    assert_same(0, $inactive, 'Usługa nieaktywna nie może być w widoku oferty');
});

test('278. widok grafiku zwraca wpisy z polskimi dniami tygodnia', function (): void {
    $row = test_db()->query(
        'SELECT dzien_nazwa, pracownik_imie, pracownik_nazwisko FROM widok_grafik_pracownikow ORDER BY id LIMIT 1'
    )->fetch(PDO::FETCH_ASSOC);

    assert_true(is_array($row), 'Widok grafiku powinien zwracać wpisy danych testowych');
    assert_same('Tomasz', (string) $row['pracownik_imie'], 'Widok grafiku powinien zwracać imię pracownika');

    $days = ['Poniedziałek', 'Wtorek', 'Środa', 'Czwartek', 'Piątek', 'Sobota', 'Niedziela'];
    assert_true(in_array((string) $row['dzien_nazwa'], $days, true), 'Nazwa dnia powinna być po polsku');
});

test('279. wyzwalacz blokuje nakładający się wpis grafiku', function (): void {
    // Pracownik 1 ma w poniedziałek aktywny wpis 08:00-16:00; wpis 15:00-17:00
    // nachodzi się na niego i musi zostać odrzucony przez wyzwalacz.
    $insert = test_db()->prepare(
        "INSERT INTO godziny_pracy (pracownik_id, dzien_tygodnia, czas_rozpoczecia, czas_zakonczenia, aktywne)
         VALUES (1, 1, '15:00:00', '17:00:00', TRUE)"
    );

    try {
        $insert->execute();
        fail('Wyzwalacz powinien odrzucić nakładający się przedział grafiku');
    } catch (PDOException $e) {
        assert_same('45000', (string) $e->getCode(), 'Wyzwalacz powinien sygnalizować konflikt SQLSTATE 45000');
    }

    // Przedział stykający się granicą (16:00-18:00) nie koliduje.
    $touching = test_db()->prepare(
        "INSERT INTO godziny_pracy (pracownik_id, dzien_tygodnia, czas_rozpoczecia, czas_zakonczenia, aktywne)
         VALUES (1, 1, '16:00:00', '18:00:00', TRUE)"
    );
    $touching->execute();
    test_db()->exec("DELETE FROM godziny_pracy WHERE pracownik_id = 1 AND dzien_tygodnia = 1 AND czas_rozpoczecia = '16:00:00'");
});

test('280. wyzwalacz blokuje nakładającą się nieobecność aktywną', function (): void {
    test_db()->exec('DELETE FROM nieobecnosci WHERE pracownik_id = 1');

    $insert = test_db()->prepare(
        "INSERT INTO nieobecnosci (pracownik_id, data_od, data_do, rodzaj, status)
         VALUES (1, '2030-06-01', '2030-06-05', 'urlop', 'oczekujaca')"
    );
    $insert->execute();

    $overlapping = test_db()->prepare(
        "INSERT INTO nieobecnosci (pracownik_id, data_od, data_do, rodzaj, status)
         VALUES (1, '2030-06-04', '2030-06-08', 'choroba', 'oczekujaca')"
    );

    try {
        $overlapping->execute();
        fail('Wyzwalacz powinien odrzucić nakładającą się nieobecność');
    } catch (PDOException $e) {
        assert_same('45000', (string) $e->getCode(), 'Wyzwalacz powinien sygnalizować konflikt SQLSTATE 45000');
    }

    // Wniosek odrzucona nie zajmuje okresu, więc nakładanie się na niego przechodzi.
    $rejected = test_db()->prepare(
        "INSERT INTO nieobecnosci (pracownik_id, data_od, data_do, rodzaj, status, rozpatrzyl_id, rozpatrzono)
         VALUES (1, '2030-06-03', '2030-06-04', 'inny', 'odrzucona', 1, NOW())"
    );
    $rejected->execute();
});
