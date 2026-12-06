# Uruchomienie produkcji (Docker)

Krótka instrukcja postawienia aplikacji i bazy z
`docker/docker-compose.prod.yml`, importu czystej bazy do istniejącego
wolumenu, uruchomienia phpMyAdmin z motywem darkwolf oraz konfiguracji
`MAIL_ENABLED`/`APP_URL`. Dla kogoś, kto nie zna projektu: wykonuj komendy
po kolei, z katalogu głównego repozytorium.

## 1. Wymagania

- Docker z wtyczką Compose v2 (`docker compose version`).
- Plik `.env` w katalogu głównym, utworzony z `.env.example`:

  ```bash
  cp .env.example .env
  ```

  Uzupełnij w nim co najmniej (wartości przykładowe — ustaw własne):

  ```dotenv
  DB_HOST=mariadb
  DB_PORT=3306
  DB_NAME=wefixit
  DB_USER=wefixit
  DB_PASSWORD=<silne-hasło-aplikacji>
  DB_ROOT_PASSWORD=<inne-silne-hasło-roota>
  APP_URL=https://wefixit.dziaslo.dev
  MAIL_ENABLED=false
  ```

  `DB_HOST` musi być `mariadb` (nazwa usługi w compose).
  `APP_URL` to sam origin (schemat + host + port, bez ścieżki i końcowego
  slasha) — służy do budowy linku resetu hasła w mailu. Bez `APP_URL` link
  jest względny i reset mailem nie zadziała.

## 2. Start stosu

```bash
docker compose -f docker/docker-compose.prod.yml up -d
```

Uruchamia dwa serwisy: `wefixit` (aplikacja, gotowy obraz
`ghcr.io/mord0rek/wefixit` z rejestru) na `127.0.0.1:8080` oraz `mariadb`
(gotowy obraz `ghcr.io/mord0rek/wefixit-db`, dane w wolumenie `db_data`).
Czysta baza (`database/database-czysta.sql`, bez danych testowych)
importuje się **tylko przy pierwszym utworzeniu wolumenu**.
Wszystkie obrazy są pobierane z GHCR. phpMyAdmin ma profil `tools`
(zobacz rozdział 4), więc nie startuje przy zwykłym `up`.

Sprawdzenie:

```bash
docker compose -f docker/docker-compose.prod.yml ps
docker compose -f docker/docker-compose.prod.yml config
```

Sprawdź, czy aplikacja odpowiada na `/` i `/oferta`.

## 3. Import `database-czysta.sql` do istniejącego wolumenu

Zmiana pliku `database/database-czysta.sql` **nie aktualizuje** wolumenu
`db_data` — MariaDB wykonuje skrypty z `/docker-entrypoint-initdb.d`
wyłącznie na pustym katalogu danych. Żeby przeładować czystą bazę do
istniejącego wolumenu (bez usuwania całego stosu przez `down -v`):

```bash
docker compose -f docker/docker-compose.prod.yml exec -T mariadb \
  sh -c 'mysql -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"' \
  < database/database-czysta.sql
```

Uwagi:

- Import działa przy uruchomionym serwisie `mariadb` (klient `mysql`
  łączy się z serwerem w kontenerze).
- `MARIADB_ROOT_PASSWORD` i `MARIADB_DATABASE` pochodzą z `.env`
  (compose wczytuje go automatycznie).
- Komendę wykonuj z katalogu głównego repozytorium, bo stamtąd czytany
  jest plik `database/database-czysta.sql`.
- Przeładowanie kasuje wszystkie dane w bazie. Na produkcji wykonuj tylko
  świadomie, po kopii zapasowej.
- Widoki, funkcje i wyzwalacze (`widok_oferta`, `widok_grafik_pracownikow`,
  `fn_czas_trwania_tekst`, `fn_dzien_tygodnia_nazwa` oraz cztery
  wyzwalacze) powstają wyłącznie z tego pliku. Wolumen utworzony przed
  dodaniem tych obiektów ich nie ma — trzeba je doimportować tą komendą
  albo wgrać samą sekcję `CREATE VIEW`/`CREATE FUNCTION`/`CREATE TRIGGER`
  przez phpMyAdmin.
- Alternatywa (niszczy dane bezpowrotnie, także potwierdzenia): pełny
  reset stosu `docker compose -f docker/docker-compose.prod.yml down -v`,
  potem `up -d` — czysta baza zaimportuje się sama.

## 4. phpMyAdmin (profil `tools`, motyw darkwolf)

Serwis `phpmyadmin` jest zdefiniowany w `docker-compose.prod.yml`, ale nie
startuje przy zwykłym `up` — ma profil `tools`:

```bash
docker compose -f docker/docker-compose.prod.yml --profile tools up -d
```

phpMyAdmin słucha na `127.0.0.1:8081` i nie jest wystawiony publicznie.
Dostęp z zewnątrz wymaga dodatkowej warstwy przed tym portem. Jeśli ją
dodasz, ustaw wtedy `PMA_ABSOLUTE_URI` w `docker-compose.prod.yml` na
publiczny adres phpMyAdmin — bez tej zmiennej phpMyAdmin wykrywa adres sam
i przy reverse proxy może generować przekierowania na zły host. Dopóki
phpMyAdmin jest dostępny wyłącznie lokalnie, zmiennej **nie ustawiaj**.

Logowanie odbywa się przez formularz danymi z `.env` (`DB_USER` /
`DB_PASSWORD` albo konto root); żadne hasło nie jest zapisane w compose ani
w Dockerfile. phpMyAdmin widzi wyłącznie bazę wskazaną przez `PMA_HOST`
(`PMA_ARBITRARY` nie jest ustawione, więc nie da się wpisać innego serwera
z formularza logowania).

