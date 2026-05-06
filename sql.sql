-- phpMyAdmin SQL Dump
-- version 4.9.11
-- https://www.phpmyadmin.net/
--
-- Host: database-5018110163.webspace-host.com
-- Erstellungszeit: 03. Feb 2026 um 07:09
-- Server-Version: 8.0.36
-- PHP-Version: 7.4.33

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET AUTOCOMMIT = 0;
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Datenbank: `dbs14376957`
--

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `admins`
--

CREATE TABLE `admins` (
  `id` int UNSIGNED NOT NULL,
  `nutzer` varchar(50) NOT NULL,
  `email` varchar(255) NOT NULL,
  `passwort` varchar(255) NOT NULL,
  `totp_enabled` tinyint(1) NOT NULL DEFAULT '0',
  `totp_secret` varchar(64) DEFAULT NULL,
  `totp_recovery_codes` text,
  `email_code` varchar(12) DEFAULT NULL,
  `email_code_expires` datetime DEFAULT NULL,
  `last_totp_login` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `firmen`
--

CREATE TABLE `firmen` (
  `id` int UNSIGNED NOT NULL,
  `firmenname` varchar(100) NOT NULL,
  `login` varchar(50) NOT NULL,
  `email` varchar(255) DEFAULT NULL,
  `passwort` varchar(255) NOT NULL,
  `hat_vertrag` tinyint(1) NOT NULL DEFAULT '0',
  `vertrag_name` varchar(100) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `pw_must_change` tinyint(1) DEFAULT '0',
  `mail_service` enum('ja','nein') NOT NULL DEFAULT 'nein',
  `server_api` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `invoice_access_emails`
--

CREATE TABLE `invoice_access_emails` (
  `id` int NOT NULL,
  `kunde_id` int NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `password` varchar(255) COLLATE utf8mb4_general_ci NOT NULL DEFAULT '',
  `role` enum('buchhaltung','admin','view') COLLATE utf8mb4_general_ci DEFAULT 'view',
  `is_active` tinyint(1) DEFAULT '1',
  `twofa_enabled` tinyint(1) NOT NULL DEFAULT '0',
  `twofa_method` enum('totp','email') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'totp',
  `twofa_secret` varchar(64) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `twofa_confirmed_at` datetime DEFAULT NULL,
  `twofa_last_used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `access_type` enum('rechnung','mail') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'rechnung'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `invoice_otp`
--

CREATE TABLE `invoice_otp` (
  `id` int NOT NULL,
  `kunde_id` int NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `code_hash` char(64) COLLATE utf8mb4_general_ci NOT NULL,
  `token` char(64) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `ip_request` varbinary(16) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `invoice_otp_throttle`
--

CREATE TABLE `invoice_otp_throttle` (
  `id` int NOT NULL,
  `kunde_id` int NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `window_start` datetime NOT NULL,
  `attempts` int NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `mail_admin`
--

CREATE TABLE `mail_admin` (
  `id` int UNSIGNED NOT NULL,
  `username` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `email` varchar(191) COLLATE utf8mb4_general_ci NOT NULL,
  `password_hash` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `twofa_active` enum('ja','nein') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'nein',
  `twofa_secret` varchar(64) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `domains` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_login` timestamp NULL DEFAULT NULL,
  `failed_attempts` smallint UNSIGNED NOT NULL DEFAULT '0',
  `locked_until` datetime DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `mail_logs`
--

CREATE TABLE `mail_logs` (
  `id` int UNSIGNED NOT NULL,
  `firma_id` int UNSIGNED NOT NULL,
  `aktion` varchar(50) NOT NULL,
  `details` text,
  `zeitpunkt` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `tickets`
--

CREATE TABLE `tickets` (
  `id` int UNSIGNED NOT NULL,
  `firma_id` int UNSIGNED NOT NULL,
  `ersteller_name` varchar(100) NOT NULL,
  `ersteller_email` varchar(150) NOT NULL,
  `telefon` varchar(50) DEFAULT NULL,
  `raum` varchar(100) NOT NULL,
  `pc_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `beschreibung` text NOT NULL,
  `datei` varchar(255) DEFAULT NULL,
  `status` enum('offen','in_bearbeitung','geschlossen') NOT NULL DEFAULT 'offen',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `prioritaet` varchar(20) DEFAULT NULL,
  `kategorie` varchar(50) DEFAULT NULL,
  `abrechnungsart` enum('wartungsvertrag','separat','kulanz') NOT NULL DEFAULT 'wartungsvertrag',
  `abrechnung_status` enum('offen','abzurechnen','abgerechnet') NOT NULL DEFAULT 'offen',
  `abrechnung_notiz` text,
  `abrechnung_updated_at` datetime DEFAULT NULL,
  `abrechnung_bearbeiter` varchar(100) DEFAULT NULL,
  `dateianhang` varchar(255) DEFAULT NULL,
  `bearbeitungszeit_min` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `ticket_kommentare`
--

CREATE TABLE `ticket_kommentare` (
  `id` int UNSIGNED NOT NULL,
  `ticket_id` int UNSIGNED NOT NULL,
  `autor` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `kommentar` text COLLATE utf8mb4_general_ci,
  `erstellt_am` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `ticket_logs`
--

CREATE TABLE `ticket_logs` (
  `id` int UNSIGNED NOT NULL,
  `ticket_id` int UNSIGNED NOT NULL,
  `von_status` enum('offen','in_bearbeitung','geschlossen') NOT NULL,
  `nach_status` enum('offen','in_bearbeitung','geschlossen') NOT NULL,
  `kommentar` text,
  `zeitpunkt` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `bearbeiter` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Indizes der exportierten Tabellen
--

--
-- Indizes für die Tabelle `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `nutzer` (`nutzer`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indizes für die Tabelle `firmen`
--
ALTER TABLE `firmen`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `login` (`login`);

--
-- Indizes für die Tabelle `invoice_access_emails`
--
ALTER TABLE `invoice_access_emails`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `kunde_id` (`kunde_id`,`email`),
  ADD UNIQUE KEY `uniq_email` (`email`),
  ADD UNIQUE KEY `uniq_kunde_email` (`kunde_id`,`email`),
  ADD KEY `idx_invoice_access_emails_kunde` (`kunde_id`),
  ADD KEY `idx_invoice_access_emails_email` (`email`);

--
-- Indizes für die Tabelle `invoice_otp`
--
ALTER TABLE `invoice_otp`
  ADD PRIMARY KEY (`id`);

--
-- Indizes für die Tabelle `invoice_otp_throttle`
--
ALTER TABLE `invoice_otp_throttle`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `kunde_id` (`kunde_id`,`email`,`window_start`);

--
-- Indizes für die Tabelle `mail_admin`
--
ALTER TABLE `mail_admin`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_admin_scope` (`username`,`domains`),
  ADD KEY `idx_domain` (`domains`);

--
-- Indizes für die Tabelle `mail_logs`
--
ALTER TABLE `mail_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `firma_id` (`firma_id`);

--
-- Indizes für die Tabelle `tickets`
--
ALTER TABLE `tickets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `firma_id` (`firma_id`);

--
-- Indizes für die Tabelle `ticket_kommentare`
--
ALTER TABLE `ticket_kommentare`
  ADD PRIMARY KEY (`id`),
  ADD KEY `ticket_id` (`ticket_id`);

--
-- Indizes für die Tabelle `ticket_logs`
--
ALTER TABLE `ticket_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `ticket_id` (`ticket_id`);

--
-- AUTO_INCREMENT für exportierte Tabellen
--

--
-- AUTO_INCREMENT für Tabelle `admins`
--
ALTER TABLE `admins`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `firmen`
--
ALTER TABLE `firmen`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `invoice_access_emails`
--
ALTER TABLE `invoice_access_emails`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `invoice_otp`
--
ALTER TABLE `invoice_otp`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `invoice_otp_throttle`
--
ALTER TABLE `invoice_otp_throttle`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `mail_admin`
--
ALTER TABLE `mail_admin`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `mail_logs`
--
ALTER TABLE `mail_logs`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `tickets`
--
ALTER TABLE `tickets`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `ticket_kommentare`
--
ALTER TABLE `ticket_kommentare`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `ticket_logs`
--
ALTER TABLE `ticket_logs`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- Constraints der exportierten Tabellen
--

--
-- Constraints der Tabelle `mail_logs`
--
ALTER TABLE `mail_logs`
  ADD CONSTRAINT `mail_logs_ibfk_1` FOREIGN KEY (`firma_id`) REFERENCES `firmen` (`id`) ON DELETE CASCADE;

--
-- Constraints der Tabelle `tickets`
--
ALTER TABLE `tickets`
  ADD CONSTRAINT `tickets_ibfk_1` FOREIGN KEY (`firma_id`) REFERENCES `firmen` (`id`) ON DELETE CASCADE;

--
-- Constraints der Tabelle `ticket_kommentare`
--
ALTER TABLE `ticket_kommentare`
  ADD CONSTRAINT `ticket_kommentare_ibfk_1` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE;

--
-- Constraints der Tabelle `ticket_logs`
--
ALTER TABLE `ticket_logs`
  ADD CONSTRAINT `ticket_logs_ibfk_1` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
