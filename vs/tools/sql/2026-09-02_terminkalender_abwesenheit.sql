-- Terminkalender: Abwesenheiten (Urlaub/Praxisschliessung) als echte
-- Buchungssperre - im Gegensatz zu einer Terminart (rein visuell, siehe
-- vs_terminart) blockiert vs_abwesenheit server-seitig das Anlegen/Aendern
-- von vs_termin im betroffenen Zeitraum (siehe termin-26-api.php).
--
-- von/bis: Datumsbereich (mehrtaegig moeglich, anders als vs_termin.datum).
-- ta NULL = ganze Praxis gesperrt, ta gesetzt = nur dieser Behandler
-- (Kuerzel wie ueberall sonst im Projekt, siehe vs_termin.ta).

BEGIN;

CREATE TABLE IF NOT EXISTS vs_abwesenheit (
    abwesenheit_id serial PRIMARY KEY,
    von            date NOT NULL,
    bis            date NOT NULL,
    ta             character varying(2),
    bezeichnung    character varying(120) NOT NULL DEFAULT '',
    user_id        integer,
    erstellt_am    timestamp without time zone NOT NULL DEFAULT now(),
    CONSTRAINT ck_vs_abwesenheit_zeitraum CHECK (bis >= von)
);

-- Haupt-Zugriffspfad: alle Abwesenheiten, die einen Datumsbereich
-- ueberschneiden ("bis >= von_gesucht AND von <= bis_gesucht").
CREATE INDEX IF NOT EXISTS si_vs_abwesenheit_von_bis ON vs_abwesenheit (von, bis);

COMMIT;
