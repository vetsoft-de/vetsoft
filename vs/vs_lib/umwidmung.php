<?php
// Dieselbe Migration für Bestandsinstallationen und den manuellen Rollout.
// Im Normalbetrieb nur den Katalog lesen, keine Tabellensperren per ALTER.
function ensure_umwidmung_schema($db)
{
    static $ready = false;
    if ($ready) return;
    $db->query("SELECT count(*) = 11 AND EXISTS (
        SELECT 1 FROM pg_constraint WHERE conrelid=to_regclass('vs_umwidmung')
        AND conname='vs_umwidmung_behposition_id_fkey' AND confdeltype='n'
    ) FROM pg_attribute WHERE NOT attisdropped AND (
        (attrelid = to_regclass('vs_med_typ') AND attname IN ('humanarzneimittel','apothekenliste_text'))
        OR (attrelid = to_regclass('vs_umwidmung') AND attname IN ('rechnung_text','beleg_text',
            'medikament','wirkstoff','tierarzt','gewicht_datum','entfernte_position_id','entfernt_am','entfernt_von')))");
    $complete = $db->fetch_row()[0] === 't';
    $db->free_result();
    if (!$complete) {
        // Beide versionierten Dateien enthalten mehrere SQL-Anweisungen.
        $db->query(
            file_get_contents(__DIR__ . '/../tools/sql/2026-12-17_vs_umwidmung.sql')
                ?: api_fail(500, 'Migration für Umwidmungen konnte nicht gelesen werden.')
        );
        if ($db->result === false) api_fail(500, 'Migration für Umwidmungen fehlgeschlagen.');
        $db->free_result();

        $db->query(
            file_get_contents(__DIR__ . '/../tools/sql/2026-12-20_umwidmung_historie.sql')
                ?: api_fail(500, 'Migration für die Umwidmungshistorie konnte nicht gelesen werden.')
        );
        if ($db->result === false) api_fail(500, 'Migration für die Umwidmungshistorie fehlgeschlagen.');
        $db->free_result();
    }
    $ready = true;
}

function ist_humanarzneimittel($kennzeichen, $zulassung)
{
    return (string)$kennzeichen === '1' || stripos((string)$zulassung, 'Mensch') !== false;
}

// Ältere Datenbanken müssen auch vor der ersten Migration drucken können.
function umwidmung_druckspalte($db, $rechnung)
{
    static $vorhanden = null;
    if ($vorhanden === null) {
        $db->query("SELECT count(*) FROM pg_attribute WHERE attrelid=to_regclass('vs_umwidmung')
            AND attname IN ('rechnung_text','beleg_text') AND NOT attisdropped");
        $vorhanden = (int)$db->fetch_row()[0] === 2;
        $db->free_result();
    }
    if (!$vorhanden) return 'NULL';
    $feld = $rechnung ? 'rechnung_text' : 'beleg_text';
    return "(SELECT u.$feld FROM vs_umwidmung u WHERE u.behposition_id = vs_behposition.behposition_id)";
}
