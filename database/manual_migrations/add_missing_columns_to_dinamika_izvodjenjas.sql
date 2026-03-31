-- Dodavanje nedostajućih kolona u tabelu dinamika_izvodjenjas
-- Ove migracije nisu pokrenute na production serveru
-- Datum: 2026-01-16

-- Migracija 1: add_sifra_ugovaranja_to_dinamika_izvodjenja
ALTER TABLE `dinamika_izvodjenjas` 
ADD COLUMN `sifra_ugovaranja` VARCHAR(255) NULL AFTER `user_id`,
ADD COLUMN `podpozicija_radova_id` BIGINT UNSIGNED NULL AFTER `pozicija_radova_id`;

ALTER TABLE `dinamika_izvodjenjas`
ADD CONSTRAINT `dinamika_izvodjenjas_podpozicija_radova_id_foreign` 
FOREIGN KEY (`podpozicija_radova_id`) 
REFERENCES `podpozicija_radovas` (`id`) 
ON DELETE SET NULL;

-- Migracija 2: add_status_verzije_to_dinamika_izvodjenja
ALTER TABLE `dinamika_izvodjenjas`
ADD COLUMN `status_verzije` ENUM('draft', 'confirmed') NOT NULL DEFAULT 'draft' AFTER `verzija_br`,
ADD COLUMN `potvrdjena_verzija_at` TIMESTAMP NULL AFTER `status_verzije`,
ADD COLUMN `potvrdio_user_id` BIGINT UNSIGNED NULL AFTER `potvrdjena_verzija_at`;

ALTER TABLE `dinamika_izvodjenjas`
ADD CONSTRAINT `dinamika_izvodjenjas_potvrdio_user_id_foreign`
FOREIGN KEY (`potvrdio_user_id`)
REFERENCES `users` (`id`)
ON DELETE SET NULL;

-- Provera da li su kolone uspešno dodate
SELECT 
    COLUMN_NAME, 
    DATA_TYPE, 
    COLUMN_DEFAULT, 
    IS_NULLABLE
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_NAME = 'dinamika_izvodjenjas'
AND COLUMN_NAME IN ('sifra_ugovaranja', 'podpozicija_radova_id', 'status_verzije', 'potvrdjena_verzija_at', 'potvrdio_user_id')
ORDER BY ORDINAL_POSITION;
