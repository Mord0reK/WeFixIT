# Dokumentacja WeFixIT — indeks

Wersja online aplikacji: <https://wefixit.dziaslo.dev>

Ten katalog zawiera dokumentację projektu WeFixIT (system rezerwacji
dla serwisu komputerowego, PHP 8.2 + Apache + PDO/MariaDB, bez frameworków).
Wszystkie twierdzenia wynikają z kodu, plików SQL i README repozytorium;
jeśli jakiejś funkcji nie ma w kodzie, dokumentacja wprost to zaznacza.

## Pliki

| Plik | Dla kogo | Co znajdziesz |
|------|----------|---------------|
| [dokumentacja-aplikacji.md](dokumentacja-aplikacji.md) | oceniający, użytkownik, deweloper | Instrukcja obsługi: przegląd i cel aplikacji, słownik pojęć, model ról oraz ścieżki krok po kroku dla gościa, klienta, pracownika i administratora (z nazwami przycisków i adresami stron). Opis resetu hasła, filtra dostępności, kalendarza, anulowania rezerwacji, zmiany statusu, eksportu CSV i dziennika zdarzeń. Komunikaty błędów, ograniczenia aplikacji i FAQ. |
| [obiekty-sql.md](obiekty-sql.md) | oceniający, deweloper | Kanoniczny opis widoków, funkcji i wyzwalaczy z `database/database.sql` i `database/database-czysta.sql`: definicja, znaczenie biznesowe, użycie w kodzie PHP, egzekwowane reguły, zachowanie brzegowe oraz pokrywające je testy HTTP. |
| [uruchomienie-produkcji.md](uruchomienie-produkcji.md) | oceniający (wdrożenie), deweloper | Postawienie aplikacji i bazy z `docker/docker-compose.prod.yml` komenda po komendzie, import `database-czysta.sql` do istniejącego wolumenu, wystawienie phpMyAdmin oraz konfiguracja `MAIL_ENABLED`/`APP_URL`. |
| [img/](img/) | oceniający | Katalog na zrzuty ekranu. Plik [img/DO-ZROBIENIA.md](img/DO-ZROBIENIA.md) wymienia, które zrzuty trzeba wykonać ręcznie (nie generujemy obrazów). |

## Gdzie szukać czego

- Jak używać aplikacji (instrukcja dla każdej roli) → [dokumentacja-aplikacji.md](dokumentacja-aplikacji.md).
- Widoki, funkcje i wyzwalacze SQL (co robią i gdzie są używane) → [obiekty-sql.md](obiekty-sql.md).
- Jak postawić produkcję i phpMyAdmina → [uruchomienie-produkcji.md](uruchomienie-produkcji.md).
- Opis techniczny projektu, diagram bazy i konta testowe → [README.md](../README.md) w katalogu głównym.

## Konta testowe (środowisko testowe, hasło wspólne: `haslo123`)

| Rola | Imię i nazwisko | E-mail | Hasło |
|------|-----------------|--------|-------|
| Administrator | Administrator Systemu | `admin@wefixit.pl` | `haslo123` |
| Pracownik | Tomasz Serwisant | `tomasz.serwisant@wefixit.pl` | `haslo123` |
| Pracownik | Marcin Elektronik | `marcin.elektronik@wefixit.pl` | `haslo123` |
| Pracownik | Kamil Testowy | `kamil.testowy@wefixit.pl` | `haslo123` |
| Klient | Jan Kowalski | `jan.kowalski@example.com` | `haslo123` |
| Klient | Anna Nowak | `anna.nowak@example.com` | `haslo123` |
| Klient | Piotr Wiśniewski | `piotr.wisniewski@example.com` | `haslo123` |

Łącznie 7 kont: 1 administrator, 3 pracowników i 3 klientów. Kamil Testowy
jest kontem pracownika bez profilu w tabeli `pracownicy`.
