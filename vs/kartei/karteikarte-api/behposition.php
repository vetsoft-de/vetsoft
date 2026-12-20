<?php
// Modul "behposition" der Karteikarte-API (action=behposition/...), eingebunden von
// ../karteikarte-api.php. Login, Routing und Fehlerbehandlung liegen dort;
// $db, $perm, $user_id, $method, $action und $id kommen von dort.
if (!defined('KARTEI26_API')) { http_response_code(404); exit; }

// ========== BEHPOSITION (Leistungen, nur manueller Eintragspfad) ==========

$fields = behposition_fields();

if ($method === 'GET' && $action === 'rezeptzusatz' && $id) {
    ensure_umwidmung_schema($db);
    $db->query_params("SELECT p.bezeichnung, t.name, u.pruefdatum, u.beleg_text, t.patient_id
        FROM vs_umwidmung u
        JOIN vs_behposition p ON p.behposition_id=u.behposition_id
        JOIN vs_patient t ON t.patient_id=p.patient_id
        WHERE u.behposition_id=$1 AND btrim(u.beleg_text) <> ''", [(int)$id]);
    $zusatz = $db->fetch_row();
    $db->free_result();
    if (!$zusatz) api_fail(404, 'Kein Rezeptzusatz vorhanden.');
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    [$mittel, $tier, $datum, $text, $nummer] = array_map(
        static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $zusatz
    );
    echo <<<HTML
<!doctype html>
<html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width">
<title>Rezeptzusatz</title>
<style>
body { max-width: 42rem; margin: 3rem auto; padding: 1rem; font: 1rem/1.6 system-ui; overflow-wrap: anywhere }
h1 {color: #123e45} section {white-space: pre-wrap; border-block: 1px solid #aaa; padding: 1rem 0}
button {background: #086b69; color: white; border: 0; border-radius: .4rem; padding: .8rem}
@media print {button {display: none}}
</style>
<h1>Rezeptzusatz</h1>
<p>Tier: $tier (Nr. $nummer) · Prüfdatum: $datum</p>
<h2>$mittel</h2><section>$text</section>
<p>Dieser Hinweis ist nur eine Ergänzung zur tierärztlichen Verschreibung.</p>
<button onclick="window.print()">Drucken</button>
</html>
HTML;
} elseif ($method === 'GET' && $action === 'all-search') {
    ensure_umwidmung_schema($db);
    $text = trim($_GET['text'] ?? '');
    if ($text === '') api_fail(422, 'Bitte einen Suchtext eingeben');
    $parsed = parse_all_text($text);
    if (isset($parsed['error'])) api_fail(422, $parsed['error']);
    $map = all_type_map($parsed['typ']);
    if (!$map) api_fail(422, 'Unbekannter Typ');
    [$table, $idCol, $storedTyp, $tp] = $map;

    // $table/$idCol kommen ausschliesslich aus der festen Zuordnung in
    // all_type_map() (nie aus der Anfrage) - Schutz gegen SQL-Injection
    // ueber Tabellen-/Spaltennamen, wie beim Konfigurationsmuster in
    // vs/stamm/zentral-api.php.
    //
    // Bei Standardbehandlungen bewusst NUR ueber "kurz" suchen, nicht
    // ueber die Bezeichnung: anders als bei den anderen Typen merken
    // sich Mitarbeiter hier durchaus die paar Kuerzel fuer haeufige
    // Behandlungspakete (Nutzerfeedback) - eine Bezeichnungs-Suche
    // wuerde hier nur unspezifische Treffer beimischen. Als
    // Praefix- statt Teilstring-Suche (kurz ILIKE 'text%' statt
    // '%text%'), sonst faende z.B. "h2" auch "fh2" - das alte
    // Kuerzelsystem hat "kurz" exakt verglichen, Praefix kommt dem am
    // naechsten und erlaubt trotzdem das Verfeinern waehrend des
    // Tippens.
    // Case-sensitiv wie die uebrige Karteikarte-Suche (siehe
    // kartei-api.php, Nutzer-Hinweis 2026-08-06: ILIKE -> LIKE).
    // Bei Standardbehandlungen bleibt es bei einem einzelnen
    // Kuerzel-Praefix (kein AND-Split - "kurz" ist ein kurzer Code,
    // kein mehrwortiger Bezeichnungstext). Bei allen anderen Typen
    // werden mehrere durch Leerzeichen getrennte Suchworte jetzt UND-
    // verknuepft (jedes Wort muss als Teilstring vorkommen, egal in
    // welcher Reihenfolge) - engt breite Treffermengen gezielt ein,
    // z.B. "Injektion Rind" statt nur "Injektion": die GOT allein hat
    // ueber 30 Injektions-Eintraege, die das bisherige LIMIT 30 ohne
    // Moeglichkeit zum Verfeinern stumm abgeschnitten hat.
    $isMed = in_array($storedTyp, ['M', 'A'], true);
    $column = $isMed ? ($tp ? 'm.t_bezeichnung' : 'm.bezeichnung') : 'bezeichnung';
    if ($storedTyp === 'S') {
        $whereSql = "kurz LIKE $1";
        $params = [$parsed['suchtext'] . '%'];
    } else {
        $words = preg_split('/\s+/', trim($parsed['suchtext']), -1, PREG_SPLIT_NO_EMPTY);
        $clauses = [];
        $params = [];
        foreach ($words as $i => $word) {
            $clauses[] = $column . ' LIKE $' . ($i + 1);
            $params[] = '%' . $word . '%';
        }
        $whereSql = implode(' AND ', $clauses);
        if (in_array($storedTyp, ['M', 'A', 'I'], true)) {
            $whereSql .= " AND btrim($column) <> ''";
        }
    }
    if (in_array($storedTyp, ['M', 'A'], true)) {
        $db->query_params(
            "SELECT m.$idCol, $column, COALESCE(t.zulassung, ''), COALESCE(t.humanarzneimittel, '0') " .
            "FROM $table m LEFT JOIN vs_med_typ t ON t.med_typ_id = m.med_typ_id " .
            "WHERE $whereSql ORDER BY $column LIMIT 30",
            $params
        );
    } else {
        $db->query_params("SELECT $idCol, bezeichnung FROM $table WHERE $whereSql ORDER BY bezeichnung LIMIT 30", $params);
    }
    $items = [];
    while ($row = $db->fetch_row()) {
        $items[] = [
            'id' => (int)$row[0],
            'bezeichnung' => $row[1],
            'humanarzneimittel' => $isMed && ist_humanarzneimittel($row[3], $row[2]),
        ];
    }
    $db->free_result();
    // Eine Bestandsabfrage ersetzt das aktive Ergebnis auf derselben Verbindung.
    foreach ($items as &$item) {
        $item['lagerhinweis'] = behposition_lagerhinweis($db, $storedTyp, $item['id'], 1, $tp);
    }
    unset($item);
    if (count($items) === 0) {
        api_fail(422, "Keinen passenden Eintrag zu \"{$parsed['suchtext']}\" gefunden");
    }

    echo json_encode([
        'typ' => $storedTyp, 'tp' => $tp, 'menge' => $parsed['menge'], 'items' => $items,
    ], JSON_UNESCAPED_UNICODE);
} elseif ($method === 'GET' && $action === 'all-preview') {
    // Live-Vorschau fuer einen einzelnen Treffer aus all-search (siehe
    // build_all_preview()) - typ/tp kommen aus der vorherigen
    // all-search-Antwort (allMeta im Frontend), nicht direkt vom
    // Nutzer eingetippt.
    $itemTyp = $_GET['typ'] ?? '';
    $tp = !empty($_GET['tp']) ? 1 : 0;
    $itemId = (int)($_GET['id'] ?? 0);
    $menge = (float)($_GET['menge'] ?? 1);
    $faktor = (float)($_GET['faktor'] ?? 1);
    if ($itemId <= 0) api_fail(422, 'id ist erforderlich');
    ensure_umwidmung_schema($db);
    $preview = build_all_preview($db, $itemTyp, $tp, $itemId, $menge, $faktor);
    if ($preview === null) api_fail(404, 'Eintrag nicht gefunden');
    if (in_array($itemTyp, ['M', 'A'], true)) {
        $behandlungId = (int)($_GET['behandlung_id'] ?? 0);
        $patientId = (int)($_GET['patient_id'] ?? 0);
        if ($patientId > 0 && $behandlungId > 0) {
            $db->query_params("SELECT p.tierart, b.datum FROM vs_patient p JOIN vs_behandlung b ON b.patient_id=p.patient_id WHERE p.patient_id=$1 AND b.behandlung_id=$2", [$patientId, $behandlungId]);
            $patientTierart = $db->fetch_row();
            $db->free_result();
            if ($patientTierart) $preview['tam_pruefung'] = tam_tierart_pruefung($db, $itemId, $patientTierart[0], $patientTierart[1]);
        }
    }
    if (!empty($preview['lagerhinweis'])) $preview['lager_link'] = behposition_lager_link($itemTyp, $itemId);
    $preview['umwidmung_unterschrift'] = umwidmung_signatur($db, $perm['user_id']);
    echo json_encode($preview, JSON_UNESCAPED_UNICODE);
} elseif ($method === 'POST' && $action === 'all-confirm') {
    if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $behandlungId = $data['behandlung_id'] ?? null;
    $patientId = $data['patient_id'] ?? null;
    $itemTyp = $data['typ'] ?? null;
    $itemId = $data['item_id'] ?? null;
    $tp = !empty($data['tp']) ? 1 : 0;
    $menge = min((float)($data['menge'] ?? 1), 999);
    if ($menge <= 0) $menge = 1.0;
    if (!$behandlungId || !$patientId || !$itemTyp || !$itemId) {
        api_fail(422, 'behandlung_id/patient_id/typ/item_id sind erforderlich');
    }
    $isMed = in_array($itemTyp, ['M', 'A'], true);
    if ($isMed || $itemTyp === 'S') ensure_umwidmung_schema($db);
    $db->query("BEGIN");
    $db->query_params("SELECT 1 FROM vs_behandlung WHERE behandlung_id = $1 AND patient_id = $2 FOR UPDATE", [$behandlungId, $patientId]);
    $ok = $db->fetch_row();
    $db->free_result();
    if (!$ok) api_fail(422, 'Behandlung gehört nicht zu diesem Patienten');

    $sperr = behposition_sperr_status($db, $behandlungId);
    if ($sperr['gesperrt']) api_fail(422, $sperr['hinweis']);

    $humanArznei = false;
    $art = null;
    $tamPruefung = ['abweichung'=>false];
    $tierart = '';
    $gewicht = null;
    if ($isMed) {
        $db->query_params("SELECT med_typ_id, bezeichnung, t_bezeichnung FROM vs_medikament WHERE medikament_id=$1 FOR UPDATE", [$itemId]);
        $med = $db->fetch_row();
        $db->free_result();
        if ($med && $med[0]) {
            $db->query_params("SELECT humanarzneimittel, zulassung, apothekenliste_text, wirkstoffe
                FROM vs_med_typ WHERE med_typ_id=$1 FOR SHARE", [$med[0]]);
            $art = $db->fetch_row();
            $db->free_result();
            $humanArznei = $art && ist_humanarzneimittel($art[0], $art[1]);
        }
        $db->query_params("SELECT p.tierart, COALESCE(NULLIF(b.pat_gewicht,0), p.gewicht), b.datum, b.tierarzt,
            CASE WHEN coalesce(b.text,'') NOT LIKE '%--Kopie!%' THEN b.pat_gewicht END
            FROM vs_behandlung b JOIN vs_patient p ON p.patient_id=b.patient_id
            WHERE b.behandlung_id=$1 AND p.patient_id=$2", [$behandlungId, $patientId]);
        $patient = $db->fetch_row();
        $db->free_result();
        if (!$patient) api_fail(422, 'Patient nicht gefunden.');
        [$tierart, $gewicht, $pruefdatum, $tierarzt, $messgewicht] = $patient;
        $tamPruefung = tam_tierart_pruefung($db, $itemId, $tierart, $pruefdatum);
        $needsUmwidmung = $humanArznei || $tamPruefung['abweichung'];
        if (!$needsUmwidmung && isset($data['umwidmung'])) api_fail(409, 'Präparat geändert. Bitte neu auswählen.');
    } else {
        $needsUmwidmung = false;
    }
    if ($needsUmwidmung) {
        $umwidmung = validiere_umwidmung($data['umwidmung'] ?? null);
        $signaturText = umwidmung_signatur($db, $user_id);
        if ($signaturText !== '' && !str_ends_with($umwidmung['grundlage'], $signaturText)) {
            $umwidmung['grundlage'] = trim($umwidmung['grundlage']) . "\n\n" . $signaturText;
        }
        if (array_key_exists('gewicht', $umwidmung)) {
            $gewicht = $umwidmung['gewicht'] === '' ? null : $umwidmung['gewicht'];
        }
    }

    $faktor = (float)($data['faktor'] ?? 1);
    if ($faktor < 1 || $faktor > 3) $faktor = 1.0;

    $positionId = null;
    $lagerLinks = [];
    $warnung = insert_position_by_typ($db, $itemTyp, $menge, (int)$itemId, $tp, $faktor, $patientId, $behandlungId, $positionId, $lagerLinks);
    if ($needsUmwidmung) {
        if (!$positionId) {
            $db->query("ROLLBACK");
            api_fail(500, 'Medikament konnte nicht dokumentiert werden.');
        }
        $db->query_params(
            "INSERT INTO vs_umwidmung (" .
            "behposition_id, patient_id, behandlung_id, medikament_id, indikation, begruendung, " .
            "tierart, gewicht, grundlage, pruefdatum, apothekenliste_text, rechnung_text, beleg_text, wartezeit, user_id, " .
            "medikament, wirkstoff, tierarzt, gewicht_datum) " .
            "VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9,$10,$11,$12,$13,$14,$15,$16,$17,$18,$19)",
            [
                $positionId, $patientId, $behandlungId, $itemId,
                $umwidmung['indikation'] !== '' ? $umwidmung['indikation'] : null,
                $umwidmung['begruendung'] !== '' ? $umwidmung['begruendung'] : null,
                $umwidmung['tierart'] ?? $tierart,
                $gewicht, $umwidmung['grundlage'] !== '' ? $umwidmung['grundlage'] : null,
                $umwidmung['pruefdatum'] !== '' ? $umwidmung['pruefdatum'] : null,
                $umwidmung['apothekenliste_text'] ?? ($art[2] ?? ''), $umwidmung['rechnung_text'] ?? '',
                $umwidmung['beleg_text'] ?? '', $umwidmung['wartezeit'] ?? '', $user_id,
                $med[$tp ? 2 : 1], $art[3] ?? null, $tierarzt,
                (float)$messgewicht > 0 && (float)$gewicht === (float)$messgewicht ? $pruefdatum : null,
            ]
        );
        if ($db->last_error()) {
            $db->query("ROLLBACK");
            api_fail(500, 'Dokumentation konnte nicht gespeichert werden.');
        }
    }
    behandlung_summe($db, $behandlungId);
    if ($db->last_error()) {
        $db->query("ROLLBACK");
        api_fail(500, 'Behandlung konnte nicht aktualisiert werden.');
    }
    $db->query("COMMIT");
    if ($db->last_error()) api_fail(500, 'Position konnte nicht gespeichert werden.');

    echo json_encode(['success' => true, 'warnung' => $warnung, 'lager_links' => array_values($lagerLinks)], JSON_UNESCAPED_UNICODE);
} elseif ($method === 'GET' && $action === 'list') {
    $behandlungId = $_GET['behandlung_id'] ?? null;
    if (!$behandlungId) api_fail(400, 'behandlung_id ist erforderlich');
    ensure_umwidmung_schema($db);

    // netto/brutto/betragmwst sind serverseitig berechnete Werte (siehe
    // berechne_position()) - deshalb nicht in behposition_fields() (das
    // ist die Liste der direkt 1:1 uebernommenen Felder), aber fuer die
    // Listenanzeige zusaetzlich zu den $cols selektiert. brutto kann bei
    // create/update optional als Endpreis-Vorgabe mitgeschickt werden
    // (siehe dortiger Kommentar) - trotzdem kein "editierbares Feld" im
    // Sinne von behposition_fields(), weil es serverseitig immer neu
    // durch berechne_position() validiert/verrechnet wird statt 1:1
    // uebernommen zu werden.
    $cols = array_merge(['behposition_id', 'behandlung_id', 'patient_id'], array_map(fn($n, $d) => field_column($n, $d), array_keys($fields), $fields));
    $displayCols = array_merge($cols, ['netto', 'brutto', 'betragmwst']);
    $db->query_params("SELECT behposition_id, to_json(u) FROM vs_umwidmung u WHERE behandlung_id=$1 AND behposition_id IS NOT NULL", [$behandlungId]);
    $dokumentation = [];
    while ($doc = $db->fetch_row()) $dokumentation[$doc[0]] = json_decode($doc[1], true);
    $db->free_result();
    $db->query_params("SELECT " . implode(',', $displayCols) . " FROM vs_behposition WHERE behandlung_id = $1 ORDER BY behposition_id", [$behandlungId]);
    $result = [];
    while ($row = $db->fetch_row()) {
        $named = array_combine($displayCols, $row);
        $item = row_to_item($named, $named['behposition_id'], $fields);
        $item['netto'] = (float)$named['netto'];
        $item['brutto'] = (float)$named['brutto'];
        $item['betragmwst'] = (float)$named['betragmwst'];
        $item['umwidmung'] = $dokumentation[$named['behposition_id']] ?? null;
        // _version wird aus genau denselben Spalten wie in get()/update()
        // berechnet (ohne die 3 zusaetzlichen Anzeige-Spalten), sonst
        // wuerde der Fingerabdruck nie zum spaeteren Update passen und
        // "Bearbeiten" aus der Liste heraus wuerde immer mit 409
        // fehlschlagen, obwohl sich nichts geaendert hat.
        $item['_version'] = row_version(array_slice($row, 0, count($cols)));
        $result[] = $item;
    }
    $db->free_result();

    $db->query_params("SELECT netto, brutto, betragmwst, offen FROM vs_behandlung WHERE behandlung_id = $1", [$behandlungId]);
    $beh = $db->fetch_row();
    $db->free_result();

    echo json_encode([
        'items' => $result,
        'summe' => [
            'netto' => (float)($beh[0] ?? 0), 'brutto' => (float)($beh[1] ?? 0),
            'betragmwst' => (float)($beh[2] ?? 0), 'offen' => (float)($beh[3] ?? 0),
        ],
    ], JSON_UNESCAPED_UNICODE);
} elseif ($method === 'GET' && $action === 'get' && $id) {
    $cols = array_merge(['behposition_id', 'behandlung_id', 'patient_id'], array_map(fn($n, $d) => field_column($n, $d), array_keys($fields), $fields));
    $db->query_params("SELECT " . implode(',', $cols) . " FROM vs_behposition WHERE behposition_id = $1", [$id]);
    $row = $db->fetch_row();
    if ($db->num_rows() < 1) {
        $db->free_result();
        api_fail(404, 'Position nicht gefunden');
    }
    $named = array_combine($cols, $row);
    $item = row_to_item($named, $named['behposition_id'], $fields);
    $item['_version'] = row_version($row);
    $db->free_result();
    echo json_encode($item, JSON_UNESCAPED_UNICODE);
} elseif ($method === 'POST' && $action === 'create') {
    if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    require_fields($fields, $data);
    $behandlungId = $data['behandlung_id'] ?? null;
    $patientId = $data['patient_id'] ?? null;
    if (!$behandlungId || !$patientId) api_fail(422, 'behandlung_id/patient_id sind erforderlich');
    $db->query_params("SELECT 1 FROM vs_behandlung WHERE behandlung_id = $1 AND patient_id = $2", [$behandlungId, $patientId]);
    $ok = $db->fetch_row();
    $db->free_result();
    if (!$ok) api_fail(422, 'Behandlung gehört nicht zu diesem Patienten');

    $sperr = behposition_sperr_status($db, $behandlungId);
    if ($sperr['gesperrt']) api_fail(422, $sperr['hinweis']);

    $menge = min((float)field_from_request($data['menge'] ?? null, $fields['menge']), 999);
    $mwst = (float)field_from_request($data['mwst'] ?? null, $fields['mwst']);
    $einzelpreis = (float)field_from_request($data['einzelpreis'] ?? null, $fields['einzelpreis']);
    $epreis = (float)field_from_request($data['epreis'] ?? null, $fields['epreis']);
    $typ = field_from_request($data['typ'] ?? null, $fields['typ']);
    // faktor haelt bei typ M/A/I die zweckentfremdete medikament_id/
    // impfung_id ("wegen Bilanzierung", siehe
    // behandlung_position_lib.php) - die ist immer > 3 und darf nie
    // vom Client kommen/geklemmt werden, sonst verliert die Position
    // ihre Bilanz-Rueckverfolgbarkeit. Dieser generische Pfad legt
    // M/A/I ohnehin nie an (die entstehen nur ueber
    // insert_medikament()/insert_impfung() in
    // behandlung_position_lib.php, ueber die Schnellerfassung) - hier
    // trotzdem defensiv auf 1.0 belassen statt einem Client-Wert zu
    // vertrauen.
    if (in_array($typ, ['M', 'A', 'I'], true)) {
        $faktor = 1.0;
    } else {
        // Gleiche Grenzen wie in der Schnellerfassung (all-confirm) -
        // berechne_position() ignoriert den Faktor ohnehin fuer alles
        // ausser typ='L', hier trotzdem schon sauber begrenzt.
        $faktor = (float)field_from_request($data['faktor'] ?? null, $fields['faktor']);
        if ($faktor < 1 || $faktor > 3) $faktor = 1.0;
    }
    $netto = 0.0;
    // Endpreis (Brutto) darf direkt vorgegeben werden statt nur ueber
    // Menge*Einzelpreis zu entstehen - wie im Original (zeige_behposition()
    // in position_functions.php), z.B. beim Verkauf eines angebrochenen
    // Medikamenten-Rests, wo der ausgehandelte Endpreis nicht mehr
    // menge*Packungspreis entspricht. berechne_position() rechnet dann
    // rueckwaerts (Netto/Einzelpreis werden daraus abgeleitet, siehe
    // behandlung_position_lib.php) - 0/nicht angegeben verhaelt sich wie
    // bisher (normale Vorwaertsrechnung aus Einzelpreis*Menge).
    $brutto = (float)($data['brutto'] ?? 0);
    $betragmwst = 0.0;
    berechne_position($menge, $mwst, $einzelpreis, $netto, $brutto, $betragmwst, $typ, $faktor, $epreis);

    $bezeichnung = field_from_request($data['bezeichnung'] ?? null, $fields['bezeichnung']);
    if (in_array($typ, ['M', 'A', 'I'], true) && trim((string)$bezeichnung) === '') {
        api_fail(422, 'Medikamente und Impfstoffe ohne Bezeichnung dürfen nicht eingefügt werden.');
    }
    $rechbezeichnung = field_from_request($data['rechbezeichnung'] ?? null, $fields['rechbezeichnung']);
    if ($rechbezeichnung === '') $rechbezeichnung = $bezeichnung;

    $db->query_params(
        "INSERT INTO vs_behposition (patient_id,behandlung_id,typ,menge,faktor,ziffer,bezeichnung,rechbezeichnung,einzelpreis,mwst,netto,brutto,betragmwst,epreis) " .
        "VALUES ($1,$2,$3,$4,$5,NULL,$6,$7,$8,$9,$10,$11,$12,$13) RETURNING behposition_id",
        [$patientId, $behandlungId, $typ, $menge, $faktor, $bezeichnung, $rechbezeichnung, $einzelpreis, $mwst, $netto, $brutto, $betragmwst, $epreis]
    );
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row) api_fail(500, 'Anlegen fehlgeschlagen');

    behandlung_summe($db, $behandlungId);

    http_response_code(201);
    echo json_encode(['id' => (int)$row[0], 'success' => true]);
} elseif ($method === 'PUT' && $action === 'update' && $id) {
    if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    require_fields($fields, $data);

    $cols = array_merge(['behposition_id', 'behandlung_id', 'patient_id'], array_map(fn($n, $d) => field_column($n, $d), array_keys($fields), $fields));
    $db->query_params("SELECT " . implode(',', $cols) . " FROM vs_behposition WHERE behposition_id = $1", [$id]);
    $current = $db->fetch_row();
    if ($db->num_rows() < 1) {
        $db->free_result();
        api_fail(404, 'Position nicht gefunden');
    }
    $behandlungId = $current[array_search('behandlung_id', $cols)];
    $db->free_result();
    if (($data['_version'] ?? null) !== row_version($current)) {
        api_fail(409, 'Der Datensatz wurde zwischenzeitlich von jemand anderem geändert. Bitte neu laden.');
    }

    $sperr = behposition_sperr_status($db, $behandlungId);
    if ($sperr['gesperrt']) api_fail(422, $sperr['hinweis']);

    $menge = min((float)field_from_request($data['menge'] ?? null, $fields['menge']), 999);
    $mwst = (float)field_from_request($data['mwst'] ?? null, $fields['mwst']);
    $einzelpreis = (float)field_from_request($data['einzelpreis'] ?? null, $fields['einzelpreis']);
    $epreis = (float)field_from_request($data['epreis'] ?? null, $fields['epreis']);
    $typ = field_from_request($data['typ'] ?? null, $fields['typ']);
    $alterTyp = $current[array_search('typ', $cols)];
    if ($alterTyp !== $typ && in_array($alterTyp, ['M','A'], true)) {
        ensure_umwidmung_schema($db);
        $db->query_params("SELECT 1 FROM vs_umwidmung WHERE behposition_id=$1", [$id]);
        if ($db->fetch_row()) api_fail(422, 'Der Typ einer dokumentierten Position kann nicht geändert werden.');
        $db->free_result();
    }
    // Siehe Kommentar bei behposition/create: faktor haelt bei typ
    // M/A/I die zweckentfremdete medikament_id/impfung_id - beim
    // Bearbeiten NIE vom Client uebernehmen (das Formular zeigt das
    // Feld fuer diese Typen ohnehin nicht an, siehe
    // karteikarte.php), sonst geht die Bilanz-
    // Rueckverfolgbarkeit dieser Position verloren. Unveraendert aus
    // dem bereits geladenen Bestand ($current) uebernehmen.
    if (in_array($typ, ['M', 'A', 'I'], true)) {
        $faktor = (float)$current[array_search('faktor', $cols)];
    } else {
        $faktor = (float)field_from_request($data['faktor'] ?? null, $fields['faktor']);
        if ($faktor < 1 || $faktor > 3) $faktor = 1.0;

        // berechne_position() ueberschreibt $einzelpreis IMMER mit
        // einzelpreis*faktor, unabhaengig davon ob sich der Faktor
        // beim Speichern aendert - gespeichert (und damit vom
        // Formular beim Bearbeiten wieder geladen) ist aber schon der
        // MIT dem alten Faktor verrechnete Preis. Der alte Faktor
        // muss deshalb vor JEDEM Aufruf von berechne_position()
        // herausgerechnet werden, nicht nur wenn sich der Faktor
        // aendert - sonst kumuliert sich der Faktor bei unveraendert
        // uebernommenem Faktor bei jedem Speichern erneut (1,2-fach
        // bliebe beim Bearbeiten stehen, wuerde aber bei jedem Save
        // erneut mit 1,2 multipliziert: Basis*1,2*1,2 statt Basis*1,2
        // - Kundenmeldung 2026-08-12). Vorherige Fassung rechnete nur
        // bei tatsaechlicher Faktoraenderung zurueck (2.0->3.0 ergaebe
        // sonst Basis*2*3 statt Basis*3, siehe Nutzer-Hinweis
        // 2026-08-06 "aendert das Programm den Preis nicht mit") -
        // das war zwar fuer DIESEN Fall richtig, deckte aber den
        // Fall "Faktor bleibt gleich" nicht ab.
        $oldFaktor = (float)$current[array_search('faktor', $cols)];
        if ($typ === 'L' && $oldFaktor > 0) {
            $einzelpreis = $einzelpreis / $oldFaktor;
        }
    }
    $netto = 0.0;
    // Endpreis (Brutto) darf direkt vorgegeben werden - siehe Kommentar
    // bei behposition/create oben.
    $brutto = (float)($data['brutto'] ?? 0);
    $betragmwst = 0.0;
    berechne_position($menge, $mwst, $einzelpreis, $netto, $brutto, $betragmwst, $typ, $faktor, $epreis);

    $bezeichnung = field_from_request($data['bezeichnung'] ?? null, $fields['bezeichnung']);
    if (in_array($typ, ['M', 'A', 'I'], true) && trim((string)$bezeichnung) === '') {
        api_fail(422, 'Medikamente und Impfstoffe ohne Bezeichnung dürfen nicht eingefügt oder geändert werden.');
    }
    $rechbezeichnung = field_from_request($data['rechbezeichnung'] ?? null, $fields['rechbezeichnung']);
    if ($rechbezeichnung === '') $rechbezeichnung = $bezeichnung;

    $db->query_params(
        "UPDATE vs_behposition SET typ=$1, menge=$2, faktor=$3, bezeichnung=$4, rechbezeichnung=$5, einzelpreis=$6, mwst=$7, netto=$8, brutto=$9, betragmwst=$10, epreis=$11 " .
        "WHERE behposition_id = $12",
        [$typ, $menge, $faktor, $bezeichnung, $rechbezeichnung, $einzelpreis, $mwst, $netto, $brutto, $betragmwst, $epreis, $id]
    );
    $db->free_result();

    behandlung_summe($db, $behandlungId);

    echo json_encode(['success' => true, 'id' => (int)$id]);
} elseif ($method === 'DELETE' && $action === 'delete' && $id) {
    if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
    ensure_umwidmung_schema($db);
    $db->query("BEGIN");
    $db->query_params("SELECT set_config('vetsoft.benutzer_id', $1, true)", [$user_id]);
    $db->query_params("SELECT behandlung_id FROM vs_behposition WHERE behposition_id = $1 FOR UPDATE", [$id]);
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row) api_fail(404, 'Position nicht gefunden');
    $behandlungId = $row[0];

    // Wie im Original (show_behposition() in position_functions.php):
    // sobald die zugehoerige Behandlung eine Rechnung hat ODER bereits
    // gebuchte Zahlungen zu ihr vorliegen, duerfen Positionen weder
    // hinzugefuegt noch geaendert noch geloescht werden - sonst wuerde
    // sich die bereits abgerechnete/gebuchte Summe nachtraeglich
    // veraendern. Im Original (a_karte_del_behposition in kartei.php)
    // fehlt diese Pruefung beim Loeschen komplett - hier bewusst
    // ergaenzt (behposition_sperr_status()).
    $sperr = behposition_sperr_status($db, $behandlungId);
    if ($sperr['gesperrt']) api_fail(422, $sperr['hinweis']);

    $db->query("SELECT to_regclass('vs_humanrezept')");
    $rezeptarchiv = $db->fetch_row()[0] ?? null;
    $db->free_result();
    if ($rezeptarchiv !== null) {
        $db->query_params("SELECT rezeptnummer FROM vs_humanrezept WHERE behposition_id=$1 ORDER BY rezeptnummer", [$id]);
        $nummern = [];
        while ($rezept = $db->fetch_row()) {
            $nummern[] = $rezept[0];
        }
        $db->free_result();
        if ($nummern) {
            $verweis = count($nummern) === 1 ? 'Rezept Nr. '.$nummern[0] : 'den Rezepten Nr. '.implode(', ', $nummern);
            api_fail(409, 'Diese Position ist mit '.$verweis.' verknüpft und kann deshalb nicht gelöscht werden.');
        }
    }

    $db->query_params("DELETE FROM vs_behposition WHERE behposition_id = $1", [$id]);
    $db->free_result();

    behandlung_summe($db, $behandlungId);

    if (pg_transaction_status($db->link) !== PGSQL_TRANSACTION_INTRANS) {
        $db->query("ROLLBACK");
        api_fail(500, 'Löschen fehlgeschlagen.');
    }
    $db->query("COMMIT");
    if (!$db->result) api_fail(500, 'Löschen konnte nicht bestätigt werden.');
    echo json_encode(['success' => true, 'id' => (int)$id]);
} else {
    api_fail(400, 'Ungültige Anfrage');
}
