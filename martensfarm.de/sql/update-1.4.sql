-- Update auf Stand 1.4 (Kennzeichen im Fuhrpark)
-- Kann mehrfach laufen. Ausführen mit:  keyhelp-php85 bin/update-db.php

-- Kennzeichen aus vehicles.xml (<licensePlates characters="…"/>), z. B. „MRMF101“
ALTER TABLE vehicles ADD COLUMN IF NOT EXISTS license_plate VARCHAR(20) NULL AFTER name;
