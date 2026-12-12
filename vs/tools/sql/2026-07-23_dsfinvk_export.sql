-- DSFinV-K-Export-Neubau (siehe Plan "DSFinV-K-Export — Neubau (Phasenplan)").
--
-- vs_kasse.dsfinvk_closing_id markiert, ob/welcher Fiskaly-cash_point_closing
-- fuer einen Tagesabschluss bereits eingereicht wurde (Basis fuer die
-- Fenster-Berechnung "seit dem letzten eingereichten Abschluss", analog zu
-- kasseb_id_anfangsbestand).
--
-- vs_dsfinvk_export ist die alleinige Quelle fuer die "Meine Exports"-Liste
-- im neuen Interface (nicht Fiskalys globale /exports-Liste direkt, da der
-- Sandbox-Account von vielen fremden Tests mitbenutzt wird).

BEGIN;

ALTER TABLE vs_kasse
	ADD COLUMN IF NOT EXISTS dsfinvk_closing_id character varying(64);

CREATE TABLE IF NOT EXISTS vs_dsfinvk_export (
	export_id character varying(64) PRIMARY KEY,
	date_start date NOT NULL,
	date_end date NOT NULL,
	format character varying(10) NOT NULL DEFAULT 'zip',
	state character varying(20),
	user_id integer,
	time_creation bigint NOT NULL
);

COMMIT;
