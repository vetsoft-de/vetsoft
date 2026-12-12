-- Notdienst-Tablet: Neukund:innen erfassen Besitzer- und Tierdaten selbst
-- auf einem Kiosk-Tablet (aufnahme/index.php), die Praxis uebernimmt sie
-- anschliessend per Klick (kartei/aufnahme-eingang-26.php).
--
-- vs_aufnahme_geraet  Zugelassene Tablets. Das Tablet meldet sich nicht mit
--                     einem Benutzer an, sondern mit einem Geraete-Token;
--                     gespeichert wird nur dessen SHA-256-Hash. Ein
--                     verlorenes Tablet wird ueber aktiv='0' gesperrt.
-- vs_aufnahme         Zwischentabelle (Eingangskorb): Die Tablet-Eingaben
--                     landen bewusst NICHT direkt in vs_besitzer/vs_patient,
--                     damit die Praxis vorher Dubletten (Bestandskund:in
--                     im Notdienst) und Unsinn aussortieren kann. Nach
--                     Uebernahme oder Verwerfen wird die Zeile geloescht -
--                     die Daten stehen dann in den Stammdaten bzw. werden
--                     nicht mehr gebraucht (Datensparsamkeit).
--
-- Feldlaengen entsprechen den Zielspalten in vs_besitzer/vs_patient, damit
-- die Uebernahme nichts abschneiden muss.

BEGIN;

CREATE TABLE IF NOT EXISTS vs_aufnahme_geraet (
	geraet_id serial PRIMARY KEY,
	bezeichnung character varying(60) NOT NULL,
	token_hash character(64) NOT NULL UNIQUE,
	aktiv character(1) NOT NULL DEFAULT '1',
	angelegt_am timestamp NOT NULL,
	angelegt_von character varying(60),
	zuletzt_genutzt timestamp
);

CREATE TABLE IF NOT EXISTS vs_aufnahme (
	aufnahme_id serial PRIMARY KEY,
	geraet_id integer NOT NULL REFERENCES vs_aufnahme_geraet (geraet_id) ON DELETE RESTRICT,
	eingegangen_am timestamp NOT NULL,
	anrede character varying(15),
	name character varying(30) NOT NULL,
	vorname character varying(20),
	strasse character varying(30),
	plz character varying(5),
	wohnort character varying(30),
	telefon_mobil character varying(25),
	mail character varying(125),
	tier_name character varying(30) NOT NULL,
	tierart character varying(25),
	rasse character varying(40),
	geschlecht character varying(20),
	geburtstag date,
	farbe character varying(60),
	chip character varying(25),
	vorstellungsgrund text,
	vorerkrankungen text,
	einwilligung_am timestamp NOT NULL
);
CREATE INDEX IF NOT EXISTS si_aufnahme_eingegangen ON vs_aufnahme (eingegangen_am);

COMMIT;
