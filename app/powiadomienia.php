<?php
declare(strict_types=1);

/*
    Szablony maili wysyłanych przez app/mail.php.

    Każdy szablon opakowuje treść w prosty HTML ze stylami inline, bo klienty
    pocztowe ignorują zewnętrzne arkusze. Wysyłka nigdy nie przerywa operacji
    biznesowej: porażka wraca jako false i trafia do error_log() w transporcie.
*/

require_once __DIR__ . '/mail.php';

function powiadomienie_odpowiedz(string $content): string
{
    return '<!DOCTYPE html>'
        . '<html lang="pl"><body style="margin:0;padding:0;background:#f4f4f5;">'
        . '<div style="max-width:480px;margin:0 auto;padding:24px;font-family:Arial,Helvetica,sans-serif;'
        . 'font-size:14px;line-height:1.6;color:#18181b;">'
        . '<p style="font-size:12px;letter-spacing:1px;text-transform:uppercase;color:#71717a;margin:0 0 16px;">WeFixIT</p>'
        . $content
        . '<p style="margin-top:32px;font-size:12px;color:#a1a1aa;">'
        . 'Ta wiadomość została wysłana automatycznie przez serwis WeFixIT. Nie odpowiadaj na nią.</p>'
        . '</div></body></html>';
}

// Potwierdzenie rejestracji konta klienta.
function powiadomienie_rejestracji(string $imie, string $email): bool
{
    $content = '<h1 style="font-size:20px;margin:0 0 16px;">Witaj, ' . htmlspecialchars($imie, ENT_QUOTES, 'UTF-8') . '!</h1>'
        . '<p style="margin:0 0 12px;">Dziękujemy za rejestrację w serwisie komputerowym WeFixIT.</p>'
        . '<p style="margin:0 0 12px;">Twoje konto z adresem <strong>' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8')
        . '</strong> jest aktywne i możesz już rezerwować wizyty w ofercie serwisu.</p>';

    return mail_send($email, 'Witaj w WeFixIT — konto utworzone', powiadomienie_odpowiedz($content));
}

// Potwierdzenie utworzenia rezerwacji z serwerowymi danymi wizyty.
function powiadomienie_rezerwacji(array $rezerwacja): bool
{
    $email = (string) ($rezerwacja['klient_email'] ?? '');
    $imie = (string) ($rezerwacja['klient_imie'] ?? '');

    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return false;
    }

    $wiersze = [
        'Usługa' => (string) ($rezerwacja['usluga_nazwa'] ?? ''),
        'Pracownik' => trim(($rezerwacja['pracownik_imie'] ?? '') . ' ' . ($rezerwacja['pracownik_nazwisko'] ?? '')),
        'Początek' => (string) ($rezerwacja['czas_rozpoczecia'] ?? ''),
        'Koniec' => (string) ($rezerwacja['czas_zakonczenia'] ?? ''),
        'Cena' => (string) ($rezerwacja['cena_historyczna'] ?? '') . ' zł',
    ];

    $rows = '';

    foreach ($wiersze as $label => $value) {
        $rows .= '<tr>'
            . '<td style="padding:6px 12px 6px 0;color:#71717a;">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td style="padding:6px 0;">' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</td>'
            . '</tr>';
    }

    $content = '<h1 style="font-size:20px;margin:0 0 16px;">Rezerwacja przyjęta</h1>'
        . '<p style="margin:0 0 12px;">Witaj, ' . htmlspecialchars($imie, ENT_QUOTES, 'UTF-8')
        . '. Twoja rezerwacja czeka na potwierdzenie serwisu:</p>'
        . '<table style="margin:0 0 12px;">' . $rows . '</table>'
        . '<p style="margin:0;">Status początkowy to <strong>oczekująca</strong>. '
        . 'Szczegóły i historię znajdziesz w swoim panelu klienta.</p>';

    return mail_send($email, 'WeFixIT — potwierdzenie rezerwacji', powiadomienie_odpowiedz($content));
}

// Link resetu hasła; token przekazujemy wyłącznie w adresie.
function powiadomienie_resetu_hasla(string $imie, string $email, string $link): bool
{
    $content = '<h1 style="font-size:20px;margin:0 0 16px;">Reset hasła</h1>'
        . '<p style="margin:0 0 12px;">Witaj, ' . htmlspecialchars($imie, ENT_QUOTES, 'UTF-8') . '.</p>'
        . '<p style="margin:0 0 12px;">Ktoś poprosił o zmianę hasła do Twojego konta. Jeśli to nie Ty, zignoruj tę wiadomość.</p>'
        . '<p style="margin:0 0 12px;">'
        . '<a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '" '
        . 'style="display:inline-block;padding:10px 16px;background:#18181b;color:#fafafa;'
        . 'border-radius:8px;text-decoration:none;">Ustaw nowe hasło</a></p>'
        . '<p style="margin:0;">Link wygasa po godzinie i działa tylko raz.</p>';

    return mail_send($email, 'WeFixIT — reset hasła', powiadomienie_odpowiedz($content));
}
