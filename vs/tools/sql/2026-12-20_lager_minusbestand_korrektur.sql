-- Teilabgaben können einen Bestand mit mehr als drei Nachkommastellen ergeben.
ALTER TABLE vs_lager_ausbuchung
    ALTER COLUMN menge TYPE numeric(15,6),
    ADD COLUMN IF NOT EXISTS korrektur_zugang_id bigint;
