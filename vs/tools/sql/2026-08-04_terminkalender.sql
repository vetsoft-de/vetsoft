-- Terminkalender (26er): neues Modul, keine Klassik-Entsprechung.
--
-- vs_terminart: einfache Lookup-Tabelle (Terminart + Farbe fuer die
-- Kalenderdarstellung), ueber das generische Stammdaten-CRUD-Framework
-- verwaltet (siehe stamm-config.php, Eintrag 'terminart').
--
-- vs_termin: ein Termin = Datum + Startzeit + Dauer (Minuten, kein
-- end_zeit), Besitzer (Pflicht), Patient (optional - manche Termine sind
-- ohne bestimmtes Tier, z.B. reines Beratungsgespraech), Behandler (ta,
-- Kuerzel wie ueberall sonst im Projekt - siehe vs_wartezimmer.ta -, NULL
-- = nicht zugewiesen), Terminart (optional), Status.
--
-- besitzer_id-FK bewusst ohne ON DELETE CASCADE (= RESTRICT): passt zur
-- bestehenden Fehlermeldung in kartei-26-api.php
-- ("...z.B. Rechnungen/Termine"), die damit erstmals durch vs_termin
-- tatsaechlich ausgeloest werden kann, statt nur vorausschauend zu sein.
--
-- Reihenfolge: Skript vor dem Deploy von termin-26-api.php ausfuehren.

BEGIN;

CREATE TABLE IF NOT EXISTS vs_terminart (
    terminart_id serial PRIMARY KEY,
    bezeichnung  character varying(60) NOT NULL,
    farbe        character varying(20) NOT NULL DEFAULT '#4e79a7'
);

CREATE TABLE IF NOT EXISTS vs_termin (
    termin_id     serial PRIMARY KEY,
    datum         date NOT NULL,
    start_zeit    time without time zone NOT NULL,
    dauer_min     integer NOT NULL DEFAULT 15,
    besitzer_id   bigint NOT NULL REFERENCES vs_besitzer(besitzer_id),
    patient_id    bigint REFERENCES vs_patient(patient_id) ON DELETE SET NULL,
    ta            character varying(2),
    terminart_id  integer REFERENCES vs_terminart(terminart_id) ON DELETE SET NULL,
    status        character varying(20) NOT NULL DEFAULT 'geplant',
    memo          text,
    user_id       integer,
    erstellt_am   timestamp without time zone NOT NULL DEFAULT now(),
    geaendert_am  timestamp without time zone NOT NULL DEFAULT now()
);

-- Haupt-Zugriffspfad des Kalenders: alle Termine in [von,bis], optional
-- nach Behandler gefiltert -> datum zuerst (Range-Scan), ta danach. Der
-- Ueberlappungs-Check (termin/check-overlap) nutzt denselben Index (ta,
-- datum als fuehrende Spalten passen zu "WHERE ta=$1 AND datum=$2").
CREATE INDEX IF NOT EXISTS si_vs_termin_datum_ta ON vs_termin (datum, ta);
CREATE INDEX IF NOT EXISTS si_vs_termin_besitzer_id ON vs_termin (besitzer_id);
CREATE INDEX IF NOT EXISTS si_vs_termin_patient_id ON vs_termin (patient_id);

COMMIT;
