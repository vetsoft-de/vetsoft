<?php
/*
 *      roentgen-import-api.php
 *      REST-API fuer Extras -> Roentgenbilder-Import (roentgen-import.php).
 *      Nur is_sysadmin (wie scilvip-import-api.php).
 *
 *      Der eigentliche Import laeuft NICHT hier, sondern auf dem Host:
 *      integrationen/roentgen/job.sh holt neue Bilder von der NUC-Freigabe
 *      /mnt/roentgen, wandelt sie mit km2dicom.py nach DICOM und uebernimmt sie
 *      mit import.py als JPG + vs_roentgen-Eintrag. Der Job braucht
 *      Python/numpy/pydicom und die Freigabe - beides gibt es im Container nicht.
 *      Gestartet wird er per Host-crontab oder ueber diese Seite.
 *
 *      Verbindung Container <-> Host wie beim scil-vIP-Remount (siehe
 *      docs/scilvip-cifs-mount.md, Abschnitt 8): Trigger-Dateien in
 *      vsdata/roentgen/, auf die systemd-Path-Units auf dem Host reagieren
 *      (Einrichtung: integrationen/roentgen/einrichten.sh):
 *        .lauf-request     -> roentgen-lauf.service (Job als Betriebsbenutzer)
 *        .remount-request  -> roentgen-remount.service (root, haengt neu ein)
 *      Rueckmeldung: .lauf-status, .remount-result, job.log,
 *      .ohne-zuordnung.json (vom Job geschrieben).
 *
 *      Aktionen:
 *        GET  status          Status letzter Lauf/Remount, Log-Ende, Zaehler
 *        GET  offen           Aufnahmen ohne Zuordnung (aus dem letzten Lauf)
 *        GET  pruefen         Eintraege mit "Zuordnung bitte prüfen" im Memo
 *        POST lauf            Job sofort starten
 *        POST remount         Freigabe neu verbinden
 *        POST geprueft        Pruef-Hinweis aus dem Memo entfernen ({roentgen_id})
 *        GET  patient-suche   Patienten fuer die Zuordnung von Hand (?q=Tiername, Besitzer, Nummer)
 *        POST dentvet-zuordnen  DentVet-Patient von Hand zuordnen ({dv_pat, patient_id}; 0 = nicht uebernehmen)
 *        POST dentvet-zuordnung-loeschen  Zuordnung von Hand zuruecknehmen ({dv_pat}), solange noch nicht importiert
 *
 *      Zuordnungen von Hand stehen in vsdata/roentgen/dentvet-zuordnung.json (Schluessel = DentVet pat.id).
 *      integrationen/dentvet/import.py liest die Datei beim naechsten Lauf (Cron, alle 15 min) und uebernimmt die Bilder.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_office_inc/config.inc.php";

const ROENTGEN_BASE = __DIR__ . '/../vsdata/roentgen/';
const ROENTGEN_PRUEF_MARKE = "\nZuordnung bitte prüfen";
const DENTVET_ZUORDNUNG = ROENTGEN_BASE . 'dentvet-zuordnung.json';

function dentvet_zuordnungen()
{
    return (roentgen_json_datei('dentvet-zuordnung.json') ?? [])['zuordnungen'] ?? [];
}

function dentvet_zuordnungen_speichern(array $liste)
{
    $tmp = DENTVET_ZUORDNUNG . '.tmp';
    $json = json_encode(['zuordnungen' => (object)$liste], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if (file_put_contents($tmp, $json) === false || !rename($tmp, DENTVET_ZUORDNUNG)) {
        api_fail(500, 'Zuordnung konnte nicht gespeichert werden (Rechte auf vsdata/roentgen?)');
    }
    @chmod(DENTVET_ZUORDNUNG, 0664);
}

// Patientenname + Besitzer zu einer patient_id (null, wenn es den Patienten nicht gibt)
function roentgen_patient($db, $pid)
{
    $db->query_params(
        "SELECT p.name, b.name, b.vorname FROM vs_patient p LEFT JOIN vs_besitzer b ON b.besitzer_id = p.besitzer_id " .
        "WHERE p.patient_id = $1", [$pid]
    );
    $row = $db->fetch_row();
    $db->free_result();
    return $row ? ['patient_id' => $pid, 'name' => $row[0], 'besitzer' => trim(($row[1] ?? '') . ', ' . ($row[2] ?? ''), ', ')] : null;
}

function roentgen_json_datei($name)
{
    $pfad = ROENTGEN_BASE . $name;
    if (!is_file($pfad)) return null;
    $data = json_decode((string)@file_get_contents($pfad), true);
    return is_array($data) ? $data : null;
}

// Aufnahmen ohne Zuordnung aus beiden Quellen (ImagePilot: .ohne-zuordnung.json, DentVet: .dentvet-ohne-zuordnung.json).
// null, wenn noch keiner der beiden Jobs gelaufen ist.
function roentgen_offen_zusammen()
{
    $ip = roentgen_json_datei('.ohne-zuordnung.json');
    $dv = roentgen_json_datei('.dentvet-ohne-zuordnung.json');
    if ($ip === null && $dv === null) return null;
    $liste = $ip['aufnahmen'] ?? [];
    foreach ($dv['aufnahmen'] ?? [] as $o) {
        $o['nr'] = 'DentVet ' . $o['nr'];
        $liste[] = $o;
    }
    $staende = array_filter([$ip['stand'] ?? null, $dv['stand'] ?? null]);
    return ['stand' => $staende ? max($staende) : null, 'aufnahmen' => $liste];
}

function roentgen_log_ende($zeilen = 40)
{
    $pfad = ROENTGEN_BASE . 'job.log';
    if (!is_file($pfad)) return '';
    $groesse = filesize($pfad);
    $fh = fopen($pfad, 'rb');
    if (!$fh) return '';
    fseek($fh, max(0, $groesse - 16384));
    $text = stream_get_contents($fh);
    fclose($fh);
    $liste = explode("\n", rtrim($text, "\n"));
    if ($groesse > 16384) array_shift($liste); // angeschnittene erste Zeile
    return implode("\n", array_slice($liste, -$zeilen));
}

// Trigger-Datei anlegen; laeuft schon ein Auftrag, nicht doppelt anstossen.
function roentgen_trigger($name, $sperrSekunden, $ergebnisDatei)
{
    if (!is_dir(ROENTGEN_BASE) || !is_writable(ROENTGEN_BASE)) {
        return ['status' => 'error', 'message' => 'Verzeichnis vsdata/roentgen fehlt oder ist nicht beschreibbar - integrationen/roentgen/einrichten.sh bzw. integrationen/dentvet/einrichten.sh auf dem Server ausführen.'];
    }
    if (file_exists(ROENTGEN_BASE . $name)) {
        return ['status' => 'pending', 'message' => 'Auftrag ist bereits angestoßen.'];
    }
    $erg = ROENTGEN_BASE . $ergebnisDatei;
    if (is_file($erg) && time() - filemtime($erg) < $sperrSekunden) {
        $data = roentgen_json_datei($ergebnisDatei);
        if (($data['status'] ?? '') === 'laeuft') {
            return ['status' => 'pending', 'message' => 'Ein Lauf ist gerade aktiv.'];
        }
        if ($ergebnisDatei === '.remount-result') {
            return ['status' => 'cooldown', 'message' => 'Bitte kurz warten - letzter Versuch ist erst ' . (time() - filemtime($erg)) . ' s her.'];
        }
    }
    if (file_put_contents(ROENTGEN_BASE . $name, json_encode(['requested_at' => date('c')])) === false) {
        return ['status' => 'error', 'message' => 'Trigger-Datei konnte nicht geschrieben werden (Rechte auf vsdata/roentgen?).'];
    }
    @chmod(ROENTGEN_BASE . $name, 0664);
    return ['status' => 'pending', 'message' => 'Angestoßen.'];
}

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);
    if (!$perm['is_sysadmin']) {
        api_fail(403, 'Nur für Systemadministratoren');
    }

    $method = $_SERVER['REQUEST_METHOD'];
    $action = trim($_GET['action'] ?? 'status', '/');

    if ($method === 'GET' && $action === 'status') {
        $db->query(
            "SELECT count(*), count(*) FILTER (WHERE memo LIKE '%Zuordnung bitte prüfen%') " .
            "FROM vs_roentgen WHERE filename LIKE 'roentgen\\_ip%'"
        );
        $z = $db->fetch_row();
        $db->free_result();
        $db->query(
            "SELECT count(*), count(*) FILTER (WHERE memo LIKE '%Zuordnung bitte prüfen%') " .
            "FROM vs_roentgen WHERE filename LIKE 'dentvet\\_%'"
        );
        $dv = $db->fetch_row();
        $db->free_result();
        $offen = roentgen_offen_zusammen();
        echo json_encode([
            'dentvet' => [
                'lauf' => roentgen_json_datei('.dentvet-status'),
                'remount' => roentgen_json_datei('.dentvet-remount-result'),
                'importiert' => (int)$dv[0],
                'pruefen' => (int)$dv[1],
            ],
            'eingerichtet' => is_dir(ROENTGEN_BASE),
            'lauf' => roentgen_json_datei('.lauf-status'),
            'lauf_angefordert' => file_exists(ROENTGEN_BASE . '.lauf-request'),
            'remount' => roentgen_json_datei('.remount-result'),
            'remount_angefordert' => file_exists(ROENTGEN_BASE . '.remount-request'),
            'log' => roentgen_log_ende(),
            'importiert' => (int)$z[0],
            'pruefen' => (int)$z[1],
            'ohne_zuordnung' => $offen ? count($offen['aufnahmen']) : null,
        ], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'offen') {
        $offen = roentgen_offen_zusammen() ?? ['stand' => null, 'aufnahmen' => []];
        // Zuordnungen von Hand, die der Import noch nicht verarbeitet hat, mitliefern
        $hand = [];
        foreach (dentvet_zuordnungen() as $dvPat => $z) {
            $pid = (int)($z['patient_id'] ?? 0);
            $hand[$dvPat] = $z + ['patient' => $pid ? roentgen_patient($db, $pid) : null];
        }
        $offen['dentvet_zuordnungen'] = (object)$hand;
        echo json_encode($offen, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'patient-suche') {
        // jedes Wort muss in Tiername, Besitzer (Name/Vorname), pat_ident oder patient_id vorkommen
        $woerter = array_slice(preg_split('/[\s,]+/u', trim($_GET['q'] ?? ''), -1, PREG_SPLIT_NO_EMPTY), 0, 4);
        $treffer = [];
        if ($woerter) {
            $bed = [];
            $params = [];
            foreach ($woerter as $w) {
                $params[] = '%' . $w . '%';
                $n = count($params);
                $bed[] = "(p.name ILIKE \$$n OR b.name ILIKE \$$n OR b.vorname ILIKE \$$n OR p.pat_ident ILIKE \$$n OR p.patient_id::text = " .
                         "trim(both '%' from \$$n))";
            }
            $db->query_params(
                "SELECT p.patient_id, p.name, p.pat_ident, p.rasse, b.name, b.vorname, b.wohnort " .
                "FROM vs_patient p LEFT JOIN vs_besitzer b ON b.besitzer_id = p.besitzer_id " .
                "WHERE " . implode(' AND ', $bed) . " ORDER BY p.name, b.name, b.vorname LIMIT 30",
                $params
            );
            while ($row = $db->fetch_row()) {
                $treffer[] = [
                    'patient_id' => (int)$row[0], 'name' => $row[1], 'pat_ident' => $row[2], 'rasse' => $row[3],
                    'besitzer' => trim(($row[4] ?? '') . ', ' . ($row[5] ?? ''), ', '), 'wohnort' => $row[6],
                ];
            }
            $db->free_result();
        }
        echo json_encode($treffer, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && ($action === 'dentvet-zuordnen' || $action === 'dentvet-zuordnung-loeschen')) {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $dvPat = (string)(int)($data['dv_pat'] ?? 0);
        if ($dvPat === '0') api_fail(422, 'dv_pat fehlt');
        if (!is_dir(ROENTGEN_BASE) || !is_writable(ROENTGEN_BASE)) {
            api_fail(500, 'Verzeichnis vsdata/roentgen fehlt oder ist nicht beschreibbar');
        }
        $liste = dentvet_zuordnungen();
        if ($action === 'dentvet-zuordnung-loeschen') {
            unset($liste[$dvPat]);
            dentvet_zuordnungen_speichern($liste);
            echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
        } else {
            // nur DentVet-Patienten, die wirklich in der Liste "Ohne Zuordnung" stehen
            $dv = (roentgen_json_datei('.dentvet-ohne-zuordnung.json') ?? [])['aufnahmen'] ?? [];
            $aufnahme = null;
            foreach ($dv as $o) {
                if ((string)($o['dv_pat'] ?? '') === $dvPat) { $aufnahme = $o; break; }
            }
            if (!$aufnahme) api_fail(404, 'Dieser DentVet-Patient steht nicht (mehr) in der Liste ohne Zuordnung');
            $pid = (int)($data['patient_id'] ?? -1);
            if ($pid < 0) api_fail(422, 'patient_id fehlt');
            $patient = $pid ? roentgen_patient($db, $pid) : null;
            if ($pid && !$patient) api_fail(404, 'Patient nicht gefunden');
            $liste[$dvPat] = [
                'patient_id' => $pid,
                'dv_id' => $aufnahme['ip_id'] ?? '', 'dv_name' => $aufnahme['ip_name'] ?? '',
                'dv_besitzer' => $aufnahme['dv_besitzer'] ?? '',
                'von' => $perm['kurz'] ?? '', 'am' => date('d.m.Y'),
            ];
            dentvet_zuordnungen_speichern($liste);
            echo json_encode(['success' => true, 'patient' => $patient], JSON_UNESCAPED_UNICODE);
        }
    } elseif ($method === 'GET' && $action === 'pruefen') {
        $db->query(
            "SELECT r.roentgen_id, r.nummer, b.datum, p.patient_id, p.name, p.pat_ident, r.behandlung_id, r.memo, " .
            "       bs.name, bs.vorname " .
            "FROM vs_roentgen r " .
            "JOIN vs_patient p ON p.patient_id = r.patient_id " .
            "LEFT JOIN vs_besitzer bs ON bs.besitzer_id = p.besitzer_id " .
            "LEFT JOIN vs_behandlung b ON b.behandlung_id = r.behandlung_id " .
            "WHERE (r.filename LIKE 'roentgen\\_ip%' OR r.filename LIKE 'dentvet\\_%') AND r.memo LIKE '%Zuordnung bitte prüfen%' " .
            "ORDER BY b.datum, r.roentgen_id"
        );
        $liste = [];
        while ($row = $db->fetch_row()) {
            $memo = (string)$row[7];
            $pos = strpos($memo, 'Zuordnung bitte prüfen');
            $grund = $pos === false ? '' : trim(preg_replace('/^Zuordnung bitte prüfen:?/u', '', substr($memo, $pos)));
            preg_match('/Patienten-ID (\S+), Name ([^\n]*)/u', $memo, $m);
            $liste[] = [
                'roentgen_id' => (int)$row[0], 'nummer' => $row[1], 'datum' => $row[2],
                'patient_id' => (int)$row[3], 'name' => $row[4], 'pat_ident' => $row[5],
                'behandlung_id' => (int)$row[6], 'besitzer' => trim(($row[8] ?? '') . ', ' . ($row[9] ?? ''), ', '),
                'ip_id' => $m[1] ?? '', 'ip_name' => $m[2] ?? '', 'grund' => $grund,
            ];
        }
        $db->free_result();
        echo json_encode($liste, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'lauf') {
        echo json_encode(roentgen_trigger('.lauf-request', 1800, '.lauf-status'), JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'remount') {
        echo json_encode(roentgen_trigger('.remount-request', 15, '.remount-result'), JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'geprueft') {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $id = (int)($data['roentgen_id'] ?? 0);
        if ($id <= 0) api_fail(422, 'roentgen_id fehlt');
        $db->query_params(
            "SELECT memo FROM vs_roentgen WHERE roentgen_id = $1 AND (filename LIKE 'roentgen\\_ip%' OR filename LIKE 'dentvet\\_%')", [$id]
        );
        $row = $db->fetch_row();
        $db->free_result();
        if (!$row) api_fail(404, 'Röntgenbild nicht gefunden');
        $memo = (string)$row[0];
        $pos = strpos($memo, ROENTGEN_PRUEF_MARKE);
        if ($pos !== false) {
            $memo = substr($memo, 0, $pos) . "\nZuordnung geprüft am " . date('d.m.Y') . " (" . ($perm['kurz'] ?? '') . ")";
            $db->query_params("UPDATE vs_roentgen SET memo = $1 WHERE roentgen_id = $2", [$memo, $id]);
            $db->free_result();
        }
        echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
    } else {
        api_fail(400, 'Unbekannte Aktion');
    }

    $db->close();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
