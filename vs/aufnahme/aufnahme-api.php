<?php
/*
 *      aufnahme-api.php
 *      Oeffentliche JSON-API fuer das Notdienst-Tablet (aufnahme/index.html).
 *
 *      Sicherheitsmodell - das Tablet ist in fremden Haenden:
 *      - Kein Benutzer-Login und keine PHP-Session. Das Tablet weist sich mit
 *        einem Geraete-Token aus (Header X-Aufnahme-Token, siehe
 *        vs_lib/aufnahme_lib.php), der in vs_aufnahme_geraet freigeschaltet
 *        sein muss und jederzeit gesperrt werden kann.
 *      - Die API kann NUR schreiben, und zwar ausschliesslich in die
 *        Zwischentabelle vs_aufnahme. Es gibt keinen Endpunkt, der
 *        Besitzer-, Patienten- oder bereits erfasste Aufnahmedaten liefert -
 *        "meta" gibt nur die Auswahllisten (Tierarten etc.) heraus.
 *      - Begrenzung je Geraet gegen Massen-Eingaben (Spielerei/Spam).
 *
 *      Im Netzwerk ist zusaetzlich nur dieses Verzeichnis ueber einen eigenen
 *      Port erreichbar (siehe my_nginx.conf, server-Block "Notdienst-Tablet").
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/aufnahme_lib.php";
include_once "../kartei/kartei-config.php"; // patientenkarte_geschlecht_options()

const AUFNAHME_MAX_PRO_10_MIN = 20;
const AUFNAHME_MAX_OFFEN_PRO_GERAET = 200;

try {
    $token = $_SERVER['HTTP_X_AUFNAHME_TOKEN'] ?? '';
    $constring = aufnahme_token_constring($token);
    if ($constring === null) {
        api_fail(401, 'Dieses Gerät ist nicht eingerichtet.');
    }

    $db = new vs_db(vs_dbtyp, $constring);
    $db->connect();

    $db->query_params(
        "SELECT geraet_id, bezeichnung FROM vs_aufnahme_geraet WHERE token_hash = $1 AND aktiv = '1'",
        [aufnahme_token_hash($token)]
    );
    $geraet = $db->fetch_row();
    $db->free_result();
    if (!$geraet) {
        api_fail(401, 'Dieses Gerät ist nicht (mehr) freigeschaltet. Bitte wenden Sie sich an das Praxisteam.');
    }
    $geraetId = (int)$geraet[0];

    $method = $_SERVER['REQUEST_METHOD'];
    $action = $_GET['action'] ?? '';

    if ($method === 'GET' && $action === 'meta') {
        $db->query("SELECT bezeichnung FROM vs_tierart WHERE COALESCE(bezeichnung,'') <> '' ORDER BY bezeichnung");
        $tierarten = [];
        while ($row = $db->fetch_row()) $tierarten[] = $row[0];
        $db->free_result();

        echo json_encode([
            'geraet' => $geraet[1],
            'anrede_options' => aufnahme_anrede_options(),
            'tierart_options' => $tierarten,
            'geschlecht_options' => patientenkarte_geschlecht_options(),
        ], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'submit') {
        $data = json_decode(file_get_contents('php://input'), true);
        if (!is_array($data)) api_fail(400, 'Ungültige Anfrage');

        if (empty($data['einwilligung'])) {
            api_fail(422, 'Bitte bestätigen Sie die Datenschutzhinweise.');
        }
        if (empty($data['zahlung'])) {
            api_fail(422, 'Bitte bestätigen Sie die Zahlungshinweise.');
        }

        $werte = [];
        foreach (aufnahme_fields() as $name => $def) {
            $v = trim((string)($data[$name] ?? ''));
            if (!empty($def['required']) && $v === '') {
                api_fail(422, $def['label'] . ' fehlt.');
            }
            if (($def['type'] ?? '') === 'date') {
                if ($v === '') {
                    $v = null;
                } else {
                    $d = DateTime::createFromFormat('!Y-m-d', $v);
                    if (!$d || $d->format('Y-m-d') !== $v || $v > date('Y-m-d') || $v < '1950-01-01') {
                        api_fail(422, $def['label'] . ' ist ungültig.');
                    }
                }
            } elseif (mb_strlen($v) > $def['max']) {
                api_fail(422, $def['label'] . ' ist zu lang (höchstens ' . $def['max'] . ' Zeichen).');
            }
            $werte[$name] = $v;
        }
        if (!preg_match('/\d/', $werte['strasse'])) {
            api_fail(422, 'Bitte geben Sie auch die Hausnummer an.');
        }
        if ($werte['plz'] !== '' && !preg_match('/^\d{5}$/', $werte['plz'])) {
            api_fail(422, 'Die PLZ muss aus 5 Ziffern bestehen.');
        }
        if ($werte['mail'] !== '' && !filter_var($werte['mail'], FILTER_VALIDATE_EMAIL)) {
            api_fail(422, 'Die E-Mail-Adresse ist ungültig.');
        }
        if ($werte['anrede'] !== '' && !in_array($werte['anrede'], aufnahme_anrede_options(), true)) {
            api_fail(422, 'Anrede ist ungültig.');
        }
        if ($werte['geschlecht'] !== '' && !in_array($werte['geschlecht'], patientenkarte_geschlecht_options(), true)) {
            api_fail(422, 'Geschlecht ist ungültig.');
        }

        // PHP-Zeit statt now(), wie im Wartezimmer (App- und DB-Zeitzone
        // koennen auseinanderliegen).
        $jetzt = date('Y-m-d H:i:s');

        $db->query_params(
            "SELECT COUNT(*) FILTER (WHERE eingegangen_am > $2), COUNT(*) FROM vs_aufnahme WHERE geraet_id = $1",
            [$geraetId, date('Y-m-d H:i:s', time() - 600)]
        );
        $zaehler = $db->fetch_row();
        $db->free_result();
        if ((int)$zaehler[0] >= AUFNAHME_MAX_PRO_10_MIN || (int)$zaehler[1] >= AUFNAHME_MAX_OFFEN_PRO_GERAET) {
            api_fail(429, 'Gerade sind zu viele Anmeldungen offen. Bitte wenden Sie sich an das Praxisteam.');
        }

        $cols = array_merge(['geraet_id', 'eingegangen_am', 'einwilligung_am'], array_keys($werte));
        $values = array_merge([$geraetId, $jetzt, $jetzt], array_values($werte));
        $placeholders = array_map(fn($i) => '$' . ($i + 1), array_keys($cols));
        $db->query_params(
            "INSERT INTO vs_aufnahme (" . implode(',', $cols) . ") VALUES (" . implode(',', $placeholders) . ")",
            $values
        );
        $ok = $db->result !== false;
        $db->free_result();
        if (!$ok) api_fail(500, 'Speichern fehlgeschlagen. Bitte wenden Sie sich an das Praxisteam.');

        $db->query_params("UPDATE vs_aufnahme_geraet SET zuletzt_genutzt = $1 WHERE geraet_id = $2", [$jetzt, $geraetId]);
        $db->free_result();

        // Bewusst keine ID o.ae. zurueck - das Tablet soll nichts ueber
        // gespeicherte Datensaetze erfahren.
        http_response_code(201);
        echo json_encode(['success' => true]);
    } else {
        api_fail(400, 'Ungültige Anfrage');
    }

    $db->close();
} catch (Throwable $e) {
    error_log('aufnahme-api: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Interner Fehler. Bitte wenden Sie sich an das Praxisteam.']);
}
