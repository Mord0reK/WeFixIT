SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;


DROP TABLE IF EXISTS log_zdarzen;
DROP TABLE IF EXISTS proby_logowania;
DROP TABLE IF EXISTS tokeny_resetu_hasla;
DROP TABLE IF EXISTS nieobecnosci;
DROP TABLE IF EXISTS rezerwacje;
DROP TABLE IF EXISTS godziny_pracy;
DROP TABLE IF EXISTS uslugi_pracownikow;
DROP TABLE IF EXISTS pracownicy;
DROP TABLE IF EXISTS uslugi;
DROP TABLE IF EXISTS kategorie_uslug;
DROP TABLE IF EXISTS uzytkownicy;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE uzytkownicy (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    imie VARCHAR(100) NOT NULL,
    nazwisko VARCHAR(100) NOT NULL,
    email VARCHAR(254) NOT NULL,
    telefon VARCHAR(20) NOT NULL,
    haslo_hash VARCHAR(255) NOT NULL,
    rola ENUM(
        'klient',
        'pracownik',
        'admin'
    ) NOT NULL DEFAULT 'klient',
    aktywny BOOLEAN NOT NULL DEFAULT TRUE,
    utworzono DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    zaktualizowano DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    CONSTRAINT uq_uzytkownicy_email
        UNIQUE (email),

    CONSTRAINT chk_uzytkownicy_email_niepusty
        CHECK (email <> ''),

    CONSTRAINT chk_uzytkownicy_telefon_niepusty
        CHECK (telefon <> '')
) ENGINE = InnoDB;

CREATE TABLE kategorie_uslug (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nazwa VARCHAR(100) NOT NULL,
    opis TEXT NULL,
    aktywna BOOLEAN NOT NULL DEFAULT TRUE,
    utworzono DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    zaktualizowano DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    CONSTRAINT uq_kategorie_uslug_nazwa
        UNIQUE (nazwa),

    CONSTRAINT chk_kategorie_uslug_nazwa_niepusta
        CHECK (nazwa <> '')
) ENGINE = InnoDB;

