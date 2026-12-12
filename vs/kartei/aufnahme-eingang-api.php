<?php
/*
 *      aufnahme-eingang-api.php
 *      REST-API fuer den Eingangskorb der Notdienst-Tablet-Aufnahme
 *      (aufnahme-eingang.php). Gegenstueck zur oeffentlichen
 *      aufnahme/aufnahme-api.php, ueber die das Tablet in vs_aufnahme
 *      schreibt.
 *
 *      Modul "aufnahme":
 *        list                 offene Tablet-Eingaben
 *        count                Anzahl offener Eingaben (Navbar-Badge)
 *        dubletten/:id        moegliche Bestandskund:innen (Name, Telefon, Mail)
 *        uebernehmen/:id      legt Besitzer+Patient an - oder nur den Patienten
 *                             bei einem gewaehlten bestehenden Besitzer -,
 *                             optional mit Wartezimmer-Eintrag; loescht danach
 *                             die Tablet-Eingabe
 *        verwerfen/:id        loescht die Tablet-Eingabe
 *      Modul "geraet" (nur Sysadmin):
 *        list, create, qr, sperren/:id, entsperren/:id, delete/:id
 *
 *      Besitzer/Patient werden ueber kartei-anlage.php angelegt - dieselbe
 *      Logik wie "Neue Karteikarte" (kartei-api.php).
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/aufnahme_lib.php";
include_once "../vs_lib/bs_form_objects.php"; // wg. changedateformat()
include_once "../vs_office_inc/config.inc.php";
include_once "kartei-anlage.php";

const AUFNAHME_SPALTEN = "a.aufnahme_id, a.eingegangen_am, g.bezeichnung, a.anrede, a.name, a.vorname, a.strasse, a.plz, a.wohnort, " .
    "a.telefon_mobil, a.mail, a.tier_name, a.tierart, a.rasse, a.geschlecht, a.geburtstag, a.farbe, a.chip, " .
    "a.vorstellungsgrund, a.vorerkrankungen";

// QR-Code als PNG (GD): Modul 6 px, Ruhezone 2 Module, Fehlerkorrektur M -
// gleiche Maße wie das frühere phpqrcode::png($text, false, 'M', 6, 2).
function aufnahme_qr_png($text)
{
    $code = (new TCPDF2DBarcode($text, 'QRCODE,M'))->getBarcodeArray();
    $modul = 6; $rand = 2;
    $seite = ($code['num_cols'] + 2 * $rand) * $modul;
    $bild = imagecreate($seite, ($code['num_rows'] + 2 * $rand) * $modul);
    imagecolorallocate($bild, 255, 255, 255); // erste Farbe = Hintergrund
    $schwarz = imagecolorallocate($bild, 0, 0, 0);
    foreach ($code['bcode'] as $z => $zeile) {
        foreach ($zeile as $s => $punkt) {
            if ($punkt) {
                $x = ($s + $rand) * $modul; $y = ($z + $rand) * $modul;
                imagefilledrectangle($bild, $x, $y, $x + $modul - 1, $y + $modul - 1, $schwarz);
            }
        }
    }
    ob_start();
    imagepng($bild);
    return ob_get_clean();
}

function aufnahme_row_to_item($row)
{
    // Verbindung laeuft mit datestyle=german: timestamp kommt als
    // "DD.MM.YYYY HH:MM:SS", date als "DD.MM.YYYY".
    return [
        'id' => (int)$row[0],
        'eingegangen_am' => substr((string)$row[1], 0, 16),
        'geraet' => $row[2],
        'anrede' => $row[3] ?? '',
        'name' => $row[4] ?? '',
        'vorname' => $row[5] ?? '',
        'strasse' => $row[6] ?? '',
        'plz' => $row[7] ?? '',
        'wohnort' => $row[8] ?? '',
        'telefon_mobil' => $row[9] ?? '',
        'mail' => $row[10] ?? '',
        'tier_name' => $row[11] ?? '',
        'tierart' => $row[12] ?? '',
        'rasse' => $row[13] ?? '',
        'geschlecht' => $row[14] ?? '',
        'geburtstag' => $row[15] ?? '',
        'farbe' => $row[16] ?? '',
        'chip' => $row[17] ?? '',
        'vorstellungsgrund' => $row[18] ?? '',
        'vorerkrankungen' => $row[19] ?? '',
    ];
}

function aufnahme_laden($db, $id)
{
    $db->query_params(
        "SELECT " . AUFNAHME_SPALTEN . " FROM vs_aufnahme a JOIN vs_aufnahme_geraet g ON g.geraet_id = a.geraet_id WHERE a.aufnahme_id = $1",
        [$id]
    );
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row) api_fail(404, 'Tablet-Eingabe nicht gefunden (evtl. schon übernommen?)');
    return aufnahme_row_to_item($row);
}

// Nur Ziffern, fuehrende 0049/+49 auf 0 normalisiert - "0171 123 45 67",
// "+49 171 1234567" und "0171/1234567" sollen als gleich gelten.
function aufnahme_telefon_norm($tel)
{
    $d = preg_replace('/\D/', '', (string)$tel);
    if (str_starts_with($d, '0049')) $d = '0' . substr($d, 4);
    elseif (str_starts_with($d, '49') && str_starts_with(trim((string)$tel), '+')) $d = '0' . substr($d, 2);
    return $d;
}

function geraet_row_to_item($row)
{
    return [
        'id' => (int)$row[0],
        'bezeichnung' => $row[1],
        'aktiv' => $row[2] === '1',
        'angelegt_am' => substr((string)$row[3], 0, 16),
        'angelegt_von' => $row[4] ?? '',
        'zuletzt_genutzt' => $row[5] ? substr((string)$row[5], 0, 16) : '',
        'offen' => (int)$row[6],
    ];
}

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? 'list';
    $id = isset($path[2]) ? (int)$path[2] : null;

    if ($module === 'aufnahme') {
        if ($method === 'GET' && $action === 'list') {
            $db->query(
                "SELECT " . AUFNAHME_SPALTEN . " FROM vs_aufnahme a JOIN vs_aufnahme_geraet g ON g.geraet_id = a.geraet_id " .
                "ORDER BY a.eingegangen_am, a.aufnahme_id"
            );
            $items = [];
            while ($row = $db->fetch_row()) $items[] = aufnahme_row_to_item($row);
            $db->free_result();
            echo json_encode(['items' => $items], JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'GET' && $action === 'count') {
            $db->query("SELECT COUNT(*) FROM vs_aufnahme");
            $n = (int)$db->fetch_row()[0];
            $db->free_result();
            echo json_encode(['count' => $n]);
        } elseif ($method === 'GET' && $action === 'dubletten' && $id) {
            $a = aufnahme_laden($db, $id);
            $tel = aufnahme_telefon_norm($a['telefon_mobil']);

            // Grobe Vorauswahl in SQL (gleicher Nachname ODER gleiche Mail
            // ODER irgendeine Telefonnummer endet auf dieselben letzten 6
            // Ziffern), Feinabgleich der Telefonnummern dann in PHP.
            $telSuffix = strlen($tel) >= 6 ? '%' . substr($tel, -6) : null;
            $db->query_params(
                "SELECT besitzer_id, anrede, name, vorname, strasse, plz, wohnort, telefon_1, telefon_2, telefon_mobil, mail, letzterbesuch " .
                "FROM vs_besitzer WHERE lower(trim(name)) = lower($1) " .
                "OR ($2 <> '' AND lower(trim(mail)) = lower($2)) " .
                "OR ($3::text IS NOT NULL AND (" .
                "  regexp_replace(COALESCE(telefon_1,''), '\\D', '', 'g') LIKE $3 OR " .
                "  regexp_replace(COALESCE(telefon_2,''), '\\D', '', 'g') LIKE $3 OR " .
                "  regexp_replace(COALESCE(telefon_mobil,''), '\\D', '', 'g') LIKE $3)) " .
                "ORDER BY letzterbesuch DESC NULLS LAST, besitzer_id DESC LIMIT 50",
                [trim($a['name']), trim($a['mail']), $telSuffix]
            );
            $kandidaten = [];
            while ($row = $db->fetch_row()) {
                $gruende = [];
                if (mb_strtolower(trim((string)$row[2])) === mb_strtolower(trim($a['name']))) {
                    $gruende[] = (mb_strtolower(trim((string)$row[3])) === mb_strtolower(trim($a['vorname'])) && $a['vorname'] !== '')
                        ? 'Name + Vorname' : 'Nachname';
                }
                if ($tel !== '' && in_array($tel, array_map('aufnahme_telefon_norm', [$row[7], $row[8], $row[9]]), true)) {
                    $gruende[] = 'Telefon';
                }
                if ($a['mail'] !== '' && mb_strtolower(trim((string)$row[10])) === mb_strtolower(trim($a['mail']))) {
                    $gruende[] = 'E-Mail';
                }
                if (!$gruende) continue; // nur Telefon-Endziffern zufaellig gleich
                // Je staerker der Treffer, desto weiter oben.
                $gewicht = count($gruende) + (in_array('Name + Vorname', $gruende, true) ? 1 : 0);
                $kandidaten[] = [
                    'id' => (int)$row[0],
                    'anrede' => $row[1] ?? '', 'name' => $row[2] ?? '', 'vorname' => $row[3] ?? '',
                    'strasse' => $row[4] ?? '', 'plz' => $row[5] ?? '', 'wohnort' => $row[6] ?? '',
                    'telefon' => implode(', ', array_filter([$row[7], $row[8], $row[9]])),
                    'mail' => $row[10] ?? '', 'letzterbesuch' => $row[11] ?? '',
                    'gruende' => $gruende, '_gewicht' => $gewicht, 'patienten' => [],
                ];
            }
            $db->free_result();
            usort($kandidaten, fn($x, $y) => $y['_gewicht'] <=> $x['_gewicht']);
            $kandidaten = array_slice($kandidaten, 0, 10);

            foreach ($kandidaten as &$k) {
                unset($k['_gewicht']);
                $db->query_params("SELECT name, tierart, tot FROM vs_patient WHERE besitzer_id = $1 ORDER BY name", [$k['id']]);
                while ($p = $db->fetch_row()) {
                    $k['patienten'][] = ['name' => $p[0], 'tierart' => $p[1], 'tot' => $p[2] === '1'];
                }
                $db->free_result();
            }
            unset($k);

            echo json_encode(['items' => $kandidaten], JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'POST' && $action === 'uebernehmen' && $id) {
            if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            $a = aufnahme_laden($db, $id);
            $bestehenderBesitzer = (int)($data['besitzer_id'] ?? 0);
            $heute = date('Y-m-d');
            $eingang = substr($a['eingegangen_am'], 0, 10); // "DD.MM.YYYY"

            $db->query("BEGIN");
            try {
                if ($bestehenderBesitzer > 0) {
                    $db->query_params("SELECT 1 FROM vs_besitzer WHERE besitzer_id = $1", [$bestehenderBesitzer]);
                    $existiert = $db->fetch_row();
                    $db->free_result();
                    if (!$existiert) api_fail(422, 'Gewählter Besitzer nicht gefunden');
                    $besitzerId = $bestehenderBesitzer;
                    $db->query_params("UPDATE vs_besitzer SET letzterbesuch = $1 WHERE besitzer_id = $2", [$heute, $besitzerId]);
                    $db->free_result();
                } else {
                    $besitzerId = kartei_besitzer_anlegen($db, [
                        'anrede' => $a['anrede'], 'name' => $a['name'], 'vorname' => $a['vorname'],
                        'strasse' => $a['strasse'], 'plz' => $a['plz'], 'wohnort' => $a['wohnort'],
                        'telefon_mobil' => $a['telefon_mobil'], 'mail' => $a['mail'],
                        'briefanrede' => $a['anrede'] === 'Frau' ? 'Sehr geehrte Frau' : ($a['anrede'] === 'Herr' ? 'Sehr geehrter Herr' : ''),
                        'faktor' => 1, 'erstbesuch' => $heute, 'letzterbesuch' => $heute,
                        'memo' => "Selbst erfasst am Notdienst-Tablet ({$a['geraet']}) am {$a['eingegangen_am']}.",
                    ]);
                    if (!$besitzerId) throw new RuntimeException('Besitzer konnte nicht angelegt werden');
                }

                $geschichte = [];
                if ($a['vorstellungsgrund'] !== '') $geschichte[] = "Vorstellungsgrund {$eingang} (Angabe Besitzer, Tablet): " . $a['vorstellungsgrund'];
                if ($a['vorerkrankungen'] !== '') $geschichte[] = "Vorerkrankungen/Medikamente (Angabe Besitzer, Tablet): " . $a['vorerkrankungen'];

                $patientId = kartei_patient_anlegen($db, $besitzerId, [
                    'name' => $a['tier_name'], 'tierart' => $a['tierart'], 'rasse' => $a['rasse'],
                    'geschlecht' => $a['geschlecht'], 'farbe' => $a['farbe'], 'chip' => $a['chip'],
                    'geburtstag' => $a['geburtstag'] !== '' ? changedateformat($a['geburtstag'], 'dd.mm.yyyy', 'yyyy-mm-dd') : null,
                    'erstbesuch' => $heute, 'letzterbesuch' => $heute,
                    'geschichte' => implode("\n", $geschichte),
                ]);
                if (!$patientId) throw new RuntimeException('Patient konnte nicht angelegt werden');

                $wartezimmerId = null;
                if (!empty($data['wartezimmer'])) {
                    $ta = trim((string)($data['ta'] ?? 'EGAL')) ?: 'EGAL';
                    // Ankunft = Zeitpunkt der Tablet-Eingabe, nicht der
                    // Uebernahme - die Wartezeit laeuft ab da.
                    $ankunft = substr($a['eingegangen_am'], 11, 5) . ':00';
                    if ($eingang !== date('d.m.Y')) $ankunft = date('H:i:s'); // Eingabe von gestern o.ae.
                    $memo = substr($ankunft, 0, 5) . ' Besitzer hat sich am Tablet angemeldet (' . $a['tier_name'] . ') [' . $perm['user_name'] . "]\n";
                    $db->query_params(
                        "INSERT INTO vs_wartezimmer (besitzer_id, ankunft, ta, grund, status, memo, datum) " .
                        "VALUES ($1, $2, $3, $4, $5, $6, $7) RETURNING wartezimmer_id",
                        [$besitzerId, $ankunft, mb_substr($ta, 0, 30), $a['tier_name'] . ': ' . $a['vorstellungsgrund'], '', $memo, $heute]
                    );
                    $row = $db->fetch_row();
                    $db->free_result();
                    if (!$row) throw new RuntimeException('Wartezimmer-Eintrag fehlgeschlagen');
                    $wartezimmerId = (int)$row[0];
                }

                $db->query_params("DELETE FROM vs_aufnahme WHERE aufnahme_id = $1", [$id]);
                $db->free_result();
                $db->query("COMMIT");
            } catch (Throwable $e) {
                $db->query("ROLLBACK");
                throw $e;
            }

            echo json_encode([
                'success' => true, 'besitzer_id' => $besitzerId, 'patient_id' => $patientId,
                'wartezimmer_id' => $wartezimmerId,
            ]);
        } elseif ($method === 'DELETE' && $action === 'verwerfen' && $id) {
            if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
            $db->query_params("DELETE FROM vs_aufnahme WHERE aufnahme_id = $1 RETURNING aufnahme_id", [$id]);
            $row = $db->fetch_row();
            $db->free_result();
            if (!$row) api_fail(404, 'Tablet-Eingabe nicht gefunden');
            echo json_encode(['success' => true]);
        } else {
            api_fail(400, 'Ungültige Anfrage');
        }
    } elseif ($module === 'geraet') {
        // Tablets freischalten ist ein Sicherheitsthema (wer den Token hat,
        // kann in den Eingangskorb schreiben) - deshalb nur Sysadmin,
        // serverseitig hart geprueft.
        if (!$perm['is_sysadmin']) api_fail(403, 'Nur für Systemadministratoren');

        if ($method === 'GET' && $action === 'list') {
            $db->query(
                "SELECT g.geraet_id, g.bezeichnung, g.aktiv, g.angelegt_am, g.angelegt_von, g.zuletzt_genutzt, " .
                "(SELECT COUNT(*) FROM vs_aufnahme a WHERE a.geraet_id = g.geraet_id) " .
                "FROM vs_aufnahme_geraet g ORDER BY g.bezeichnung, g.geraet_id"
            );
            $items = [];
            while ($row = $db->fetch_row()) $items[] = geraet_row_to_item($row);
            $db->free_result();
            echo json_encode([
                'items' => $items,
                // Vorschlag fuer die Tablet-Adresse: gleicher Rechner, eigener
                // Port (siehe my_nginx.conf). Im UI aenderbar, da der Browser
                // am Server selbst oft nur "localhost" sieht.
                'url_vorschlag' => 'http://' . preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? 'localhost') . ':' . AUFNAHME_TABLET_PORT . '/aufnahme/',
            ], JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'POST' && $action === 'create') {
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            $bezeichnung = trim((string)($data['bezeichnung'] ?? ''));
            if ($bezeichnung === '') api_fail(422, 'Bezeichnung ist erforderlich');
            if (mb_strlen($bezeichnung) > 60) api_fail(422, 'Bezeichnung ist zu lang (höchstens 60 Zeichen)');

            $dbKey = ($_SESSION['vs_active_db'] ?? 'demo') === 'neu' ? 'neu' : 'demo';
            $token = aufnahme_token_erzeugen($dbKey);
            $db->query_params(
                "INSERT INTO vs_aufnahme_geraet (bezeichnung, token_hash, aktiv, angelegt_am, angelegt_von) VALUES ($1, $2, '1', $3, $4) RETURNING geraet_id",
                [$bezeichnung, aufnahme_token_hash($token), date('Y-m-d H:i:s'), $perm['user_name']]
            );
            $row = $db->fetch_row();
            $db->free_result();
            if (!$row) api_fail(500, 'Anlegen fehlgeschlagen');
            http_response_code(201);
            // Der Klartext-Token wird nur hier ein einziges Mal ausgeliefert.
            echo json_encode(['id' => (int)$row[0], 'token' => $token, 'success' => true]);
        } elseif ($method === 'POST' && $action === 'qr') {
            // QR-Code der Einrichtungs-Adresse, damit sie nicht von Hand ins
            // Tablet getippt werden muss. Serverseitig mit dem QR-Generator aus
            // TCPDF erzeugt (wie die TSE-QR-Codes auf der Rechnung).
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            $text = (string)($data['text'] ?? '');
            if ($text === '' || strlen($text) > 500) api_fail(422, 'Ungültiger Text');
            require_once __DIR__ . '/../vendor/autoload.php';
            require_once __DIR__ . '/../vendor/tecnickcom/tcpdf/tcpdf_barcodes_2d.php';
            $png = aufnahme_qr_png($text);
            echo json_encode(['data_uri' => 'data:image/png;base64,' . base64_encode($png)]);
        } elseif ($method === 'POST' && ($action === 'sperren' || $action === 'entsperren') && $id) {
            $db->query_params(
                "UPDATE vs_aufnahme_geraet SET aktiv = $1 WHERE geraet_id = $2 RETURNING geraet_id",
                [$action === 'sperren' ? '0' : '1', $id]
            );
            $row = $db->fetch_row();
            $db->free_result();
            if (!$row) api_fail(404, 'Gerät nicht gefunden');
            echo json_encode(['success' => true]);
        } elseif ($method === 'DELETE' && $action === 'delete' && $id) {
            $db->query_params("SELECT COUNT(*) FROM vs_aufnahme WHERE geraet_id = $1", [$id]);
            $offen = (int)$db->fetch_row()[0];
            $db->free_result();
            if ($offen > 0) api_fail(422, "Von diesem Gerät liegen noch {$offen} offene Eingaben vor - erst übernehmen oder verwerfen (oder das Gerät nur sperren).");
            $db->query_params("DELETE FROM vs_aufnahme_geraet WHERE geraet_id = $1 RETURNING geraet_id", [$id]);
            $row = $db->fetch_row();
            $db->free_result();
            if (!$row) api_fail(404, 'Gerät nicht gefunden');
            echo json_encode(['success' => true]);
        } else {
            api_fail(400, 'Ungültige Anfrage');
        }
    } else {
        api_fail(400, 'Unbekannte Ressource');
    }

    $db->close();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
