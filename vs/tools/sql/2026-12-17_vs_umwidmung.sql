-- Fallbezogene Dokumentation tierärztlicher Umwidmung nach der Kaskade.
-- Stammdaten bleiben allgemeine Muster; die Behandlungsentscheidung wird je
-- Behposition unveränderlich verknüpft.

ALTER TABLE vs_med_typ
    ADD COLUMN IF NOT EXISTS apothekenliste_text text;

ALTER TABLE vs_med_typ
    ADD COLUMN IF NOT EXISTS humanarzneimittel character(1) NOT NULL DEFAULT '0';

CREATE TABLE IF NOT EXISTS vs_umwidmung (
    umwidmung_id serial PRIMARY KEY,
    behposition_id bigint NOT NULL UNIQUE,
    patient_id bigint NOT NULL,
    behandlung_id bigint NOT NULL,
    medikament_id bigint NOT NULL,
    indikation character varying(500) NOT NULL,
    begruendung character varying(2000) NOT NULL,
    tierart character varying(100),
    gewicht numeric(8,3),
    grundlage character varying(1000) NOT NULL,
    pruefdatum date NOT NULL,
    apothekenliste_text text,
    rechnung_text text,
    beleg_text text,
    wartezeit character varying(500),
    user_id integer,
    angelegt_am timestamp NOT NULL DEFAULT now()
);

ALTER TABLE vs_umwidmung ADD COLUMN IF NOT EXISTS rechnung_text text, ADD COLUMN IF NOT EXISTS beleg_text text;

-- Auch bei schon vorhandener Entwurfstabelle die Löschregel ergänzen.
-- NOT VALID belässt eventuelle historische, nicht mehr zuordenbare Einträge.
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint
                   WHERE conrelid='vs_umwidmung'::regclass
                     AND conname='vs_umwidmung_behposition_id_fkey') THEN
        ALTER TABLE vs_umwidmung ADD CONSTRAINT vs_umwidmung_behposition_id_fkey
            FOREIGN KEY (behposition_id) REFERENCES vs_behposition(behposition_id)
            ON DELETE CASCADE NOT VALID;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS si_vs_umwidmung_behandlung
    ON vs_umwidmung (behandlung_id);
