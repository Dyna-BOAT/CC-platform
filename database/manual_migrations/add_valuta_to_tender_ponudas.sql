-- Dodavanje kolone valuta u tabelu tender_ponudas
-- Datum: 2026-01-16

ALTER TABLE `tender_ponudas` 
ADD COLUMN `valuta` ENUM('RSD', 'EUR') NOT NULL DEFAULT 'RSD' AFTER `vrednost`;

-- Provera da li je kolona uspešno dodata
SELECT 
    COLUMN_NAME, 
    DATA_TYPE, 
    COLUMN_TYPE,
    COLUMN_DEFAULT, 
    IS_NULLABLE
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_NAME = 'tender_ponudas'
AND COLUMN_NAME = 'valuta';
