-- Unveraenderliche Rezeptakten fuer Arzneimittel bei Heimtieren.
-- Rezepttexte werden als Snapshot + SHA-256 abgelegt, nicht nachtraeglich editiert.
CREATE TABLE IF NOT EXISTS vs_humanrezept (
    humanrezept_id bigserial PRIMARY KEY,
    behandlung_id bigint NOT NULL REFERENCES vs_behandlung(behandlung_id),
    behposition_id bigint REFERENCES vs_behposition(behposition_id),
    patient_id bigint NOT NULL REFERENCES vs_patient(patient_id),
    besitzer_id bigint NOT NULL REFERENCES vs_besitzer(besitzer_id),
    rezeptnummer bigint NOT NULL UNIQUE,
    ausgestellt_am date NOT NULL,
    gueltig_bis date NOT NULL,
    tierhalter_name varchar(300) NOT NULL,
    tierhalter_anschrift text NOT NULL,
    tier_name varchar(200) NOT NULL,
    tierart varchar(100) NOT NULL,
    arzneimittel varchar(300) NOT NULL,
    staerke varchar(100) NOT NULL,
    darreichungsform varchar(100) NOT NULL,
    menge varchar(100) NOT NULL,
    dosierung text NOT NULL,
    anwendungsdauer varchar(200) NOT NULL,
    rezeptur_zusammensetzung text,
    gebrauchsanweisung text,
    apotheke varchar(300),
    zusatztext text,
    snapshot_html text NOT NULL,
    snapshot_sha256 char(64) NOT NULL,
    user_id integer,
    angelegt_am timestamp NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS si_vs_humanrezept_fall ON vs_humanrezept (behandlung_id, humanrezept_id);
CREATE SEQUENCE IF NOT EXISTS vs_humanrezept_nummer_seq;

CREATE TABLE IF NOT EXISTS vs_humanrezept_config (
    config_id smallint PRIMARY KEY DEFAULT 1 CHECK (config_id = 1),
    zusatzvorlage text NOT NULL DEFAULT '',
    geaendert_am timestamp NOT NULL DEFAULT now(),
    user_id integer
);
INSERT INTO vs_humanrezept_config (config_id) VALUES (1) ON CONFLICT (config_id) DO NOTHING;
