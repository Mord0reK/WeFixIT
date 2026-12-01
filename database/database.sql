SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS log_zdarzen;
DROP TABLE IF EXISTS proby_logowania;
DROP TABLE IF EXISTS tokeny_resetu_hasla;
DROP VIEW IF EXISTS widok_oferta;
DROP VIEW IF EXISTS widok_grafik_pracownikow;
DROP FUNCTION IF EXISTS fn_czas_trwania_tekst;
DROP FUNCTION IF EXISTS fn_dzien_tygodnia_nazwa;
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

-- ---------------------------------------------------------------------------
-- Dodatkowe obiekty bazy: funkcje, widoki i wyzwalacze.
--
-- Funkcje składają czytelny opis czasu trwania usługi i nazwę dnia tygodnia.
-- DETERMINISTIC i NO SQL pozwalają tworzyć je także przy włączonym logowaniu
-- binarnym bez uprawnień administracyjnych.
-- ---------------------------------------------------------------------------

CREATE FUNCTION fn_czas_trwania_tekst(minuty SMALLINT UNSIGNED)
RETURNS VARCHAR(64) CHARSET utf8mb4
DETERMINISTIC
NO SQL
RETURN CASE
    WHEN minuty >= 60 AND (minuty MOD 60) = 0 THEN CONCAT(minuty DIV 60, ' godz.')
    WHEN minuty >= 60 THEN CONCAT(minuty DIV 60, ' godz. ', minuty MOD 60, ' min')
    ELSE CONCAT(minuty, ' min')
END;

CREATE FUNCTION fn_dzien_tygodnia_nazwa(dzien TINYINT UNSIGNED)
RETURNS VARCHAR(16) CHARSET utf8mb4
DETERMINISTIC
NO SQL
RETURN CASE dzien
    WHEN 1 THEN 'Poniedziałek'
    WHEN 2 THEN 'Wtorek'
    WHEN 3 THEN 'Środa'
    WHEN 4 THEN 'Czwartek'
    WHEN 5 THEN 'Piątek'
    WHEN 6 THEN 'Sobota'
    WHEN 7 THEN 'Niedziela'
    ELSE ''
END;

-- Widok oferty: aktywne usługi z aktywnych kategorii razem z liczbą aktywnych
-- wykonawców i opisem czasu trwania. Korzysta z niego strona /oferta.

CREATE VIEW widok_oferta AS
SELECT
    u.id,
    u.nazwa,
    u.opis,
    u.kategoria_id,
    k.nazwa AS kategoria_nazwa,
    u.cena,
    u.czas_trwania_minuty,
    fn_czas_trwania_tekst(u.czas_trwania_minuty) AS czas_trwania_tekst,
    (
        SELECT COUNT(*)
        FROM uslugi_pracownikow up
        JOIN pracownicy p ON p.id = up.pracownik_id
        JOIN uzytkownicy u2 ON u2.id = p.uzytkownik_id
        WHERE up.usluga_id = u.id
          AND up.aktywne = TRUE
          AND p.aktywny = TRUE
          AND u2.aktywny = TRUE
    ) AS pracownicy_active
FROM uslugi u
JOIN kategorie_uslug k ON k.id = u.kategoria_id
WHERE u.aktywna = TRUE
  AND k.aktywna = TRUE;

-- Widok grafiku: tygodniowy plan pracy z polską nazwą dnia i danymi
-- pracownika, wygodny do przeglądu kalendarza przez administratora.

CREATE VIEW widok_grafik_pracownikow AS
SELECT
    g.id,
    g.pracownik_id,
    g.dzien_tygodnia,
    fn_dzien_tygodnia_nazwa(g.dzien_tygodnia) AS dzien_nazwa,
    g.czas_rozpoczecia,
    g.czas_zakonczenia,
    g.aktywne,
    u.imie AS pracownik_imie,
    u.nazwisko AS pracownik_nazwisko
FROM godziny_pracy g
JOIN pracownicy p ON p.id = g.pracownik_id
JOIN uzytkownicy u ON u.id = p.uzytkownik_id;

-- Wyzwalacze egzekują po stronie bazy reguły nakładania przedziałów, których
-- nie da się wyrazić ograniczeniem UNIQUE — to blokuje wyłącznie duplikaty
-- dokładne. Warunek konfliktu jest identyczny jak w aplikacji: istniejący
-- początek < nowy koniec oraz istniejący koniec > nowy początek, więc
-- przedziały stykające się granicami nie kolidują.

-- Klient mariadb/mysql tnie strumień po średniku, więc ciała wyzwalaczy
-- z wewnętrznymi średnikami otaczamy separatorem DELIMITER. Importer bazy
-- testowej (tests/lib.php) usuwa te linie i wysyła bloki w całości, a
-- phpMyAdmin rozpoznaje separator natywnie.
DELIMITER ;;

