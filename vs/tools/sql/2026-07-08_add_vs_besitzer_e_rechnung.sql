-- In Tabelle vs_besitzer die beiden Spalten eintragen, die fuer die E-Rechnung wichtig sind
--
-- Betrifft: vs_besitzer.e_rechnung_typ
-- Betrifft: vs_besitzer.leitweg_id

-- Bereinigte Code-Stellen:
-- leider nicht mehr bekannt, die Datei wurde nachtraeglich von Hand erstellt
-- Nicht betroffen (keine andere Tabelle, nur vs_besitzer):
--
-- Reihenfolge: erst den angepassten PHP-Code deployen, DANACH dieses Skript
-- ausfuehren. Vorher ein Backup/Dump ziehen, DROP COLUMN ist nicht umkehrbar.


ALTER TABLE vs_besitzer ADD COLUMN IF NOT EXISTS e_rechnung_typ smallint NOT NULL DEFAULT 0;

ALTER TABLE vs_besitzer ADD COLUMN IF NOT EXISTS leitweg_id character varying(50);
COMMENT ON COLUMN vs_besitzer.e_rechnung_typ IS 'Rechnungsart: 0=Normal (PDF), 1=ZUGFeRD Comfort/EN16931, 2=XRechnung (B2G, benoetigt leitweg_id)';