CREATE TABLE uslugi (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    kategoria_id INT UNSIGNED NOT NULL,
    nazwa VARCHAR(150) NOT NULL,
    opis TEXT NULL,
    czas_trwania_minuty SMALLINT UNSIGNED NOT NULL,
    cena DECIMAL(10,2) NOT NULL,
    aktywna BOOLEAN NOT NULL DEFAULT TRUE,
    utworzono DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    zaktualizowano DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    CONSTRAINT uq_uslugi_kategoria_nazwa
        UNIQUE (kategoria_id, nazwa),

    CONSTRAINT chk_uslugi_nazwa_niepusta
        CHECK (nazwa <> ''),

    CONSTRAINT chk_uslugi_czas_trwania
        CHECK (czas_trwania_minuty > 0),

    CONSTRAINT chk_uslugi_cena
        CHECK (cena >= 0),

    CONSTRAINT fk_uslugi_kategoria
        FOREIGN KEY (kategoria_id)
        REFERENCES kategorie_uslug (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    INDEX idx_uslugi_aktywna_kategoria (
        aktywna,
        kategoria_id
    )
) ENGINE = InnoDB;

CREATE TABLE pracownicy (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    uzytkownik_id INT UNSIGNED NOT NULL,
    opis TEXT NULL,
    aktywny BOOLEAN NOT NULL DEFAULT TRUE,
    utworzono DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    zaktualizowano DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    CONSTRAINT uq_pracownicy_uzytkownik
        UNIQUE (uzytkownik_id),

    CONSTRAINT fk_pracownicy_uzytkownik
        FOREIGN KEY (uzytkownik_id)
        REFERENCES uzytkownicy (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    INDEX idx_pracownicy_aktywny (
        aktywny
    )
) ENGINE = InnoDB;

CREATE TABLE uslugi_pracownikow (
    pracownik_id INT UNSIGNED NOT NULL,
    usluga_id INT UNSIGNED NOT NULL,
    aktywne BOOLEAN NOT NULL DEFAULT TRUE,
    przypisano DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    zaktualizowano DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (
        pracownik_id,
        usluga_id
    ),

    CONSTRAINT fk_uslugi_pracownikow_pracownik
        FOREIGN KEY (pracownik_id)
        REFERENCES pracownicy (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_uslugi_pracownikow_usluga
        FOREIGN KEY (usluga_id)
        REFERENCES uslugi (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    INDEX idx_uslugi_pracownikow_usluga (
        usluga_id,
        aktywne,
        pracownik_id
    )
) ENGINE = InnoDB;

CREATE TABLE godziny_pracy (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pracownik_id INT UNSIGNED NOT NULL,
    dzien_tygodnia TINYINT UNSIGNED NOT NULL,
    czas_rozpoczecia TIME NOT NULL,
    czas_zakonczenia TIME NOT NULL,
    aktywne BOOLEAN NOT NULL DEFAULT TRUE,
    utworzono DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    zaktualizowano DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    CONSTRAINT chk_godziny_pracy_dzien
        CHECK (dzien_tygodnia BETWEEN 1 AND 7),

    CONSTRAINT chk_godziny_pracy_przedzial
        CHECK (czas_rozpoczecia < czas_zakonczenia),

    CONSTRAINT uq_godziny_pracy_przedzial
        UNIQUE (
            pracownik_id,
            dzien_tygodnia,
            czas_rozpoczecia,
            czas_zakonczenia
        ),

    CONSTRAINT fk_godziny_pracy_pracownik
        FOREIGN KEY (pracownik_id)
        REFERENCES pracownicy (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    INDEX idx_godziny_pracy_wyszukiwanie (
        pracownik_id,
        dzien_tygodnia,
        aktywne
    )
) ENGINE = InnoDB;

CREATE TABLE nieobecnosci (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pracownik_id INT UNSIGNED NOT NULL,
    data_od DATE NOT NULL,
    data_do DATE NOT NULL,
    rodzaj ENUM('urlop', 'choroba', 'inny') NOT NULL,
    status ENUM(
        'oczekujaca',
        'zatwierdzona',
        'odrzucona',
        'anulowana'
    ) NOT NULL DEFAULT 'oczekujaca',
    powod VARCHAR(500) NULL,
    rozpatrzyl_id INT UNSIGNED NULL,
    rozpatrzono DATETIME NULL,
    utworzono DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    zaktualizowano DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    CONSTRAINT fk_nieobecnosci_pracownik
        FOREIGN KEY (pracownik_id)
        REFERENCES pracownicy (id)
        ON UPDATE RESTRICT
        ON DELETE RESTRICT,

    CONSTRAINT fk_nieobecnosci_rozpatrzyl
        FOREIGN KEY (rozpatrzyl_id)
        REFERENCES uzytkownicy (id)
        ON UPDATE RESTRICT
        ON DELETE RESTRICT,

    CONSTRAINT chk_nieobecnosci_daty
        CHECK (data_od <= data_do),

    CONSTRAINT chk_nieobecnosci_rozpatrzenie
        CHECK (
            (
                status IN ('zatwierdzona', 'odrzucona')
                AND rozpatrzyl_id IS NOT NULL
                AND rozpatrzono IS NOT NULL
            )
            OR
            (
                status IN ('oczekujaca', 'anulowana')
                AND rozpatrzyl_id IS NULL
                AND rozpatrzono IS NULL
            )
        ),

    INDEX idx_nieobecnosci_pracownik_status_daty
        (pracownik_id, status, data_od, data_do),

    INDEX idx_nieobecnosci_status_data
        (status, data_od)
) ENGINE = InnoDB;


CREATE TABLE rezerwacje (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    uzytkownik_id INT UNSIGNED NOT NULL,
    pracownik_id INT UNSIGNED NOT NULL,
    usluga_id INT UNSIGNED NOT NULL,
    czas_rozpoczecia DATETIME NOT NULL,
    czas_zakonczenia DATETIME NOT NULL,
    cena_historyczna DECIMAL(10,2) NOT NULL,
    status_rezerwacji ENUM(
        'oczekujaca',
        'potwierdzona',
        'w_trakcie',
        'zrealizowana',
        'anulowana'
    ) NOT NULL DEFAULT 'oczekujaca',
    komentarz_klienta VARCHAR(1000) NULL,
    anulowano DATETIME NULL,
    CONSTRAINT chk_rezerwacje_anulowanie
        CHECK (
            (status_rezerwacji = 'anulowana' AND anulowano IS NOT NULL)
            OR
            (status_rezerwacji <> 'anulowana' AND anulowano IS NULL)
        ),
    utworzono DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    zaktualizowano DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    CONSTRAINT chk_rezerwacje_przedzial
        CHECK (czas_rozpoczecia < czas_zakonczenia),

    CONSTRAINT chk_rezerwacje_cena
        CHECK (cena_historyczna >= 0),

    CONSTRAINT fk_rezerwacje_uzytkownik
        FOREIGN KEY (uzytkownik_id)
        REFERENCES uzytkownicy (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_rezerwacje_pracownik_usluga
        FOREIGN KEY (
            pracownik_id,
            usluga_id
        )
        REFERENCES uslugi_pracownikow (
            pracownik_id,
            usluga_id
        )
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    INDEX idx_rezerwacje_konflikt (
        pracownik_id,
        status_rezerwacji,
        czas_rozpoczecia,
        czas_zakonczenia
    ),

    INDEX idx_rezerwacje_uzytkownik_data (
        uzytkownik_id,
        czas_rozpoczecia
    ),

    INDEX idx_rezerwacje_status_data (
        status_rezerwacji,
        czas_rozpoczecia
    ),

    INDEX idx_rezerwacje_usluga (
        usluga_id
    )
) ENGINE = InnoDB;

CREATE TABLE log_zdarzen (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    aktor_id INT UNSIGNED NULL,
    akcja VARCHAR(80) NOT NULL,
    obiekt_typ VARCHAR(40) NULL,
    obiekt_id INT UNSIGNED NULL,
    poziom ENUM('info', 'warning', 'critical') NOT NULL DEFAULT 'info',
    opis VARCHAR(500) NOT NULL,
    szczegoly JSON NULL,
    utworzono DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    CONSTRAINT fk_log_zdarzen_aktor
        FOREIGN KEY (aktor_id)
        REFERENCES uzytkownicy (id)
        ON UPDATE RESTRICT
        ON DELETE RESTRICT,

    CONSTRAINT chk_log_zdarzen_akcja
        CHECK (TRIM(akcja) <> ''),

    CONSTRAINT chk_log_zdarzen_opis
        CHECK (TRIM(opis) <> ''),

    CONSTRAINT chk_log_zdarzen_obiekt
        CHECK (
            (obiekt_typ IS NULL AND obiekt_id IS NULL)
            OR
            (obiekt_typ IS NOT NULL
             AND TRIM(obiekt_typ) <> ''
             AND obiekt_id IS NOT NULL)
        ),

    INDEX idx_log_zdarzen_obiekt (obiekt_typ, obiekt_id, utworzono),
    INDEX idx_log_zdarzen_aktor (aktor_id, utworzono),
    INDEX idx_log_zdarzen_poziom_czas (poziom, utworzono),
    INDEX idx_log_zdarzen_czas (utworzono)
) ENGINE = InnoDB;

CREATE TABLE proby_logowania (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email_hash CHAR(64) NOT NULL,
    ip_hash CHAR(64) NOT NULL,
    utworzono DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    INDEX idx_proby_logowania_email_czas (email_hash, utworzono),
    INDEX idx_proby_logowania_ip_czas (ip_hash, utworzono)
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- Reset hasła: tokeny jednorazowe.
--
-- Token zapisujemy wyłącznie jako SHA-256, nigdy w postaci jawnej — zgubiona
-- baza nie pozwala wtedy złożyć linku resetującego (ten sam wzorzec co hashe
-- w tabeli proby_logowania). Jeden token działa jednokrotnie i wygasa po
-- godzinie od utworzenia.
-- ---------------------------------------------------------------------------

CREATE TABLE tokeny_resetu_hasla (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    uzytkownik_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    wygasa DATETIME NOT NULL,
    uzyty BOOLEAN NOT NULL DEFAULT FALSE,
    utworzono DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    zaktualizowano DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    CONSTRAINT uq_tokeny_resetu_token
        UNIQUE (token_hash),

    CONSTRAINT chk_tokeny_resetu_wygasa
        CHECK (wygasa > utworzono),

    -- Token jest bezużyteczny bez konta, dlatego usunięcie konta usuwa tokeny.
    CONSTRAINT fk_tokeny_resetu_uzytkownik
        FOREIGN KEY (uzytkownik_id)
        REFERENCES uzytkownicy (id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,

    INDEX idx_tokeny_resetu_uzytkownik (
        uzytkownik_id,
        uzyty,
        wygasa
    )
) ENGINE = InnoDB;
