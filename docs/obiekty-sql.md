# WeFixIT — obiekty SQL: widoki, funkcje i wyzwalacze

Kanoniczny opis obiektów bazy, które egzekwują reguły po stronie serwera
i upraszczają odczyt danych. Zakres: `database/database.sql` (z danymi
testowymi) i `database/database-czysta.sql` (pusta, produkcyjna).
Oba pliki definiują **te same 8 obiektów** (2 funkcje, 2 widoki,
4 wyzwalacze); różnią się wyłącznie numerami linii, bo `database.sql`
zawiera dodatkowy wiersz nagłówkowy.

Liczba zweryfikowana poleceniem:

```bash
grep -c -E '^CREATE (VIEW|FUNCTION|TRIGGER)' database/database.sql database/database-czysta.sql
```

Wynik: 8 i 8 (po 2 widoki, 2 funkcje, 4 wyzwalacze w każdym pliku).

## 1. `fn_czas_trwania_tekst`

- **Typ:** funkcja (`CREATE FUNCTION`).
- **Definicja:** `database/database.sql` linia 439,
  `database/database-czysta.sql` linia 440.
- **Sygnatura:** `fn_czas_trwania_tekst(minuty SMALLINT UNSIGNED)`
  zwraca `VARCHAR(64)`, `DETERMINISTIC`, `NO SQL`.
- **Znaczenie biznesowe:** składa czytelny opis czasu trwania usługi:
  `90` → `1 godz. 30 min`, `60` → `1 godz.`, `45` → `45 min`.
  `DETERMINISTIC` i `NO SQL` pozwalają tworzyć ją także przy włączonym
  logowaniu binarnym bez uprawnień administracyjnych.
- **Użycie w aplikacji:** kolumna `czas_trwania_tekst` widoku
  `widok_oferta`; bezpośrednio nigdzie w PHP poza tym widokiem.
- **Egzekwowane reguły:** brak (funkcja czysta, tylko formatuje).
- **Zachowanie brzegowe:** wielokrotność 60 zwraca samą godzinę
  (`1 godz.`); wartość poniżej 60 zwraca same minuty (`45 min`).
- **Testy:** test 276 w `tests/cases_password_reset.php`
  (`fn_czas_trwania_tekst(90/45/60)`, `fn_dzien_tygodnia_nazwa(3)`).

## 2. `fn_dzien_tygodnia_nazwa`

- **Typ:** funkcja (`CREATE FUNCTION`).
- **Definicja:** `database/database.sql` linia 449,
  `database/database-czysta.sql` linia 450.
- **Sygnatura:** `fn_dzien_tygodnia_nazwa(dzien TINYINT UNSIGNED)`
  zwraca `VARCHAR(16)`, `DETERMINISTIC`, `NO SQL`.
- **Znaczenie biznesowe:** zwraca polską nazwę dnia tygodnia
  (`1` → `Poniedziałek`, …, `7` → `Niedziela`); dla wartości spoza 1–7
  zwraca pusty ciąg.
- **Użycie w aplikacji:** kolumna `dzien_nazwa` widoku
  `widok_grafik_pracownikow`; bezpośrednio nigdzie w PHP poza tym widokiem.
- **Egzekwowane reguły:** brak (funkcja czysta, tylko tłumaczy).
- **Zachowanie brzegowe:** dzień spoza zakresu 1–7 daje `''`, nie błąd.
- **Testy:** test 276 w `tests/cases_password_reset.php`
  (asercja: `fn_dzien_tygodnia_nazwa(3)` → `Środa`).

## 3. `widok_oferta`

- **Typ:** widok (`CREATE VIEW`).
- **Definicja:** `database/database.sql` linia 467,
  `database/database-czysta.sql` linia 468.
- **Znaczenie biznesowe:** aktywne usługi (`u.aktywna = TRUE`) z aktywnych
  kategorii (`k.aktywna = TRUE`) razem z liczbą aktywnych wykonawców
  (`pracownicy_active`: wiersz w `uslugi_pracownikow` z `aktywne = TRUE`
  + aktywny profil + aktywne konto) oraz czasem trwania złożonym funkcją
  `fn_czas_trwania_tekst`. Widok nie filtruje po dostępności terminowej —
  od tego jest parametr `dostepne=1` w aplikacji.
