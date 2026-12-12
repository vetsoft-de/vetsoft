-- Ausbuchung der Restforderung einer teilbezahlten Rechnung (uneinbringlich,
-- Kulanz, Nachlass) - TSE Phase 3, siehe TSE_ANALYSE_PLAN.md.
--
-- Bewusst eine EIGENE Tabelle statt Zeilen in vs_bezahlt: vs_bezahlt wird an
-- vielen Stellen als echter Geldeingang gelesen (Kassen-Soll, Zahlungs-/
-- Abgabe-Auswertung, DATEV-Export, vs_v_umsatz, Umsatzbilanz). Eine
-- Ausbuchung ist kein Geldeingang. behandlung_summe() zieht die Ausbuchung
-- zusaetzlich von "offen" ab; vs_behandlung.bezahlt bleibt die echte Zahlung.
--
-- transaction_id: nur bei Soll-Versteuerung gesetzt (Gegenbeleg zur
-- Forderungsentstehung, Korrektur nach § 17 UStG). Bei Ist-Versteuerung
-- wurde auf den unbezahlten Rest nie Umsatzsteuer gebucht und es fliesst
-- kein Geld - kein Kassenvorgang, kein TSE-Beleg.
--
-- Idempotent.

CREATE TABLE IF NOT EXISTS vs_ausbuchung (
	ausbuchung_id serial PRIMARY KEY,
	rechnung_id integer NOT NULL,
	behandlung_id integer NOT NULL,
	datum date NOT NULL,
	betrag numeric(12,2) NOT NULL,
	brutto_a numeric(12,2) NOT NULL DEFAULT 0,
	brutto_b numeric(12,2) NOT NULL DEFAULT 0,
	grund character varying(500) NOT NULL,
	user_id integer,
	time_id bigint NOT NULL,
	transaction_id uuid,
	angelegt_am timestamp NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS si_vs_ausbuchung_behandlung_id ON vs_ausbuchung (behandlung_id);
CREATE INDEX IF NOT EXISTS si_vs_ausbuchung_rechnung_id ON vs_ausbuchung (rechnung_id);
