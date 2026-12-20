<?php
// Modul "behposition" der Karteikarte-API (action=behposition/...), eingebunden von
// ../karteikarte-api.php. Login, Routing und Fehlerbehandlung liegen dort;
// $db, $perm, $user_id, $method, $action und $id kommen von dort.
if (!defined('KARTEI26_API')) { http_response_code(404); exit; }

// ========== BEHPOSITION (Leistungen, nur manueller Eintragspfad) ==========

$fields = behposition_fields();

if ($method === 'GET' && $action === 'all-search') {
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
    if ($storedTyp === 'S') {
        $whereSql = "kurz LIKE $1";
        $params = [$parsed['suchtext'] . '%'];
    } else {
        $words = preg_split('/\s+/', trim($parsed['suchtext']), -1, PREG_SPLIT_NO_EMPTY);
        $clauses = [];
        $params = [];
        foreach ($words as $i => $word) {
            $clauses[] = 'bezeichnung LIKE $' . ($i + 1);
            $params[] = '%' . $word . '%';
        }
        $whereSql = implode(' AND ', $clauses);
        if (in_array($storedTyp, ['M', 'A', 'I'], true)) {
            $whereSql .= " AND verfuegbar = '1'";
            if (in_array($storedTyp, ['M', 'A', 'I'], true)) {
                $whereSql .= " AND bezeichnung IS NOT NULL AND btrim(bezeichnung) <> ''";
            }
        }
    }
    $db->query_params("SELECT $idCol, bezeichnung FROM $table WHERE $whereSql ORDER BY bezeichnung LIMIT 30", $params);
    $items = [];
    while ($row = $db->fetch_row()) {
        $items[] = ['id' => (int)$row[0], 'bezeichnung' => $row[1]];
    }
    $db->free_result();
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
    $preview = build_all_preview($db, $itemTyp, $tp, $itemId, $menge, $faktor);
    if ($preview === null) api_fail(404, 'Eintrag nicht gefunden');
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
    $db->query_params("SELECT 1 FROM vs_behandlung WHERE behandlung_id = $1 AND patient_id = $2", [$behandlungId, $patientId]);
    $ok = $db->fetch_row();
    $db->free_result();
    if (!$ok) api_fail(422, 'Behandlung gehört nicht zu diesem Patienten');

    $sperr = behposition_sperr_status($db, $behandlungId);
    if ($sperr['gesperrt']) api_fail(422, $sperr['hinweis']);

    $faktor = (float)($data['faktor'] ?? 1);
    if ($faktor < 1 || $faktor > 3) $faktor = 1.0;

    $db->query("BEGIN");
    $warnung = insert_position_by_typ($db, $itemTyp, $menge, (int)$itemId, $tp, $faktor, $patientId, $behandlungId);
    behandlung_summe($db, $behandlungId);
    $db->query("COMMIT");

    echo json_encode(['success' => true, 'warnung' => $warnung], JSON_UNESCAPED_UNICODE);
} elseif ($method === 'GET' && $action === 'list') {
    $behandlungId = $_GET['behandlung_id'] ?? null;
    if (!$behandlungId) api_fail(400, 'behandlung_id ist erforderlich');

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
    $db->query_params("SELECT " . implode(',', $displayCols) . " FROM vs_behposition WHERE behandlung_id = $1 ORDER BY behposition_id", [$behandlungId]);
    $result = [];
    while ($row = $db->fetch_row()) {
        $named = array_combine($displayCols, $row);
        $item = row_to_item($named, $named['behposition_id'], $fields);
        $item['netto'] = (float)$named['netto'];
        $item['brutto'] = (float)$named['brutto'];
        $item['betragmwst'] = (float)$named['betragmwst'];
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
    $db->query_params("SELECT behandlung_id FROM vs_behposition WHERE behposition_id = $1", [$id]);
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

    $db->query_params("DELETE FROM vs_behposition WHERE behposition_id = $1", [$id]);
    $db->free_result();

    behandlung_summe($db, $behandlungId);

    echo json_encode(['success' => true, 'id' => (int)$id]);
} else {
    api_fail(400, 'Ungültige Anfrage');
}