- **Użycie w aplikacji:** strona `/oferta` (`public/oferta.php`) i szczegóły
  `/usluga` (`public/usluga.php`) przez moduł `app/oferta.php`:
  `oferta_service_select_sql()` czyta z `FROM widok_oferta`, a filtry
  kategorii (`kategoria_id`), frazy (`nazwa LIKE`) i dostępności
  (`pracownicy_active > 0`) są dokładane jako warunki `WHERE` w
  `oferta_uslugi()`. Dzięki temu PHP nie duplikuje złączeń.
- **Egzekwowane reguły:** reguła widoczności oferty (aktywna usługa
  + aktywna kategoria); liczba wykonawców liczona spójnie z definicją
  aktywnego wykonawcy z `app/oferta.php` (`oferta_pracownicy_uslugi()`).
- **Zachowanie brzegowe:** usługa nieaktywna albo z nieaktywnej kategorii
  nie występuje w widoku wcale; usługa bez wykonawców występuje
  z `pracownicy_active = 0` (filtr `dostepne=1` ją ukrywa, bez filtra jest
  widoczna).
- **Testy:** test 277 w `tests/cases_password_reset.php` (aktywne usługi,
  `czas_trwania_tekst`, ukrycie usługi `Wycofana usługa naprawy napędów
  DVD`) oraz cały `tests/cases_offer.php` (oferta i szczegóły przez HTTP:
  filtry kategorii, wyszukiwanie, `dostepne=1`, ukrywanie nieaktywnych).

## 4. `widok_grafik_pracownikow`

- **Typ:** widok (`CREATE VIEW`).
- **Definicja:** `database/database.sql` linia 495,
  `database/database-czysta.sql` linia 496.
- **Znaczenie biznesowe:** tygodniowy grafik pracy (`godziny_pracy`)
  z polską nazwą dnia (`fn_dzien_tygodnia_nazwa`) oraz imieniem i nazwiskiem
  pracownika (złączenia `pracownicy` → `uzytkownicy`). Udogodnienie odczytu
  dla przeglądu kalendarza przez administratora.
- **Użycie w aplikacji:** dokumentacyjny/podglądowy — żaden endpoint ani
  strona nie czyta z niego bezpośrednio w zapytaniu domenowym; grafik
  edytowany jest w `/pracownicy-dostepnosc` przez moduł
  `app/pracownicy_dostepnosc.php` na tabeli `godziny_pracy`.
- **Egzekwowane reguły:** brak (widok tylko do odczytu).
- **Zachowanie brzegowe:** pokazuje wszystkie wpisy grafiku, także
  nieaktywne (`aktywne = FALSE`); filtrowanie po aktywności należy do
  zapytania korzystającego z widoku.
- **Testy:** test 278 w `tests/cases_password_reset.php` (pierwszy wpis:
  `dzien_nazwa` po polsku, imię `Tomasz`).

## 5. `trg_godziny_pracy_przed_wstawieniem`

- **Typ:** wyzwalacz (`CREATE TRIGGER`, `BEFORE INSERT ON godziny_pracy`).
- **Definicja:** `database/database.sql` linia 522,
  `database/database-czysta.sql` linia 523.
- **Znaczenie biznesowe:** blokuje wstawienie aktywnego przedziału grafiku
  nachodzącego na inny aktywny przedział tego samego pracownika w tym samym
  dniu tygodnia. Reguła jest identyczna z kontrolą w aplikacji
  (`app/przedzialy.php`, `pracownik_schedule_create()`), więc obejście API
  (ręczny `INSERT`) nie osłabi integralności danych.
- **Użycie w aplikacji:** egzekwowane przy zapisie grafiku z panelu
  `/pracownicy-dostepnosc` (`POST /api/admin/employee-schedule`); aplikacja
  sprawdza tę samą regułę przed zapisem i mapuje błąd wyzwalacza na
  odpowiedź 422/409/500.
- **Egzekwowane reguły:** konflikt, gdy
  `istniejący.początek < nowy.koniec AND istniejący.koniec > nowy.początek`
  dla tego samego `pracownik_id` i `dzien_tygodnia`, tylko gdy nowy wpis ma
  `aktywne = TRUE` i istniejący ma `aktywne = TRUE`. `UNIQUE`
  `uq_godziny_pracy_przedzial` blokuje wyłącznie dokładne duplikaty —
  resztę łapie wyzwalacz.
