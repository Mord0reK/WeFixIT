# WeFixIT — dokumentacja aplikacji (instrukcja użytkownika)

System rezerwacji dla serwisu komputerowego. Klient wybiera usługę,
pracownika i termin; pracownik realizuje przypisane wizyty; administrator
zarządza ofertą, grafikami i użytkownikami.

Poniższe ścieżki wynikają z kodu (`public/`, `app/`) i README repozytorium.
Aplikacja nie zawiera funkcji, których nie opisano poniżej — rozdział
[Ograniczenia](#ograniczenia-i-rzeczy-których-aplikacja-nie-robi) wymienia
wprost, czego aplikacja nie robi.

Zrzuty ekranu, do których odwołuje się tekst (`docs/img/...`), trzeba
wykonać ręcznie — lista w [img/DO-ZROBIENIA.md](img/DO-ZROBIENIA.md).

## Spis treści

- [Przegląd i cel](#przegląd-i-cel)
- [Dla kogo](#dla-kogo)
- [Słownik pojęć](#słownik-pojęć)
- [Model ról](#model-ról)
- [Gość](#gość-niezalogowany)
- [Klient](#klient)
- [Pracownik](#pracownik)
- [Administrator](#administrator)
- [Reset hasła](#reset-hasła)
- [Filtrowanie oferty](#filtrowanie-oferty-po-kategorii-i-dostępności)
- [Wybór terminu w kalendarzu](#wybór-terminu-w-kalendarzu)
- [Anulowanie rezerwacji przez klienta](#anulowanie-rezerwacji-przez-klienta)
- [Zmiana statusu przez pracownika](#zmiana-statusu-przez-pracownika)
- [Eksport CSV](#eksport-csv)
- [Dziennik zdarzeń](#dziennik-zdarzeń)
- [Komunikaty błędów i co znaczą](#komunikaty-błędów-i-co-znaczą)
- [Ograniczenia](#ograniczenia-i-rzeczy-których-aplikacja-nie-robi)
- [FAQ](#faq)

## Przegląd i cel

WeFixIT obsługuje rezerwacje wizyt w serwisie komputerowym. Publiczna oferta
(`docs/img/04-oferta-filtr-dostepnosci.png`) pokazuje aktywne usługi;
zalogowany klient rezerwuje termin w kalendarzu na 14 dni naprzód
(`docs/img/05-kalendarz-rezerwacji.png`), a po zapisie widzi potwierdzenie
(`docs/img/06-rezerwacja-po-zapisie.png`). Historię swoich wizyt (wraz
z historią zmian statusu) klient sprawdza w panelu
(`docs/img/07-panel-klienta-historia.png`). Pracownik widzi przypisane mu
wizyty i przesuwa je po maszynie stanów (`docs/img/08-panel-pracownika.png`),
a administrator zarządza całym serwisem (`docs/img/09-panel-admina.png`)
i podgląda dane przez phpMyAdmin (`docs/img/10-phpmyadmin-widok.png`).

## Dla kogo

- **Gość** — przegląda ofertę bez konta; żeby zarezerwować, musi założyć
  konto (`docs/img/01-rejestracja.png`, `docs/img/03-logowanie.png`) i się
  zalogować.
- **Klient** — rezerwuje wizyty, anuluje przyszłe rezerwacje, przegląda
  historię, edytuje profil.
- **Pracownik** — realizuje przypisane wizyty, zmienia ich statusy.
- **Administrator** — zarządza kategoriami, usługami, pracownikami,
  grafikami, nieobecnościami, użytkownikami, rezerwacjami; przegląda
  dziennik zdarzeń i eksportuje CSV.

## Słownik pojęć

- **Rezerwacja** — umówiona wizyta: usługa + pracownik + przedział czasu
  (`czas_rozpoczecia`, `czas_zakonczenia`) + cena z chwili rezerwacji
  (`cena_historyczna`, więc późniejsza zmiana cennika nie zmienia historii).
  Ma jeden z pięciu statusów (zobacz [Model ról](#model-ról) i maszynę
  stanów poniżej).
- **Usługa** — pozycja oferty (nazwa, opis, czas trwania w minutach,
  cena). Aktywna usługa w aktywnej kategorii jest widoczna w ofercie.
- **Kategoria** — grupa usług (np. `Diagnostyka i Konserwacja`). Oferta
  grupuje usługi według kategorii.
- **Grafik** — tygodniowe przedziały pracy pracownika (`godziny_pracy`):
  dzień tygodnia + godzina rozpoczęcia i zakończenia. Wizyta może objąć
  kilka stykających się granicami wpisów grafiku; przerwa większa od zera
  dyskwalifikuje termin.
- **Nieobecność** — zakres dat (`data_od`–`data_do`), w którym pracownik
  jest niedostępny. Statusy: `oczekujaca`, `zatwierdzona`, `odrzucona`,
  `anulowana`. Statusy `oczekujaca` i `zatwierdzona` blokują terminy;
  `odrzucona` i `anulowana` nie blokują.
- **Status (rezerwacji)** — etap życia wizyty. Dozwolone przejścia
  (maszyna stanów, `app/rezerwacje.php`):

  | Stan bieżący | Dozwolone przejścia |
  |--------------|---------------------|
  | `oczekujaca` | `potwierdzona`, `anulowana` |
  | `potwierdzona` | `w_trakcie`, `anulowana` |
  | `w_trakcie` | `zrealizowana`, `anulowana` |
  | `zrealizowana` | brak — stan końcowy |
  | `anulowana` | `oczekujaca` |

## Model ról

Rolę ustala zawsze serwer. Konto klienta powstaje wyłącznie przez
rejestrację (`/register`) — pola `rola` i `aktywny` przesłane w formularzu
są ignorowane. Rolę pracownika nadaje administrator (zmiana roli konta),
a profil pracownika zakłada administrator w `/pracownicy` dla istniejącego,
aktywnego konta o roli `pracownik`.

| Rola | Co wolno |
|------|----------|
| Gość | `/`, `/login`, `/register`, `/reset-hasla`, `/oferta`, `/usluga?id=…` |
| Klient | to co gość, oraz `/rezerwacja`, `/panel`, `/profil`, `GET /api/availability`, `POST /api/reservations`, `PATCH /api/client-reservations` |
| Pracownik | to co gość, oraz `/panel`, `/pracownik`, `/profil`, `PATCH /api/employee-reservations` |
| Administrator | wszystko powyższe, oraz `/rezerwacja`, `/admin`, `/kategorie`, `/uslugi`, `/pracownicy`, `/pracownicy-uslugi?id=…`, `/pracownicy-dostepnosc?id=…`, `/uzytkownicy`, `/rezerwacje`, `/log`, `/eksport?typ=rezerwacje`, `/eksport?typ=uzytkownicy`, `/api/admin/*` |

Strona główna `/` jest publiczna i nie przekierowuje na logowanie.
Bez sesji chroniona strona przekierowuje na `/login`, a endpoint API
zwraca 401. Klient lub pracownik, który ręcznie wpisze adres strony
administracyjnej, otrzymuje 403. Ręczne wpisanie `/rezerwacja` przez
pracownika kończy się odmową (strona wymaga roli `klient` lub `admin`).

## Gość (niezalogowany)

![Logowanie](img/03-logowanie.png) — strona logowania z linkiem
„Nie pamiętasz hasła?” prowadzącym do resetu hasła.

1. Otwórz stronę główną `/`. Widzisz przyciski **Zaloguj się**
   i **Zarejestruj się** oraz przycisk **Zaloguj się i zarezerwuj wizytę**.
   Strona pokazuje aktywne kategorie oferty (linki do
   `/oferta?kategoria=…`) i trzy kroki rezerwacji.
2. Otwórz `/register` i załóż konto klienta: imię, nazwisko, e-mail,
   telefon, hasło (`docs/img/01-rejestracja.png`). Po rejestracji możesz
   dostać maila powitalnego (`docs/img/02-mail-potwierdzajacy.png`)
   — tylko gdy wysyłka maili jest włączona (zobacz [Reset hasła](#reset-hasła)).
3. Otwórz `/oferta`. Wybierz kategorię (linki **Wszystkie** i nazwy
   kategorii) albo włącz filtr **Tylko z dostępnym wykonawcą**
   (adres `/oferta?dostepne=1`; szczegóły w
   [Filtrowaniu oferty](#filtrowanie-oferty-po-kategorii-i-dostępności)).
4. Kliknij nazwę usługi, aby otworzyć `/usluga?id=…` ze szczegółami,
   ceną, czasem trwania i listą aktywnych wykonawców. Przycisk
   **Zaloguj się, aby zarezerwować** prowadzi do `/login` — gość nie
   zarezerwuje wizyty bez konta.
5. Otwórz `/login` i zaloguj się (`docs/img/03-logowanie.png`). Po
   zalogowaniu nagłówek pokazuje imię i nazwisko z odnośnikiem do panelu
   właściwego dla roli.

## Klient

![Panel klienta](img/07-panel-klienta-historia.png) — sekcje „Nadchodzące”
i „Historia” z rozwijaną historią zmian statusu.

1. Zaloguj się (`/login`). W nagłówku wybierz odnośnik do panelu
   albo otwórz wprost `/panel`.
2. Aby zarezerwować wizytę, otwórz `/rezerwacja` (albo przycisk
   **Nowa rezerwacja** w ofercie, albo **Zarezerwuj** przy usłudze,
   albo **Zarezerwuj termin** na stronie `/usluga?id=…`).
3. W formularzu **Nowa rezerwacja** działaj w kolejności
   **usługa → pracownik → data → godzina** (szczegóły w
   [Wyborze terminu](#wybór-terminu-w-kalendarzu)).
   Po wyborze godziny przycisk **Zarezerwuj termin** staje się aktywny —
   kliknij go. Po zapisie możesz dostać maila z potwierdzeniem
   (usługa, pracownik, początek, koniec, cena; status początkowy
   to **oczekująca**).
4. Wróć do `/panel`. Rezerwacja widnieje w sekcji **Nadchodzące**.
   Każdą pozycję rozwija `<details>` z historią zmian statusu
   (zdarzenia `rezerwacja_utworzona`, `rezerwacja_status_zmieniony`,
   `rezerwacja_anulowana`, `rezerwacja_anulowana_klient`).
5. Przyszłą rezerwację o statusie `oczekujaca` lub `potwierdzona` możesz
   anulować przyciskiem **Anuluj** (potwierdzenie: **Anuluj rezerwację**).
   Po anulowaniu wizyta trafia do sekcji **Historia**.
   (Szczegóły w [Anulowaniu rezerwacji](#anulowanie-rezerwacji-przez-klienta).)
6. W `/profil` podejrzysz i zmienisz imię, nazwisko, e-mail i telefon.

## Pracownik

![Panel pracownika](img/08-panel-pracownika.png) — sekcje „Dzisiaj”,
„Nadchodzące” i „Historia” z danymi kontaktowymi klienta.

1. Zaloguj się (`/login`) kontem o roli `pracownik` i otwórz `/pracownik`.
2. Sprawdź sekcje **Dzisiaj**, **Nadchodzące** i **Historia**. Każda wizyta
   pokazuje godzinę, usługę, klienta (imię, nazwisko, telefon, e-mail),
   cenę i status oraz rozwijaną historię zmian (`<details>`).
3. Zmień status przypisanej wizyty przyciskami wynikającymi z maszyny
   stanów (szczegóły w [Zmianie statusu](#zmiana-statusu-przez-pracownika)):
   **Potwierdź** (→ `potwierdzona`), **Rozpocznij** (→ `w_trakcie`),
   **Zrealizuj** (→ `zrealizowana`), **Anuluj** (→ `anulowana`),
   **Cofnij anulowanie** (→ `oczekujaca`). Widzisz wyłącznie wizyty
   przypisane do Twojego profilu; cudzych nie zmienisz.
4. W `/profil` zmienisz swoje dane kontaktowe.

Uwaga: administrator otwierający `/pracownik` nie ma profilu pracownika,
więc widzi kartę informacyjną z linkiem do pełnej listy `/rezerwacje`.

## Administrator

![Panel administratora](img/09-panel-admina.png) — strona startowa
z liczbą klientów, aktywnych pracowników, usług i rezerwacji.

Strona startowa `/admin` pokazuje tylko statystyki (klienci, aktywni
pracownicy, usługi w tym aktywne, rezerwacje łącznie i na dziś).
Zarządzanie odbywa się na podstronach:

1. **Kategorie** (`/kategorie`) — lista z wyszukiwaniem i paginacją;
   dodawanie, edycja, aktywacja/dezaktywacja, usuwanie kategorii bez usług.
   Kategorii z usługami nie usuniesz (błąd 409).
2. **Usługi** (`/uslugi`) — lista z filtrami kategorii i statusu;
   dodawanie i edycja nazwy, opisu, kategorii, ceny i czasu trwania;
   aktywacja/dezaktywacja. Usługi z przypisaniem lub rezerwacją nie usuniesz.
3. **Pracownicy** (`/pracownicy`) — tworzenie profilu wyłącznie dla
   istniejącego, aktywnego konta o roli `pracownik`, które nie ma jeszcze
   profilu (przycisk dodawania; edycja zmienia opis i aktywność).
   Panel nie tworzy ani nie usuwa kont użytkowników.
4. **Usługi pracownika** (`/pracownicy-uslugi?id=N`) — ustawiasz cały zbiór
   przypisań usług do pracownika. Przypisać można tylko aktywne usługi;
   odłączenie zapisuje `aktywne = FALSE` bez usuwania wiersza.
5. **Dostępność pracownika** (`/pracownicy-dostepnosc?id=N`) — tygodniowy
   grafik (dodanie, aktywacja/dezaktywacja, usunięcie wpisu z kontrolą
   nakładania) oraz wnioski o nieobecność (utworzenie, **Zatwierdź** /
   **Odrzuć** / **Anuluj**). Przy zatwierdzaniu system pokazuje ostrzeżenie
   o rezerwacjach w tym okresie, ale nie anuluje ich automatycznie.
6. **Użytkownicy** (`/uzytkownicy`) — lista z filtrami roli i statusu;
   zmiana roli z dropdownu z potwierdzeniem oraz aktywacja/dezaktywacja.
   Panel chroni własne konto i ostatniego aktywnego administratora.
7. **Rezerwacje** (`/rezerwacje`) — lista z filtrami (zakres dat, status,
   pracownik, usługa, klient), wyszukiwaniem, sortowaniem i paginacją;
   zmiana statusu przyciskiem **Zmień status** według maszyny stanów,
   w tym **Anuluj rezerwację** i **Cofnij anulowanie**. Przycisk
   **Eksportuj CSV** pobiera `/eksport?typ=rezerwacje` z bieżącymi filtrami.
8. **Dziennik zdarzeń** (`/log`) — odczyt z filtrami akcji, poziomu, typu
   obiektu i dat; szczegóły JSON w rozwijanym wierszu. Bez edycji
   i usuwania wpisów.
9. **Eksport CSV** — `/eksport?typ=rezerwacje` i `/eksport?typ=uzytkownicy`
   (zobacz [Eksport CSV](#eksport-csv)).

## Reset hasła

Strona `/reset-hasla` jest publiczna (zalogowany użytkownik jest
przekierowywany do swojego panelu). Działa tylko, gdy w `.env` ustawiono
`MAIL_ENABLED=true`, bo jednorazowy link istnieje wyłącznie w wysłanym
mailu — w bazie jest tylko jego SHA-256.

1. Na stronie `/login` kliknij link **Nie pamiętasz hasła?** — prowadzi
   do `/reset-hasla`.
2. W formularzu podaj **E-mail konta** i kliknij
   **Wyślij link resetujący** (`POST /api/auth/forgot-password`).
   Odpowiedź jest zawsze taka sama (`200`), więc nie zdradza, czy konto
   istnieje. Dla aktywnego konta powstaje jednorazowy token (ważny godzinę)
   i wysyłany jest mail z linkiem `/reset-hasla?token=…`. Nowa prośba kasuje
   poprzednie nieużyte tokeny, a prośba w ciągu dwóch minut od poprzedniej
   nie tworzy nowego maila.
3. Kliknij link z maila (`docs/img/02-mail-potwierdzajacy.png` pokazuje
   przykładowego maila systemowego). Wpisz nowe hasło w drugim formularzu
   i zatwierdź (`POST /api/auth/reset-password`). Zły, zużyty lub wygasły
   token daje wspólny błąd `409`. Udany reset unieważnia wszystkie tokeny
   konta i zapisuje zdarzenie `haslo_zresetowane` w dzienniku.
4. Zaloguj się nowym hasłem na `/login`. Reguły hasła są wspólne
   z rejestracją.

## Filtrowanie oferty po kategorii i dostępności

Strona `/oferta` (`docs/img/04-oferta-filtr-dostepnosci.png`):

1. **Kategoria** — parametr `kategoria` (np. `/oferta?kategoria=2`).
   Zalogowany użytkownik wybiera kategorię z dropdownu **Kategoria**
   i zatwierdza przyciskiem **Szukaj**; gość klika linki kategorii
   (**Wszystkie** i nazwy kategorii). Przycisk **Wyczyść** wraca do pełnej
   oferty.
2. **Dostępność** — parametr `dostepne=1` (np. `/oferta?dostepne=1`).
   Zawęża listę do usług z co najmniej jednym aktywnym wykonawcą
   (aktywne przypisanie + aktywny profil + aktywne konto). Zalogowany
   zaznacza checkbox **Tylko z dostępnym wykonawcą**; gość klika link
   **Tylko z dostępnym wykonawcą**.
3. **Wyszukiwanie** — pole **Szukaj** (parametr `szukaj`) dopasowuje usługi
   po nazwie; zalogowany filtruje bez przeładowania strony (fetch do
   `/api/oferta`), gość używa linków SSR.

## Wybór terminu w kalendarzu

Formularz `/rezerwacja` (`docs/img/05-kalendarz-rezerwacji.png`,
`docs/img/06-rezerwacja-po-zapisie.png`):

1. Z listy **Usługa** wybierz usługę (grupowane według kategorii, z ceną
   i czasem trwania). Lista **Pracownik** przebudowuje się do aktywnych
   wykonawców wybranej usługi (mapa `data-employees`); komunikat
   początkowy to „Najpierw wybierz usługę”.
2. W siatce kalendarza (**Data**) wybierz dzień z najbliższych 14 dni
   (od dziś do 13 dni naprzód; dni poza horyzontem są zablokowane).
   Strzałki przy nazwie miesiąca zmieniają miesiąc.
3. Po wyborze pracownika i dnia aplikacja pobiera wolne godziny
   (`GET /api/availability`). Siatka ma krok 15 minut; propozycje nie
   nachodzą na siebie. Slot startujący w przeszłości jest odrzucany.
4. Kliknij godzinę, opcjonalnie wpisz **Komentarz (opcjonalnie,
   maks. 1000 znaków)** i kliknij **Zarezerwuj termin**
   (`POST /api/reservations`). Serwer ponownie sprawdza aktywność kont,
   przypisanie, grafik, nieobecności i konflikty pod blokadą wiersza,
   a cenę, status `oczekujaca` i godzinę zakończenia wylicza sam.
5. Formularz wymaga włączonego JavaScriptu — strona nie obsługuje
   klasycznego wysyłania ani fallbacku bez JS.

## Anulowanie rezerwacji przez klienta

1. Otwórz `/panel`, sekcja **Nadchodzące**.
2. Przy rezerwacji o statusie `oczekujaca` lub `potwierdzona` kliknij
   **Anuluj** i potwierdź przyciskiem **Anuluj rezerwację**
   (`PATCH /api/client-reservations`).
3. Rezerwacja przechodzi w `anulowana` (z ustawionym `anulowano`) i trafia
   do sekcji **Historia**.

Warunki: wyłącznie własna rezerwacja, status `oczekujaca`/`potwierdzona`
i start w przyszłości. Cudza rezerwacja daje 403, nieistniejąca — 404,
a rezerwacja o statusie lub czasie niepozwalającym na anulowanie — 409.

## Zmiana statusu przez pracownika

1. Otwórz `/pracownik` (sekcje **Dzisiaj**, **Nadchodzące**, **Historia**).
2. Przy swojej wizycie kliknij przycisk wynikający z bieżącego statusu:
   **Potwierdź** / **Rozpocznij** / **Zrealizuj** / **Anuluj** /
   **Cofnij anulowanie** (`PATCH /api/employee-reservations`).
3. Status zmienia się zgodnie z maszyną stanów ze [Słownika](#słownik-pojęć);
   niedozwolone przejście daje 422.

Pracownik zmienia wyłącznie wizyty przypisane do własnego profilu;
wizyta innego pracownika daje 404.

## Eksport CSV

Na stronach `/rezerwacje` i `/uzytkownicy` przycisk **Eksportuj CSV**
pobiera odpowiednio `/eksport?typ=rezerwacje` albo
`/eksport?typ=uzytkownicy` — tylko rola `admin`, bez wymogu CSRF, bez wpisu
w dzienniku.

- Eksport rezerwacji zachowuje filtry widoku (zakres dat, status, pracownik,
  usługa, klient, kierunek, fraza) i zawiera wszystkie pasujące rekordy
  (bez paginacji). Zawiera e-mail klienta jako część dokumentu rezerwacji.
- Eksport użytkowników zachowuje filtr roli, statusu i wyszukiwania;
  zawiera e-mail jako identyfikator konta, nigdy telefonu ani hasła.
- Plik ma kodowanie UTF-8 z BOM i średniki jako separatory. Komórki
  zaczynające się od `=`, `+`, `-`, `@`, tabulatora, CR lub LF są
  neutralizowane apostrofem, żeby arkusz nie wykonał formuły z danych.
- Nieznany `typ` daje 404 z tekstem „Nie znaleziono eksportu.”.

## Dziennik zdarzeń

Strona `/log` (tylko `admin`): historia operacji z filtrami **akcja**,
**poziom** (`info`, `warning`, `critical`), **typ obiektu** i **daty**
(`data_od`, `data_do`) oraz paginacją (`page`, `size`). Widok pokazuje
aktora wyłącznie jako imię i nazwisko — bez e-maila i telefonu. Szczegóły
JSON są dostępne w rozwijanym wierszu. Dziennik jest tylko do odczytu;
nie dokumentuje haseł ani tokenów.

## Komunikaty błędów i co znaczą

Komunikaty w interfejsie (strony SSR):

| Komunikat | Znaczenie |
|-----------|-----------|
| `Nie udało się pobrać oferty. Spróbuj ponownie później.` | Baza niedostępna przy odczycie `/oferta`. Spróbuj ponownie. |
| `Brak usług dla wybranych filtrów` | Filtry nic nie zwracają. Zmień kategorię, frazę lub filtr dostępności albo kliknij **Wyczyść**. |
| `Brak usług w ofercie` | Brak aktywnych usług. Niezaimplementowano obejścia — zgłoś administratorowi. |
| `Ta usługa nie jest dostępna w ofercie.` (`Nie znaleziono usługi`) | Usługa nieaktywna, z nieaktywnej kategorii albo o złym `id`. Wróć przyciskiem **Wróć do oferty**. |
| `Żadna aktywna usługa nie ma obecnie dostępnego pracownika.` (`Brak usług do rezerwacji`) | Nie ma czego rezerwować. Zgłoś administratorowi (brak przypisań). |
| `Nie udało się pobrać usług. Spróbuj ponownie później.` | Baza niedostępna na `/rezerwacja`. Spróbuj ponownie. |
| `Rezerwacja wymaga włączonego JavaScriptu.` | Włącz JavaScript — formularz nie ma fallbacku bez JS. |
| `Włącz JavaScript, aby filtrować i wyszukiwać w ofercie.` | Filtry oferty dla zalogowanych wymagają JS (gość używa linków). |
| `Nie znaleziono eksportu.` (404) | Zły parametr `typ` w `/eksport`. Poprawne: `rezerwacje`, `uzytkownicy`. |
| `Przedział grafiku nachodzi na aktywny wpis pracownika.` | Wyzwalacz bazy odrzucił nakładający się wpis grafiku (SQLSTATE 45000). |
| `Nieobecność nachodzi na aktywny wniosek pracownika.` | Wyzwalacz bazy odrzucił nakładającą się nieobecność (SQLSTATE 45000). |

Kody API (kontrakt JSON, `app/json.php`): `200` sukces, `201` utworzenie
zasobu, `400` uszkodzony JSON, `401` brak sesji / odrzucone dane logowania,
`403` brak uprawnień lub zły CSRF, `404` brak zasobu, `405` zła metoda
(z nagłówkiem `Allow`), `409` konflikt (zajęty e-mail, zajęty termin,
zły/zużyty/wygasły token, niedozwolona operacja na zależnościach),
`415` zły `Content-Type`, `422` błędy walidacji pól, `429` zbyt wiele
nieudanych prób logowania (z `Retry-After`), `500` błąd serwera bez
szczegółów technicznych.

## Ograniczenia i rzeczy, których aplikacja nie robi

- Nie wysyła maili, gdy `MAIL_ENABLED=false` (domyślnie). Rejestracja
  i rezerwacje działają bez zmian, ale **reset hasła wtedy nie działa**,
  bo token istnieje wyłącznie w mailu.
- Nie pozwala gościowi ani pracownikowi otworzyć `/rezerwacja`
  (wymaga roli `klient` lub `admin`).
- Nie tworzy rezerwacji w panelu administratora ani nie usuwa rezerwacji
  — anulowanie to zmiana statusu na `anulowana` w jednym `UPDATE`.
- Nie tworzy ani nie usuwa kont użytkowników w panelu — konto klienta
  powstaje przez `/register`; panel zmienia tylko rolę i aktywność.
- Nie usuwa nieobecności ani wpisów dziennika — anulowanie wniosku to
  zmiana statusu; dziennik jest tylko do odczytu.
- Nie anuluje rezerwacji automatycznie przy zatwierdzeniu nieobecności —
  pokazuje tylko ostrzeżenie o rezerwacjach w okresie.
- Nie rezerwuje terminów poza horyzontem 14 dni ani wstecz.
- Nie działa bez JavaScriptu na formularzach operacji (rezerwacja, filtry
  oferty dla zalogowanych, panele) — jest to świadome ograniczenie
  (zobacz `AGENTS.md`).
- Nie loguje haseł, tokenów ani sekretów; w `log_zdarzen` nie ma danych
  wrażliwych, a w `proby_logowania` są wyłącznie skróty SHA-256.
- Nie pokazuje klientowi cudzych rezerwacji ani pracownikowi wizyt innych
  pracowników (izolacja po stronie serwera, nie tylko ukrycie w menu).

## FAQ

**Jak założyć konto?**
Przez `/register` (przycisk **Zarejestruj się**). Konto zawsze powstaje
z rolą `klient`.

**Zapomniałem hasła. Co robić?**
Na `/login` kliknij **Nie pamiętasz hasła?**, podaj e-mail i kliknij
**Wyślij link resetujący**. Dalsze kroki w [Resecie hasła](#reset-hasła).
Wymaga włączonych maili (`MAIL_ENABLED=true`) — przy wyłączonych token
nie dotrze i hasła nie zmienisz.

**Dlaczego nie widzę usługi w ofercie?**
Oferta pokazuje tylko aktywne usługi z aktywnych kategorii. Przy filtrze
**Tylko z dostępnym wykonawcą** usługa znika też, gdy nie ma aktywnego
wykonawcy. Sprawdź też przycisk **Wyczyść**.

**Dlaczego nie mogę wybrać godziny?**
Brak wolnych slotów danego dnia (grafik, nieobecność, zajęte terminy)
albo dzień poza horyzontem 14 dni. Wybierz inny dzień lub pracownika.

**Dlaczego nie mogę anulować rezerwacji?**
Anulować można tylko własną, przyszłą rezerwację o statusie `oczekujaca`
lub `potwierdzona`. Wizyta w trakcie, zrealizowana lub już anulowana
nie podlega anulowaniu przez klienta.

**Gdzie zobaczę historię zmian mojej rezerwacji?**
W `/panel` (klient) lub `/pracownik` (pracownik) — rozwiń `<details>`
przy rezerwacji. Pusta sekcja oznacza brak zapisanych zdarzeń.

**Jak pobrać listę rezerwacji do arkusza?**
Jako administrator: `/rezerwacje`, ustaw filtry, kliknij
**Eksportuj CSV**. Plik otwiera się w arkuszu (separator średnik).

**Kto widzi moje dane?**
Pracownik widzi imię, nazwisko, telefon i e-mail klientów swoich wizyt.
Dziennik administratora pokazuje aktorów tylko jako imię i nazwisko.
Eksport użytkowników nie zawiera telefonów ani haseł.
