-- Bestellungen: echte lieferant_id statt Namens-String
--
-- Betrifft: vs_bestellung.lieferant_id (neu). Backfill aus dem bestehenden
-- vs_bestellung.lieferant (Namens-String, fragil - kein Abgleich gegen
-- vs_lieferant, Tippfehler/Umbenennungen brechen den Bezug) per Abgleich
-- gegen vs_lieferant.name.
--
-- Das alte lieferant-Textfeld bleibt unveraendert bestehen (weiterhin von
-- der Klassik tools/bestellung.php genutzt) - nur die neue
-- bestellung-26-api.php nutzt lieferant_id.
--
-- Reihenfolge: Skript vor dem Deploy von bestellung-26-api.php
-- ausfuehren.

BEGIN;

ALTER TABLE vs_bestellung
	ADD COLUMN IF NOT EXISTS lieferant_id integer REFERENCES vs_lieferant(lieferant_id) ON DELETE RESTRICT;

-- Backfill nur, solange das alte Textfeld noch existiert: es wird von
-- 2026-08-13_bestellung_drop_lieferant_text.sql entfernt, ein erneuter Lauf
-- (z.B. setup-linux-native.sh) braeche sonst mit "Spalte b.lieferant
-- existiert nicht" die ganze Transaktion ab.
DO $$
BEGIN
	IF EXISTS (SELECT 1 FROM information_schema.columns
	           WHERE table_name = 'vs_bestellung' AND column_name = 'lieferant') THEN
		UPDATE vs_bestellung b
		SET lieferant_id = l.lieferant_id
		FROM vs_lieferant l
		WHERE b.lieferant_id IS NULL AND b.lieferant = l.name;
	END IF;
END $$;

CREATE INDEX IF NOT EXISTS si_vs_bestellung_lieferant_id ON vs_bestellung (lieferant_id);

COMMIT;
