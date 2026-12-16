<?php
/*
 *      kartei-api.php
 *      REST-API fuer Besitzerkarte und Patientenkarte.
 *      Anders als zentral-api.php (generisches CRUD fuer flache Stammdaten-
 *      Lookup-Tabellen) bildet dieses API die beiden zentralen Karteikarte-
 *      Entitaeten vs_besitzer/vs_patient ab, inkl. ihrer Beziehung
 *      zueinander sowie ein paar Kennzahlen (Umsatz, Behandlungen), wie sie
 *      vorher nur in kartei/besitzer_info.php bzw. patient_info.php standen.
 *
 *      Loeschen (Besitzer/Patient) wie a_del_besitzer/a_del_patient in
 *      kartei.php: nur moeglich, wenn keine verknuepften Patienten
 *      (Besitzer) bzw. Behandlungen (Patient) mehr existieren - im Original
 *      per FK ON DELETE RESTRICT erzwungen, hier vorab klar geprueft statt
 *      eines rohen DB-Fehlers; ein verbleibender unerwarteter FK-Konflikt
 *      (z.B. vs_bes_event/vs_rechnung beim Besitzer) wird ueber
 *      $db->result === false ebenfalls sauber abgefangen. Foto-Upload
 *      (patient/foto, wie das "bild"-Feld in kartei.php a_post_edit_patient -
 *      hier mit zufaelligem Dateinamen statt des ungeprueften Original-
 *      Client-Dateinamens) und Besitzerwechsel (patient/besitzerwechsel, wie
 *      patient_neuer_besitzer()/a_karte_post_besitzer_wechsel, parametrisiert
 *      statt roh interpoliert) sind ebenfalls Teil dieses Entwurfs.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php"; // wg. changedateformat() (field_to_json)
include_once "../vs_office_inc/config.inc.php";
include_once "kartei-config.php";
include_once "kartei-anlage.php"; // kartei_besitzer_anlegen()/kartei_patient_anlegen()/derive_kastriert()
include_once "../vs_lib/leitweg_id.php";

// Leitweg-ID (fuer XRechnung) vor dem Speichern normalisieren und pruefen;
// leer bleibt erlaubt, da nur Behoerden-Besitzer eine brauchen.
function besitzer_leitweg_id_pruefen(&$data)
{
    if (!array_key_exists('leitweg_id', $data)) return;
    $data['leitweg_id'] = leitweg_id_normalisieren($data['leitweg_id']);
    if ($data['leitweg_id'] === '') return;
    $fehler = leitweg_id_fehler($data['leitweg_id']);
    if ($fehler) api_fail(422, $fehler);
}

// Wie die beiden Karten rechts oben in der klassischen Karteikarte
// (bes_area() in besitzer_functions.php, Zeile ~306-359): Summe der noch
// offenen Betraege getrennt nach "schon einer Sammelrechnung zugeordnet"
// (rechnung_id>0) und "noch gar keiner Rechnung/Quittung zugeordnet"
// (rechnung_id<1 und >-1000, schliesst das Einzelrechnung/Quittung-Sentinel
// -1000 aus). Von besitzer/get UND patient/get genutzt (beide Ladepfade der
// Karteikarte - siehe karteikarte.php::loadBesitzer()/
// loadPatient()).
function besitzer_rechnungsstatus($db, $besitzerId)
{
    $db->query_params(
        "SELECT COALESCE(SUM(b.offen),0) FROM vs_behandlung b, vs_patient p " .
        "WHERE b.patient_id = p.patient_id AND p.besitzer_id = $1 AND b.rechnung_id > 0",
        [$besitzerId]
    );
    $unbezahlteRechnungen = (float)$db->fetch_row()[0];
    $db->free_result();

    $db->query_params(
        "SELECT COALESCE(SUM(b.offen),0) FROM vs_behandlung b, vs_patient p " .
        "WHERE b.patient_id = p.patient_id AND p.besitzer_id = $1 AND b.rechnung_id < 1 AND b.rechnung_id > -1000",
        [$besitzerId]
    );
    $offeneBehandlungen = (float)$db->fetch_row()[0];
    $db->free_result();

    return ['unbezahlte_rechnungen' => $unbezahlteRechnungen, 'offene_behandlungen' => $offeneBehandlungen];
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

    // ========== LOOKUPS (Auswahllisten fuer die select-Felder) ==========
    if ($module === 'lookups' && $method === 'GET') {
        $lookups = [];

        $db->query("SELECT bezeichnung FROM vs_anrede ORDER BY anrede_id");
        $lookups['anrede'] = [];
        while ($row = $db->fetch_row()) $lookups['anrede'][] = $row[0];
        $db->free_result();

        $db->query("SELECT bezeichnung FROM vs_titel ORDER BY titel_id");
        $lookups['titel'] = [];
        while ($row = $db->fetch_row()) $lookups['titel'][] = $row[0];
        $db->free_result();

        $db->query("SELECT bezeichnung FROM vs_briefanrede ORDER BY briefanrede_id");
        $lookups['briefanrede'] = [];
        while ($row = $db->fetch_row()) $lookups['briefanrede'][] = $row[0];
        $db->free_result();

        $db->query("SELECT bezeichnung FROM vs_tierart ORDER BY bezeichnung");
        $lookups['tierart'] = [];
        while ($row = $db->fetch_row()) $lookups['tierart'][] = $row[0];
        $db->free_result();

        // Join ueber tierart_id statt der alten Freitext-Spalte vs_rasse.tierart:
        // die Stammdaten-Pflege (stamm-config.php) schreibt nur noch tierart_id,
        // das Legacy-Feld tierart bleibt bei neu angelegten Rassen leer.
        $db->query("SELECT r.bezeichnung, t.bezeichnung FROM vs_rasse r LEFT JOIN vs_tierart t ON t.tierart_id = r.tierart_id ORDER BY r.bezeichnung");
        $lookups['rasse'] = [];
        while ($row = $db->fetch_row()) $lookups['rasse'][] = ['bezeichnung' => $row[0], 'tierart' => $row[1]];
        $db->free_result();

        $lookups['geschlecht'] = patientenkarte_geschlecht_options();
        // Als value/label-Paare (nicht als '0'=>'Normal (PDF)' o.ae. Assoziativ-
        // Array): PHP wuerde rein numerische String-Keys beim json_encode()
        // stillschweigend zu einer neu durchnummerierten Liste umbauen und die
        // eigentlichen Codes '0'/'1'/'2' dabei verlieren.
        $lookups['e_rechnung_typ'] = besitzerkarte_e_rechnung_typ_options();

        echo json_encode($lookups, JSON_UNESCAPED_UNICODE);
        $db->close();
        exit();
    }

    // ========== BESITZER ==========
    if ($module === 'besitzer') {
        $fields = besitzerkarte_fields();

        if ($method === 'GET' && $action === 'list') {
            $q = trim($_GET['q'] ?? '');
            // 'force' = explizite Suchauslösung (Enter/"Ok", siehe
            // kartei-suchen.php::onKeydown()) - dann wie in der
            // Klassik (handle_kk_search.php) keine Mindestlaenge, auch ein
            // leeres Feld liefert dann via LIKE '%%' alle Treffer.
            $force = !empty($_GET['force']);
            if (!$force && mb_strlen($q) < 2) {
                echo json_encode([]);
                $db->close();
                exit();
            }
            // feld steuert, welche Spalte(n) durchsucht werden - Default
            // 'name' entspricht 1:1 dem bisherigen Verhalten (siehe
            // karteikarte.php::doWechselSearch(), einziger bisheriger
            // Aufrufer, schickt kein feld mit). Fuer kartei-suchen.php
            // ergaenzt um 'adresse' (Strasse) und 'telefon' - wie die
            // Kriterien "Adresse"/"Telefon" in der Klassik
            // (handle_kk_search.php, krit=2/5).
            $feld = $_GET['feld'] ?? 'name';
            // Komma-Einschraenkung wie in der Klassik (handle_kk_search.php
            // krit=1/2): "Name,Vorname" bzw. "Strasse,Wohnort" - ein Komma
            // im Suchtext splittet in zwei UND-verknuepfte Teilkriterien.
            // Ein leerer zweiter Teil (z.B. "Baumann,") verhaelt sich wie in
            // der Klassik permissiv (matcht dort jeden Wert), nicht wie ein
            // Fehler.
            $parts = explode(',', $q, 2);
            if ($feld === 'name' && count($parts) === 2) {
                $where = "name LIKE $1 AND vorname LIKE $2";
                $params = ['%' . trim($parts[0]) . '%', '%' . trim($parts[1]) . '%'];
            } elseif ($feld === 'adresse' && count($parts) === 2) {
                $where = "strasse LIKE $1 AND wohnort LIKE $2";
                $params = ['%' . trim($parts[0]) . '%', '%' . trim($parts[1]) . '%'];
            } else {
                $where = match ($feld) {
                    'adresse' => "strasse LIKE $1",
                    'telefon' => "telefon_1 LIKE $1 OR telefon_2 LIKE $1 OR telefon_mobil LIKE $1",
                    default => "name LIKE $1 OR vorname LIKE $1 OR wohnort LIKE $1",
                };
                $params = ['%' . $q . '%'];
            }
            // Gesamttrefferzahl (ohne LIMIT) zusaetzlich zu den ersten 50 -
            // per Header statt im Body, damit die Antwortform fuer die
            // anderen Aufrufer (Terminkalender, Wartezimmer, Besitzer-/
            // Patientenkarte, siehe Datei-Kommentar) unveraendert bleibt.
            // Nur kartei-suchen.php liest den Header aus, um bei
            // abgeschnittenen Ergebnissen "X von Y Treffern" anzuzeigen.
            $db->query_params("SELECT count(*) FROM vs_besitzer WHERE $where", $params);
            $total = (int)($db->fetch_row()[0] ?? 0);
            $db->free_result();
            header("X-Total-Count: $total");
            $db->query_params(
                "SELECT besitzer_id, name, vorname, plz, wohnort, telefon_1 FROM vs_besitzer " .
                "WHERE $where ORDER BY name, vorname LIMIT 50",
                $params
            );
            $result = [];
            while ($row = $db->fetch_row()) {
                $result[] = [
                    'id' => (int)$row[0], 'name' => $row[1], 'vorname' => $row[2],
                    'plz' => $row[3], 'wohnort' => $row[4], 'telefon_1' => $row[5],
                ];
            }
            $db->free_result();
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'GET' && $action === 'get' && $id) {
            $cols = array_merge(['besitzer_id'], array_map(fn($n, $d) => field_column($n, $d), array_keys($fields), $fields));
            $db->query_params("SELECT " . implode(',', $cols) . " FROM vs_besitzer WHERE besitzer_id = $1", [$id]);
            $row = $db->fetch_row();
            if ($db->num_rows() < 1) {
                $db->free_result();
                api_fail(404, 'Besitzer nicht gefunden');
            }
            $named = array_combine($cols, $row);
            $item = row_to_item($named, $named['besitzer_id'], $fields);
            $item['_version'] = row_version($row);
            $db->free_result();

            $db->query_params("SELECT patient_id, name, tierart, rasse, tot FROM vs_patient WHERE besitzer_id = $1 ORDER BY name", [$id]);
            $patients = [];
            while ($p = $db->fetch_row()) {
                $patients[] = ['id' => (int)$p[0], 'name' => $p[1], 'tierart' => $p[2], 'rasse' => $p[3], 'tot' => $p[4] === '1'];
            }
            $db->free_result();

            // Default-Patient, wenn nur besitzer_id (kein patient_id) bekannt
            // ist - fuer karteikarte.php, das dann direkt in diesen
            // Patienten statt in einen Auswahlbildschirm springt. Klassik
            // (kartei.php::a_karte_show_behandlung) nimmt dafuer die erste
            // Zeile einer UNSORTIERTEN vs_patient-Abfrage (faktisch
            // zufaellige DB-Reihenfolge, kein echtes Kriterium) - hier
            // bewusst durch ein deterministisches ersetzt: der Patient mit
            // der zuletzt datierten Behandlung (wie die Klassik es fuer die
            // BEHANDLUNG selbst schon tut, "order by datum desc, behandlung_id
            // desc"). Patienten ganz ohne Behandlung fallen ans Ende,
            // Tiebreak per kleinster patient_id (stabil, nicht "zufaellig").
            $defaultPatientId = null;
            if ($patients) {
                $db->query_params(
                    "SELECT p.patient_id FROM vs_patient p LEFT JOIN vs_behandlung b ON b.patient_id = p.patient_id " .
                    "WHERE p.besitzer_id = $1 ORDER BY b.datum DESC NULLS LAST, b.behandlung_id DESC NULLS LAST, p.patient_id ASC LIMIT 1",
                    [$id]
                );
                $defRow = $db->fetch_row();
                $db->free_result();
                $defaultPatientId = $defRow ? (int)$defRow[0] : null;
            }

            $db->query_params(
                "SELECT COALESCE(SUM(b.brutto),0), COUNT(*) FROM vs_behandlung b, vs_patient p " .
                "WHERE b.patient_id = p.patient_id AND p.besitzer_id = $1", [$id]
            );
            $stat = $db->fetch_row();
            $db->free_result();
            $umsatz = (float)$stat[0];
            $anzahl = (int)$stat[1];

            $rechnungsstatus = besitzer_rechnungsstatus($db, $id);

            $item['kann_loeschen'] = count($patients) === 0;

            echo json_encode([
                'item' => $item,
                'patients' => $patients,
                'default_patient_id' => $defaultPatientId,
                'stats' => array_merge([
                    'gesamtumsatz' => $umsatz,
                    'anzahl_behandlungen' => $anzahl,
                    'umsatz_pro_behandlung' => $anzahl > 0 ? round($umsatz / $anzahl, 2) : 0,
                ], $rechnungsstatus),
            ], JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'POST' && $action === 'create') {
            if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            require_fields($fields, $data);
            besitzer_leitweg_id_pruefen($data);

            $newId = kartei_besitzer_anlegen($db, $data);
            if (!$newId) api_fail(500, 'Anlegen fehlgeschlagen');
            http_response_code(201);
            echo json_encode(['id' => $newId, 'success' => true]);
        } elseif ($method === 'PUT' && $action === 'update' && $id) {
            if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            require_fields($fields, $data);
            besitzer_leitweg_id_pruefen($data);

            $cols = array_merge(['besitzer_id'], array_map(fn($n, $d) => field_column($n, $d), array_keys($fields), $fields));
            $db->query_params("SELECT " . implode(',', $cols) . " FROM vs_besitzer WHERE besitzer_id = $1", [$id]);
            $current = $db->fetch_row();
            if ($db->num_rows() < 1) {
                $db->free_result();
                api_fail(404, 'Besitzer nicht gefunden');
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
            $db->query_params("UPDATE vs_besitzer SET " . implode(',', $sets) . " WHERE besitzer_id = \$$i", $values);
            $db->free_result();
            echo json_encode(['success' => true, 'id' => (int)$id]);
        } elseif ($method === 'DELETE' && $action === 'delete' && $id) {
            if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
            $db->query_params("SELECT 1 FROM vs_besitzer WHERE besitzer_id = $1", [$id]);
            $exists = $db->fetch_row();
            $db->free_result();
            if (!$exists) api_fail(404, 'Besitzer nicht gefunden');

            // Wie im Original (a_del_besitzer in kartei.php, dort per FK ON
            // DELETE RESTRICT erzwungen): Loeschen nur, wenn keine Patienten
            // mehr zu diesem Besitzer existieren.
            $db->query_params("SELECT 1 FROM vs_patient WHERE besitzer_id = $1 LIMIT 1", [$id]);
            $hasPatients = $db->fetch_row();
            $db->free_result();
            if ($hasPatients) {
                api_fail(422, 'Kann nicht gelöscht werden: es gibt noch Patienten zu diesem Besitzer. Bitte diese zuerst löschen.');
            }

            $db->query_params("DELETE FROM vs_besitzer WHERE besitzer_id = $1", [$id]);
            if ($db->result === false) {
                api_fail(422, 'Kann nicht gelöscht werden: es bestehen noch abhängige Datensätze (z.B. Rechnungen/Termine).');
            }
            $db->free_result();
            echo json_encode(['success' => true, 'id' => (int)$id]);
        } else {
            api_fail(400, 'Ungültige Anfrage');
        }

    // ========== PATIENT ==========
    } elseif ($module === 'patient') {
        $fields = patientenkarte_fields();

        if ($method === 'GET' && $action === 'list') {
            $besitzerId = $_GET['besitzer_id'] ?? null;
            if ($besitzerId) {
                $db->query_params(
                    "SELECT p.patient_id, p.name, p.tierart, p.rasse, p.tot, b.besitzer_id, b.name, b.vorname " .
                    "FROM vs_patient p JOIN vs_besitzer b ON b.besitzer_id = p.besitzer_id " .
                    "WHERE p.besitzer_id = $1 ORDER BY p.name", [$besitzerId]
                );
            } else {
                $q = trim($_GET['q'] ?? '');
                $feld = $_GET['feld'] ?? 'name';
                $force = !empty($_GET['force']);
                // Numerischer Kurzschluss (direkte patient_id-Suche, wie
                // Klassik-case 11 is_numeric()) gilt NUR fuer feld='name'
                // (Default) - bei feld='chip' koennen Tato-/Chip-Nummern
                // ebenfalls rein numerisch sein und muessen weiterhin per
                // LIKE gegen p.id gesucht werden, nicht als patient_id.
                // Deshalb auch VOR dem Mindestlaenge-Gate geprueft: eine
                // 1-stellige ID ist ein gueltiger exakter Treffer, waehrend
                // ein 1-stelliger Freitext fuer Name/Rasse/etc. zu
                // unspezifisch waere.
                if ($feld === 'name' && is_numeric($q)) {
                    $db->query_params(
                        "SELECT p.patient_id, p.name, p.tierart, p.rasse, p.tot, b.besitzer_id, b.name, b.vorname " .
                        "FROM vs_patient p JOIN vs_besitzer b ON b.besitzer_id = p.besitzer_id " .
                        "WHERE p.patient_id = $1", [(int)$q]
                    );
                } elseif (!$force && mb_strlen($q) < 2) {
                    echo json_encode([]);
                    $db->close();
                    exit();
                } else {
                    $where = match ($feld) {
                        'rasse' => 'p.rasse LIKE $1',
                        'chip' => 'p.id LIKE $1',
                        'eupass' => 'p.eupass LIKE $1',
                        default => 'p.name LIKE $1 OR b.name LIKE $1 OR b.vorname LIKE $1',
                    };
                    // Gesamttrefferzahl siehe Kommentar bei besitzer/list oben.
                    $db->query_params(
                        "SELECT count(*) FROM vs_patient p JOIN vs_besitzer b ON b.besitzer_id = p.besitzer_id " .
                        "WHERE $where", ['%' . $q . '%']
                    );
                    $total = (int)($db->fetch_row()[0] ?? 0);
                    $db->free_result();
                    header("X-Total-Count: $total");
                    $db->query_params(
                        "SELECT p.patient_id, p.name, p.tierart, p.rasse, p.tot, b.besitzer_id, b.name, b.vorname " .
                        "FROM vs_patient p JOIN vs_besitzer b ON b.besitzer_id = p.besitzer_id " .
                        "WHERE $where ORDER BY p.name LIMIT 50", ['%' . $q . '%']
                    );
                }
            }
            $result = [];
            while ($row = $db->fetch_row()) {
                $result[] = [
                    'id' => (int)$row[0], 'name' => $row[1], 'tierart' => $row[2], 'rasse' => $row[3], 'tot' => $row[4] === '1',
                    'besitzer_id' => (int)$row[5], 'besitzer_name' => $row[6], 'besitzer_vorname' => $row[7],
                ];
            }
            $db->free_result();
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'GET' && $action === 'get' && $id) {
            $cols = array_merge(['patient_id', 'besitzer_id', 'bild'], array_map(fn($n, $d) => field_column($n, $d), array_keys($fields), $fields));
            $db->query_params("SELECT " . implode(',', $cols) . " FROM vs_patient WHERE patient_id = $1", [$id]);
            $row = $db->fetch_row();
            if ($db->num_rows() < 1) {
                $db->free_result();
                api_fail(404, 'Patient nicht gefunden');
            }
            $named = array_combine($cols, $row);
            $item = row_to_item($named, $named['patient_id'], $fields);
            $item['_version'] = row_version($row);
            $item['has_foto'] = !empty($named['bild']);
            $db->free_result();

            $db->query_params(
                "SELECT to_char(datum, 'YYYY-MM-DD'), pat_gewicht FROM vs_behandlung " .
                "WHERE patient_id = $1 AND pat_gewicht > 0 " .
                "ORDER BY datum, behandlung_id",
                [$id]
            );
            $gewichtshistorie = [];
            while ($gewicht = $db->fetch_row()) {
                $gewichtshistorie[] = [
                    'datum' => $gewicht[0],
                    'gewicht' => (float)$gewicht[1],
                ];
            }
            $db->free_result();
            if ($gewichtshistorie) {
                $item['gewicht'] = $gewichtshistorie[count($gewichtshistorie) - 1]['gewicht'];
            }
            // Steuert, ob das Frontend den Papierkorb ueberhaupt erst
            // anzeigt (statt den Nutzer klicken zu lassen und dann mit 422
            // abzuweisen) - dieselbe Bedingung wie in patient/delete.
            $db->query_params("SELECT 1 FROM vs_behandlung WHERE patient_id = $1 LIMIT 1", [$id]);
            $item['kann_loeschen'] = !$db->fetch_row();
            $db->free_result();

            $db->query_params(
                "SELECT besitzer_id, titel, name, vorname, strasse, plz, wohnort, telefon_1, telefon_2, telefon_mobil, mail, faktor FROM vs_besitzer WHERE besitzer_id = $1",
                [$named['besitzer_id']]
            );
            $b = $db->fetch_row();
            $db->free_result();
            $besitzer = $b ? [
                // titel/strasse/wohnort/telefon_1 werden fuer den Browser-Tab-
                // Titel gebraucht (siehe karteikarte.php), Format wie
                // make_title() in besitzer_functions.php. telefon_2/telefon_mobil
                // fuer die Kopf-Karte in karteikarte.php, wie bes_area()
                // in besitzer_functions.php. faktor fuer den GOT-Standard-
                // Faktor-Vorschlag bei Leistungspositionen (wie
                // make_pos_kurz()/make_pos_all() in position_functions.php).
                'id' => (int)$b[0], 'titel' => $b[1], 'name' => $b[2], 'vorname' => $b[3], 'strasse' => $b[4],
                'plz' => $b[5], 'wohnort' => $b[6], 'telefon_1' => $b[7], 'telefon_2' => $b[8], 'telefon_mobil' => $b[9], 'mail' => $b[10],
                'faktor' => $b[11] !== null ? (float)$b[11] : null,
            ] : null;
            $besitzerRechnungsstatus = $besitzer ? besitzer_rechnungsstatus($db, $besitzer['id']) : null;

            $db->query_params(
                "SELECT patimpfung_id, datum, text, charge, nachimpfung FROM vs_patimpfung WHERE patient_id = $1 ORDER BY datum",
                [$id]
            );
            $impfungen = [];
            while ($imp = $db->fetch_row()) {
                $impfungen[] = ['id' => (int)$imp[0], 'datum' => $imp[1], 'text' => $imp[2], 'charge' => $imp[3], 'nachimpfung' => $imp[4]];
            }
            $db->free_result();

            $vorJahr = date('Y-m-d', strtotime('-365 days'));
            $db->query_params(
                "SELECT COALESCE(SUM(brutto),0) FROM vs_behandlung WHERE patient_id = $1 AND datum > $2",
                [$id, $vorJahr]
            );
            $stat = $db->fetch_row();
            $db->free_result();

            // Geschwister-Patienten desselben Besitzers - fuer den
            // Patienten-Umschalter in karteikarte.php (analog zu
            // besitzer/get oben), auch wenn ueber ?patient_id=NNN direkt
            // eingestiegen wurde (ohne vorherigen besitzer/get-Aufruf).
            $patients = [];
            if ($besitzer) {
                $db->query_params("SELECT patient_id, name, tierart, rasse, tot FROM vs_patient WHERE besitzer_id = $1 ORDER BY name", [$besitzer['id']]);
                while ($p = $db->fetch_row()) {
                    $patients[] = ['id' => (int)$p[0], 'name' => $p[1], 'tierart' => $p[2], 'rasse' => $p[3], 'tot' => $p[4] === '1'];
                }
                $db->free_result();
            }

            echo json_encode([
                'item' => $item,
                'besitzer' => $besitzer,
                'besitzer_rechnungsstatus' => $besitzerRechnungsstatus,
                'patients' => $patients,
                'impfungen' => $impfungen,
                'gewichtshistorie' => $gewichtshistorie,
                'stats' => ['umsatz_letztes_jahr' => (float)$stat[0]],
            ], JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'POST' && $action === 'create') {
            if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            require_fields($fields, $data);
            $besitzerId = $data['besitzer_id'] ?? null;
            if (!$besitzerId) api_fail(422, 'Besitzer ist erforderlich');

            $newId = kartei_patient_anlegen($db, $besitzerId, $data);
            if (!$newId) api_fail(500, 'Anlegen fehlgeschlagen');

            http_response_code(201);
            echo json_encode(['id' => $newId, 'success' => true]);
        } elseif ($method === 'PUT' && $action === 'update' && $id) {
            if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            require_fields($fields, $data);

            // Gleiche Spaltenliste wie in patient/get (inkl. besitzer_id/bild) -
            // sonst haesht row_version() hier ueber eine andere Zeile als beim
            // Laden und jedes Speichern wuerde faelschlich als "zwischenzeitlich
            // geaendert" abgelehnt (echter, unabhaengig gefundener Bug).
            $cols = array_merge(['patient_id', 'besitzer_id', 'bild'], array_map(fn($n, $d) => field_column($n, $d), array_keys($fields), $fields));
            $db->query_params("SELECT " . implode(',', $cols) . " FROM vs_patient WHERE patient_id = $1", [$id]);
            $current = $db->fetch_row();
            if ($db->num_rows() < 1) {
                $db->free_result();
                api_fail(404, 'Patient nicht gefunden');
            }
            $db->free_result();
            if (($data['_version'] ?? null) !== row_version($current)) {
                api_fail(409, 'Der Datensatz wurde zwischenzeitlich von jemand anderem geändert. Bitte neu laden.');
            }

            // Wie beim Anlegen (siehe oben): IDENT nicht leer speichern, sondern
            // aus dem (ggf. gerade erst gesetzten) Namen nachziehen. Verhindert,
            // dass ein Patient, der ohne Namen angelegt und danach umbenannt
            // wurde, dauerhaft ein IDENT ohne Namensteil behaelt.
            if (trim((string)($data['pat_ident'] ?? '')) === '') {
                $data['pat_ident'] = mb_strtoupper((string)($data['name'] ?? '')) . '_' . $id;
            }

            $sets = ['kastriert = $1'];
            $values = [derive_kastriert($data['geschlecht'] ?? '')];
            $i = 2;
            foreach ($fields as $name => $def) {
                if ($name === 'gewicht') continue;
                $sets[] = field_column($name, $def) . " = \$$i";
                $values[] = field_from_request($data[$name] ?? null, $def);
                $i++;
            }
            $values[] = $id;
            $db->query_params("UPDATE vs_patient SET " . implode(',', $sets) . " WHERE patient_id = \$$i", $values);
            $db->free_result();
            echo json_encode(['success' => true, 'id' => (int)$id]);
        } elseif ($method === 'DELETE' && $action === 'delete' && $id) {
            if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
            $db->query_params("SELECT besitzer_id, bild FROM vs_patient WHERE patient_id = $1", [$id]);
            $row = $db->fetch_row();
            $db->free_result();
            if (!$row) api_fail(404, 'Patient nicht gefunden');

            // Wie im Original (a_del_patient in kartei.php, dort per FK ON
            // DELETE RESTRICT erzwungen): Loeschen nur, wenn keine
            // Behandlungen mehr zu diesem Patienten existieren.
            $db->query_params("SELECT 1 FROM vs_behandlung WHERE patient_id = $1 LIMIT 1", [$id]);
            $hasBehandlungen = $db->fetch_row();
            $db->free_result();
            if ($hasBehandlungen) {
                api_fail(422, 'Kann nicht gelöscht werden: es gibt noch Behandlungen zu diesem Patienten. Bitte diese zuerst löschen.');
            }

            $db->query_params("DELETE FROM vs_patient WHERE patient_id = $1", [$id]);
            if ($db->result === false) {
                api_fail(422, 'Kann nicht gelöscht werden: es bestehen noch abhängige Datensätze.');
            }
            $db->free_result();

            // Wie im Original: zugehoerige Bilddatei mit aufraeumen.
            delete_stored_file($row[1] ?? null);

            echo json_encode(['success' => true, 'id' => (int)$id, 'besitzer_id' => (int)$row[0]]);
        } elseif ($method === 'POST' && $action === 'foto' && $id) {
            if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
            $db->query_params("SELECT bild FROM vs_patient WHERE patient_id = $1", [$id]);
            $current = $db->fetch_row();
            if ($db->num_rows() < 1) {
                $db->free_result();
                api_fail(404, 'Patient nicht gefunden');
            }
            $db->free_result();

            $stored = handle_file_upload('foto', patient_foto_allowed_extensions(), 'patient_' . $id);
            if ($stored === null) api_fail(422, 'Keine Datei übermittelt');

            $db->query_params("UPDATE vs_patient SET bild = $1 WHERE patient_id = $2", [$stored, $id]);
            $db->free_result();
            delete_stored_file($current[0] ?? null);

            echo json_encode(['success' => true, 'id' => (int)$id]);
        } elseif ($method === 'GET' && $action === 'foto' && $id) {
            $db->query_params("SELECT bild FROM vs_patient WHERE patient_id = $1", [$id]);
            $row = $db->fetch_row();
            $db->free_result();
            if (!$row || !$row[0] || !file_exists(datadir . $row[0])) {
                api_fail(404, 'Kein Foto vorhanden');
            }
            $ext = strtolower(pathinfo($row[0], PATHINFO_EXTENSION));
            $mimeMap = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif'];
            header('Content-Type: ' . ($mimeMap[$ext] ?? 'application/octet-stream'));
            header('Content-Length: ' . filesize(datadir . $row[0]));
            $db->close();
            readfile(datadir . $row[0]);
            exit();
        } elseif ($method === 'DELETE' && $action === 'foto' && $id) {
            if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
            $db->query_params("SELECT bild FROM vs_patient WHERE patient_id = $1", [$id]);
            $row = $db->fetch_row();
            $db->free_result();
            if (!$row) api_fail(404, 'Patient nicht gefunden');

            $db->query_params("UPDATE vs_patient SET bild = '' WHERE patient_id = $1", [$id]);
            $db->free_result();
            delete_stored_file($row[0] ?? null);

            echo json_encode(['success' => true, 'id' => (int)$id]);
        } elseif ($method === 'POST' && $action === 'besitzerwechsel' && $id) {
            if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            $neuBesitzerId = $data['besitzer_id_neu'] ?? null;
            if (!$neuBesitzerId) api_fail(422, 'Neuer Besitzer ist erforderlich');

            // Wie im Original (a_karte_post_besitzer_wechsel in kartei.php,
            // patient_neuer_besitzer() in patient_functions.php), hier
            // parametrisiert statt roh interpoliert: Memo bei altem und neuem
            // Besitzer sowie Geschichte beim Patienten dokumentieren den
            // Wechsel, dann besitzer_id am Patienten umsetzen.
            $db->query_params("SELECT besitzer_id, name, rasse, geburtstag, geschichte FROM vs_patient WHERE patient_id = $1", [$id]);
            $pat = $db->fetch_row();
            $db->free_result();
            if (!$pat) api_fail(404, 'Patient nicht gefunden');
            $altBesitzerId = $pat[0];

            $db->query_params("SELECT name, vorname, strasse, wohnort, memo FROM vs_besitzer WHERE besitzer_id = $1", [$altBesitzerId]);
            $besAlt = $db->fetch_row();
            $db->free_result();
            $db->query_params("SELECT name, vorname, strasse, wohnort, memo FROM vs_besitzer WHERE besitzer_id = $1", [$neuBesitzerId]);
            $besNeu = $db->fetch_row();
            $db->free_result();
            if (!$besAlt || !$besNeu) api_fail(404, 'Besitzer nicht gefunden');

            $heute = today();
            $besAltMemo = ($besAlt[4] ?? '') . "\nAm $heute Patient abgegeben: $pat[1], $pat[2], *$pat[3] an $besNeu[1] $besNeu[0], $besNeu[2], $besNeu[3]\n";
            $besNeuMemo = ($besNeu[4] ?? '') . "\nAm $heute Patient übernommen: $pat[1], $pat[2], *$pat[3] von $besAlt[1] $besAlt[0], $besAlt[2], $besAlt[3]\n";
            $patGeschichte = ($pat[4] ?? '') . "\nAm $heute Besitzerwechsel: $besAlt[1] $besAlt[0], $besAlt[2], $besAlt[3] an $besNeu[1] $besNeu[0], $besNeu[2], $besNeu[3]\n";

            $db->query_params("UPDATE vs_besitzer SET memo = $1 WHERE besitzer_id = $2", [$besAltMemo, $altBesitzerId]);
            $db->free_result();
            $db->query_params("UPDATE vs_besitzer SET memo = $1 WHERE besitzer_id = $2", [$besNeuMemo, $neuBesitzerId]);
            $db->free_result();
            $db->query_params("UPDATE vs_patient SET besitzer_id = $1, geschichte = $2 WHERE patient_id = $3", [$neuBesitzerId, $patGeschichte, $id]);
            $db->free_result();

            echo json_encode(['success' => true, 'id' => (int)$id, 'besitzer_id' => (int)$neuBesitzerId]);
        } else {
            api_fail(400, 'Ungültige Anfrage');
        }

    // ========== BEHANDLUNG_SUCHE (patientenuebergreifend, fuer
    // kartei-suchen.php) ==========
    // Bewusst ein eigenes Modul statt im patienten-skalierten
    // "behandlung"-Modul von karteikarte-api.php untergebracht - dort
    // filtert jede Aktion immer nach genau einem patient_id, hier wird
    // ueber ALLE Patienten/Besitzer gesucht (Klassik-Pendant:
    // handle_kk_search.php krit=21/22, "Behandlungsdatum"/"Diagnose").
    } elseif ($module === 'behandlung_suche') {
        if ($method === 'GET' && $action === 'list') {
            $datum = trim($_GET['datum'] ?? '');
            $diagnose = trim($_GET['diagnose'] ?? '');
            $force = !empty($_GET['force']);
            if (!$force && $datum === '' && mb_strlen($diagnose) < 2) {
                echo json_encode([]);
                $db->close();
                exit();
            }
            // Gesamttrefferzahl siehe Kommentar bei besitzer/list oben.
            $countWhere = $datum !== '' ? 'beh.datum = $1' : 'beh.diagnose LIKE $1';
            $countParam = $datum !== '' ? $datum : '%' . $diagnose . '%';
            $db->query_params(
                "SELECT count(*) FROM vs_behandlung beh JOIN vs_patient p ON p.patient_id = beh.patient_id " .
                "JOIN vs_besitzer b ON b.besitzer_id = p.besitzer_id WHERE $countWhere",
                [$countParam]
            );
            $total = (int)($db->fetch_row()[0] ?? 0);
            $db->free_result();
            header("X-Total-Count: $total");
            if ($datum !== '') {
                $db->query_params(
                    "SELECT beh.behandlung_id, beh.datum, beh.diagnose, p.patient_id, p.name, b.besitzer_id, b.name, b.vorname " .
                    "FROM vs_behandlung beh JOIN vs_patient p ON p.patient_id = beh.patient_id " .
                    "JOIN vs_besitzer b ON b.besitzer_id = p.besitzer_id " .
                    "WHERE beh.datum = $1 ORDER BY p.name LIMIT 50",
                    [$datum]
                );
            } else {
                $db->query_params(
                    "SELECT beh.behandlung_id, beh.datum, beh.diagnose, p.patient_id, p.name, b.besitzer_id, b.name, b.vorname " .
                    "FROM vs_behandlung beh JOIN vs_patient p ON p.patient_id = beh.patient_id " .
                    "JOIN vs_besitzer b ON b.besitzer_id = p.besitzer_id " .
                    "WHERE beh.diagnose LIKE $1 ORDER BY beh.datum DESC LIMIT 50",
                    ['%' . $diagnose . '%']
                );
            }
            $result = [];
            while ($row = $db->fetch_row()) {
                $result[] = [
                    'id' => (int)$row[0],
                    'datum' => field_to_json($row[1], ['type' => 'date']),
                    'diagnose' => $row[2] ?? '',
                    'patient_id' => (int)$row[3], 'patient_name' => $row[4],
                    'besitzer_id' => (int)$row[5], 'besitzer_name' => $row[6], 'besitzer_vorname' => $row[7],
                ];
            }
            $db->free_result();
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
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
