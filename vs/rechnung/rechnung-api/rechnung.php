<?php
// Modul "rechnung" der Rechnung-API (action=rechnung/...), eingebunden von
// ../rechnung-api.php. Login, Routing und Fehlerbehandlung liegen dort;
// $db, $perm, $method, $action, $id und $rechnungCols kommen von dort.
if (!defined('RECHNUNG26_API')) { http_response_code(404); exit; }

$fields = rechnung_fields();

if ($method === 'GET' && $action === 'list') {
    $filter = $_GET['filter'] ?? 'alle';
    $besitzerId = $_GET['besitzer_id'] ?? null;

    $where = [];
    $params = [];
    $i = 1;
    if ($besitzerId) {
        $where[] = "besitzer_id = \$$i";
        $params[] = $besitzerId;
        $i++;
    }
    if ($filter === 'unbezahlt') {
        $where[] = "offen > 0 AND storno_aktiv != '1'";
    } elseif ($filter === 'bezahlt') {
        $where[] = "offen <= 0 AND storno_aktiv != '1'";
    } elseif ($filter === 'ueberfaellig') {
        $where[] = "offen > 0 AND zahlfrist < CURRENT_DATE AND storno_aktiv != '1'";
    } elseif ($filter === 'storno') {
        $where[] = "storno_aktiv = '1'";
    }
    $von = $_GET['von'] ?? '';
    $bis = $_GET['bis'] ?? '';
    foreach (['>=' => $von, '<=' => $bis] as $operator => $datum) {
        if ($datum === '') continue;
        if (!is_string($datum) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $datum, $teile)
            || !checkdate((int)$teile[2], (int)$teile[3], (int)$teile[1])) {
            api_fail(400, 'Ungültiges Rechnungsdatum');
        }
        $where[] = "rechnungdatum $operator \$$i";
        $params[] = $datum;
        $i++;
    }
    if ($bis !== '' && $von > $bis) {
        api_fail(400, 'Das Enddatum liegt vor dem Startdatum.');
    }
    $suche = trim((string)($_GET['suche'] ?? ''));
    if ($suche !== '') {
        $where[] = "strpos(lower(concat_ws(' ', rechnungnummer, vorname, name)), lower(\$$i)) > 0";
        $params[] = $suche;
    }

    $sql = "SELECT rechnung_id, rechnungnummer, rechnungdatum, besitzer_id, name, vorname, " .
        "COALESCE(offen, 0) AS offen, COALESCE(brutto, 0) AS brutto, zahlfrist, storno_aktiv " .
        "FROM vs_v_rechnung" .
        (count($where) ? " WHERE " . implode(' AND ', $where) : '') .
        " ORDER BY rechnung_id DESC";
    // Ohne Seitenparameter bleibt die API für bestehende Aufrufer unverändert.
    if (isset($_GET['seite'])) {
        $params[] = (max(1, (int)$_GET['seite']) - 1) * 50;
        $sql .= ' LIMIT 51 OFFSET $' . count($params);
    }
    $db->query_params($sql, $params);
    $result = [];
    while ($row = $db->fetch_row()) {
        $result[] = [
            'id' => (int)$row[0],
            'rechnungnummer' => $row[1] ?? '',
            'rechnungdatum' => field_to_json($row[2], ['type' => 'date']),
            'besitzer_id' => (int)$row[3],
            'besitzer_name' => trim(($row[5] ?? '') . ' ' . ($row[4] ?? '')),
            'offen' => (float)$row[6],
            'brutto' => (float)$row[7],
            'zahlfrist' => field_to_json($row[8], ['type' => 'date']),
            'storno_aktiv' => ($row[9] ?? '0') === '1',
        ];
    }
    $db->free_result();
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
} elseif ($method === 'GET' && $action === 'get' && $id) {
    $db->query_params("SELECT " . implode(',', $rechnungCols) . " FROM vs_rechnung WHERE rechnung_id = $1", [$id]);
    $row = $db->fetch_row();
    if ($db->num_rows() < 1) {
        $db->free_result();
        api_fail(404, 'Rechnung nicht gefunden');
    }
    $item = rechnung_row_to_item($row, $rechnungCols);
    $db->free_result();

    $db->query_params(
        "SELECT b.name, b.vorname, COALESCE(v.brutto,0), COALESCE(v.netto,0), COALESCE(v.offen,0), COALESCE(v.bezahlt,0) " .
        "FROM vs_besitzer b, vs_v_rechnung v WHERE v.rechnung_id = $1 AND v.besitzer_id = b.besitzer_id",
        [$id]
    );
    $extra = $db->fetch_row();
    $db->free_result();
    $item['besitzer_name'] = trim(($extra[1] ?? '') . ' ' . ($extra[0] ?? ''));
    $item['brutto'] = (float)($extra[2] ?? 0);
    $item['netto'] = (float)($extra[3] ?? 0);
    $item['offen'] = (float)($extra[4] ?? 0);
    $item['bezahlt'] = (float)($extra[5] ?? 0);

    $posStatus = rechnung_position_sperr_status($db, $id);
    $item['positionen_gesperrt'] = $posStatus['gesperrt'];
    $item['positionen_hinweis'] = $posStatus['hinweis'];
    $zahlung = rechnung_zahlung_service($db);
    $item = array_merge($item, $zahlung->stornoStatus($id, $item['rechnungnummer'], $item['storno_aktiv'] ? '1' : '0'));
    $item = array_merge($item, $zahlung->ausbuchStatus($id, $item['rechnungnummer'], $item['storno_aktiv'] ? '1' : '0'));
    $item['ausgebucht'] = $zahlung->ausgebucht($id);
    $item['ausbuchungen'] = [];
    if ($item['ausgebucht'] > 0) {
        $db->query_params(
            "SELECT to_char(datum, 'YYYY-MM-DD'), SUM(betrag), grund FROM vs_ausbuchung WHERE rechnung_id = $1 GROUP BY 1, 3 ORDER BY 1",
            [$id]
        );
        while ($row = $db->fetch_row()) {
            $item['ausbuchungen'][] = ['datum' => $row[0], 'betrag' => round((float)$row[1], 2), 'grund' => $row[2]];
        }
        $db->free_result();
    }

    // Fuer den "Zur Karteikarte"-Link im Kopf (siehe rechnung.php):
    // wie in der Klassik ("Zur Karteikarte des Patienten wechseln")
    // direkt zum Patienten springen statt nur zum Besitzer, WENN die
    // Rechnung eindeutig genau einen Patienten betrifft (der
    // Normalfall) - bei einer Sammelrechnung ueber mehrere Tiere
    // bleibt es beim Besitzer-Fallback (Patientenauswahl in der
    // Karteikarte selbst).
    $db->query_params("SELECT DISTINCT patient_id FROM vs_behandlung WHERE rechnung_id = $1", [$id]);
    $patientIds = [];
    while ($p = $db->fetch_row()) $patientIds[] = (int)$p[0];
    $db->free_result();
    $item['einzelner_patient_id'] = count($patientIds) === 1 ? $patientIds[0] : null;

    echo json_encode($item, JSON_UNESCAPED_UNICODE);
} elseif ($method === 'POST' && $action === 'create') {
    if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $besitzerId = $data['besitzer_id'] ?? null;
    if (!$besitzerId) api_fail(422, 'besitzer_id ist erforderlich');
    if (trim((string)($data['rechnungdatum'] ?? '')) === '') {
        api_fail(422, 'Rechnungsdatum ist erforderlich');
    }
    if (trim((string)($data['ausgabeart'] ?? '')) === '') {
        api_fail(422, 'Ausgabeart ist erforderlich');
    }

    $rechnungdatum = (string)$data['rechnungdatum'];
    // Wie im Original (a_post_ins): Zahlfrist automatisch Rechnungsdatum
    // + 14 Tage, falls nicht explizit mitgegeben.
    $zahlfrist = trim((string)($data['zahlfrist'] ?? ''));
    if ($zahlfrist === '') {
        $zf = new DateTime($rechnungdatum);
        $zf->modify('+14 days');
        $zahlfrist = $zf->format('Y-m-d');
    }
    $ausgabedatum = trim((string)($data['ausgabedatum'] ?? ''));

    $db->query("BEGIN");
    $db->query("SELECT pg_advisory_xact_lock(hashtext('vs_rechnung_int_rn'))");
    $db->query("SELECT COALESCE(MAX(int_rn), 0) + 1 FROM vs_rechnung");
    $row = $db->fetch_row();
    $db->free_result();
    $intRn = (int)$row[0];
    $rechnungnummer = make_rechnungnummer_26(sr_nr_pre, sr_nr_offset, $intRn, sr_nr_post);

    $db->query_params(
        "INSERT INTO vs_rechnung (besitzer_id, rechnungdatum, ausgabedatum, ausgabeart, memo, zahlfrist, " .
        "rechnungnummer, zusatztext, int_rn, user_id, mahnung_1_gebuehr, mahnung_2_gebuehr, mahnung_3_gebuehr, storno_aktiv) " .
        "VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9,$10,$11,$12,$13,'0') RETURNING rechnung_id",
        [
            $besitzerId,
            $rechnungdatum,
            $ausgabedatum !== '' ? $ausgabedatum : $rechnungdatum,
            (string)$data['ausgabeart'],
            (string)($data['memo'] ?? ''),
            $zahlfrist,
            $rechnungnummer,
            (string)($data['zusatztext'] ?? ''),
            $intRn,
            $perm['user_id'],
            (float)ctp(m_1_gebuehr),
            (float)ctp(m_2_gebuehr),
            (float)ctp(m_3_gebuehr),
        ]
    );
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row) {
        $db->query("ROLLBACK");
        api_fail(500, 'Anlegen fehlgeschlagen');
    }
    $newId = (int)$row[0];
    $db->query("COMMIT");

    http_response_code(201);
    echo json_encode(['id' => $newId, 'rechnungnummer' => $rechnungnummer, 'success' => true]);
} elseif ($method === 'PUT' && $action === 'update' && $id) {
    if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    require_fields($fields, $data);

    $db->query_params("SELECT " . implode(',', $rechnungCols) . " FROM vs_rechnung WHERE rechnung_id = $1", [$id]);
    $current = $db->fetch_row();
    if ($db->num_rows() < 1) {
        $db->free_result();
        api_fail(404, 'Rechnung nicht gefunden');
    }
    $db->free_result();
    if (($data['_version'] ?? null) !== row_version($current)) {
        api_fail(409, 'Der Datensatz wurde zwischenzeitlich von jemand anderem geändert. Bitte neu laden.');
    }

    $sets = [];
    $values = [];
    $i = 1;
    foreach ($fields as $name => $def) {
        $sets[] = field_column($name, $def) . " = \$$i";
        $values[] = field_from_request($data[$name] ?? null, $def);
        $i++;
    }
    $values[] = $id;
    $db->query_params("UPDATE vs_rechnung SET " . implode(',', $sets) . " WHERE rechnung_id = \$$i", $values);
    $db->free_result();

    echo json_encode(['success' => true, 'id' => (int)$id]);
} elseif ($method === 'POST' && $action === 'storno' && $id) {
    if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Stornieren');
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $tseIgnorieren = !empty($data['tse_ignorieren']);

    // Stornorechnung + Gegenbuchung bzw. "einfaches" Storno, siehe
    // ZahlungService::stornieren()/stornoStatus().
    $antwort = rechnung_zahlung_service($db)->stornieren($id, $tseIgnorieren, $perm['user_id'],
        [(float)ctp(m_1_gebuehr), (float)ctp(m_2_gebuehr), (float)ctp(m_3_gebuehr)]);
    echo json_encode($antwort, JSON_UNESCAPED_UNICODE);
} elseif ($method === 'POST' && $action === 'ausbuchen' && $id) {
    // Restforderung ausbuchen (uneinbringlich, Kulanz, Nachlass):
    // die bisherigen Zahlungen bleiben, der offene Rest jeder
    // Behandlung wird in vs_ausbuchung festgehalten (KEIN
    // Geldeingang, siehe Migration 2026-11-20_vs_ausbuchung.sql).
    // TSE: bei Ist-Versteuerung kein Beleg (keine Zahlung, keine USt
    // auf den unbezahlten Rest). Bei Soll-Versteuerung - nur wenn fuer
    // die Behandlung eine Forderungsentstehung mit USt signiert wurde -
    // ein Gegenbeleg ueber den Rest (USt-Korrektur, § 17 UStG).
    if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ausbuchen');
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $antwort = rechnung_zahlung_service($db)->ausbuchen($id, $data['grund'] ?? '', !empty($data['tse_ignorieren']), $perm['user_id']);
    echo json_encode($antwort, JSON_UNESCAPED_UNICODE);
} elseif ($method === 'DELETE' && $action === 'test_cleanup') {
    // NUR fuer Testdaten (tests/test_rechnung_bezahlung.py,
    // test_rechnung_storno.py, test_rechnung_angaben.py): hebelt
    // kann_stornieren komplett aus, indem Zahlungs-/Storno-/TSE-Spuren
    // UND die Rechnung(en) selbst fuer einen Besitzer hart entfernt
    // werden - Rechnung hat seit dem Loeschen-Abbau (siehe oben) keinen
    // eigenen "delete"-Endpunkt mehr, dieser Testendpunkt ist der
    // einzige Weg, wie Testdaten die fortlaufende Rechnungsnummer
    // wieder freigeben. Die produktive storno_typ-Regel bleibt bewusst
    // UNVERAENDERT streng (siehe "Review-Punkt" im Plan) - dieser
    // Endpunkt ist ein separates, serverseitig hart an den
    // AUTOTEST_-Namenspraefix gekoppeltes Sicherheitsnetz (strukturell
    // unmoeglich, echte Kundendaten zu treffen, unabhaengig davon,
    // wer/wovon aus er aufgerufen wird), NIE in der UI verlinkt. Nach
    // diesem Aufruf greifen die normalen scratch_*-Fixtures wieder
    // unveraendert (vs_behandlung.rechnung_id ist zurueckgesetzt,
    // keine vs_rechnung/vs_bezahlt/vs_rech_bez-Zeilen blockieren mehr).
    $besitzerId = $_GET['besitzer_id'] ?? null;
    if (!$besitzerId) api_fail(400, 'besitzer_id ist erforderlich');

    $db->query_params("SELECT name FROM vs_besitzer WHERE besitzer_id = $1", [$besitzerId]);
    $bes = $db->fetch_row();
    $db->free_result();
    if (!$bes || strpos((string)$bes[0], 'AUTOTEST_') !== 0) {
        api_fail(403, 'Nur für Besitzer mit AUTOTEST_-Präfix erlaubt');
    }

    $db->query_params("SELECT rechnung_id, rechnungnummer FROM vs_rechnung WHERE besitzer_id = $1", [$besitzerId]);
    $rows = [];
    while ($row = $db->fetch_row()) $rows[] = $row;
    $db->free_result();

    // Seit TSE Phase 3 auch: Zahlart-Korrekturen (Kassenbewegung je
    // rech_bez_id) und signierte Karteikarten-Direktzahlungen
    // (tse_rnr 'BEH-<behandlung_id>') der AUTOTEST_-Behandlungen.
    $db->query_params(
        "SELECT b.behandlung_id FROM vs_behandlung b JOIN vs_patient p ON p.patient_id = b.patient_id WHERE p.besitzer_id = $1",
        [$besitzerId]
    );
    $behIds = [];
    while ($row = $db->fetch_row()) $behIds[] = (int)$row[0];
    $db->free_result();
    foreach ($behIds as $behId) {
        $db->query_params("DELETE FROM vs_transaction WHERE tse_rnr = $1", ['BEH-' . $behId]);
        $db->free_result();
        $db->query_params("DELETE FROM vs_bezahlt WHERE behandlung_id = $1 AND rechnung_id IN (-1, -1000)", [$behId]);
        $db->free_result();
        $db->query_params("UPDATE vs_behandlung SET rechnung_id = '0' WHERE behandlung_id = $1 AND rechnung_id = -1000", [$behId]);
        $db->free_result();
    }

    foreach ($rows as [$rechnungId, $rechnungnummer]) {
        $db->query_params("SELECT rech_bez_id FROM vs_rech_bez WHERE rechnung_id = $1", [$rechnungId]);
        $rechBezIds = [];
        while ($row = $db->fetch_row()) $rechBezIds[] = (int)$row[0];
        $db->free_result();
        foreach ($rechBezIds as $rbId) {
            $db->query_params(
                "SELECT kasseb_id FROM vs_kasseb WHERE gv_typ = 'Zahlartkorrektur' AND beschreibung LIKE $1",
                ['%(Zahlung ' . $rbId . ')']
            );
            $kbIds = [];
            while ($row = $db->fetch_row()) $kbIds[] = (int)$row[0];
            $db->free_result();
            foreach ($kbIds as $kbId) {
                $db->query_params("DELETE FROM vs_transaction WHERE tse_rnr = $1", [(string)$kbId]);
                $db->free_result();
                $db->query_params("DELETE FROM vs_kasseb WHERE kasseb_id = $1", [$kbId]);
                $db->free_result();
            }
        }
        if (rechnung_zahlung_service($db)->ausgebucht($rechnungId) > 0) {
            $db->query_params("DELETE FROM vs_ausbuchung WHERE rechnung_id = $1", [$rechnungId]);
            $db->free_result();
        }
        $db->query_params("UPDATE vs_behandlung SET rechnung_id = '0' WHERE rechnung_id = $1", [$rechnungId]);
        $db->free_result();
        $db->query_params("DELETE FROM vs_bezahlt WHERE rechnung_id = $1", [$rechnungId]);
        $db->free_result();
        $db->query_params("DELETE FROM vs_rech_bez WHERE rechnung_id = $1", [$rechnungId]);
        $db->free_result();
        $db->query_params("DELETE FROM vs_transaction WHERE tse_rnr = $1", [$rechnungnummer]);
        $db->free_result();
    }
    $db->query_params("DELETE FROM vs_rechnung WHERE besitzer_id = $1", [$besitzerId]);
    $db->free_result();

    echo json_encode(['success' => true, 'removed' => count($rows)]);
} else {
    api_fail(400, 'Ungültige Anfrage');
}
