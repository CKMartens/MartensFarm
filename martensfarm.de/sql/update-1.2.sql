-- Update auf Stand 1.2 (Map-Wechsel: Spiel sichern, neues Spiel einrichten, Vermögensliste)
-- Kann mehrfach laufen. Ausführen mit:  keyhelp-php85 bin/update-db.php

-- Wert der Tiere je Stall (Export-Mod ab 0.4)
ALTER TABLE husbandries ADD COLUMN IF NOT EXISTS animal_value BIGINT NULL AFTER health;

-- Werte aus der Export-Mod ab 0.4 (Schema 4) für die Vermögensliste. Werden bei jedem neuen Save je Savegame ersetzt.
-- Zeitwert der Fahrzeuge (das, was der Händler beim Verkauf zahlt). Schlüssel = uniqueId wie in vehicles.xml.
CREATE TABLE IF NOT EXISTS vehicle_values (
    savegame_id     INT UNSIGNED NOT NULL,
    unique_id       VARCHAR(64) NOT NULL,
    farm_id         TINYINT UNSIGNED NOT NULL,
    property_state  VARCHAR(20) NULL,
    price           BIGINT NULL,
    sell_value      BIGINT NULL,
    updated_at      DATETIME NOT NULL,
    PRIMARY KEY (savegame_id, unique_id),
    KEY idx_vv_farm (savegame_id, farm_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Eigene Farmlands mit Kaufpreis und Fläche
CREATE TABLE IF NOT EXISTS farmland_values (
    savegame_id  INT UNSIGNED NOT NULL,
    farmland_id  INT UNSIGNED NOT NULL,
    farm_id      TINYINT UNSIGNED NOT NULL,
    price        BIGINT NULL,
    area_ha      DECIMAL(10,3) NULL,
    updated_at   DATETIME NOT NULL,
    PRIMARY KEY (savegame_id, farmland_id),
    KEY idx_fv_farm (savegame_id, farm_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Gebäude der Höfe (Ställe, Silos, Produktionen, Hallen …) mit Neupreis und Verkaufswert
CREATE TABLE IF NOT EXISTS placeable_values (
    savegame_id    INT UNSIGNED NOT NULL,
    placeable_key  VARCHAR(80) NOT NULL,
    farm_id        TINYINT UNSIGNED NOT NULL,
    name           VARCHAR(150) NOT NULL,
    price          BIGINT NULL,
    sell_value     BIGINT NULL,
    updated_at     DATETIME NOT NULL,
    PRIMARY KEY (savegame_id, placeable_key),
    KEY idx_pv_farm (savegame_id, farm_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Preise je Liter der Waren, die auf den Höfen liegen (Wirtschaft, Grundpreis, bester Preis an einer Verkaufsstelle)
CREATE TABLE IF NOT EXISTS fill_prices (
    savegame_id     INT UNSIGNED NOT NULL,
    fill_type       VARCHAR(50) NOT NULL,
    per_liter       DECIMAL(12,5) NULL,
    base_per_liter  DECIMAL(12,5) NULL,
    best_per_liter  DECIMAL(12,5) NULL,
    updated_at      DATETIME NOT NULL,
    PRIMARY KEY (savegame_id, fill_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
