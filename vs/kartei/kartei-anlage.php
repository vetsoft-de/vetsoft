<?php
/*
 *      kartei-anlage.php
 *      Anlage neuer Besitzer/Patienten - gemeinsam genutzt von
 *      kartei-api.php (besitzer/create, patient/create) und
 *      aufnahme-eingang-api.php (Uebernahme vom Notdienst-Tablet), damit
 *      beide Wege exakt dieselben Spalten, Defaults und Legacy-Konventionen
 *      (kastriert-Ableitung, automatische IDENT) verwenden.
 *
 *      Pflichtfeld-Pruefung und Rechte bleiben beim Aufrufer.
 */

include_once __DIR__ . "/kartei-config.php";

// Wird ueber das geschlecht-Freitextfeld gepflegt (siehe patient_functions.php),
// nicht per eigener Checkbox - Konvention 'j'/'n' wie im bestehenden
// Datenbestand (siehe demo-data.sql), nicht '1'/'0' wie die uebrigen
// varchar(1)-Flags dieser Tabelle (auslauf/vorsicht/tot/einzug).
function derive_kastriert($geschlecht)
{
    $g = mb_strtolower((string)$geschlecht);
    return (str_contains($g, 'kastriert') || str_contains($g, 'sterilis')) ? 'j' : 'n';
}

// $data wie der JSON-Body von besitzer/create (Feldnamen aus
// besitzerkarte_fields()). Liefert die neue besitzer_id oder null.
function kartei_besitzer_anlegen($db, $data)
{
    // Besitzer-Faktor ist ein Multiplikator auf den GOT-Satz (Karteikarte:
    // "praxisweiter Faktor * Besitzerfaktor") - 0 oder leer ergibt keinen
    // Sinn und liess neue Karteikarten bisher mit Faktor 0 entstehen, weil
    // das Formular jedes Zahlenfeld mit 0 vorbelegte. Neutral ist 1.
    if ((float)($data['faktor'] ?? 0) <= 0) {
        $data['faktor'] = 1;
    }
    $cols = [];
    $values = [];
    foreach (besitzerkarte_fields() as $name => $def) {
        $cols[] = field_column($name, $def);
        $values[] = field_from_request($data[$name] ?? null, $def);
    }
    $placeholders = array_map(fn($i) => '$' . ($i + 1), array_keys($cols));
    $db->query_params(
        "INSERT INTO vs_besitzer (" . implode(',', $cols) . ") VALUES (" . implode(',', $placeholders) . ") RETURNING besitzer_id",
        $values
    );
    $row = $db->fetch_row();
    $db->free_result();
    return $row ? (int)$row[0] : null;
}

// $data wie der JSON-Body von patient/create (Feldnamen aus
// patientenkarte_fields()). Liefert die neue patient_id oder null.
function kartei_patient_anlegen($db, $besitzerId, $data)
{
    $cols = ['besitzer_id', 'kastriert'];
    $values = [$besitzerId, derive_kastriert($data['geschlecht'] ?? '')];
    foreach (patientenkarte_fields() as $name => $def) {
        $cols[] = field_column($name, $def);
        $values[] = $name === 'gewicht' ? null : field_from_request($data[$name] ?? null, $def);
    }
    $placeholders = array_map(fn($i) => '$' . ($i + 1), array_keys($cols));
    $db->query_params(
        "INSERT INTO vs_patient (" . implode(',', $cols) . ") VALUES (" . implode(',', $placeholders) . ") RETURNING patient_id",
        $values
    );
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row) return null;
    $newId = (int)$row[0];

    // Legacy-Konvention aus kartei.php::a_post_ins_patient: IDENT wird
    // automatisch vergeben, wenn nicht explizit gesetzt.
    if (trim((string)($data['pat_ident'] ?? '')) === '') {
        $patIdent = mb_strtoupper((string)($data['name'] ?? '')) . '_' . $newId;
        $db->query_params("UPDATE vs_patient SET pat_ident = $1 WHERE patient_id = $2", [$patIdent, $newId]);
        $db->free_result();
    }
    return $newId;
}
