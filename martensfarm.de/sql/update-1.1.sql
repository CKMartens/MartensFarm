-- Update auf Stand 1.1 (öffentliche Bewerbungsseite unter /bewerben)
-- Kann mehrfach laufen. Ausführen mit:  keyhelp-php85 bin/update-db.php

-- Eingegangene Bewerbungen. Die IP wird nie gespeichert, nur ein gesalzener Hash fürs Rate-Limit (nach 2 Tagen geleert).
-- withdraw_hash = SHA-256 des Links, mit dem der Bewerber seine Bewerbung selbst zurückziehen (löschen) kann.
-- Nach der Frist unter „Bewerbungsseite“ (Standard 90 Tage) löscht der Cron die Bewerbung automatisch.
CREATE TABLE IF NOT EXISTS applications (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    created_at     DATETIME NOT NULL,
    game_name      VARCHAR(50)  NOT NULL,
    email          VARCHAR(190) NULL,
    discord        VARCHAR(40)  NULL,
    age_confirmed  TINYINT(1) NOT NULL DEFAULT 0,
    min_age        TINYINT UNSIGNED NOT NULL DEFAULT 0,
    answers        TEXT NULL,                                   -- JSON [{q, a}], Fragen so, wie sie beim Absenden lauteten
    consent_at     DATETIME NOT NULL,
    ip_hash        CHAR(64) NULL,
    withdraw_hash  CHAR(64) NULL,
    status         VARCHAR(10) NOT NULL DEFAULT 'new',          -- new, review, accepted, rejected
    note           TEXT NULL,                                   -- interne Notiz, sieht der Bewerber nie
    handled_by     INT UNSIGNED NULL,
    handled_at     DATETIME NULL,
    UNIQUE KEY uq_app_withdraw (withdraw_hash),
    KEY idx_app_created (created_at),
    KEY idx_app_ip (ip_hash, created_at),
    KEY idx_app_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
