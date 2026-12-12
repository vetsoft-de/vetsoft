-- HI-Tier TAM: Antibiotika-Meldung der Tierarztpraxis (Entitaet TAM_XABAW,
-- REST v3) - Datenbasis fuer kartei/tamg-meldungen-26.php.
--
-- Ersetzt den Prototyp hit/rest_client.php + kartei/tamg_meldungen.php, der
-- fest auf Testsystem und Test-Betrieb verdrahtet war, die Zulassungsnummer
-- im Feld vs_medikament.barcode und die Packungs-ID in vs_medikament.delta
-- erwartete und nirgends festhielt, was bereits gemeldet wurde.
--
-- vs_tam_arznei     Spiegel der amtlichen Arzneimittel-/Packungsliste
--                   (TAM_ARZNX.CSV von hi-tier.de), wird per Knopfdruck
--                   eingelesen - reine Nachschlagetabelle.
-- vs_tam_zuordnung  Welche Abgabeeinheit (vs_medikament) entspricht welcher
--                   amtlichen Packung, und wie viel der Meldeeinheit steckt
--                   in EINER Teilpackungs-Einheit. Haelt ZNR/ENR/PID selbst
--                   (kein FK auf vs_tam_arznei), damit ein erneutes Einlesen
--                   der Liste keine Zuordnung verliert.
-- vs_tam_meldung    Eine Zeile je Behandlungsposition und HI-Tier-System
--                   (Test/Produktion getrennt, damit ein Probelauf gegen das
--                   Testsystem die Position nicht als "gemeldet" markiert).
--                   Bewusst OHNE FK auf vs_behposition - der wuerde das
--                   Loeschen einer Position blockieren (ON DELETE RESTRICT
--                   ist in diesem Schema ueblich), die Meldung an HI-Tier
--                   bleibt aber auch dann eine Tatsache.
-- vs_tierart.tam_form  HI-Tier-Nutzungsart je Tierart (Codeset TAMB_FORM),
--                   analog zu scil_species_id. Vorbelegt nur dort, wo die
--                   Zuordnung eindeutig ist; Kaninchen (Code 124 gilt nur
--                   fuer Mastkaninchen) und Gefluegel bleiben leer.

BEGIN;

CREATE TABLE IF NOT EXISTS vs_tam_arznei (
	tam_arznei_id serial PRIMARY KEY,
	znr character varying(20) NOT NULL,
	enr integer NOT NULL,
	pid integer NOT NULL,
	name character varying(160),
	hersteller character varying(210),
	einheit smallint,
	packungsmenge numeric(15,5),
	packungseinheit smallint,
	katalog smallint,
	upd character varying(36),
	packung text,
	tierarten character varying(120),
	gueltig_von date NOT NULL,
	gueltig_bis date,
	CONSTRAINT vs_tam_arznei_key UNIQUE (znr, enr, pid, gueltig_von)
);
CREATE INDEX IF NOT EXISTS si_tam_arznei_name ON vs_tam_arznei (lower(name));
CREATE INDEX IF NOT EXISTS si_tam_arznei_enr_pid ON vs_tam_arznei (enr, pid);

CREATE TABLE IF NOT EXISTS vs_tam_zuordnung (
	medikament_id integer PRIMARY KEY,
	znr character varying(20) NOT NULL,
	enr integer,
	pid integer NOT NULL,
	einheit smallint NOT NULL,
	menge_je_tp numeric(12,5) NOT NULL DEFAULT 1,
	geaendert_am timestamp without time zone NOT NULL DEFAULT now(),
	user_id integer
);

CREATE TABLE IF NOT EXISTS vs_tam_meldung (
	tam_meldung_id serial PRIMARY KEY,
	behposition_id bigint NOT NULL,
	hit_system character varying(4) NOT NULL,
	status character varying(12) NOT NULL,
	periode integer,
	awdat date,
	znr character varying(20),
	form integer,
	lfnr integer,
	guid character varying(40),
	payload text,
	antwort text,
	gemeldet_am timestamp without time zone NOT NULL DEFAULT now(),
	user_id integer,
	CONSTRAINT vs_tam_meldung_key UNIQUE (behposition_id, hit_system)
);
CREATE INDEX IF NOT EXISTS si_tam_meldung_lfnr ON vs_tam_meldung (hit_system, periode, awdat, znr, form);

ALTER TABLE vs_tierart ADD COLUMN IF NOT EXISTS tam_form integer;

UPDATE vs_tierart SET tam_form = 111 WHERE tam_form IS NULL AND lower(bezeichnung) = 'hund';
UPDATE vs_tierart SET tam_form = 112 WHERE tam_form IS NULL AND lower(bezeichnung) = 'katze';
UPDATE vs_tierart SET tam_form = 121 WHERE tam_form IS NULL AND lower(bezeichnung) = 'schaf';
UPDATE vs_tierart SET tam_form = 122 WHERE tam_form IS NULL AND lower(bezeichnung) = 'ziege';
UPDATE vs_tierart SET tam_form = 123 WHERE tam_form IS NULL AND lower(bezeichnung) IN ('pferd', 'pony');

INSERT INTO vs_config (var_name, var_value, var_default_value, description, var_type, allowed_values, delimiter, protected, menu_class, var_title)
SELECT 'hit_bnr', '', '',
	'Betriebsnummer der Praxis bei HI-Tier (12-stellig "09 123 456 7890" oder 15-stellig "276..."), mit der die Antibiotika-Meldungen (TAMG) abgegeben werden. Leer = Meldung an HI-Tier nicht moeglich.',
	2, NULL, NULL, false, 'System:Sonstiges', 'HI-Tier Betriebsnummer:'
WHERE NOT EXISTS (SELECT 1 FROM vs_config WHERE var_name = 'hit_bnr');

INSERT INTO vs_config (var_name, var_value, var_default_value, description, var_type, allowed_values, delimiter, protected, menu_class, var_title)
SELECT 'hit_pin', '', '',
	'PIN zur HI-Tier-Betriebsnummer (hit_bnr). Wird nur fuer die Anmeldung bei HI-Tier verwendet.',
	2, NULL, NULL, false, 'System:Sonstiges', 'HI-Tier PIN:'
WHERE NOT EXISTS (SELECT 1 FROM vs_config WHERE var_name = 'hit_pin');

INSERT INTO vs_config (var_name, var_value, var_default_value, description, var_type, allowed_values, delimiter, protected, menu_class, var_title)
SELECT 'hit_system', '0', '0',
	'Gegen welches HI-Tier-System gemeldet wird. Testsystem = Probelauf ohne rechtliche Wirkung (Meldungen zaehlen dort getrennt), Produktion = echte Meldung nach TAMG.',
	8, 'Testsystem:Produktion', ':', false, 'System:Sonstiges', 'HI-Tier System:'
WHERE NOT EXISTS (SELECT 1 FROM vs_config WHERE var_name = 'hit_system');

COMMIT;
