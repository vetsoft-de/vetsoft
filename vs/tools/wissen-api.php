<?php
/*
 *      wissen-api.php
 *      REST-API fuer die Wissensdatenbank. Neben, nicht anstelle
 *      von tools/wissen.php (klassisch bleibt unveraendert).
 *
 *      Anders als das Original (zwei getrennte Seiten-Modi: "Verwaltung"
 *      mit Liste+Formular, und "Suchen" mit eigenem Suchformular +
 *      Ergebnisliste) wird hier beides in einer Liste vereint - die Liste
 *      ist immer schon die Suche (action=list mit optionalen q/spezies/
 *      felder-Parametern, ohne q einfach alle Eintraege).
 *
 *      Interne Verlinkung zwischen Themen: das Original erlaubt im
 *      Rich-Text-Inhalt die Platzhalter "{LINKURL}<wissen_id>" (wird beim
 *      Anzeigen durch die vs_config-Variable "linkurl" ersetzt, ein
 *      Link-Praefix Richtung wissen.php?action=a_show_theme&wissen_id=)
 *      und "{DATAPATH}" (vs_config "datapath"). Hier 1:1 uebernommen -
 *      "resolved_inhalt" im get-Endpunkt ersetzt beide Platzhalter fuer die
 *      Leseansicht, "inhalt" bleibt roh (mit Platzhaltern) fuers Bearbeiten.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_office_inc/config.inc.php";

function wissen_config_value($db, $varName)
{
    $db->query_params("SELECT var_value FROM vs_config WHERE var_name = $1", [$varName]);
    $row = $db->fetch_row();
    $db->free_result();
    return $row ? $row[0] : '';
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

    if ($module !== 'wissen') {
        api_fail(400, 'Unbekannte Ressource');
    }

    if ($method === 'GET' && $action === 'list') {
        // Wie im Original (a_post_search): "felder" steuert, in welchen
        // Spalten gesucht wird (Default: Titel + Keywords, wie die
        // vorbelegten Checkboxen im Original). "spezies" ist ein
        // zusaetzlicher UND-Filter, nur wenn zugleich ein Suchbegriff
        // gesetzt ist (wie im Original: "nur sinnvoll in Verbindung mit
        // anderen Suchkriterien").
        $q = trim($_GET['q'] ?? '');
        $felderParam = $_GET['felder'] ?? 'titel,keywords';
        $felder = array_filter(array_map('trim', explode(',', $felderParam)));
        $spezies = trim($_GET['spezies'] ?? '');

        $where = [];
        $params = [];
        if ($q !== '') {
            $like = "%$q%";
            $oder = [];
            if (in_array('titel', $felder, true)) {
                $params[] = $like;
                $oder[] = 'caption ILIKE $' . count($params);
            }
            if (in_array('keywords', $felder, true)) {
                $params[] = $like;
                $oder[] = 'keywords ILIKE $' . count($params);
            }
            if (in_array('inhalt', $felder, true)) {
                $params[] = $like;
                $oder[] = 'inhalt ILIKE $' . count($params);
            }
            if ($oder) $where[] = '(' . implode(' OR ', $oder) . ')';
            if ($spezies !== '') {
                $params[] = "%$spezies%";
                $where[] = 'spezies ILIKE $' . count($params);
            }
        }

        $sql = "SELECT wissen_id, caption, quelle, ausgabe, spezies, keywords FROM vs_wissen";
        if ($where) $sql .= " WHERE " . implode(' AND ', $where);
        $sql .= " ORDER BY caption";

        $db->query_params($sql, $params);
        $result = [];
        while ($row = $db->fetch_array()) {
            $result[] = [
                'id' => (int)$row['wissen_id'],
                'caption' => $row['caption'],
                'quelle' => $row['quelle'],
                'ausgabe' => $row['ausgabe'],
                'spezies' => $row['spezies'],
                'keywords' => $row['keywords'],
            ];
        }
        $db->free_result();
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'get' && $id) {
        $db->query_params(
            "SELECT wissen_id, caption, quelle, ausgabe, spezies, keywords, inhalt FROM vs_wissen WHERE wissen_id = $1",
            [$id]
        );
        $row = $db->fetch_array();
        $db->free_result();
        if (!$row) api_fail(404, 'Thema nicht gefunden');

        $inhalt = (string)$row['inhalt'];
        $datapath = wissen_config_value($db, 'datapath');
        $linkurl = wissen_config_value($db, 'linkurl');
        $resolved = str_replace(['{DATAPATH}', '{LINKURL}'], [$datapath, $linkurl], $inhalt);

        echo json_encode([
            'id' => (int)$row['wissen_id'],
            'caption' => $row['caption'],
            'quelle' => $row['quelle'],
            'ausgabe' => $row['ausgabe'],
            'spezies' => $row['spezies'],
            'keywords' => $row['keywords'],
            'inhalt' => $inhalt,
            'resolved_inhalt' => $resolved,
        ], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'create') {
        if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        if (trim((string)($data['caption'] ?? '')) === '') api_fail(422, 'Thema ist erforderlich');

        $db->query_params(
            "INSERT INTO vs_wissen (caption, quelle, ausgabe, spezies, keywords, inhalt) VALUES ($1,$2,$3,$4,$5,$6) RETURNING wissen_id",
            [
                (string)$data['caption'], (string)($data['quelle'] ?? ''), (string)($data['ausgabe'] ?? ''),
                (string)($data['spezies'] ?? ''), (string)($data['keywords'] ?? ''), (string)($data['inhalt'] ?? ''),
            ]
        );
        if ($db->result === false) api_fail(422, 'Anlegen fehlgeschlagen');
        $row = $db->fetch_row();
        $db->free_result();
        http_response_code(201);
        echo json_encode(['success' => true, 'id' => (int)$row[0]]);
    } elseif ($method === 'PUT' && $action === 'update' && $id) {
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        if (trim((string)($data['caption'] ?? '')) === '') api_fail(422, 'Thema ist erforderlich');

        $db->query_params(
            "UPDATE vs_wissen SET caption=$1, quelle=$2, ausgabe=$3, spezies=$4, keywords=$5, inhalt=$6 WHERE wissen_id=$7",
            [
                (string)$data['caption'], (string)($data['quelle'] ?? ''), (string)($data['ausgabe'] ?? ''),
                (string)($data['spezies'] ?? ''), (string)($data['keywords'] ?? ''), (string)($data['inhalt'] ?? ''), $id,
            ]
        );
        if ($db->result === false) api_fail(422, 'Speichern fehlgeschlagen');
        $db->free_result();
        echo json_encode(['success' => true, 'id' => (int)$id]);
    } elseif ($method === 'DELETE' && $action === 'delete' && $id) {
        if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
        // Wie im Original (a_del): loeschen verweigern, solange ein anderes
        // Thema per "{LINKURL}<id>" darauf verweist. Anders als das Original
        // (reiner LIKE-Substring-Vergleich, faelschlich auch bei "{LINKURL}42"
        // fuer id=4 ein Treffer) mit Wortgrenze (Regex), um solche
        // Falsch-Treffer zu vermeiden - eine bewusste Verbesserung, kein
        // Verhaltensbruch.
        $db->query_params(
            "SELECT COUNT(*) FROM vs_wissen WHERE inhalt ~ ('\{LINKURL\}' || $1 || '([^0-9]|$)')",
            [$id]
        );
        $count = (int)$db->fetch_row()[0];
        $db->free_result();
        if ($count > 0) {
            api_fail(422, "Kann nicht gelöscht werden: $count anderes Thema verweist per interner Verlinkung noch hierauf.");
        }
        $db->query_params("DELETE FROM vs_wissen WHERE wissen_id = $1", [$id]);
        if ($db->result === false) api_fail(422, 'Löschen fehlgeschlagen');
        $db->free_result();
        echo json_encode(['success' => true, 'id' => (int)$id]);
    } else {
        api_fail(400, 'Ungültige Anfrage');
    }

    $db->close();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