### Motyw darkwolf

Motyw nie jest przechowywany w repozytorium. Obraz
`ghcr.io/mord0rek/wefixit-phpmyadmin` powstaje w workflow `docker-build.yml`
z `docker/phpmyadmin.Dockerfile` w dwóch etapach:

1. etap `theme` (obraz `debian:12-slim`) pobiera
   `https://files.phpmyadmin.net/themes/darkwolf/<wersja>/darkwolf-<wersja>.zip`,
   sprawdza zgodność SHA-256 i rozpakowuje archiwum do `/theme`,
2. etap końcowy (`phpmyadmin:5.2.3-apache`) kopiuje katalog motywu przez
   `COPY --from=theme /theme/darkwolf /var/www/html/themes/darkwolf`.

Dzięki temu w obrazie końcowym nie zostają `curl`, `unzip` ani wpisy apt,
a build jest powtarzalny: suma jest zapisana na stałe w `ARG THEME_SHA256`.
Pobranie niezweryfikowanego pliku kończy build błędem `sha256sum`, a brak
`theme.json` w archiwum kończy build błędem `test -f`.

Ścieżka `/var/www/html/themes/darkwolf` jest tą, której oczekuje
phpMyAdmin 5.2 — montowanie motywu pod `/www/themes` nie działa od wersji
5.2. Plik `theme.json` motywu zawiera `5.2` na liście `supports`.

Motyw jest ustawiony jako domyślny w `docker/phpmyadmin/config.user.inc.php`
razem z wyłączeniem niepotrzebnych funkcji:

```php
$cfg['ThemeDefault'] = 'darkwolf';
$cfg['ShowPhpInfo'] = false;
$cfg['AllowUserDropDatabase'] = false;
$cfg['LoginCookieValidity'] = 3600;
```

Pierwsza linia tego pliku to `<?php` — inaczej obraz zignoruje plik.

Sesje phpMyAdmin trzyma wolumen `pma_sessions` na `/sessions`, więc restart
kontenera nie wylogowuje.

### Weryfikacja obrazu

```bash
docker compose -f docker/docker-compose.prod.yml --profile tools pull phpmyadmin
docker compose -f docker/docker-compose.prod.yml --profile tools up -d phpmyadmin
docker compose -f docker/docker-compose.prod.yml exec phpmyadmin \
  sh -c 'ls /var/www/html/themes/darkwolf/theme.json && ! command -v unzip'
curl -sI http://127.0.0.1:8081/ | head -5
```

Pierwsza komenda po `exec` sprawdza dwie rzeczy naraz: że motyw jest na
miejscu i że w obrazie nie zostały narzędzia z etapu pomocniczego.
Ostatnia powinna zwrócić `200` albo `302` na `/`.

Uwaga: CI (`.github/workflows/check.yml`) nie buduje obrazów Docker.
`docker-build.yml` buduje trzy obrazy z plików `prod.Dockerfile`,
`database.Dockerfile` i `phpmyadmin.Dockerfile` oraz publikuje je w GHCR,
ale uruchamia się go ręcznie (`workflow_dispatch`). Zielone CI nie
potwierdza więc, że `docker/phpmyadmin.Dockerfile` się buduje — potwierdza
to dopiero ręczne uruchomienie `docker-build.yml`.

### Aktualizacja motywu

1. Sprawdź nową wersję na <https://www.phpmyadmin.net/themes/> i pobierz
   sumę z `https://files.phpmyadmin.net/themes/darkwolf/<wersja>/darkwolf-<wersja>.zip.sha256`.
2. Podmień `THEME_VERSION` i `THEME_SHA256` w `docker/phpmyadmin.Dockerfile`.
3. Uruchom workflow `docker-build.yml` z tagiem `latest`, a następnie na
   produkcji pobierz nowy obraz i powtórz sekcję „Weryfikacja obrazu”.

## 5. Konfiguracja maili (`MAIL_ENABLED`, `APP_URL`)

Domyślnie `MAIL_ENABLED=false`: rejestracja i rezerwacje działają, maili
nie ma, a **reset hasła nie działa** (token istnieje wyłącznie w mailu).

Wariant A — Proton Mail Bridge (konta płatne, mostek na serwerze):

```dotenv
APP_URL=https://wefixit.dziaslo.dev
MAIL_ENABLED=true
MAIL_HOST=127.0.0.1
MAIL_PORT=1025
MAIL_ENCRYPTION=starttls
MAIL_USERNAME=<login-mostka>
MAIL_PASSWORD=<haslo-mostka>
MAIL_FROM_EMAIL=<adres-konta-Proton>
MAIL_FROM_NAME=WeFixIT
```

Wariant B — token SMTP (plany Business):

```dotenv
APP_URL=https://wefixit.dziaslo.dev
MAIL_ENABLED=true
MAIL_HOST=smtp.protonmail.com
MAIL_PORT=587
MAIL_ENCRYPTION=starttls
MAIL_USERNAME=<adres-e-mail-przypisany-do-tokenu>
MAIL_PASSWORD=<wartosc-tokenu-SMTP>
MAIL_FROM_EMAIL=<adres-konta-lub-domeny-zweryfikowanej>
MAIL_FROM_NAME=WeFixIT
```

`MAIL_FROM_EMAIL` musi być adresem konta Proton lub domeny zweryfikowanej
w Proton, inaczej serwer odrzuci wysyłkę. Po zmianie `.env` przeładuj
stos (`up -d` wczyta `.env` na nowo przy odtworzeniu kontenera).