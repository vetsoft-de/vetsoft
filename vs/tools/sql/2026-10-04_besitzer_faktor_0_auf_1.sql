-- Besitzer-Faktor 0 -> 1.
--
-- Die Besitzerkarte (kartei/besitzerkarte-26.php) belegte beim Neuanlegen
-- jedes Zahlenfeld mit 0 vor, neue Karteikarten bekamen dadurch Faktor 0
-- statt des neutralen 1 (behoben in b5a0b31). Der Besitzer-Faktor ist ein
-- Multiplikator auf den GOT-Satz ("praxisweiter Faktor * Besitzerfaktor"),
-- 0 ist dort nie sinnvoll - deshalb werden alle vorhandenen 0-Werte auf 1
-- gesetzt. NULL bleibt unveraendert (wird in der Karteikarte ohnehin als 1
-- behandelt), bewusst gesetzte Faktoren (z.B. 1.05, 0.77) ebenso.
--
-- Idempotent: ein zweiter Lauf findet keine 0-Werte mehr.

BEGIN;

UPDATE vs_besitzer SET faktor = 1 WHERE faktor = 0;

COMMIT;
