# Uruchomienie produkcji (Docker)

Krótka instrukcja postawienia aplikacji i bazy z
`docker/docker-compose.prod.yml`, importu czystej bazy do istniejącego
wolumenu, wystawienia phpMyAdmin oraz konfiguracji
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

## 2. Zbudowanie i start stosu

```bash
docker compose -f docker/docker-compose.prod.yml up --build -d
```

Uruchamia dwa serwisy: `wefixit` (aplikacja, gotowy obraz
`ghcr.io/mord0rek/wefixit` z rejestru) na `127.0.0.1:8080` oraz `mariadb`
(gotowy obraz `ghcr.io/mord0rek/wefixit-db`, dane w wolumenie `db_data`).
Czysta baza (`database/database-czysta.sql`, bez danych testowych)
importuje się **tylko przy pierwszym utworzeniu wolumenu**.
Lokalnie budowany jest wyłącznie serwis `phpmyadmin` (profil `tools`,
zobacz rozdział 4).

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
- Alternatywa (niszczy dane bezpowrotnie, także potwierdzenia): pełny
  reset stosu `docker compose -f docker/docker-compose.prod.yml down -v`,
  potem `up --build -d` — czysta baza zaimportuje się sama.

## 4. phpMyAdmin (profil `tools`, motyw darkwolf)

Serwis `phpmyadmin` jest zdefiniowany w `docker-compose.prod.yml`, ale nie
startuje przy zwykłym `up` — ma profil `tools`:

```bash
docker compose -f docker/docker-compose.prod.yml --profile tools up -d --build
```

phpMyAdmin słucha na `127.0.0.1:8081` (nigdy publicznie). Logowanie odbywa
się przez formularz danymi z `.env` (`DB_USER` / `DB_PASSWORD` albo root);
hasła nie ma w compose ani w Dockerfile. Motyw `darkwolf` jest wbudowany
w obraz (`docker/phpmyadmin/themes/darkwolf`, zbudowany z oficjalnego
`https://files.phpmyadmin.net/themes/darkwolf/5.2/darkwolf-5.2.zip`)
i ustawiony jako domyślny (`ThemeDefault`), razem z:

```php
$cfg['ShowPhpInfo'] = false;
$cfg['AllowUserDropDatabase'] = false;
$cfg['LoginCookieValidity'] = 3600;
```

Pierwsza linia pliku `docker/phpmyadmin/config.user.inc.php` to `<?php`
— inaczej obraz zignoruje plik.

Sesje phpMyAdmin trzyma wolumen na `/sessions`, więc restart kontenera nie
wylogowuje. phpMyAdmin widzi wyłącznie bazę `wefixit` przez `PMA_HOST`
(`PMA_ARBITRARY` nie jest ustawione).

Ścieżka motywu w obrazie to `/var/www/html/themes/darkwolf`
(zweryfikowana poleceniem
`docker run --rm --entrypoint sh phpmyadmin:5.2.3-apache -c 'ls /var/www/html/themes'`;
montowanie pod `/www/themes` w phpMyAdmin 5.2 nie działa).
`theme.json` motywu darkwolf 5.2 zawiera `5.2` na liście `supports`.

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
