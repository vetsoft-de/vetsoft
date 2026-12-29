-- Frei konfigurierbare CSV-Exportprofile fuer die Steuerberatung.
--
-- Die Konfiguration ist JSONB und enthaelt nur die Auswahl fester
-- Datenbausteine, Felder und Ausgabeformate. Es werden keine SQL-Abfragen
-- oder Formeln gespeichert oder ausgefuehrt.
--
-- Wie bei den uebrigen Migrationen muss die App-Rolle Eigentuemerin der
-- Tabelle und Sequenz sein (Migration mit der App-Rolle bzw. ueber das
-- Migrationstool ausfuehren; nicht als postgres und anschliessend unveraendert
-- lassen).
--
-- Idempotent.

BEGIN;

CREATE TABLE IF NOT EXISTS vs_buchhaltung_exportprofil (
	profil_id serial PRIMARY KEY,
	bezeichnung character varying(80) NOT NULL,
	konfiguration jsonb NOT NULL,
	angelegt_am timestamp NOT NULL DEFAULT now(),
	geaendert_am timestamp NOT NULL DEFAULT now(),
	angelegt_von integer,
	geaendert_von integer
);

CREATE UNIQUE INDEX IF NOT EXISTS ui_vs_buchhaltung_exportprofil_name
	ON vs_buchhaltung_exportprofil (lower(bezeichnung));

COMMIT;
