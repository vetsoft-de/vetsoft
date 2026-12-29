-- Rückrufe und Nachkontrollen aus der Karteikarte.
--
-- Ein Rückruf gehört immer zu einem Patienten und optional zu der Behandlung,
-- aus der er entstanden ist. Wird die Behandlung gelöscht, bleibt der Rückruf
-- mit seinem Patientenbezug erhalten. Offene und abgeschlossene Einträge
-- dienen als Arbeitsliste; das Feld verlauf hält die Änderungen fest.

CREATE TABLE IF NOT EXISTS vs_rueckruf (
    rueckruf_id bigserial PRIMARY KEY,
    patient_id bigint NOT NULL REFERENCES vs_patient(patient_id) ON DELETE CASCADE,
    behandlung_id bigint REFERENCES vs_behandlung(behandlung_id) ON DELETE SET NULL,
    faellig_am date NOT NULL,
    grund varchar(500) NOT NULL CHECK (btrim(grund) <> ''),
    status varchar(20) NOT NULL DEFAULT 'offen'
        CHECK (status IN ('offen', 'erledigt', 'nicht_erreicht')),
    ergebnis varchar(1000) NOT NULL DEFAULT '',
    verlauf text NOT NULL DEFAULT '',
    angelegt_von varchar(100) NOT NULL DEFAULT '',
    angelegt_am timestamp without time zone NOT NULL DEFAULT now(),
    geaendert_am timestamp without time zone NOT NULL DEFAULT now(),
    abgeschlossen_von varchar(100),
    abgeschlossen_am timestamp without time zone
);

-- Tagesansicht und Listen offener Rückrufe.
CREATE INDEX IF NOT EXISTS si_vs_rueckruf_status_faellig
    ON vs_rueckruf (status, faellig_am, rueckruf_id);

-- Rückrufe eines Patienten in der Karteikarte.
CREATE INDEX IF NOT EXISTS si_vs_rueckruf_patient
    ON vs_rueckruf (patient_id, status, faellig_am);

CREATE INDEX IF NOT EXISTS si_vs_rueckruf_behandlung
    ON vs_rueckruf (behandlung_id)
    WHERE behandlung_id IS NOT NULL;
