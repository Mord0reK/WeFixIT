<?php
declare(strict_types=1);

/*
    Konfiguracja aplikacji: wczytanie .env, uruchomienie sesji i połączenie PDO.

    Udostępnia globalne $pdo oraz flagę $bazaErr opisującą stan połączenia.
    Ścieżki budujemy względem __DIR__, więc działają także w podkatalogu.
*/

// Baza danych i PHP muszą używać tej samej strefy czasowej, żeby godziny
// grafiku, dostępnych slotów, rezerwacji i wpisów dziennika zgadzały się
// z czasem lokalnym serwisu.
date_default_timezone_set('Europe/Warsaw');

require_once __DIR__ . '/../app/session.php';

// Sesja może już być uruchomiona, np. przez walidację tokenu CSRF przed wejściem w config.
session_start_secure();

/*
    * Wczytywanie zmiennych środowiskowych z pliku .env
    * w XAMPP trzeba wczytywać wszystko z pliku .env, bo inaczej nie działa
    * Docker lepszy i latwiejszy
 */
$env = getenv();

$envFile = dirname(__DIR__) . '/.env';

if (is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);

        if ($line === '' || $line[0] === '#') {
            continue;
        }

        if (strncmp($line, 'export ', 7) === 0) {
            $line = trim(substr($line, 7));
        }

        $separator = strpos($line, '=');

        if ($separator === false) {
            continue;
        }

        $name = trim(substr($line, 0, $separator));
        $value = trim(substr($line, $separator + 1));

        if ($name === '' || array_key_exists($name, $env)) {
            continue;
        }

        if (strlen($value) > 1 && ($value[0] === '"' || $value[0] === "'")) {
            $quote = $value[0];
            $closing = strrpos($value, $quote);
            $value = $closing === false
                ? substr($value, 1)
                : substr($value, 1, $closing - 1);
        } else {
            $comment = strpos($value, ' #');

            if ($comment !== false) {
                $value = rtrim(substr($value, 0, $comment));
            }
        }

        $env[$name] = $value;
    }
}

$host = isset($env['DB_HOST']) ? $env['DB_HOST'] : 'localhost';
$port = isset($env['DB_PORT']) ? $env['DB_PORT'] : '3306';
$dbname = isset($env['DB_NAME']) ? $env['DB_NAME'] : 'wefixit';
$user = isset($env['DB_USER']) ? $env['DB_USER'] : 'root';
$pass = isset($env['DB_PASSWORD']) ? $env['DB_PASSWORD'] : '';

// Udostępniamy wartości środowiskowe modułom (np. konfiguracji SMTP w
// app/mail.php) bez definiowania osobnej zmiennej dla każdej z nich.
$GLOBALS['env'] = $env;

function env_value(string $name, string $default = ''): string
{
    $value = $GLOBALS['env'][$name] ?? null;

    return is_string($value) && $value !== '' ? $value : $default;
}

$bazaErr = false;

try {
    // charset w DSN ustawia utf8mb4, czyli obsługuje też 4-bajtowe znaki Unicode np. emoji.
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4", $user, $pass);
} catch (PDOException $e) {
    error_log('Połączenie z bazą nieudane: ' . $e->getMessage());
    $bazaErr = true;
}

// Wspólny dostęp do połączenia PDO dla modułów aplikacji.
function app_db(string $module = ''): ?PDO
{
    $pdo = $GLOBALS['pdo'] ?? null;

    if (!$pdo instanceof PDO) {
        $suffix = $module !== '' ? ' w module ' . $module : '';
        error_log('Brak połączenia z bazą' . $suffix . '.');
        return null;
    }

    return $pdo;
}

