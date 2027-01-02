<?php
// Unveraenderliche tierärztliche Rezeptakte für Heimtiere.
if (!defined('KARTEI26_API')) { http_response_code(404); exit; }

if ($method === 'GET' && $action === 'vorbelegung') {
    $behandlungId = (int)($_GET['behandlung_id'] ?? 0);
    $positionId = (int)($_GET['behposition_id'] ?? 0);
    $db->query_params("SELECT b.tierarzt FROM vs_behandlung b WHERE b.behandlung_id=$1", [$behandlungId]);
    $fall = $db->fetch_row();
    $db->free_result();
    if (!$fall) api_fail(404, 'Behandlung nicht gefunden.');

    $suffix = defined('aag') && (string)constant('aag') === '1' ? '_praxis' : '';
    $zeile = static function ($nummer) use ($suffix) {
        $key = 'zeile'.$nummer.$suffix;
        return defined($key) ? trim((string)constant($key)) : '';
    };
    $werte = [
        'verschreibende_person' => trim((string)$fall[0]),
        'praxis_name' => $zeile(1),
        'praxis_anschrift' => implode(', ', array_filter([$zeile(2), $zeile(3), $zeile(4)])),
        'praxis_telefon' => preg_replace('/^(?:Telefon|Tel\\.?)\\s*:?\\s*/i', '', $zeile(5)),
    ];
    if ($positionId > 0) {
        $db->query_params("SELECT p.bezeichnung, m.bezeichnung, m.tp_einheit, p.typ, p.menge, p.ziffer
            FROM vs_behposition p JOIN vs_medikament m ON m.medikament_id=p.faktor
            WHERE p.behposition_id=$1 AND p.behandlung_id=$2 AND p.typ IN ('M','A')", [$positionId, $behandlungId]);
        $med = $db->fetch_row();
        $db->free_result();
        if (!$med) api_fail(404, 'Medikamentenposition nicht gefunden.');
        $name = $med[0].' '.$med[1];
        if (preg_match('~\\b\\d+(?:[,.]\\d+)?\\s*(?:mg|µg|mcg|g|I\\.?E\\.?)(?:\\s*/\\s*(?:\\d+(?:[,.]\\d+)?\\s*)?(?:ml|g))?(?![\\pL\\d])~iu', $name, $match)) {
            $werte['staerke'] = $match[0];
        }
        $formen = [
            'Kautabletten' => 'Kautablette[n]?', 'Filmtabletten' => 'Filmtablette[n]?',
            'Tabletten' => 'Tab(?:l|lette[n]?)?|Tbl', 'Kapseln' => 'Kapsel[n]?|Kps',
            'Injektionslösung' => 'Injektionslösung', 'Suspension' => 'Suspension',
            'Lösung' => 'Lösung', 'Tropfen' => 'Tropfen|Trpf', 'Salbe' => 'Salbe',
            'Creme' => 'Creme', 'Gel' => 'Gel', 'Pulver' => 'Pulver',
        ];
        foreach ([$name, (string)$med[2]] as $text) {
            foreach ($formen as $form => $muster) {
                if (preg_match('~\\b(?:'.$muster.')\\b~iu', $text)) {
                    $werte['darreichungsform'] = $form;
                    break 2;
                }
            }
        }
        if ($med[3] === 'A' && (float)$med[4] > 0) {
            $einheit = match (trim((string)$med[5])) {
                '0' => (float)$med[4] === 1.0 ? 'Originalpackung' : 'Originalpackungen',
                '1' => trim((string)$med[2]),
                default => '',
            };
            if ($einheit !== '') {
                $werte['menge'] = str_replace('.', ',', (string)(float)$med[4]).' '.$einheit;
            }
        }
    }
    echo json_encode($werte, JSON_UNESCAPED_UNICODE);
} elseif ($method === 'GET' && $action === 'config') {
    $db->query("SELECT zusatzvorlage FROM vs_humanrezept_config WHERE config_id=1");
    $row = $db->fetch_row(); $db->free_result();
    echo json_encode(['zusatzvorlage'=>(string)($row[0] ?? '')], JSON_UNESCAPED_UNICODE);
} elseif ($method === 'POST' && $action === 'config') {
    if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern der Praxisvorlage');
    $json = json_decode(file_get_contents('php://input'), true);
    $d = is_array($json) ? $json : [];
    $text = trim((string)($d['zusatzvorlage'] ?? ''));
    $db->query_params("INSERT INTO vs_humanrezept_config (config_id,zusatzvorlage,user_id,geaendert_am) VALUES (1,$1,$2,now()) ON CONFLICT (config_id) DO UPDATE SET zusatzvorlage=EXCLUDED.zusatzvorlage,user_id=EXCLUDED.user_id,geaendert_am=now()", [$text,$user_id]);
    echo json_encode(['success'=>true], JSON_UNESCAPED_UNICODE);
} elseif ($method === 'GET' && $action === 'list') {
    $behandlungId = (int)($_GET['behandlung_id'] ?? 0);
    if ($behandlungId <= 0) api_fail(422, 'behandlung_id ist erforderlich');
    $db->query_params(
        "SELECT humanrezept_id, behposition_id, rezeptnummer, ausgestellt_am, gueltig_bis, arzneimittel, staerke, apotheke, snapshot_sha256, storniert_am, stornogrund, storniert_von " .
        "FROM vs_humanrezept WHERE behandlung_id=$1 ORDER BY rezeptnummer DESC", [$behandlungId]
    );
    $items = [];
    while ($row = $db->fetch_row()) {
        $items[] = ['id'=>(int)$row[0], 'position_id'=>$row[1] === null ? null : (int)$row[1], 'nummer'=>(int)$row[2], 'datum'=>$row[3], 'gueltig_bis'=>$row[4],
            'arzneimittel'=>$row[5], 'staerke'=>$row[6], 'apotheke'=>$row[7], 'hash'=>$row[8],
            'storniert_am'=>$row[9], 'stornogrund'=>$row[10], 'storniert_von'=>$row[11]];
    }
    $db->free_result();
    echo json_encode($items, JSON_UNESCAPED_UNICODE);
} elseif ($method === 'POST' && $action === 'storno' && $id) {
    if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Stornieren.');
    $json = json_decode(file_get_contents('php://input'), true);
    $data = is_array($json) ? $json : [];
    $grund = is_string($data['grund'] ?? null) ? trim($data['grund']) : '';
    if ($grund === '' || mb_strlen($grund) > 1000) api_fail(422, 'Bitte einen Stornogrund mit höchstens 1000 Zeichen eingeben.');
    $db->query_params("UPDATE vs_humanrezept
        SET storniert_am=now(), storniert_von=$1, stornogrund=$2,
            storno_behposition_id=behposition_id, behposition_id=NULL
        WHERE humanrezept_id=$3 AND behandlung_id=$4 AND storniert_am IS NULL
        RETURNING rezeptnummer", [$user_id, $grund, (int)$id, (int)($data['behandlung_id'] ?? 0)]);
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row) api_fail(409, 'Rezept wurde bereits storniert oder gehört nicht zu dieser Behandlung.');
    echo json_encode(['success'=>true, 'nummer'=>(int)$row[0]]);
} elseif ($method === 'GET' && $action === 'print' && $id) {
    $db->query_params("SELECT snapshot_html, snapshot_sha256, storniert_am FROM vs_humanrezept WHERE humanrezept_id=$1", [(int)$id]);
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row) api_fail(404, 'Rezept nicht gefunden');
    if (!hash_equals((string)$row[1], hash('sha256', (string)$row[0]))) api_fail(500, 'Rezeptarchiv-Prüfsumme stimmt nicht überein.');
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    if ($row[2] !== null) {
        $banner = '<div role="status" style="border:3px solid #900;padding:1rem;font-weight:bold">STORNIERT · Nur zur Archivansicht</div>';
        echo str_replace('<div class="toolbar"><button onclick="window.print()">Drucken</button></div>', $banner, $row[0]);
    } else {
        echo $row[0];
    }
} elseif ($method === 'POST' && $action === 'create') {
    if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
    $json = json_decode(file_get_contents('php://input'), true);
    $d = is_array($json) ? $json : [];
    $behandlungId = (int)($d['behandlung_id'] ?? 0);
    $patientId = (int)($d['patient_id'] ?? 0);
    $positionId = (int)($d['behposition_id'] ?? 0);
    if (empty($d['heimtier_bestaetigt'])) api_fail(422, 'Bitte bestätigen, dass das Tier kein lebensmittellieferndes Tier ist.');
    $db->query_params("SELECT p.besitzer_id, p.name, p.tierart, b.vorname, b.name, b.strasse, b.plz, b.wohnort, b.telefon_1, b.telefon_2
        FROM vs_behandlung h JOIN vs_patient p ON p.patient_id=h.patient_id JOIN vs_besitzer b ON b.besitzer_id=p.besitzer_id
        WHERE h.behandlung_id=$1 AND h.patient_id=$2", [$behandlungId, $patientId]);
    $ctx = $db->fetch_row();
    $db->free_result();
    if (!$ctx) api_fail(422, 'Behandlung und Patient gehören nicht zusammen.');
    $positionsArznei = null;
    if ($positionId > 0) {
        $db->query_params("SELECT bp.bezeichnung, COALESCE(m.btm,'0')
            FROM vs_behposition bp JOIN vs_medikament m ON m.medikament_id=bp.faktor
            WHERE bp.behposition_id=$1 AND bp.behandlung_id=$2 AND bp.patient_id=$3 AND bp.typ IN ('M','A')", [$positionId, $behandlungId, $patientId]);
        $positionsArznei = $db->fetch_row();
        $db->free_result();
        if (!$positionsArznei) api_fail(422, 'Die gewählte Medikamentenposition gehört nicht zu dieser Behandlung.');
        if ((string)$positionsArznei[1] === '1') api_fail(422, 'Für Betäubungsmittel das amtliche BtM-Rezept verwenden. Dieser Ausdruck ersetzt das gesetzliche Sonderformular nicht.');
    } elseif (empty($d['kein_btm_bestaetigt'])) {
        api_fail(422, 'Bitte bestätigen, dass für das manuell eingegebene Arzneimittel kein BtM-Sonderformular erforderlich ist.');
    }

    $required = ['ausgestellt_am','gueltig_bis','tierhalter_name','tierhalter_anschrift','tier_name','tierart',
        'arzneimittel','staerke','darreichungsform','menge','dosierung','anwendungsdauer',
        'verschreibende_person','berufsbezeichnung','praxis_name','praxis_anschrift','praxis_telefon'];
    $v = [];
    foreach ($required as $key) {
        $v[$key] = trim((string)($d[$key] ?? ''));
        if ($v[$key] === '') api_fail(422, "Pflichtangabe fehlt: $key");
    }
    if ($positionsArznei) $v['arzneimittel'] = (string)$positionsArznei[0];
    $grenzen = [
        'tierhalter_name' => [300, 'Tierhalter'],
        'tier_name' => [200, 'Tiername'],
        'tierart' => [100, 'Tierart'],
        'arzneimittel' => [300, 'Arzneimittelname'],
        'staerke' => [100, 'Stärke'],
        'darreichungsform' => [100, 'Darreichungsform'],
        'menge' => [100, 'Menge'],
        'anwendungsdauer' => [200, 'Anwendungsdauer'],
        'apotheke' => [300, 'Apotheke'],
    ];
    foreach ($grenzen as $feld => [$max, $label]) {
        if (mb_strlen((string)($v[$feld] ?? '')) > $max) {
            api_fail(422, $label . ' darf höchstens ' . $max . ' Zeichen enthalten.');
        }
    }
    $validDate = static function ($value) {
        $date = DateTime::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value;
    };
    if (!$validDate($v['ausgestellt_am']) || !$validDate($v['gueltig_bis'])) {
        api_fail(422, 'Ausstellungsdatum und Gültigkeit müssen gültige Datumsangaben sein.');
    }
    if ($v['ausgestellt_am'] > $v['gueltig_bis']) {
        api_fail(422, 'Das Gültigkeitsdatum darf nicht vor dem Ausstellungsdatum liegen.');
    }
    $rezeptur = !empty($d['rezeptur']);
    $zusammensetzung = trim((string)($d['rezeptur_zusammensetzung'] ?? ''));
    $gebrauch = trim((string)($d['gebrauchsanweisung'] ?? ''));
    if ($rezeptur && ($zusammensetzung === '' || $gebrauch === '')) api_fail(422, 'Bei einer Rezeptur sind Zusammensetzung und Gebrauchsanweisung erforderlich.');
    $apotheke = trim((string)($d['apotheke'] ?? ''));
    $zusatz = trim((string)($d['zusatztext'] ?? ''));
    $esc = static fn($x) => htmlspecialchars((string)$x, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $issued = $esc($v['ausgestellt_am']);
    $number = null;
    $db->query("BEGIN");
    $db->query("SELECT nextval('vs_humanrezept_nummer_seq')");
    $numberRow = $db->fetch_row(); $db->free_result(); $number = (int)$numberRow[0];
    $rows = [
        'Tierhalter: '.$v['tierhalter_name'], 'Anschrift: '.$v['tierhalter_anschrift'],
        'Tier: '.$v['tier_name'].' (1 Tier, '.$v['tierart'].')', 'Arzneimittel: '.$v['arzneimittel'].' '.$v['staerke'],
        'Darreichungsform: '.$v['darreichungsform'], 'Menge: '.$v['menge'],
        'Dosierung pro Tier und Tag: '.$v['dosierung'], 'Anwendungsdauer: '.$v['anwendungsdauer'],
        'Gültig bis: '.$v['gueltig_bis'],
    ];
    if ($rezeptur) { $rows[] = 'Zusammensetzung: '.$zusammensetzung; $rows[] = 'Gebrauchsanweisung: '.$gebrauch; }
    if ($apotheke !== '') $rows[] = 'Apotheke: '.$apotheke;
    if ($zusatz !== '') $rows[] = $zusatz;
    $details = implode("\n", array_map($esc, $rows));
    $owner = $esc($v['tierhalter_name']);
    $prescriber = $esc($v['verschreibende_person']);
    $practice = $esc($v['praxis_name'].' · '.$v['praxis_anschrift']);
    $phone = $esc($v['praxis_telefon']);
    $animal = $esc($v['tier_name']);
    $html = "<!doctype html><html lang=\"de\"><meta charset=\"utf-8\"><title>Tierärztliche Verschreibung</title><style>body{font:15px/1.45 Arial,sans-serif;max-width:760px;margin:2rem auto;padding:1rem;color:#111}h1{font-size:1.5rem}.copy{border:1px solid #444;padding:1.4rem;margin:1.4rem 0;break-inside:avoid}.detail{white-space:pre-wrap}.sig{margin-top:3rem;border-top:1px solid #333;width:65%;padding-top:.3rem}@media print{body{margin:0;max-width:none}.toolbar{display:none}.copy{page-break-after:always}}</style><div class=\"toolbar\"><button onclick=\"window.print()\">Drucken</button></div><h1>Tierärztliche Verschreibung für ein Heimtier</h1><p>Rezept-Nr. {$number} · Ausgestellt am {$issued}</p>";
    foreach (['Besitzerexemplar','Praxisexemplar'] as $copy) {
        $html .= '<section class="copy"><strong>'. $copy .'</strong><p>'. $prescriber.' · '.$esc($v['berufsbezeichnung']).'<br>'. $practice.'<br>Tel. '.$phone.'</p><div class="detail">'.$details.'</div><p class="sig">Unterschrift der verschreibenden Tierärztin / des verschreibenden Tierarztes</p><p>Patient: '.$animal.' · Tierhalter: '.$owner.'</p></section>';
    }
    $html .= '<p>Diese Verschreibung wurde für ein nicht lebensmittellieferndes Heimtier erstellt. Vor Verwendung sind die konkrete Verschreibung und gegebenenfalls einschlägige Sondervorschriften fachlich zu prüfen.</p></html>';
    $hash = hash('sha256', $html);
    $params = [$behandlungId,$positionId > 0 ? $positionId : null,$patientId,(int)$ctx[0],$number,$v['ausgestellt_am'],$v['gueltig_bis'],$v['tierhalter_name'],$v['tierhalter_anschrift'],$v['tier_name'],$v['tierart'],$v['arzneimittel'],$v['staerke'],$v['darreichungsform'],$v['menge'],$v['dosierung'],$v['anwendungsdauer'],$zusammensetzung ?: null,$gebrauch ?: null,$apotheke ?: null,$zusatz ?: null,$html,$hash,$user_id];
    $db->query_params("INSERT INTO vs_humanrezept (behandlung_id,behposition_id,patient_id,besitzer_id,rezeptnummer,ausgestellt_am,gueltig_bis,tierhalter_name,tierhalter_anschrift,tier_name,tierart,arzneimittel,staerke,darreichungsform,menge,dosierung,anwendungsdauer,rezeptur_zusammensetzung,gebrauchsanweisung,apotheke,zusatztext,snapshot_html,snapshot_sha256,user_id) VALUES (".implode(',', array_map(fn($i)=>'$'.$i, range(1,24))).") RETURNING humanrezept_id", $params);
    $result = $db->fetch_row(); $db->free_result();
    if (!$result) { $db->query('ROLLBACK'); api_fail(500, 'Rezept konnte nicht archiviert werden.'); }
    $db->query('COMMIT');
    echo json_encode(['success'=>true,'id'=>(int)$result[0],'nummer'=>$number,'hash'=>$hash], JSON_UNESCAPED_UNICODE);
} else {
    api_fail(400, 'Ungültige Anfrage');
}
