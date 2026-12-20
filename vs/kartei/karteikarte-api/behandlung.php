<?php
// Modul "behandlung" der Karteikarte-API (action=behandlung/...), eingebunden von
// ../karteikarte-api.php. Login, Routing und Fehlerbehandlung liegen dort;
// $db, $perm, $user_id, $method, $action und $id kommen von dort.
if (!defined('KARTEI26_API')) { http_response_code(404); exit; }

// ========== BEHANDLUNG ==========

$fields = behandlung_fields();

if ($method === 'GET' && $action === 'list') {
    $patientId = $_GET['patient_id'] ?? null;
    if (!$patientId) api_fail(400, 'patient_id ist erforderlich');

    $db->query_params(
        // *_anzahl: fuer die Marker-Icons in der Sidebar und an den
        // Tabs Dokumente/Roentgen/Labor (Behandlungen mit Anhaengen
        // auf einen Blick erkennbar). Alle drei Tabellen haben einen
        // Index auf behandlung_id (vs_laborus seit
        // tools/sql/2026-11-16_laborus_behandlung_id_index.sql).
        "SELECT b.behandlung_id, b.datum, b.diagnose, b.text, b.tierarzt, b.abgeschlossen, b.netto, b.epreis, " .
        "(SELECT count(*) FROM vs_roentgen r WHERE r.behandlung_id = b.behandlung_id) AS roentgen_anzahl, " .
        "(SELECT count(*) FROM vs_behdoc d WHERE d.behandlung_id = b.behandlung_id) AS dokumente_anzahl, " .
        "(SELECT count(*) FROM vs_laborus l WHERE l.behandlung_id = b.behandlung_id) AS labor_anzahl " .
        "FROM vs_behandlung b WHERE b.patient_id = $1 ORDER BY b.datum DESC, b.behandlung_id DESC",
        [$patientId]
    );
    $result = [];
    while ($row = $db->fetch_row()) {
        // Kosten-Ampel (behandlung_bwa.php-Link) wie im Original
        // (position_functions.php behandlungleiste()/behandlung_functions.php
        // behandlung_list(): epreis/netto*100 gegen kosten_green/
        // kosten_yellow aus vs_config) - nur berechnen, wenn das Recht
        // dafuer besteht und netto>0 (sonst Original-Verhalten: kein Icon).
        // Kategorie statt Rohwert, damit die Schwellwerte nicht auch noch
        // ans Frontend durchgereicht werden muessen.
        $kostenAmpel = null;
        $kostenProzent = null;
        if ($perm['can_view_abrechnung'] && (float)($row[6] ?? 0) > 0) {
            $kostenProzent = round((float)($row[7] ?? 0) / (float)$row[6] * 100, 2);
            if ($kostenProzent < (float)kosten_green) {
                $kostenAmpel = 'gruen';
            } elseif ($kostenProzent <= (float)kosten_yellow) {
                $kostenAmpel = 'gelb';
            } else {
                $kostenAmpel = 'rot';
            }
        }
        $result[] = [
            'id' => (int)$row[0],
            // Nur Anzeige (kein <input type="date"> gebunden), deshalb
            // deutsches Format wie sonst in der App ueblich, nicht ISO.
            'datum' => $row[1] ?? '',
            'diagnose' => $row[2] ?? '',
            'text' => mb_substr((string)($row[3] ?? ''), 0, 140),
            'tierarzt' => $row[4] ?? '',
            'abgeschlossen' => $row[5] === '1',
            'kosten_ampel' => $kostenAmpel,
            'kosten_prozent' => $kostenProzent,
            'roentgen_anzahl' => (int)($row[8] ?? 0),
            'dokumente_anzahl' => (int)($row[9] ?? 0),
            'labor_anzahl' => (int)($row[10] ?? 0),
        ];
    }
    $db->free_result();
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
} elseif ($method === 'GET' && $action === 'get' && $id) {
    $cols = array_merge(['behandlung_id', 'patient_id'], array_map(fn($n, $d) => field_column($n, $d), array_keys($fields), $fields));
    $db->query_params("SELECT " . implode(',', $cols) . " FROM vs_behandlung WHERE behandlung_id = $1", [$id]);
    $row = $db->fetch_row();
    if ($db->num_rows() < 1) {
        $db->free_result();
        api_fail(404, 'Behandlung nicht gefunden');
    }
    $named = array_combine($cols, $row);
    $item = row_to_item($named, $named['behandlung_id'], $fields);
    $item['patient_id'] = (int)$named['patient_id'];
    $item['_version'] = row_version($row);
    $db->free_result();
    $item = array_merge($item, behandlung_loesch_status($db, $id));
    $posStatus = behposition_sperr_status($db, $id);
    $item['positionen_gesperrt'] = $posStatus['gesperrt'];
    $item['positionen_hinweis'] = $posStatus['hinweis'];

    // Nur fuer die read-only Behandlungsleiste (wie behandlungleiste()
    // in position_functions.php) - bewusst nicht Teil von
    // behandlung_fields(), da diese Abrechnungsfelder weiterhin
    // ausschliesslich von Leistungen/Rechnung gepflegt werden.
    // rechnung_id wird hier nur fuer die "Rechnung"/"Bezahlen"-Links
    // gebraucht (rechnung_id>0 wie im Original, schliesst das
    // Einzelrechnung/Quittung-Sentinel -1000 aus).
    $db->query_params("SELECT brutto, offen, rechnung_id FROM vs_behandlung WHERE behandlung_id = $1", [$id]);
    $summe = $db->fetch_row();
    $db->free_result();
    $item['brutto'] = (float)($summe[0] ?? 0);
    $item['offen'] = (float)($summe[1] ?? 0);
    $item['rechnung_id'] = ((int)($summe[2] ?? 0)) > 0 ? (int)$summe[2] : null;

    echo json_encode($item, JSON_UNESCAPED_UNICODE);
} elseif ($method === 'POST' && $action === 'create') {
    if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    require_fields($fields, $data);
    $patientId = $data['patient_id'] ?? null;
    if (!$patientId) api_fail(422, 'patient_id ist erforderlich');

    $cols = ['patient_id'];
    $values = [$patientId];
    foreach ($fields as $name => $def) {
        $cols[] = field_column($name, $def);
        $values[] = cap_gewicht($name, field_from_request($data[$name] ?? null, $def));
    }
    $placeholders = array_map(fn($i) => '$' . ($i + 1), array_keys($cols));
    $db->query_params(
        "INSERT INTO vs_behandlung (" . implode(',', $cols) . ") VALUES (" . implode(',', $placeholders) . ") RETURNING behandlung_id",
        $values
    );
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row) api_fail(500, 'Anlegen fehlgeschlagen');
    $newId = (int)$row[0];

    sync_patient_besitzer_besuch($db, $patientId, $data['datum'] ?? null);

    http_response_code(201);
    echo json_encode(['id' => $newId, 'success' => true]);
} elseif ($method === 'PUT' && $action === 'update' && $id) {
    if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    require_fields($fields, $data);

    $cols = array_merge(['behandlung_id', 'patient_id'], array_map(fn($n, $d) => field_column($n, $d), array_keys($fields), $fields));
    $db->query_params("SELECT " . implode(',', $cols) . " FROM vs_behandlung WHERE behandlung_id = $1", [$id]);
    $current = $db->fetch_row();
    if ($db->num_rows() < 1) {
        $db->free_result();
        api_fail(404, 'Behandlung nicht gefunden');
    }
    $patientId = $current[1];
    $db->free_result();
    if (($data['_version'] ?? null) !== row_version($current)) {
        api_fail(409, 'Der Datensatz wurde zwischenzeitlich von jemand anderem geändert. Bitte neu laden.');
    }

    $sets = [];
    $values = [];
    $i = 1;
    foreach ($fields as $name => $def) {
        $sets[] = field_column($name, $def) . " = \$$i";
        $values[] = cap_gewicht($name, field_from_request($data[$name] ?? null, $def));
        $i++;
    }
    $values[] = $id;
    $db->query_params("UPDATE vs_behandlung SET " . implode(',', $sets) . " WHERE behandlung_id = \$$i", $values);
    $db->free_result();

    sync_patient_besitzer_besuch($db, $patientId, $data['datum'] ?? null);

    echo json_encode(['success' => true, 'id' => (int)$id]);
} elseif ($method === 'DELETE' && $action === 'delete' && $id) {
    if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
    ensure_umwidmung_schema($db);
    $db->query("BEGIN");
    $db->query_params("SELECT set_config('vetsoft.benutzer_id', $1, true)", [$user_id]);
    $db->query_params("SELECT patient_id FROM vs_behandlung WHERE behandlung_id = $1 FOR UPDATE", [$id]);
    $treatment = $db->fetch_row();
    $db->free_result();
    if (!$treatment) api_fail(404, 'Behandlung nicht gefunden');
    $patientId = (int)$treatment[0];

    // Dieselbe Pruefung wie in behandlung/get (behandlung_loesch_status())
    // - dort steuert sie, ob das Frontend den Papierkorb ueberhaupt
    // erst anzeigt; hier wird sie zusaetzlich tatsaechlich durchgesetzt
    // (Server-Autoritaet bleibt bestehen, falls sich der Stand
    // zwischen Anzeige und Klick geaendert hat).
    $status = behandlung_loesch_status($db, $id);
    if (!$status['kann_loeschen']) {
        api_fail(422, 'Kann nicht gelöscht werden: ' . $status['loesch_hinweis'] . '.');
    }

    $db->query_params("DELETE FROM vs_behandlung WHERE behandlung_id = $1", [$id]);
    $db->free_result();
    patient_gewicht_recalculate($db, $patientId);
    if (pg_transaction_status($db->link) !== PGSQL_TRANSACTION_INTRANS) {
        $db->query("ROLLBACK");
        api_fail(500, 'Löschen fehlgeschlagen.');
    }
    $db->query("COMMIT");
    if (!$db->result) api_fail(500, 'Löschen konnte nicht bestätigt werden.');
    echo json_encode(['success' => true, 'id' => (int)$id]);
} elseif ($method === 'POST' && $action === 'copy' && $id) {
    if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');

    ensure_umwidmung_schema($db);
    $db->query("BEGIN ISOLATION LEVEL REPEATABLE READ");
    if (!$db->result) api_fail(500, 'Kopieren konnte nicht gestartet werden.');
    $db->query_params("SELECT 1 FROM vs_behposition p
        LEFT JOIN vs_umwidmung u ON u.behposition_id=p.behposition_id
        LEFT JOIN vs_medikament m ON m.medikament_id=p.faktor
        LEFT JOIN vs_med_typ t ON t.med_typ_id=m.med_typ_id
        WHERE p.behandlung_id=$1 AND p.typ IN ('M','A')
        AND (u.behposition_id IS NOT NULL OR t.humanarzneimittel='1' OR t.zulassung ILIKE '%Mensch%') LIMIT 1", [$id]);
    if ($db->fetch_row()) api_fail(422, 'Diese Behandlung enthält Humanarzneimittel. Bitte neu anlegen und die Umwidmung erneut prüfen.');
    $db->free_result();

    $db->query_params("SELECT 1 FROM vs_behposition p
        LEFT JOIN vs_medikament m ON p.typ IN ('M','A') AND m.medikament_id=p.faktor
        LEFT JOIN vs_impfung i ON p.typ='I' AND i.impfung_id=p.faktor
        WHERE p.behandlung_id=$1 AND (
            (p.typ IN ('M','A') AND (m.verfuegbar IS DISTINCT FROM '1'
                OR btrim(coalesce(CASE WHEN p.ziffer='1' THEN m.t_bezeichnung ELSE m.bezeichnung END,''))=''))
            OR (p.typ='I' AND (i.verfuegbar IS DISTINCT FROM '1' OR btrim(coalesce(i.bezeichnung,''))=''))
        ) LIMIT 1", [$id]);
    if ($db->fetch_row()) api_fail(422, 'Kopie enthält nicht verfügbare Medikamente oder Impfstoffe. Bitte Stammdaten prüfen.');
    $db->free_result();

    $behCols = ['patient_id', 'diagnose', 'text', 'tierarzt', 'wiederbestellt', 'netto', 'brutto',
        'brutto_a', 'offen', 'abgeschlossen', 'brutto_b', 'old_id', 'brutto_abgabemed', 'betragmwst',
        'apotheke', 'user_id', 'epreis'];
    $db->query_params("SELECT " . implode(',', $behCols) . " FROM vs_behandlung WHERE behandlung_id = $1", [$id]);
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row) api_fail(404, 'Behandlung nicht gefunden');
    $orig = array_combine($behCols, $row);

    // Wie im Original (a_karte_copy_behandlung in kartei.php): neues
    // Datum (heute), Text mit " --Kopie!"-Suffix, rechnung_id/
    // rechnung_neu zurueckgesetzt, bezahlt zurueckgesetzt - alles
    // andere (inkl. Kontrolltermin/Betraege) 1:1 uebernommen. Eine
    // Abweichung vom Original bewusst korrigiert: dort wurde "offen"
    // versehentlich mit dem Wert von "brutto" ueberschrieben
    // (Copy-Paste-Fehler in der rohen VALUES-Liste) - hier wird der
    // tatsaechliche "offen"-Wert kopiert.
    $insertCols = ['patient_id', 'rechnung_id', 'datum', 'diagnose', 'text', 'tierarzt', 'wiederbestellt',
        'bezahlt', 'netto', 'brutto', 'brutto_a', 'offen', 'abgeschlossen', 'brutto_b', 'old_id',
        'brutto_abgabemed', 'betragmwst', 'apotheke', 'user_id', 'pat_gewicht', 'epreis', 'rechnung_neu'];
    $insertValues = [
        $orig['patient_id'], null, date('Y-m-d'), $orig['diagnose'], ($orig['text'] ?? '') . ' --Kopie!',
        $orig['tierarzt'], $orig['wiederbestellt'], 0, $orig['netto'], $orig['brutto'], $orig['brutto_a'],
        $orig['offen'], $orig['abgeschlossen'], $orig['brutto_b'], $orig['old_id'], $orig['brutto_abgabemed'],
        $orig['betragmwst'], $orig['apotheke'], $orig['user_id'], 0, $orig['epreis'], null,
    ];
    $placeholders = array_map(fn($i) => '$' . ($i + 1), array_keys($insertCols));
    $db->query_params(
        "INSERT INTO vs_behandlung (" . implode(',', $insertCols) . ") VALUES (" . implode(',', $placeholders) . ") RETURNING behandlung_id",
        $insertValues
    );
    $newRow = $db->fetch_row();
    $db->free_result();
    if (!$newRow) api_fail(500, 'Kopieren fehlgeschlagen');
    $newBehandlungId = (int)$newRow[0];

    $posCols = ['patient_id', 'typ', 'menge', 'faktor', 'ziffer', 'bezeichnung', 'einzelpreis', 'mwst',
        'netto', 'brutto', 'betragmwst', 'user_id', 'epreis'];
    $db->query_params("SELECT " . implode(',', $posCols) . " FROM vs_behposition WHERE behandlung_id = $1 ORDER BY behposition_id", [$id]);
    $posRows = [];
    while ($posRow = $db->fetch_row()) $posRows[] = $posRow;
    $db->free_result();
    foreach ($posRows as $posRow) {
        $pos = array_combine($posCols, $posRow);
        // bezahlt_id und rechbezeichnung werden NICHT uebernommen (wie im
        // Original) - die Kopie ist von der alten Zahlungsgruppierung/
        // individuellen Rechnungstext-Anpassung geloest.
        $db->query_params(
            "INSERT INTO vs_behposition (patient_id,behandlung_id,typ,menge,faktor,ziffer,bezeichnung,einzelpreis,mwst,netto,brutto,betragmwst,bezahlt_id,user_id,rechbezeichnung,epreis) " .
            "VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9,$10,$11,$12,null,$13,null,$14)",
            [$pos['patient_id'], $newBehandlungId, $pos['typ'], $pos['menge'], $pos['faktor'], $pos['ziffer'],
                $pos['bezeichnung'], $pos['einzelpreis'], $pos['mwst'], $pos['netto'], $pos['brutto'],
                $pos['betragmwst'], $pos['user_id'], $pos['epreis']]
        );
        $db->free_result();
    }

    if (pg_transaction_status($db->link) !== PGSQL_TRANSACTION_INTRANS) {
        $db->query("ROLLBACK");
        api_fail(500, 'Behandlung konnte nicht vollständig kopiert werden.');
    }
    $db->query("COMMIT");
    if (!$db->result) api_fail(500, 'Kopieren fehlgeschlagen.');

    http_response_code(201);
    echo json_encode(['success' => true, 'id' => $newBehandlungId]);
} elseif ($method === 'GET' && $action === 'merge-textbaustein') {
    $textbausteinId = $_GET['textbaustein_id'] ?? null;
    $besitzerId = $_GET['besitzer_id'] ?? null;
    $patientId = $_GET['patient_id'] ?? null;
    $behandlungId = $_GET['behandlung_id'] ?? null;
    if (!$textbausteinId) api_fail(400, 'textbaustein_id ist erforderlich');

    $db->query_params("SELECT text FROM vs_textbaustein WHERE textbaustein_id = $1", [$textbausteinId]);
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row) api_fail(404, 'Textbaustein nicht gefunden');

    echo json_encode(['text' => merge_placeholders($db, $besitzerId, $patientId, $behandlungId, $row[0] ?? '')], JSON_UNESCAPED_UNICODE);
} else {
    api_fail(400, 'Ungültige Anfrage');
}
