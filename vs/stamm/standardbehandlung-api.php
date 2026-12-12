<?php
/*
 *      standardbehandlung-api.php
 *      REST-API fuer die Seite Standardbehandlungen. Neben,
 *      nicht anstelle von stamm/standard.php (klassisch bleibt
 *      unveraendert). Nur die STAMMDATEN-Pflege (vs_standard + vs_stapos) -
 *      das Einfuegen einer Standardbehandlung IN eine Behandlung passiert
 *      bereits in der Karteikarte (karteikarte-api.php,
 *      insert_standard() in position_functions.php).
 *
 *      Eigene Seite statt Modul in zentral-api.php/stamm.php, weil
 *      eine Standardbehandlung eine Kopf/Positionen-Struktur ist (vs_standard
 *      1:n vs_stapos), analog zu Lieferant/Bestellung.
 *
 *      `delete` (Kopf): Loesch-Sperre, solange noch Positionen existieren -
 *      im Original nur durch Ausblenden des Loeschen-Buttons umgesetzt
 *      (img_leiste(): "if ($nr==0)"), hier als echte 422-Antwort. Zusaetzlich
 *      durch einen echten DB-FK (ON DELETE RESTRICT, vs_stapos.standard_id)
 *      abgesichert.
 *
 *      Positionen-Hinzufuegen deckt zwei Wege aus dem Original ab: die
 *      Katalog-Auswahl (8 Dropdown-Formulare je Typ, hier zu einem
 *      Kategorie+Suche-Formular zusammengefasst) und die
 *      Kurz-Schnelleingabe (z.B. "M2Amoxi" = 2x Medikament mit Kuerzel
 *      "Amoxi"). Letztere laeuft NICHT blind (Original: anylyze_kurz()
 *      loest exakt auf und meldet erst danach einen Fehler), sondern als
 *      AJAX-Live-Vorschlagsliste mit Tastaturauswahl (stapos/kurz_search,
 *      Praefix-Suche waehrend der Eingabe) - Pfeiltasten blaettern, Enter
 *      uebernimmt den markierten Treffer und ruft danach ganz normal
 *      stapos/create auf. Analog zur Besitzer-Suche in
 *      wartezimmer.php.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_office_inc/config.inc.php";
include_once "standardbehandlung-config.php";

function standard_typ_to_kategorie($typ)
{
    $map = ['L' => 'leistung', 'M' => 'medikament', 'A' => 'abgabe', 'I' => 'impfung', 'F' => 'futter', 'R' => 'fremdleistung', 'V' => 'verbrauchsmaterial', 'W' => 'waren'];
    return $map[$typ] ?? null;
}

// Parst nur Typ+Menge+Kuerzel-Praefix aus einer (ggf. noch unvollstaendigen)
// Kurzeingabe wie "M2Amoxi", OHNE DB-Lookup - Grundlage der Live-
// Vorschlagsliste (kurz_search, AJAX-Autocomplete mit Tastaturauswahl,
// analog zur Besitzer-Suche in wartezimmer.php). Port der
// Parsing-Logik aus anylyze_kurz() (standard.php), das dort direkt einen
// exakten DB-Lookup anschliesst - hier bewusst getrennt, weil die
// Praefix-Suche waehrend jedes Tastendrucks laeuft, bevor ein vollstaendiges
// Kuerzel eingegeben ist. Dezimal-Komma in der Mengenangabe nur bei
// Medikamenten erlaubt (M/A), wie im Original.
function parse_standard_kurz_praefix($text)
{
    $firsts = ['L', 'M', 'A', 'I', 'F', 'R', 'V', 'W'];
    $med = ['M', 'A'];
    $chars = preg_split('//u', ucfirst(trim((string)$text)), -1, PREG_SPLIT_NO_EMPTY);
    if (empty($chars) || !in_array($chars[0], $firsts)) {
        return null;
    }
    $typ = $chars[0];
    $zahl = in_array($typ, $med) ? ['1', '2', '3', '4', '5', '6', '7', '8', '9', '0', ','] : ['1', '2', '3', '4', '5', '6', '7', '8', '9', '0'];
    $i = 1;
    while (isset($chars[$i]) && in_array($chars[$i], $zahl)) $i++;
    if ($i > 1) {
        $menge = (float)str_replace(',', '.', implode('', array_slice($chars, 1, $i - 1)));
        $praefix = trim(implode('', array_slice($chars, $i)));
    } else {
        $menge = 1.0;
        $praefix = trim(implode('', array_slice($chars, 1)));
    }
    return ['typ' => $typ, 'menge' => $menge, 'praefix' => $praefix];
}

// Loest die Bezeichnung eines Katalog-Artikels auf (fuer die snapshot-
// Spalte vs_stapos.bezeichnung) - bei Teilabgabe/-packung (tp) die
// t_bezeichnung-Spalte statt bezeichnung, wie im Original. Wendet den
// verfuegbar-Filter der Kategorie an (can_stapos_insert im Original).
function standard_resolve_bezeichnung($db, $kat, $itemId, $tp)
{
    $bezCol = ($tp && $kat['tp']) ? 't_bezeichnung' : 'bezeichnung';
    $sql = "SELECT {$bezCol} FROM {$kat['table']} WHERE {$kat['idCol']} = $1";
    if ($kat['filter']) $sql .= " AND {$kat['filter']}";
    $db->query_params($sql, [$itemId]);
    $row = $db->fetch_row();
    $db->free_result();
    return ($row && $row[0] !== null && $row[0] !== '') ? $row[0] : null;
}

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);
    $fields = standard_fields();
    $katalog = standard_katalog_tabellen();

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? 'list';
    $id = $path[2] ?? null;

    if ($module === 'standard') {
        if ($method === 'GET' && $action === 'list') {
            $db->query(
                "SELECT s.standard_id, s.bezeichnung, s.kurz, s.rang, s.barcode, " .
                "(SELECT COUNT(*) FROM vs_stapos p WHERE p.standard_id = s.standard_id) AS anzahl " .
                "FROM vs_standard s ORDER BY s.bezeichnung"
            );
            $result = [];
            while ($row = $db->fetch_row()) {
                $result[] = [
                    'id' => (int)$row[0], 'bezeichnung' => $row[1], 'kurz' => $row[2] ?? '',
                    'rang' => (int)($row[3] ?? 0), 'barcode' => $row[4] ?? '', 'anzahl' => (int)$row[5],
                ];
            }
            $db->free_result();
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'GET' && $action === 'get' && $id) {
            $cols = array_merge(['standard_id'], array_map(fn($n, $d) => field_column($n, $d), array_keys($fields), $fields));
            $db->query_params("SELECT " . implode(',', $cols) . " FROM vs_standard WHERE standard_id = $1", [$id]);
            $row = $db->fetch_row();
            if ($db->num_rows() < 1) {
                $db->free_result();
                api_fail(404, 'Standardbehandlung nicht gefunden');
            }
            $named = array_combine($cols, $row);
            $item = row_to_item($named, $named['standard_id'], $fields);
            $item['_version'] = row_version($row);
            $db->free_result();

            $db->query_params("SELECT stapos_id, typ, menge, tp, bezeichnung FROM vs_stapos WHERE standard_id = $1 ORDER BY stapos_id", [$id]);
            $positionen = [];
            while ($p = $db->fetch_row()) {
                $positionen[] = [
                    'id' => (int)$p[0], 'typ' => $p[1], 'typ_label' => standard_typ_label($p[1]),
                    'menge' => (float)$p[2], 'tp' => $p[3] === '1', 'bezeichnung' => $p[4],
                ];
            }
            $db->free_result();

            echo json_encode(['item' => $item, 'positionen' => $positionen], JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'POST' && $action === 'create') {
            if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            require_fields($fields, $data);

            $cols = [];
            $values = [];
            foreach ($fields as $name => $def) {
                $cols[] = field_column($name, $def);
                $values[] = field_from_request($data[$name] ?? null, $def);
            }
            $placeholders = array_map(fn($i) => '$' . ($i + 1), array_keys($cols));
            $db->query_params(
                "INSERT INTO vs_standard (" . implode(',', $cols) . ") VALUES (" . implode(',', $placeholders) . ") RETURNING standard_id",
                $values
            );
            if ($db->result === false) {
                api_fail(422, 'Anlegen fehlgeschlagen: ungültige Werte. Bitte Eingaben prüfen.');
            }
            $row = $db->fetch_row();
            $db->free_result();
            if (!$row) api_fail(500, 'Anlegen fehlgeschlagen');

            http_response_code(201);
            echo json_encode(['id' => (int)$row[0], 'success' => true]);
        } elseif ($method === 'PUT' && $action === 'update' && $id) {
            if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            require_fields($fields, $data);

            $cols = array_merge(['standard_id'], array_map(fn($n, $d) => field_column($n, $d), array_keys($fields), $fields));
            $db->query_params("SELECT " . implode(',', $cols) . " FROM vs_standard WHERE standard_id = $1", [$id]);
            $current = $db->fetch_row();
            if ($db->num_rows() < 1) {
                $db->free_result();
                api_fail(404, 'Standardbehandlung nicht gefunden');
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
            $db->query_params("UPDATE vs_standard SET " . implode(',', $sets) . " WHERE standard_id = \$$i", $values);
            if ($db->result === false) {
                api_fail(422, 'Ändern fehlgeschlagen: ungültige Werte. Bitte Eingaben prüfen.');
            }
            $db->free_result();
            echo json_encode(['success' => true, 'id' => (int)$id]);
        } elseif ($method === 'DELETE' && $action === 'delete' && $id) {
            if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
            $db->query_params("SELECT bezeichnung FROM vs_standard WHERE standard_id = $1", [$id]);
            $row = $db->fetch_row();
            $db->free_result();
            if (!$row) api_fail(404, 'Standardbehandlung nicht gefunden');

            $db->query_params("SELECT COUNT(*) FROM vs_stapos WHERE standard_id = $1", [$id]);
            $anzahl = (int)$db->fetch_row()[0];
            $db->free_result();
            if ($anzahl > 0) {
                api_fail(422, "Kann nicht gelöscht werden: enthält noch $anzahl Position(en). Bitte zuerst entfernen.");
            }

            $db->query_params("DELETE FROM vs_standard WHERE standard_id = $1", [$id]);
            $db->free_result();
            echo json_encode(['success' => true, 'id' => (int)$id]);
        } else {
            api_fail(400, 'Ungültige Anfrage');
        }
    } elseif ($module === 'stapos') {
        if ($method === 'GET' && $action === 'kurz_search') {
            // AJAX-Vorschlagsliste fuer die Kuerzel-Schnelleingabe (Live-
            // Suche mit Tastaturauswahl im Frontend, analog zur Besitzer-
            // Suche in wartezimmer.php) - Praefixsuche, der Klick/
            // Enter auf einen Treffer ruft danach stapos/create auf.
            $q = $_GET['q'] ?? '';
            $parsed = parse_standard_kurz_praefix($q);
            if ($parsed === null || $parsed['praefix'] === '') {
                echo json_encode(['typ' => null, 'treffer' => []], JSON_UNESCAPED_UNICODE);
            } else {
                $kategorie = standard_typ_to_kategorie($parsed['typ']);
                $kat = $katalog[$kategorie];
                $like = $parsed['praefix'] . '%';

                if ($kat['tp_kurz']) {
                    $filterSql = $kat['filter'] ? " AND {$kat['filter']}" : '';
                    $sql = "SELECT {$kat['idCol']} AS id, bezeichnung, kurz, '0' AS tp FROM {$kat['table']} WHERE kurz ILIKE \$1{$filterSql} " .
                           "UNION ALL " .
                           "SELECT {$kat['idCol']} AS id, t_bezeichnung AS bezeichnung, t_kurz AS kurz, '1' AS tp FROM {$kat['table']} WHERE t_kurz ILIKE \$1{$filterSql} " .
                           "ORDER BY kurz LIMIT 10";
                } else {
                    $filterSql = $kat['filter'] ? " AND {$kat['filter']}" : '';
                    $sql = "SELECT {$kat['idCol']} AS id, bezeichnung, kurz, '0' AS tp FROM {$kat['table']} WHERE kurz ILIKE \$1{$filterSql} ORDER BY kurz LIMIT 10";
                }
                $db->query_params($sql, [$like]);
                $treffer = [];
                while ($row = $db->fetch_row()) {
                    $treffer[] = ['item_id' => (int)$row[0], 'bezeichnung' => $row[1], 'kurz' => $row[2], 'tp' => $row[3] === '1'];
                }
                $db->free_result();

                echo json_encode([
                    'typ' => $parsed['typ'], 'typ_label' => standard_typ_label($parsed['typ']),
                    'kategorie' => $kategorie, 'menge' => $parsed['menge'], 'treffer' => $treffer,
                ], JSON_UNESCAPED_UNICODE);
            }
        } elseif ($method === 'POST' && $action === 'create') {
            if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            $standardId = $data['standard_id'] ?? null;
            $kategorie = $data['kategorie'] ?? '';
            $itemId = $data['item_id'] ?? null;
            $menge = isset($data['menge']) && $data['menge'] !== '' ? (float)$data['menge'] : 1.0;
            $tp = !empty($data['tp']) ? 1 : 0;

            if (!$standardId || !$itemId || !isset($katalog[$kategorie])) {
                api_fail(422, 'Standardbehandlung, Kategorie und Artikel sind erforderlich');
            }
            $kat = $katalog[$kategorie];
            $bezeichnung = standard_resolve_bezeichnung($db, $kat, $itemId, $tp);
            if ($bezeichnung === null) {
                api_fail(422, 'Dieser Artikel ist nicht (mehr) verfügbar oder wurde nicht gefunden.');
            }

            $db->query_params(
                "INSERT INTO vs_stapos (standard_id, position_id, typ, menge, tp, bezeichnung) VALUES ($1,$2,$3,$4,$5,$6) RETURNING stapos_id",
                [$standardId, $itemId, $kat['typ'], $menge, $tp ? '1' : '0', $bezeichnung]
            );
            if ($db->result === false) {
                api_fail(422, 'Position konnte nicht hinzugefügt werden.');
            }
            $row = $db->fetch_row();
            $db->free_result();

            http_response_code(201);
            echo json_encode([
                'id' => (int)$row[0], 'typ' => $kat['typ'], 'typ_label' => standard_typ_label($kat['typ']),
                'menge' => $menge, 'tp' => (bool)$tp, 'bezeichnung' => $bezeichnung,
            ], JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'DELETE' && $action === 'delete' && $id) {
            if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
            $db->query_params("DELETE FROM vs_stapos WHERE stapos_id = $1", [$id]);
            $db->free_result();
            echo json_encode(['success' => true, 'id' => (int)$id]);
        } else {
            api_fail(400, 'Ungültige Anfrage');
        }
    } elseif ($module === 'katalog') {
        if ($method === 'GET' && $action === 'search') {
            $kategorie = $_GET['kategorie'] ?? '';
            $q = trim((string)($_GET['q'] ?? ''));
            if (!isset($katalog[$kategorie])) api_fail(400, 'Unbekannte Kategorie');
            $kat = $katalog[$kategorie];

            $where = ["bezeichnung ILIKE $1"];
            $params = ['%' . $q . '%'];
            if ($kat['filter']) $where[] = $kat['filter'];
            $sql = "SELECT {$kat['idCol']}, bezeichnung FROM {$kat['table']} WHERE " . implode(' AND ', $where) . " ORDER BY bezeichnung LIMIT 20";
            $db->query_params($sql, $params);
            $result = [];
            while ($row = $db->fetch_row()) {
                $result[] = ['id' => (int)$row[0], 'bezeichnung' => $row[1]];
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
