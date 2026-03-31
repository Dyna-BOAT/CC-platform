-- Dodavanje 'sifra' kolone u tabele kategorija radova
-- Datum: 2026-01-16

-- Dodaj sifra u grupa_radovas
ALTER TABLE `grupa_radovas` 
ADD COLUMN `sifra` VARCHAR(255) NULL AFTER `id`;

-- Proveri da li vrsta_radovas već ima sifra kolonu, ako ne dodaj je
-- (Može se pokrenuti ovaj ALTER samo ako kolona ne postoji)
-- ALTER TABLE `vrsta_radovas` 
-- ADD COLUMN `sifra` VARCHAR(255) NULL AFTER `id`;

-- Proveri da li pozicija_radovas već ima sifra kolonu, ako ne dodaj je
-- ALTER TABLE `pozicija_radovas` 
-- ADD COLUMN `sifra` VARCHAR(255) NULL AFTER `id`;

-- Proveri da li podpozicija_radovas već ima sifra kolonu, ako ne dodaj je
-- ALTER TABLE `podpozicija_radovas` 
-- ADD COLUMN `sifra` VARCHAR(255) NULL AFTER `id`;

-- Provera da li je kolona uspešno dodata
SELECT 
    TABLE_NAME, 
    COLUMN_NAME, 
    DATA_TYPE, 
    IS_NULLABLE
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_NAME IN ('grupa_radovas', 'vrsta_radovas', 'pozicija_radovas', 'podpozicija_radovas')
AND COLUMN_NAME = 'sifra'
ORDER BY TABLE_NAME;
