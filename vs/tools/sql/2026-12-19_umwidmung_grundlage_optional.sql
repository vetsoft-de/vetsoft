-- Optionale Falldokumentation und konfigurierbare Standardgrundlage.
ALTER TABLE vs_umwidmung
    ALTER COLUMN indikation DROP NOT NULL,
    ALTER COLUMN begruendung DROP NOT NULL,
    ALTER COLUMN grundlage DROP NOT NULL,
    ALTER COLUMN pruefdatum DROP NOT NULL;

UPDATE vs_config SET var_value='Erklärung: Verschreibung gem. Art. 112 VO (EU) 2019/6 (Umwidmung)',
    var_default_value='Erklärung: Verschreibung gem. Art. 112 VO (EU) 2019/6 (Umwidmung)',
    description='Standardtext für die Grundlage bei der Dokumentation einer Umwidmung',
    var_type=2, protected=false, menu_class='Firma:Medikamente', var_title='Grundlage Umwidmung:'
WHERE var_name='umwidmung_grundlage';

INSERT INTO vs_config
    (var_name, var_value, var_default_value, description, var_type, allowed_values, delimiter, protected, menu_class, var_title)
SELECT 'umwidmung_grundlage', 'Erklärung: Verschreibung gem. Art. 112 VO (EU) 2019/6 (Umwidmung)',
       'Erklärung: Verschreibung gem. Art. 112 VO (EU) 2019/6 (Umwidmung)',
       'Standardtext für die Grundlage bei der Dokumentation einer Umwidmung', 2, NULL, NULL, false,
       'Firma:Medikamente', 'Grundlage Umwidmung:'
WHERE NOT EXISTS (SELECT 1 FROM vs_config WHERE var_name='umwidmung_grundlage');
