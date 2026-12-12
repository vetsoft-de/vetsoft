-- Terminkalender: sinnvolle Standard-Terminarten, damit der Kalender direkt
-- nutzbar ist (siehe 2026-08-04_terminkalender.sql, muss vorher gelaufen
-- sein). Rein optionale Startbelegung - unter Stammdaten -> Terminarten
-- jederzeit anpassbar/erweiterbar/loeschbar.
--
-- Idempotent per WHERE NOT EXISTS (bezeichnung), da vs_terminart keine
-- UNIQUE-Constraint auf bezeichnung hat (bewusst keine, um Nutzer:innen
-- nicht bei eigenen Wiederholungen/Umbenennungen einzuschraenken).

BEGIN;

INSERT INTO vs_terminart (bezeichnung, farbe)
SELECT 'Kontrolle', '#4e79a7' WHERE NOT EXISTS (SELECT 1 FROM vs_terminart WHERE bezeichnung = 'Kontrolle');

INSERT INTO vs_terminart (bezeichnung, farbe)
SELECT 'Impfung', '#59a14f' WHERE NOT EXISTS (SELECT 1 FROM vs_terminart WHERE bezeichnung = 'Impfung');

INSERT INTO vs_terminart (bezeichnung, farbe)
SELECT 'Beratung', '#76b7b2' WHERE NOT EXISTS (SELECT 1 FROM vs_terminart WHERE bezeichnung = 'Beratung');

INSERT INTO vs_terminart (bezeichnung, farbe)
SELECT 'OP', '#b07aa1' WHERE NOT EXISTS (SELECT 1 FROM vs_terminart WHERE bezeichnung = 'OP');

INSERT INTO vs_terminart (bezeichnung, farbe)
SELECT 'Notfall', '#e15759' WHERE NOT EXISTS (SELECT 1 FROM vs_terminart WHERE bezeichnung = 'Notfall');

INSERT INTO vs_terminart (bezeichnung, farbe)
SELECT 'Zahnbehandlung', '#9c755f' WHERE NOT EXISTS (SELECT 1 FROM vs_terminart WHERE bezeichnung = 'Zahnbehandlung');

COMMIT;
