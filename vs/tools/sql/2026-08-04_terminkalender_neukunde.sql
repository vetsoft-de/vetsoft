-- Terminkalender: Termine fuer Neukund:innen ohne bestehenden Besitzer-
-- Datensatz. Bisher war besitzer_id in vs_termin ein Pflichtfeld (NOT NULL
-- + FK) - fuer einen Anruf "Neukundin will einen Termin" gibt es aber noch
-- gar keinen Besitzer (und damit auch keinen Patienten) in der Datenbank.
--
-- Loesung: besitzer_id wird nullable, und vs_terminart bekommt ein Flag
-- "ohne_besitzer" (Konvention wie ueberall sonst im Projekt: character(1)
-- '0'/'1', siehe vs_user.can_view_umsatz etc. statt nativem boolean) - ist
-- bei der neuen Terminart "Neukunde" gesetzt. termin-26-api.php verlangt
-- besitzer_id nur noch, wenn die gewaehlte Terminart dieses Flag nicht hat.
-- Name/Telefon der/des Neukund:in werden bis zur echten Anlage im
-- bestehenden Memo-Feld notiert.
--
-- Reihenfolge: nach 2026-08-04_terminkalender.sql und
-- 2026-08-04_terminkalender_seed.sql.

BEGIN;

ALTER TABLE vs_termin ALTER COLUMN besitzer_id DROP NOT NULL;

ALTER TABLE vs_terminart ADD COLUMN IF NOT EXISTS ohne_besitzer character(1) NOT NULL DEFAULT '0';

INSERT INTO vs_terminart (bezeichnung, farbe, ohne_besitzer)
SELECT 'Neukunde', '#f28e2b', '1' WHERE NOT EXISTS (SELECT 1 FROM vs_terminart WHERE bezeichnung = 'Neukunde');

COMMIT;