- **Zachowanie brzegowe:** przedziały stykające się granicami
  (`koniec = początek`) **nie kolidują** (`<` / `>` zamiast `<=` / `>=`);
  nieaktywne wpisy nie blokują i same nie są blokowane; sygnał to
  `SIGNAL SQLSTATE '45000'` z komunikatem
  `Przedział grafiku nachodzi na aktywny wpis pracownika.`.
- **Testy:** test 279 w `tests/cases_password_reset.php` (odrzucenie
  `15:00–17:00` przy istniejącym `08:00–16:00`, kod `45000`; przyjęcie
  stykającego się `16:00–18:00`) oraz `tests/cases_admin_availability.php`
  (nakładanie i duplikaty grafiku przez API).

## 6. `trg_godziny_pracy_przed_zmiana`

- **Typ:** wyzwalacz (`CREATE TRIGGER`, `BEFORE UPDATE ON godziny_pracy`).
- **Definicja:** `database/database.sql` linia 543,
  `database/database-czysta.sql` linia 544.
- **Znaczenie biznesowe:** jak obiekt 5, ale dla `UPDATE` — blokuje zmianę
  (w tym reaktywację wpisu na `aktywne = TRUE`) powodującą nakładanie.
  Odpowiednik kontroli w `pracownik_schedule_set_active()` w aplikacji.
- **Użycie w aplikacji:** `PATCH /api/admin/employee-schedule`
  (edycja i aktywacja/dezaktywacja wpisu grafiku w
  `/pracownicy-dostepnosc`).
- **Egzekwowane reguły:** jak w obiekcie 5, z dodatkowym warunkiem
  `g.id <> NEW.id`, żeby wiersz nie kolidował sam ze sobą.
- **Zachowanie brzegowe:** dezaktywacja (`aktywne = FALSE`) przechodzi
  zawsze (warunek `NEW.aktywne = TRUE`); stykanie granicami nie koliduje;
  sygnał `SQLSTATE '45000'` z tym samym komunikatem co przy wstawianiu.
- **Testy:** `tests/cases_admin_availability.php` (kolizje przy edycji
  i reaktywacji wpisu przez API).

## 7. `trg_nieobecnosci_przed_wstawieniem`

- **Typ:** wyzwalacz (`CREATE TRIGGER`, `BEFORE INSERT ON nieobecnosci`).
- **Definicja:** `database/database.sql` linia 570,
  `database/database-czysta.sql` linia 571.
- **Znaczenie biznesowe:** blokuje wstawienie nieobecności o statusie
  `oczekujaca`/`zatwierdzona` nakładającej się na inną nieobecność tego
  pracownika o statusie `oczekujaca`/`zatwierdzona`. Predykat jest
  identyczny z `pracownik_absence_overlap_exists()` w aplikacji.
- **Użycie w aplikacji:** `POST /api/admin/employee-absences`
  (tworzenie wniosku w `/pracownicy-dostepnosc`); aplikacja sprawdza tę
  samą regułę przed zapisem.
- **Egzekwowane reguły:** nakładanie zakresów dat
  (`n.data_od <= NEW.data_do AND n.data_do >= NEW.data_od`) dla tego samego
  `pracownik_id`, tylko gdy obie strony mają status aktywny dla grafiku
  (`oczekujaca`, `zatwierdzona`). Wnioski `odrzucona`/`anulowana` nie
  blokują i same nie są blokowane przy wstawianiu.
- **Zachowanie brzegowe:** warunek datowy używa `<=` / `>=`, więc
  zakresy mające choć jeden wspólny dzień kolidują; zakres kończący się
  dnia poprzedzającego początek drugiego nie koliduje. Wniosek
  `odrzucona`/`anulowana` nie blokuje; sygnał `SQLSTATE '45000'` z komunikatem
  `Nieobecność nachodzi na aktywny wniosek pracownika.`.
- **Testy:** test 280 w `tests/cases_password_reset.php` (odrzucenie
  `04.06–08.06` przy istniejącej `01.06–05.06`, kod `45000`; przyjęcie
  nakładającej się na `odrzucona`) oraz `tests/cases_admin_availability.php`
  (nakładanie wniosków przez API).

## 8. `trg_nieobecnosci_przed_zmiana`

