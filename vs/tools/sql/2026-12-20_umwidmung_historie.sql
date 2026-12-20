-- Gelöschte Positionen behalten ihre ursprüngliche ID als historischen Verweis.
ALTER TABLE vs_umwidmung
    ADD COLUMN IF NOT EXISTS medikament text,
    ADD COLUMN IF NOT EXISTS wirkstoff text,
    ADD COLUMN IF NOT EXISTS tierarzt text,
    ADD COLUMN IF NOT EXISTS gewicht_datum date,
    ADD COLUMN IF NOT EXISTS entfernte_position_id bigint,
    ADD COLUMN IF NOT EXISTS entfernt_am timestamptz,
    ADD COLUMN IF NOT EXISTS entfernt_von integer,
    ALTER COLUMN behposition_id DROP NOT NULL;

CREATE OR REPLACE FUNCTION vs_umwidmung_position_entfernt() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
    NEW.entfernte_position_id := OLD.behposition_id;
    NEW.entfernt_am := statement_timestamp();
    NEW.entfernt_von := NULLIF(current_setting('vetsoft.benutzer_id', true), '')::integer;
    RETURN NEW;
END $$;

DROP TRIGGER IF EXISTS umwidmung_position_entfernt ON vs_umwidmung;
CREATE TRIGGER umwidmung_position_entfernt BEFORE UPDATE OF behposition_id ON vs_umwidmung
    FOR EACH ROW WHEN (OLD.behposition_id IS NOT NULL AND NEW.behposition_id IS NULL)
    EXECUTE FUNCTION vs_umwidmung_position_entfernt();

ALTER TABLE vs_umwidmung DROP CONSTRAINT IF EXISTS vs_umwidmung_behposition_id_fkey,
    ADD CONSTRAINT vs_umwidmung_behposition_id_fkey FOREIGN KEY (behposition_id)
    REFERENCES vs_behposition(behposition_id) ON DELETE SET NULL NOT VALID;
