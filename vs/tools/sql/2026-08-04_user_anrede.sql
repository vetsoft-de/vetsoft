-- Anrede (Frau/Herr) fuer Benutzer:innen - fehlte bisher komplett (nur
-- vs_besitzer hat ein anrede-Feld). Noetig fuer die freundliche TA-Auswahl
-- im Wartezimmer ("Wartet auf Frau Schroeder" statt nur Kuerzel), siehe
-- wartezimmer-26-api.php. Gleiche Konvention wie vs_besitzer.anrede:
-- freier Text, keine FK auf vs_anrede (die Tabelle ist nur eine
-- UI-Optionsliste, siehe stamm-config.php-Analogie).

BEGIN;

ALTER TABLE vs_user ADD COLUMN IF NOT EXISTS anrede character varying(15);

COMMIT;
