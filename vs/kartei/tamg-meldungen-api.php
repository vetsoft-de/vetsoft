<?php
/*
 *      tamg-meldungen-api.php
 *      REST-API fuer die Antibiotika-Meldung an HI-Tier (TAMG, Entitaet
 *      TAM_XABAW). Ersetzt den Prototyp hit/rest_client.php +
 *      kartei/tamg_meldungen.php.
 *
 *      Was gemeldet wird: Behandlungspositionen vom Typ M (in der Praxis
 *      angewendet) und A (abgegeben), deren Abgabeeinheit einer amtlichen
 *      Packung zugeordnet ist (vs_tam_zuordnung) oder deren Praeparat in
 *      einer Antibiotika-Gruppe liegt (dann erscheint die Position mit dem
 *      Hinweis "Zuordnung fehlt", statt stillschweigend zu fehlen). Die
 *      Position haengt ueber vs_behposition.faktor am Medikament (siehe
 *      insert_medikament() in behandlung_position_lib.php) - nicht mehr wie
 *      im Prototyp ueber exakte Namensgleichheit.
 *
 *      Unterstuetzt sind die Tierarten der Stufen 2 und 3 (Pferd, Schaf,
 *      Ziege, Kaninchen, Gefluegel, Fische bzw. Hund, Katze). Stufe 1 (Rind,
 *      Schwein, Huhn, Pute) braucht je Halter eine Betriebsnummer, die
 *      Vetsoft nicht fuehrt - solche Positionen werden angezeigt, aber nicht
 *      gesendet.
 *
 *      Module:
 *        meldung    list, vorschau, senden, ignorieren, storno/:id
 *        zuordnung  list, vorschlaege, set/:medikament_id, delete/:medikament_id
 *        katalog    search, import
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/hit_tam_lib.php";
include_once "../vs_office_inc/config.inc.php";

// Ein Sendeaufruf laeuft synchron je Position gegen HI-Tier - die Seite
// schickt groessere Mengen deshalb in Paketen.
const TAM_SENDEN_MAX = 25;

function tam_config()
{
    $system = (defined('hit_system') && (string)constant('hit_system') === '1') ? 'prod' : 'test';
    // hit_base_url gibt es in keiner Migration - wer die Konstante in
    // vs_config anlegt, lenkt die Aufrufe auf einen Nachbau um (Tests).
    $base = defined('hit_base_url') && trim((string)constant('hit_base_url')) !== ''
        ? trim((string)constant('hit_base_url'))
        : HIT_TAM_BASE_URLS[$system];
    return [
        'system' => $system,
        'base' => $base,
        'bnr' => defined('hit_bnr') ? preg_replace('/\s+/', '', (string)constant('hit_bnr')) : '',
        'pin' => defined('hit_pin') ? (string)constant('hit_pin') : '',
    ];
}

function tam_require_zugang($cfg)
{
    if ($cfg['bnr'] === '' || $cfg['pin'] === '') {
        api_fail(409, 'HI-Tier-Zugang fehlt: bitte Betriebsnummer und PIN in den Einstellungen eintragen (System:Sonstiges, "HI-Tier Betriebsnummer"/"HI-Tier PIN").');
    }
}

function tam_int_ids($werte)
{
    if (!is_array($werte) || empty($werte)) {
        api_fail(422, 'Keine Positionen ausgewählt');
    }
    $ids = [];
    foreach ($werte as $w) {
        if (!is_int($w) && !(is_string($w) && ctype_digit($w))) {
            api_fail(422, 'Ungültige Positions-ID');
        }
        $ids[] = (int)$w;
    }
    return array_values(array_unique($ids));
}

// Liefert die meldefaehigen Positionen samt allem, was fuer Anzeige und
// Meldung noetig ist. $where/$params schraenken ein (Zeitraum oder IDs),
// $1 ist immer das HI-Tier-System.
function tam_positionen($db, $system, $where, $params)
{
    $db->query_params(
        "SELECT b.behposition_id, to_char(vb.datum, 'YYYY-MM-DD') AS datum, b.typ, b.ziffer, b.menge, b.bezeichnung, " .
        "p.name AS patient, p.tierart, bes.name AS besitzer, bes.vorname AS besitzer_vorname, bes.besitzer_id, " .
        "vm.medikament_id, vm.op_menge_tp, vm.tp_einheit, " .
        "z.znr, z.enr, z.pid, z.einheit, z.menge_je_tp, " .
        "(SELECT a.name FROM vs_tam_arznei a WHERE a.znr = z.znr AND a.pid = z.pid ORDER BY a.gueltig_von DESC LIMIT 1) AS arznei_name, " .
        "(SELECT MIN(t.tam_form) FROM vs_tierart t WHERE t.bezeichnung = p.tierart) AS form, " .
        "m.status, to_char(m.gemeldet_am, 'YYYY-MM-DD HH24:MI') AS gemeldet_am, m.lfnr, m.antwort, m.payload " .
        "FROM vs_behposition b " .
        "JOIN vs_behandlung vb ON vb.behandlung_id = b.behandlung_id " .
        "JOIN vs_patient p ON p.patient_id = vb.patient_id " .
        "JOIN vs_besitzer bes ON bes.besitzer_id = p.besitzer_id " .
        "JOIN vs_medikament vm ON vm.medikament_id = b.faktor " .
        "LEFT JOIN vs_med_typ vmt ON vmt.med_typ_id = vm.med_typ_id " .
        "LEFT JOIN vs_tam_zuordnung z ON z.medikament_id = vm.medikament_id " .
        "LEFT JOIN vs_tam_meldung m ON m.behposition_id = b.behposition_id AND m.hit_system = $1 " .
        "WHERE b.typ IN ('M', 'A') AND (z.medikament_id IS NOT NULL OR vmt.gruppe ILIKE 'Antibio%') AND $where " .
        "ORDER BY vb.datum, b.behposition_id",
        array_merge([$system], $params)
    );
    $items = [];
    while ($row = $db->fetch_array()) {
        $items[] = tam_position_item($row);
    }
    $db->free_result();
    return $items;
}

function tam_position_item($row)
{
    $form = $row['form'] === null ? null : (int)$row['form'];
    $stufe = $form === null ? 0 : hit_tam_stufe($form);
    $zugeordnet = $row['znr'] !== null;
    $istTp = trim((string)$row['ziffer']) === '1';
    $awmen = $zugeordnet ? hit_tam_menge($row['menge'], $istTp, $row['op_menge_tp'], $row['menge_je_tp']) : null;

    $probleme = [];
    if (!$zugeordnet) {
        $probleme[] = 'Arzneimittel ist keiner amtlichen Packung zugeordnet';
    }
    if ($form === null) {
        $probleme[] = 'Tierart "' . $row['tierart'] . '" hat keine HI-Tier-Nutzungsart (Stammdaten → Tierarten)';
    } elseif ($stufe === 1) {
        $probleme[] = 'Rind/Schwein/Huhn/Pute: Meldung braucht die Betriebsnummer des Halters und wird hier nicht unterstützt';
    } elseif ($stufe === 0) {
        $probleme[] = "Nutzungsart $form ist für die Tierarzt-Meldung nicht zulässig";
    }
    if ($zugeordnet && $awmen <= 0) {
        $probleme[] = 'Menge ist 0';
    }

    return [
        'id' => (int)$row['behposition_id'],
        'datum' => $row['datum'],
        'typ' => $row['typ'],
        'teilpackung' => $istTp,
        'menge' => (float)$row['menge'],
        'bezeichnung' => $row['bezeichnung'],
        'patient' => $row['patient'],
        'tierart' => $row['tierart'] ?? '',
        'besitzer' => trim($row['besitzer'] . ', ' . ($row['besitzer_vorname'] ?? ''), ', '),
        'besitzer_id' => (int)$row['besitzer_id'],
        'medikament_id' => (int)$row['medikament_id'],
        'znr' => $row['znr'],
        'enr' => $row['enr'] === null ? null : (int)$row['enr'],
        'pid' => $row['pid'] === null ? null : (int)$row['pid'],
        'arznei_name' => $row['arznei_name'],
        'awmen' => $awmen,
        'einheit' => $row['einheit'] === null ? null : (int)$row['einheit'],
        'form' => $form,
        'stufe' => $stufe,
        'pflicht' => $form !== null && hit_tam_meldepflichtig($form, $row['datum']),
        'status' => $row['status'] ?? 'offen',
        'gemeldet_am' => $row['gemeldet_am'],
        'lfnr' => $row['lfnr'] === null ? null : (int)$row['lfnr'],
        'antwort' => $row['antwort'] ?? '',
        'payload' => $row['payload'],
        'probleme' => $probleme,
    ];
}

// Naechste freie laufende Nummer zum HIT-Primaerschluessel (Betrieb,
// Halbjahr, Datum, Zulassungsnummer, Nutzungsart). Stornierte Zeilen zaehlen
// mit - ihre Nummer wird nicht neu vergeben.
function tam_naechste_lfnr($db, $system, $item)
{
    $db->query_params(
        "SELECT COALESCE(MAX(lfnr), 0) + 1 FROM vs_tam_meldung " .
        "WHERE hit_system = $1 AND status IN ('gemeldet', 'storniert') AND periode = $2 AND awdat = $3 AND znr = $4 AND form = $5 " .
        "AND behposition_id <> $6",
        [$system, hit_tam_periode($item['datum']), $item['datum'], $item['znr'], $item['form'], $item['id']]
    );
    $row = $db->fetch_row();
    $db->free_result();
    return (int)$row[0];
}

function tam_payload($db, $cfg, $item, $behat)
{
    return hit_tam_build_payload([
        'bnr' => $cfg['bnr'],
        'datum' => $item['datum'],
        'typ' => $item['typ'],
        'znr' => $item['znr'],
        'enr' => $item['enr'],
        'pid' => $item['pid'],
        'form' => $item['form'],
        'lfnr' => tam_naechste_lfnr($db, $cfg['system'], $item),
        'menge' => $item['awmen'],
        'einheit' => $item['einheit'],
        // Behandlungstage sind nur fuer Hund/Katze (Stufe 3) Pflichtangabe.
        'behat' => $item['stufe'] === 3 ? max(1, (int)($behat ?? 1)) : ($behat ?? null),
    ]);
}

function tam_speichere_meldung($db, $cfg, $item, $status, $payload, $antwort, $guid, $userId)
{
    $db->query_params(
        "INSERT INTO vs_tam_meldung (behposition_id, hit_system, status, periode, awdat, znr, form, lfnr, guid, payload, antwort, gemeldet_am, user_id) " .
        "VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11, now(), $12) " .
        "ON CONFLICT (behposition_id, hit_system) DO UPDATE SET status = EXCLUDED.status, periode = EXCLUDED.periode, " .
        "awdat = EXCLUDED.awdat, znr = EXCLUDED.znr, form = EXCLUDED.form, lfnr = EXCLUDED.lfnr, guid = EXCLUDED.guid, " .
        "payload = EXCLUDED.payload, antwort = EXCLUDED.antwort, gemeldet_am = EXCLUDED.gemeldet_am, user_id = EXCLUDED.user_id",
        [
            $item['id'], $cfg['system'], $status,
            $payload === null ? null : (int)$payload['TAM_PERIOD'], $item['datum'], $item['znr'], $item['form'],
            $payload === null ? null : (int)$payload['TAMX_LFNR'], $guid,
            $payload === null ? null : json_encode($payload, JSON_UNESCAPED_UNICODE), $antwort, $userId,
        ]
    );
    $db->free_result();
}

function tam_katalog_import($db, $zeilen)
{
    $db->query("BEGIN");
    $db->free_result();
    foreach ($zeilen as $z) {
        $db->query_params(
            "INSERT INTO vs_tam_arznei (znr, enr, pid, name, hersteller, einheit, packungsmenge, packungseinheit, katalog, upd, packung, tierarten, gueltig_von, gueltig_bis) " .
            "VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11, $12, $13, $14) " .
            "ON CONFLICT (znr, enr, pid, gueltig_von) DO UPDATE SET name = EXCLUDED.name, hersteller = EXCLUDED.hersteller, " .
            "einheit = EXCLUDED.einheit, packungsmenge = EXCLUDED.packungsmenge, packungseinheit = EXCLUDED.packungseinheit, " .
            "katalog = EXCLUDED.katalog, upd = EXCLUDED.upd, packung = EXCLUDED.packung, tierarten = EXCLUDED.tierarten, gueltig_bis = EXCLUDED.gueltig_bis",
            [
                $z['znr'], $z['enr'], $z['pid'], $z['name'], $z['hersteller'], $z['einheit'], $z['packungsmenge'], $z['packungseinheit'],
                $z['katalog'], $z['upd'], $z['packung'], $z['tierarten'], $z['gueltig_von'], $z['gueltig_bis'],
            ]
        );
        $db->free_result();
    }

    // Uebernahme aus dem Prototyp: dort stand die Zulassungsnummer in
    // vs_medikament.barcode und die Packungs-ID in vs_medikament.delta.
    // Passt beides auf eine amtliche Packung, wird daraus einmalig eine
    // Zuordnung - bestehende Zuordnungen bleiben unangetastet.
    $db->query(
        "INSERT INTO vs_tam_zuordnung (medikament_id, znr, enr, pid, einheit, menge_je_tp) " .
        "SELECT DISTINCT ON (vm.medikament_id) vm.medikament_id, a.znr, a.enr, a.pid, COALESCE(NULLIF(a.einheit, 0), a.packungseinheit, 31), 1 " .
        "FROM vs_medikament vm JOIN vs_tam_arznei a ON a.znr = trim(vm.barcode) AND a.pid::text = trim(vm.delta) " .
        "WHERE NOT EXISTS (SELECT 1 FROM vs_tam_zuordnung z WHERE z.medikament_id = vm.medikament_id) " .
        "ORDER BY vm.medikament_id, a.gueltig_von DESC " .
        "RETURNING medikament_id"
    );
    $uebernommen = $db->num_rows();
    $db->free_result();

    $db->query("COMMIT");
    $db->free_result();
    return $uebernommen;
}

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? 'list';
    $id = $path[2] ?? null;
    if ($id !== null && !ctype_digit((string)$id)) {
        api_fail(422, 'Ungültige ID');
    }

    $db->query("SELECT to_regclass('vs_tam_meldung')");
    $vorhanden = $db->fetch_row()[0];
    $db->free_result();
    if ($vorhanden === null) {
        api_fail(409, 'Die Datenbank ist noch nicht vorbereitet: bitte im Migrationstool "2026-10-01_hit_tam.sql" anwenden.');
    }

    $cfg = tam_config();
    $data = $method === 'GET' ? [] : (json_decode(file_get_contents('php://input'), true) ?? []);

    if ($module === 'meldung' && $method === 'GET' && $action === 'list') {
        $von = $_GET['von'] ?? '';
        $bis = $_GET['bis'] ?? '';
        $muster = '/^\d{4}-\d{2}-\d{2}$/';
        if (!preg_match($muster, $von) || !preg_match($muster, $bis)) {
            api_fail(422, 'Zeitraum (von/bis) fehlt oder ist ungültig');
        }
        $items = tam_positionen($db, $cfg['system'], 'vb.datum BETWEEN $2 AND $3', [$von, $bis]);
        foreach ($items as &$item) unset($item['payload']);
        unset($item);

        $db->query("SELECT COUNT(*) FROM vs_tam_arznei");
        $katalogAnzahl = (int)$db->fetch_row()[0];
        $db->free_result();

        echo json_encode([
            'items' => $items,
            'system' => $cfg['system'],
            'zugang' => $cfg['bnr'] !== '' && $cfg['pin'] !== '',
            'katalog_anzahl' => $katalogAnzahl,
            'einheiten' => HIT_TAM_EINHEITEN,
            'formen' => HIT_TAM_FORMEN,
            'can_edit' => $perm['can_edit'],
        ], JSON_UNESCAPED_UNICODE);

    } elseif ($module === 'meldung' && $method === 'POST' && in_array($action, ['vorschau', 'senden'], true)) {
        $ids = tam_int_ids($data['ids'] ?? null);
        $senden = $action === 'senden';
        if ($senden) {
            if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Melden');
            if (count($ids) > TAM_SENDEN_MAX) api_fail(422, 'Höchstens ' . TAM_SENDEN_MAX . ' Positionen je Aufruf');
            tam_require_zugang($cfg);
        }
        $behat = is_array($data['behat'] ?? null) ? $data['behat'] : [];

        $items = tam_positionen($db, $cfg['system'], 'b.behposition_id = ANY($2::bigint[])', ['{' . implode(',', $ids) . '}']);
        $ergebnisse = [];
        foreach ($items as $item) {
            $erg = ['id' => $item['id'], 'ok' => false, 'nachfrage' => false, 'texte' => [], 'payload' => null];
            if (!empty($item['probleme'])) {
                $erg['texte'] = $item['probleme'];
            } elseif ($item['status'] === 'gemeldet') {
                $erg['texte'] = ['Bereits gemeldet'];
            } else {
                $payload = tam_payload($db, $cfg, $item, $behat[(string)$item['id']] ?? null);
                $erg['payload'] = $payload;
                if (!$senden) {
                    $erg['ok'] = true;
                } else {
                    // aktion=I lehnt einen Satz mit bereits vorhandenem
                    // Schluessel ab, statt ihn (wie X) zu ueberschreiben.
                    // subcodes=S bestaetigt Nachfragen (Schwere 2), die der
                    // Anwender gesehen hat.
                    $query = ['aktion' => 'I', 'partitionierung' => 'S'];
                    if (!empty($data['bestaetigen'])) $query['subcodes'] = 'S';
                    $aus = hit_tam_auswerten(hit_tam_request($cfg, 'POST', 'TAM_XABAW', $query, $payload));
                    $erg['ok'] = $aus['ok'];
                    $erg['nachfrage'] = $aus['nachfrage'];
                    $erg['texte'] = $aus['texte'];
                    tam_speichere_meldung($db, $cfg, $item, $aus['ok'] ? 'gemeldet' : 'fehler', $payload, implode("\n", $aus['texte']), $aus['guid'], $perm['user_id']);
                }
            }
            $ergebnisse[] = $erg;
        }
        echo json_encode(['ergebnisse' => $ergebnisse, 'system' => $cfg['system'], 'gesendet' => $senden], JSON_UNESCAPED_UNICODE);

    } elseif ($module === 'meldung' && $method === 'POST' && $action === 'ignorieren') {
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
        $ids = tam_int_ids($data['ids'] ?? null);
        $liste = '{' . implode(',', $ids) . '}';
        if (!empty($data['ignorieren'])) {
            // Eine bereits gemeldete Position bleibt gemeldet - "ignorieren"
            // gilt nur fuer das, was (noch) nicht bei HI-Tier steht.
            $db->query_params(
                "INSERT INTO vs_tam_meldung (behposition_id, hit_system, status, user_id) " .
                "SELECT x, $1, 'ignoriert', $2 FROM unnest($3::bigint[]) AS x " .
                "ON CONFLICT (behposition_id, hit_system) DO UPDATE SET status = 'ignoriert', gemeldet_am = now(), user_id = EXCLUDED.user_id " .
                "WHERE vs_tam_meldung.status <> 'gemeldet'",
                [$cfg['system'], $perm['user_id'], $liste]
            );
        } else {
            $db->query_params(
                "DELETE FROM vs_tam_meldung WHERE hit_system = $1 AND status = 'ignoriert' AND behposition_id = ANY($2::bigint[])",
                [$cfg['system'], $liste]
            );
        }
        $db->free_result();
        echo json_encode(['ok' => true]);

    } elseif ($module === 'meldung' && $method === 'POST' && $action === 'storno' && $id) {
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Stornieren');
        tam_require_zugang($cfg);
        $db->query_params("SELECT payload FROM vs_tam_meldung WHERE behposition_id = $1 AND hit_system = $2 AND status = 'gemeldet'", [$id, $cfg['system']]);
        $row = $db->fetch_row();
        $db->free_result();
        $payload = $row ? json_decode((string)$row[0], true) : null;
        if (!is_array($payload)) {
            api_fail(404, 'Zu dieser Position gibt es keine gemeldete Zeile');
        }
        $aus = hit_tam_auswerten(hit_tam_request($cfg, 'DELETE', 'TAM_XABAW', [], hit_tam_storno_payload($payload)));
        if ($aus['ok']) {
            $db->query_params(
                "UPDATE vs_tam_meldung SET status = 'storniert', antwort = $3, gemeldet_am = now(), user_id = $4 WHERE behposition_id = $1 AND hit_system = $2",
                [$id, $cfg['system'], implode("\n", $aus['texte']), $perm['user_id']]
            );
            $db->free_result();
        }
        echo json_encode(['ok' => $aus['ok'], 'texte' => $aus['texte']], JSON_UNESCAPED_UNICODE);

    } elseif ($module === 'zuordnung' && $method === 'GET' && $action === 'list') {
        $q = trim((string)($_GET['q'] ?? ''));
        $db->query_params(
            "SELECT vm.medikament_id, vm.bezeichnung, vm.t_bezeichnung, vm.op_menge_tp, vm.tp_einheit, vmt.gruppe, " .
            "z.znr, z.enr, z.pid, z.einheit, z.menge_je_tp, " .
            "(SELECT a.name || ' – ' || COALESCE(a.packung, '') FROM vs_tam_arznei a WHERE a.znr = z.znr AND a.pid = z.pid ORDER BY a.gueltig_von DESC LIMIT 1) AS arznei " .
            "FROM vs_medikament vm " .
            "LEFT JOIN vs_med_typ vmt ON vmt.med_typ_id = vm.med_typ_id " .
            "LEFT JOIN vs_tam_zuordnung z ON z.medikament_id = vm.medikament_id " .
            "WHERE CASE WHEN $1 = '' THEN (z.medikament_id IS NOT NULL OR vmt.gruppe ILIKE 'Antibio%') " .
            "ELSE vm.bezeichnung ILIKE '%' || $1 || '%' END " .
            "ORDER BY vm.bezeichnung LIMIT 300",
            [$q]
        );
        $items = [];
        while ($row = $db->fetch_array()) {
            $items[] = [
                'id' => (int)$row['medikament_id'],
                'bezeichnung' => $row['bezeichnung'],
                't_bezeichnung' => $row['t_bezeichnung'] ?? '',
                'op_menge_tp' => (int)$row['op_menge_tp'],
                'tp_einheit' => $row['tp_einheit'] ?? '',
                'gruppe' => $row['gruppe'] ?? '',
                'znr' => $row['znr'],
                'enr' => $row['enr'] === null ? null : (int)$row['enr'],
                'pid' => $row['pid'] === null ? null : (int)$row['pid'],
                'einheit' => $row['einheit'] === null ? null : (int)$row['einheit'],
                'menge_je_tp' => $row['menge_je_tp'] === null ? null : (float)$row['menge_je_tp'],
                'arznei' => $row['arznei'],
            ];
        }
        $db->free_result();
        echo json_encode(['items' => $items], JSON_UNESCAPED_UNICODE);

    } elseif ($module === 'zuordnung' && $method === 'GET' && $action === 'vorschlaege') {
        // Fuer alle noch nicht zugeordneten Antibiotika einen Vorschlag aus
        // der amtlichen Liste - reine Namens-Heuristik, siehe
        // hit_tam_vorschlag(). Gespeichert wird hier nichts; uebernommen
        // wird je Zeile ueber zuordnung/set.
        $db->query(
            "SELECT znr, enr, pid, name, hersteller, packungsmenge, packungseinheit, einheit, packung, tierarten, " .
            "(gueltig_bis IS NULL OR gueltig_bis >= CURRENT_DATE) AS aktuell, to_char(gueltig_von, 'YYYY-MM-DD') AS gueltig_von " .
            "FROM vs_tam_arznei"
        );
        $zeilen = [];
        while ($row = $db->fetch_array()) {
            $row['aktuell'] = $row['aktuell'] === 't';
            $zeilen[] = $row;
        }
        $db->free_result();
        if (empty($zeilen)) api_fail(409, 'Die amtliche Arzneimittelliste ist noch nicht eingelesen');
        $katalog = hit_tam_katalog_index($zeilen);

        $db->query(
            "SELECT vm.medikament_id, vm.bezeichnung, vmt.bezeichnung AS praeparat, vm.op_menge_tp, vm.tp_einheit " .
            "FROM vs_medikament vm JOIN vs_med_typ vmt ON vmt.med_typ_id = vm.med_typ_id " .
            "WHERE vmt.gruppe ILIKE 'Antibio%' AND NOT EXISTS (SELECT 1 FROM vs_tam_zuordnung z WHERE z.medikament_id = vm.medikament_id) " .
            "ORDER BY vm.bezeichnung"
        );
        $items = [];
        while ($row = $db->fetch_array()) {
            $items[] = [
                'id' => (int)$row['medikament_id'],
                'bezeichnung' => $row['bezeichnung'],
                'op_menge_tp' => (int)$row['op_menge_tp'],
                'tp_einheit' => $row['tp_einheit'] ?? '',
            ] + hit_tam_vorschlag($row, $katalog);
        }
        $db->free_result();
        echo json_encode(['items' => $items], JSON_UNESCAPED_UNICODE);

    } elseif ($module === 'zuordnung' && $method === 'PUT' && $action === 'set' && $id) {
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
        $znr = trim((string)($data['znr'] ?? ''));
        $pid = $data['pid'] ?? null;
        $enr = $data['enr'] ?? null;
        $einheit = (int)($data['einheit'] ?? 0);
        $mengeJeTp = (float)($data['menge_je_tp'] ?? 0);
        if ($znr === '' || strlen($znr) > 20) api_fail(422, 'Zulassungsnummer ist erforderlich');
        if (!is_numeric($pid) || (int)$pid < 1) api_fail(422, 'Packungs-ID ist erforderlich');
        if (!isset(HIT_TAM_EINHEITEN[$einheit])) api_fail(422, 'Einheit ist ungültig');
        if ($mengeJeTp <= 0) api_fail(422, 'Menge je Teilpackungs-Einheit muss größer als 0 sein');

        $db->query_params("SELECT 1 FROM vs_medikament WHERE medikament_id = $1", [$id]);
        $gefunden = $db->num_rows() > 0;
        $db->free_result();
        if (!$gefunden) api_fail(404, 'Medikament nicht gefunden');

        $db->query_params(
            "INSERT INTO vs_tam_zuordnung (medikament_id, znr, enr, pid, einheit, menge_je_tp, user_id) VALUES ($1, $2, $3, $4, $5, $6, $7) " .
            "ON CONFLICT (medikament_id) DO UPDATE SET znr = EXCLUDED.znr, enr = EXCLUDED.enr, pid = EXCLUDED.pid, " .
            "einheit = EXCLUDED.einheit, menge_je_tp = EXCLUDED.menge_je_tp, geaendert_am = now(), user_id = EXCLUDED.user_id",
            [$id, $znr, is_numeric($enr) ? (int)$enr : null, (int)$pid, $einheit, $mengeJeTp, $perm['user_id']]
        );
        $db->free_result();
        echo json_encode(['ok' => true]);

    } elseif ($module === 'zuordnung' && $method === 'DELETE' && $action === 'delete' && $id) {
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
        $db->query_params("DELETE FROM vs_tam_zuordnung WHERE medikament_id = $1", [$id]);
        $db->free_result();
        echo json_encode(['ok' => true]);

    } elseif ($module === 'katalog' && $method === 'GET' && $action === 'search') {
        $q = trim((string)($_GET['q'] ?? ''));
        if (mb_strlen($q) < 2) api_fail(422, 'Bitte mindestens 2 Zeichen eingeben');
        // Abgelaufene Zulassungen bleiben auffindbar (Restbestaende werden
        // noch angewendet), stehen aber hinten.
        $db->query_params(
            "SELECT tam_arznei_id, znr, enr, pid, name, hersteller, einheit, packungsmenge, packungseinheit, packung, tierarten, " .
            "(gueltig_bis IS NULL OR gueltig_bis >= CURRENT_DATE) AS aktuell " .
            "FROM vs_tam_arznei WHERE name ILIKE '%' || $1 || '%' OR znr ILIKE $1 || '%' " .
            "ORDER BY (gueltig_bis IS NULL OR gueltig_bis >= CURRENT_DATE) DESC, name, pid LIMIT 60",
            [$q]
        );
        $items = [];
        while ($row = $db->fetch_array()) {
            $items[] = [
                'id' => (int)$row['tam_arznei_id'],
                'znr' => $row['znr'],
                'enr' => (int)$row['enr'],
                'pid' => (int)$row['pid'],
                'name' => $row['name'],
                'hersteller' => $row['hersteller'] ?? '',
                'einheit' => $row['einheit'] === null ? null : (int)$row['einheit'],
                'packungsmenge' => $row['packungsmenge'] === null ? null : (float)$row['packungsmenge'],
                'packungseinheit' => $row['packungseinheit'] === null ? null : (int)$row['packungseinheit'],
                'packung' => $row['packung'] ?? '',
                'tierarten' => $row['tierarten'] ?? '',
                'aktuell' => $row['aktuell'] === 't',
            ];
        }
        $db->free_result();
        echo json_encode(['items' => $items], JSON_UNESCAPED_UNICODE);

    } elseif ($module === 'katalog' && $method === 'POST' && $action === 'import') {
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
        // Ohne Datei wird die Liste direkt von hi-tier.de geholt; der Upload
        // ist fuer Server ohne Internetzugang.
        try {
            if (isset($_FILES['datei']) && $_FILES['datei']['error'] === UPLOAD_ERR_OK) {
                $inhalt = file_get_contents($_FILES['datei']['tmp_name']);
            } else {
                $inhalt = hit_tam_download_katalog();
            }
            $zeilen = hit_tam_parse_katalog_csv($inhalt);
        } catch (RuntimeException $e) {
            api_fail(422, $e->getMessage());
        }
        if (empty($zeilen)) api_fail(422, 'Die Datei enthält keine Arzneimittel');

        if (!empty($_GET['dry_run'])) {
            echo json_encode(['anzahl' => count($zeilen), 'beispiel' => array_slice($zeilen, 0, 3), 'importiert' => false], JSON_UNESCAPED_UNICODE);
        } else {
            $uebernommen = tam_katalog_import($db, $zeilen);
            echo json_encode(['anzahl' => count($zeilen), 'zuordnungen_uebernommen' => $uebernommen, 'importiert' => true], JSON_UNESCAPED_UNICODE);
        }

    } else {
        api_fail(400, 'Ungültige Anfrage');
    }

    $db->close();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
