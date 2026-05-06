-- Migration: Lexware Office Kundenfelder ergänzen
ALTER TABLE `firmen`
  ADD COLUMN `telefon` varchar(50) DEFAULT NULL,
  ADD COLUMN `adresse_strasse` varchar(255) DEFAULT NULL,
  ADD COLUMN `adresse_plz` varchar(20) DEFAULT NULL,
  ADD COLUMN `adresse_ort` varchar(100) DEFAULT NULL,
  ADD COLUMN `adresse_land` varchar(2) DEFAULT 'DE',
  ADD COLUMN `lexware_contact_id` varchar(64) DEFAULT NULL,
  ADD COLUMN `lexware_contact_version` int DEFAULT '0',
  ADD COLUMN `lexware_last_sync_at` datetime DEFAULT NULL;
