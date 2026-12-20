-- Optionale Blockade bei fehlendem/negativem Medikamenten- oder Impfbestand.
-- Standard: nicht blockiert. Die Bestandswarnung bleibt immer aktiv.
INSERT INTO vs_config
    (var_name, var_value, var_default_value, description, var_type, allowed_values,
     delimiter, protected, menu_class, var_title)
SELECT 'lagerbestand_eingabe_sperren', '0', '0',
       'Bei berechnetem Bestand <= 0 Medikamenten-, Impfstoff- und Teilabgaben blockieren. Bestandswarnungen werden unabhängig davon immer angezeigt.',
       8, 'nein:ja', ':', false, 'System:Lager', 'Lagerbestand-Eingabe sperren:'
WHERE NOT EXISTS (
    SELECT 1 FROM vs_config WHERE var_name = 'lagerbestand_eingabe_sperren'
);