- **Typ:** wyzwalacz (`CREATE TRIGGER`, `BEFORE UPDATE ON nieobecnosci`).
- **Definicja:** `database/database.sql` linia 590,
  `database/database-czysta.sql` linia 591.
- **Znaczenie biznesowe:** jak obiekt 7, ale dla `UPDATE` — blokuje zmianę
  statusu lub zakresu powodującą nakładanie (np. zatwierdzenie wniosku
  kolidującego z innym). Odpowiednik kontroli w
  `pracownik_absence_set_status()` w aplikacji.
- **Użycie w aplikacji:** `PATCH /api/admin/employee-absences`
  (przejścia `oczekujaca` → `zatwierdzona`/`odrzucona`/`anulowana`,
  `zatwierdzona` → `anulowana` w `/pracownicy-dostepnosc`).
- **Egzekwowane reguły:** jak w obiekcie 7, z dodatkowym warunkiem
  `n.id <> NEW.id`, żeby wiersz nie kolidował sam ze sobą.
- **Zachowanie brzegowe:** przejście do statusu terminalnego
  (`odrzucona`, `anulowana`) przechodzi zawsze (warunek
  `NEW.status IN ('oczekujaca', 'zatwierdzona')`); sygnał
  `SQLSTATE '45000'` z tym samym komunikatem co przy wstawianiu.
- **Testy:** `tests/cases_admin_availability.php` (niedozwolone przejścia
  i kolizje przy zmianie statusu przez API).

## Uwagi techniczne (oba pliki SQL)

- Ciała wyzwalaczy otacza separator `DELIMITER`, ponieważ klient
  `mariadb`/`mysql` tnie strumień po każdym średniku i uciąłby wewnętrzne
  średniki ciała triggera. phpMyAdmin rozpoznaje separator natywnie,
  a importer bazy testowej (`tests/lib.php`) usuwa linie `DELIMITER`
  i wysyła każdy blok w całości przez PDO.
- Aplikacja mapuje konflikt wyzwalacza (`SQLSTATE 45000`) na obsłużone
  kody odpowiedzi (422/409/500), bo normalny przepływ sprawdza te same
  reguły przed zapisem — wyzwalacz jest drugą linią obrony.

## Tabela zbiorcza: obiekt → miejsce użycia → test

| Obiekt | Miejsce użycia (PHP / strona / endpoint) | Testy |
|--------|------------------------------------------|-------|
| `fn_czas_trwania_tekst` | kolumna `czas_trwania_tekst` w `widok_oferta`; pośrednio `/oferta`, `/usluga` przez `app/oferta.php` | 276 (`cases_password_reset.php`), 277 (kolumna widoku) |
| `fn_dzien_tygodnia_nazwa` | kolumna `dzien_nazwa` w `widok_grafik_pracownikow` | 276 |
| `widok_oferta` | `app/oferta.php` (`oferta_service_select_sql()`): strony `/oferta`, `/usluga?id=…`, endpoint `GET /api/oferta` | 277, cały `cases_offer.php` |
| `widok_grafik_pracownikow` | podglądowy (przegląd kalendarza przez administratora); edycja grafiku w `/pracownicy-dostepnosc` pracuje na tabeli `godziny_pracy` | 278 |
| `trg_godziny_pracy_przed_wstawieniem` | `POST /api/admin/employee-schedule` (strona `/pracownicy-dostepnosc`) | 279, `cases_admin_availability.php` |
| `trg_godziny_pracy_przed_zmiana` | `PATCH /api/admin/employee-schedule` (edycja, aktywacja wpisu) | `cases_admin_availability.php` |
| `trg_nieobecnosci_przed_wstawieniem` | `POST /api/admin/employee-absences` (strona `/pracownicy-dostepnosc`) | 280, `cases_admin_availability.php` |
| `trg_nieobecnosci_przed_zmiana` | `PATCH /api/admin/employee-absences` (zatwierdzenie, odrzucenie, anulowanie) | `cases_admin_availability.php` |

Numery 276–280 to nazwy testów w `tests/cases_password_reset.php`
(`test('276. …')` itd.). Plik `tests/cases_password_reset.php` jest
ostatni w kolejności uruchamiania, więc numery 254–280 z README obejmują
między innymi reset hasła i powyższe obiekty SQL.
