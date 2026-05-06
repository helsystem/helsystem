-- Fügt Abrechnungszeitpunkt pro Ticket hinzu
-- Falls deine MySQL-Version "ADD COLUMN IF NOT EXISTS" nicht unterstützt, entferne den entsprechenden Teil manuell.
ALTER TABLE tickets
    ADD COLUMN IF NOT EXISTS abgerechnet_am DATETIME NULL AFTER bearbeitungszeit_min;
