-- Index auf vs_laborus.behandlung_id.
--
-- Die Behandlungsliste der Karteikarte (karteikarte-26-api.php
-- behandlung/list) zaehlt pro Behandlung Roentgenbilder, Dokumente und
-- Laborwerte fuer die Marker-Icons in der Sidebar und an den Tabs.
-- vs_roentgen und vs_behdoc haben bereits einen Index auf behandlung_id,
-- vs_laborus nicht - ohne ihn wird die Tabelle fuer jede Behandlung
-- komplett durchlaufen. Beschleunigt nebenbei auch laborus/list.
--
-- Idempotent (IF NOT EXISTS).

CREATE INDEX IF NOT EXISTS si_vs_laborus_behandlung_id ON vs_laborus (behandlung_id);
