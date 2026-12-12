-- Erweiterungsmodule: je Modul ein Schalter in der Konfiguration
-- (Stammdaten > Verwaltung > Einstellungen, Gruppe System > Module), ausgewertet von vs_lib/module.php.
--
-- Auswahl (var_type 8, gespeichert wird der Index):
--   0 = automatisch  -> eingeschaltet, wenn das Modul erkennbar eingerichtet ist
--   1 = an
--   2 = aus
-- Der Schalter steuert nur die Anzeige (Menüpunkte, Knöpfe, Badge).
--
-- Vorbelegung: "automatisch". Ausnahme labor_geraete und ldt: dafür gibt es
-- kein Merkmal, an dem Vetsoft eine Einrichtung erkennt. Wer schon
-- Laborwerte erfasst hat, behält beide eingeschaltet (1), sonst bleiben sie
-- aus (2), bis jemand sie in den Einstellungen einschaltet.
--
-- Idempotent: vorhandene Schalter bleiben unverändert.

INSERT INTO vs_config (var_name, var_value, var_default_value, description, var_type, allowed_values, delimiter, protected, menu_class, var_title)
SELECT m.var_name,
       CASE WHEN m.var_name IN ('modul_labor_geraete', 'modul_ldt')
            THEN CASE WHEN EXISTS (SELECT 1 FROM vs_laborus) THEN '1' ELSE '2' END
            ELSE '0' END,
       '0', m.description, 8, 'automatisch:an:aus', ':', false, 'System:Module', m.var_title
FROM (VALUES
  ('modul_tse',               'TSE und DSFinV-K:',            'Menüpunkt DSFinV-K-Export. Automatisch: an, wenn eine TSE (tse_id) eingetragen ist.'),
  ('modul_labor_geraete',     'Vet-ABC/Reflovet:',            'Knöpfe für die Schnelleingabe der Gerätewerte im Reiter Labor. Automatisch: aus (kein Erkennungsmerkmal).'),
  ('modul_scilvip',           'scil vIP:',                    'Laborauftrag im Reiter Labor und Menüpunkt Ergebnisse einlesen. Automatisch: an, wenn scilviphost eingetragen ist.'),
  ('modul_ldt',               'Fremdlabor (LDT):',            'Menüpunkt LDT-Datei einlesen. Automatisch: aus (kein Erkennungsmerkmal).'),
  ('modul_roentgen',          'Röntgenbilder-Import:',        'Menüpunkt Röntgenbilder-Import (ImagePilot, DentVet). Automatisch: an, wenn die Anbindung eingerichtet ist (vsdata/roentgen).'),
  ('modul_roentgen_worklist', 'Röntgen-Worklist (GDT):',      'Menüpunkt Röntgen-Worklist. Automatisch: an, sobald es Worklist-Einträge gibt.'),
  ('modul_hit_tam',           'Antibiotika-Meldung (HI-Tier):', 'Menüpunkt Antibiotika-Meldung. Automatisch: an, wenn hit_bnr eingetragen ist oder schon gemeldet wurde.'),
  ('modul_tablet',            'Notdienst-Tablet:',            'Menüpunkt Tablet-Aufnahmen und Zähler am Menü Karteikarte. Automatisch: an, sobald ein Tablet angelegt ist.')
) AS m(var_name, var_title, description)
WHERE NOT EXISTS (SELECT 1 FROM vs_config c WHERE c.var_name = m.var_name);