CREATE TRIGGER trg_godziny_pracy_przed_wstawieniem
BEFORE INSERT ON godziny_pracy
FOR EACH ROW
    IF NEW.aktywne = TRUE
      AND EXISTS (
        SELECT 1
        FROM godziny_pracy g
        WHERE g.pracownik_id = NEW.pracownik_id
          AND g.dzien_tygodnia = NEW.dzien_tygodnia
          AND g.aktywne = TRUE
          AND g.czas_rozpoczecia < NEW.czas_zakonczenia
          AND g.czas_zakonczenia > NEW.czas_rozpoczecia
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Przedział grafiku nachodzi na aktywny wpis pracownika.';
    END IF;;

DELIMITER ;

DELIMITER ;;

CREATE TRIGGER trg_godziny_pracy_przed_zmiana
BEFORE UPDATE ON godziny_pracy
FOR EACH ROW
    IF NEW.aktywne = TRUE
      AND EXISTS (
        SELECT 1
        FROM godziny_pracy g
        WHERE g.pracownik_id = NEW.pracownik_id
          AND g.dzien_tygodnia = NEW.dzien_tygodnia
          AND g.aktywne = TRUE
          AND g.id <> NEW.id
          AND g.czas_rozpoczecia < NEW.czas_zakonczenia
          AND g.czas_zakonczenia > NEW.czas_rozpoczecia
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Przedział grafiku nachodzi na aktywny wpis pracownika.';
    END IF;;

DELIMITER ;

-- Nieobecność o statusie oczekująca lub zatwierdzona zajmuje okres, więc nowy
-- aktywny wniosek nie może go nakrywać. Statusy terminalne nie blokują,
-- bo wniosek odrzucona lub anulowana nie istnieje dla grafiku. Predykat
-- nakładania dat jest identyczny z pracownik_absence_overlap_exists().

DELIMITER ;;

CREATE TRIGGER trg_nieobecnosci_przed_wstawieniem
BEFORE INSERT ON nieobecnosci
FOR EACH ROW
    IF NEW.status IN ('oczekujaca', 'zatwierdzona')
      AND EXISTS (
        SELECT 1
        FROM nieobecnosci n
        WHERE n.pracownik_id = NEW.pracownik_id
          AND n.status IN ('oczekujaca', 'zatwierdzona')
          AND n.data_od <= NEW.data_do
          AND n.data_do >= NEW.data_od
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Nieobecność nachodzi na aktywny wniosek pracownika.';
    END IF;;

DELIMITER ;

DELIMITER ;;

CREATE TRIGGER trg_nieobecnosci_przed_zmiana
BEFORE UPDATE ON nieobecnosci
FOR EACH ROW
    IF NEW.status IN ('oczekujaca', 'zatwierdzona')
      AND EXISTS (
        SELECT 1
        FROM nieobecnosci n
        WHERE n.pracownik_id = NEW.pracownik_id
          AND n.status IN ('oczekujaca', 'zatwierdzona')
          AND n.id <> NEW.id
          AND n.data_od <= NEW.data_do
          AND n.data_do >= NEW.data_od
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Nieobecność nachodzi na aktywny wniosek pracownika.';
    END IF;;

DELIMITER ;

INSERT INTO uzytkownicy (id, imie, nazwisko, email, telefon, haslo_hash, rola, aktywny) VALUES
(1, 'Administrator', 'Systemu', 'admin@wefixit.pl', '+48123456780', '$2y$12$5WalVqOzwEO80XzP7g65ReJzpBkI4o.kBX2ZJHfXOjmv0ZDPuVR8a', 'admin', TRUE),
(2, 'Tomasz', 'Serwisant', 'tomasz.serwisant@wefixit.pl', '+48123456781', '$2y$12$5WalVqOzwEO80XzP7g65ReJzpBkI4o.kBX2ZJHfXOjmv0ZDPuVR8a', 'pracownik', TRUE),
(3, 'Marcin', 'Elektronik', 'marcin.elektronik@wefixit.pl', '+48123456782', '$2y$12$5WalVqOzwEO80XzP7g65ReJzpBkI4o.kBX2ZJHfXOjmv0ZDPuVR8a', 'pracownik', TRUE),
(4, 'Jan', 'Kowalski', 'jan.kowalski@example.com', '+48987654321', '$2y$12$5WalVqOzwEO80XzP7g65ReJzpBkI4o.kBX2ZJHfXOjmv0ZDPuVR8a', 'klient', TRUE),
(5, 'Anna', 'Nowak', 'anna.nowak@example.com', '+48987654322', '$2y$12$5WalVqOzwEO80XzP7g65ReJzpBkI4o.kBX2ZJHfXOjmv0ZDPuVR8a', 'klient', TRUE),
(6, 'Piotr', 'Wisniewski', 'piotr.wisniewski@example.com', '+48987654323', '$2y$12$5WalVqOzwEO80XzP7g65ReJzpBkI4o.kBX2ZJHfXOjmv0ZDPuVR8a', 'klient', TRUE),
(7, 'Kamil', 'Testowy', 'kamil.testowy@wefixit.pl', '+48123456783', '$2y$12$5WalVqOzwEO80XzP7g65ReJzpBkI4o.kBX2ZJHfXOjmv0ZDPuVR8a', 'pracownik', TRUE);

INSERT INTO pracownicy (id, uzytkownik_id, opis, aktywny) VALUES
(1, 2, 'Specjalista od diagnostyki PC, montażu zestawów komputerowych oraz instalacji systemów.', TRUE),
(2, 3, 'Inżynier mikroelektroniki: naprawy płyt głównych, lutowanie BGA, czyszczenie i konserwacja laptopów.', TRUE);

INSERT INTO kategorie_uslug (id, nazwa, opis, aktywna) VALUES
(1, 'Diagnostyka i Konserwacja', 'Podstawowe przeglądy sprzętu, czyszczenie układów chłodzenia i wymiana past termoprzewodzących.', TRUE),
(2, 'Naprawy Sprzętowe PC i Laptopów', 'Wymiana uszkodzonych podzespołów, matryc, gniazd zasilania oraz naprawy płyt głównych.', TRUE),
(3, 'Oprogramowanie i Systemy', 'Instalacja systemów operacyjnych, usuwanie złośliwego oprogramowania oraz konfiguracja sterowników.', TRUE),
(4, 'Archiwalna Kategoria', 'Kategoria wycofana z oferty do testów dezaktywacji.', FALSE);

INSERT INTO uslugi (id, kategoria_id, nazwa, opis, czas_trwania_minuty, cena, aktywna) VALUES
(1, 1, 'Konserwacja układu chłodzenia laptopa', 'Czyszczenie z kurzu, wymiana termopadów oraz nałożenie pasty termoprzewodzącej wysokiej klasy.', 60, 150.00, TRUE),
(2, 1, 'Kompleksowa diagnostyka sprzętowa', 'Testy obciążeniowe CPU, GPU, pamięci RAM oraz weryfikacja SMART dysków SSD/HDD.', 45, 80.00, TRUE),
(3, 2, 'Wymiana matrycy w laptopie', 'Demontaż uszkodzonego panelu LCD i montaż nowej matrycy (cena bez kosztu części).', 90, 180.00, TRUE),
(4, 2, 'Naprawa sekcji zasilania płyty głównej', 'Lutowanie uszkodzonych tranzystorów MOSFET, wymiana przetwornic i gniazd DC.', 120, 350.00, TRUE),
(5, 3, 'Instalacja systemu Linux lub Windows', 'Instalacja czystego systemu z kompletem najnowszych sterowników i podstawowym pakietem biurowym.', 60, 120.00, TRUE),
(6, 3, 'Usunięcie wirusów i optymalizacja', 'Odwirusowanie, oczyszczenie autostartu oraz konfiguracja zapory sieciowej.', 45, 100.00, TRUE),
(7, 2, 'Wycofana usługa naprawy napędów DVD', 'Nieświadczona już usługa pozostawiona do testu zachowania integralności.', 30, 50.00, FALSE);

INSERT INTO uslugi_pracownikow (pracownik_id, usluga_id, aktywne) VALUES
(1, 1, TRUE),
(1, 2, TRUE),
(1, 5, TRUE),
(1, 6, TRUE),
(2, 1, TRUE),
(2, 2, TRUE),
(2, 3, TRUE),
(2, 4, TRUE),
(2, 7, FALSE);

INSERT INTO godziny_pracy (pracownik_id, dzien_tygodnia, czas_rozpoczecia, czas_zakonczenia, aktywne) VALUES
(1, 1, '08:00:00', '16:00:00', TRUE),
(1, 2, '08:00:00', '16:00:00', TRUE),
(1, 3, '08:00:00', '16:00:00', TRUE),
(1, 4, '08:00:00', '16:00:00', TRUE),
(1, 5, '08:00:00', '16:00:00', TRUE),
(2, 1, '10:00:00', '14:00:00', TRUE),
(2, 1, '14:30:00', '18:00:00', TRUE),
(2, 2, '10:00:00', '18:00:00', TRUE),
(2, 3, '10:00:00', '18:00:00', TRUE),
(2, 4, '10:00:00', '18:00:00', TRUE),
(2, 5, '09:00:00', '15:00:00', TRUE);

-- Daty rezerwacji są liczone od CURDATE(), żeby import zawsze dawał aktualne
-- dane i nie kolidował z grafikiem pracowników. Gdy dziś jest weekend,
-- rezerwacja "w trakcie" trafia na najbliższy poniedziałek.
SET @base_data = CASE
    WHEN WEEKDAY(CURDATE()) >= 5
        THEN DATE_ADD(CURDATE(), INTERVAL (7 - WEEKDAY(CURDATE())) DAY)
    ELSE CURDATE()
END;

INSERT INTO rezerwacje (
    id, uzytkownik_id, pracownik_id, usluga_id, czas_rozpoczecia, czas_zakonczenia,
    cena_historyczna, status_rezerwacji, komentarz_klienta, anulowano
)
SELECT 1, 4, 1, 1,
    TIMESTAMP(DATE_SUB(@base_data, INTERVAL 7 DAY), '09:00:00'),
    TIMESTAMP(DATE_SUB(@base_data, INTERVAL 7 DAY), '10:00:00'),
    150.00, 'zrealizowana', 'Laptop grzał się przy renderingu, po czyszczeniu temperatury w normie.', NULL;

-- Rezerwacja "na dziś" powstaje wyłącznie w dzień roboczy.
INSERT INTO rezerwacje (
    id, uzytkownik_id, pracownik_id, usluga_id, czas_rozpoczecia, czas_zakonczenia,
    cena_historyczna, status_rezerwacji, komentarz_klienta, anulowano
)
SELECT 2, 5, 2, 4,
    TIMESTAMP(CURDATE(), '11:00:00'),
    TIMESTAMP(CURDATE(), '13:00:00'),
    350.00, 'w_trakcie', 'Płyta nie reaguje na włącznik po zalaniu herbatą.', NULL
FROM DUAL
WHERE WEEKDAY(CURDATE()) BETWEEN 0 AND 4;

-- W weekend ten sam status trafia na najbliższy poniedziałek.
INSERT INTO rezerwacje (
    id, uzytkownik_id, pracownik_id, usluga_id, czas_rozpoczecia, czas_zakonczenia,
    cena_historyczna, status_rezerwacji, komentarz_klienta, anulowano
)
SELECT 2, 5, 2, 4,
    TIMESTAMP(@base_data, '11:00:00'),
    TIMESTAMP(@base_data, '13:00:00'),
    350.00, 'w_trakcie', 'Płyta nie reaguje na włącznik po zalaniu herbatą.', NULL
FROM DUAL
WHERE WEEKDAY(CURDATE()) >= 5;

INSERT INTO rezerwacje (
    id, uzytkownik_id, pracownik_id, usluga_id, czas_rozpoczecia, czas_zakonczenia,
    cena_historyczna, status_rezerwacji, komentarz_klienta, anulowano
)
SELECT 3, 6, 1, 5,
    TIMESTAMP(DATE_ADD(@base_data, INTERVAL 7 DAY), '10:00:00'),
    TIMESTAMP(DATE_ADD(@base_data, INTERVAL 7 DAY), '11:00:00'),
    120.00, 'potwierdzona', 'Proszę o zachowanie plików z pulpitu przed formatem.', NULL;

INSERT INTO rezerwacje (
    id, uzytkownik_id, pracownik_id, usluga_id, czas_rozpoczecia, czas_zakonczenia,
    cena_historyczna, status_rezerwacji, komentarz_klienta, anulowano
)
SELECT 4, 4, 2, 3,
    TIMESTAMP(DATE_ADD(@base_data, INTERVAL 14 DAY), '14:30:00'),
    TIMESTAMP(DATE_ADD(@base_data, INTERVAL 14 DAY), '16:00:00'),
    180.00, 'oczekujaca', 'Pęknięta matryca 15.6 cala IPS 144Hz.', NULL;

INSERT INTO rezerwacje (
    id, uzytkownik_id, pracownik_id, usluga_id, czas_rozpoczecia, czas_zakonczenia,
    cena_historyczna, status_rezerwacji, komentarz_klienta, anulowano
)
SELECT 5, 5, 1, 2,
    TIMESTAMP(DATE_SUB(@base_data, INTERVAL 14 DAY), '13:00:00'),
    TIMESTAMP(DATE_SUB(@base_data, INTERVAL 14 DAY), '13:45:00'),
    80.00, 'anulowana', 'Klientka zrezygnowała z diagnostyki, zakupiła nowy sprzęt.',
    TIMESTAMP(DATE_SUB(@base_data, INTERVAL 15 DAY), '18:20:00');
