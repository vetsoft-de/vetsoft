<?php
/*
 *      user-api.php
 *      REST-API fuer die Benutzerverwaltung (siehe user.php).
 *      Neben, nicht anstelle von stamm/user.php (klassisch bleibt
 *      unveraendert).
 *
 *      Zwei Zugriffsmodi (Entsprechung zur Klassik: zeige_user() vs.
 *      zeige_mich() in user.php):
 *      - Sysadmin: volle Liste, Anlegen/Aendern/Loeschen beliebiger
 *        Benutzer inkl. aller Rechte-Flags.
 *      - Nicht-Sysadmin: darf ausschliesslich den EIGENEN Datensatz lesen
 *        und nur die in user_self_fields() (user-config.php)
 *        gelisteten Felder aendern - serverseitige Whitelist, nicht nur
 *        im Frontend versteckt. list/create/delete sind fuer
 *        Nicht-Sysadmins komplett gesperrt.
 *
 *      Passwort: eigene Behandlung statt generischer Feldkonfiguration -
 *      wird nur gehasht/gesetzt, wenn im Request ein nicht-leerer 'pw'-
 *      Wert mitkommt (sonst bleibt das bestehende Passwort unveraendert,
 *      wie in user.php::a_post_edit/a_post_mich_edit).
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php"; // wg. changedateformat() (field_to_json fuer 'date'-Felder: eintritt/austritt)
include_once "../vs_office_inc/config.inc.php";
include_once "user-config.php";

// true, wenn $dbUser (case-sensitiv, wie beim Login-Vergleich in
// api_common.php/login_function.php) bereits einem ANDEREN Benutzer
// gehoert - der Login-Lookup ("WHERE db_user = $1") setzt implizit
// Eindeutigkeit voraus, ist aber in der DB nicht per UNIQUE erzwungen.
function user_dbuser_taken($db, $dbUser, $excludeId)
{
    $db->query_params("SELECT user_id FROM vs_user WHERE db_user = $1 AND user_id != $2", [$dbUser, $excludeId]);
    $taken = $db->num_rows() > 0;
    $db->free_result();
    return $taken;
}

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);
    $fields = user_fields();
    $selfFields = array_intersect_key($fields, array_flip(user_self_fields()));

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? 'list';
    $id = isset($path[2]) ? (int)$path[2] : null;

    if ($module !== 'user') {
        api_fail(400, 'Unbekannte Ressource');
    }

    if ($method === 'GET' && $action === 'list') {
        if (!$perm['is_sysadmin']) api_fail(403, 'Nur für Systemadministratoren');
        $db->query("SELECT user_id, kurz, db_user, name, vorname, is_sysadmin, aktiv FROM vs_user ORDER BY kurz, db_user");
        $result = [];
        while ($row = $db->fetch_row()) {
            $result[] = [
                'id' => (int)$row[0],
                'kurz' => trim((string)$row[1]),
                'db_user' => $row[2] ?? '',
                'name' => $row[3] ?? '',
                'vorname' => $row[4] ?? '',
                'is_sysadmin' => $row[5] === '1',
                'aktiv' => $row[6] === '1',
            ];
        }
        $db->free_result();
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'get' && $id) {
        if (!$perm['is_sysadmin'] && $id !== $perm['user_id']) {
            api_fail(403, 'Nur der eigene Datensatz ist einsehbar');
        }
        $cols = array_map(fn($n, $d) => field_column($n, $d), array_keys($fields), $fields);
        $db->query_params("SELECT " . implode(',', $cols) . " FROM vs_user WHERE user_id = $1", [$id]);
        $row = $db->fetch_row();
        if ($db->num_rows() < 1) {
            $db->free_result();
            api_fail(404, 'Benutzer nicht gefunden');
        }
        $named = array_combine($cols, $row);
        $item = row_to_item($named, $id, $fields);
        $db->free_result();
        echo json_encode(['item' => $item, 'is_self' => $id === $perm['user_id']], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'create') {
        if (!$perm['is_sysadmin']) api_fail(403, 'Nur für Systemadministratoren');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        require_fields($fields, $data);
        $newPw = trim((string)($data['pw'] ?? ''));
        if ($newPw === '') api_fail(422, 'Passwort ist erforderlich');
        if (user_dbuser_taken($db, (string)($data['db_user'] ?? ''), 0)) {
            api_fail(422, 'Benutzername bereits vergeben');
        }

        $cols = ['pw'];
        $values = [password_hash($newPw, PASSWORD_BCRYPT, ['cost' => 12])];
        foreach ($fields as $name => $def) {
            $cols[] = field_column($name, $def);
            $values[] = field_from_request($data[$name] ?? null, $def);
        }
        $placeholders = array_map(fn($i) => '$' . ($i + 1), array_keys($cols));
        $db->query_params(
            "INSERT INTO vs_user (" . implode(',', $cols) . ") VALUES (" . implode(',', $placeholders) . ") RETURNING user_id",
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
        if ($perm['is_sysadmin']) {
            $editableFields = $fields;
            $targetId = $id;
        } else {
            if ($id !== $perm['user_id']) api_fail(403, 'Nur der eigene Datensatz ist änderbar');
            $editableFields = $selfFields;
            $targetId = $perm['user_id'];
        }

        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        if ($perm['is_sysadmin']) require_fields($fields, $data);

        if (isset($editableFields['db_user']) && user_dbuser_taken($db, (string)($data['db_user'] ?? ''), $targetId)) {
            api_fail(422, 'Benutzername bereits vergeben');
        }

        $sets = [];
        $values = [];
        $i = 1;
        foreach ($editableFields as $name => $def) {
            $sets[] = field_column($name, $def) . " = \$$i";
            $values[] = field_from_request($data[$name] ?? null, $def);
            $i++;
        }
        $newPw = trim((string)($data['pw'] ?? ''));
        if ($newPw !== '') {
            $sets[] = "pw = \$$i";
            $values[] = password_hash($newPw, PASSWORD_BCRYPT, ['cost' => 12]);
            $i++;
        }
        if (!$sets) api_fail(400, 'Keine änderbaren Felder übermittelt');

        $db->query_params("SELECT user_id FROM vs_user WHERE user_id = $1", [$targetId]);
        if ($db->num_rows() < 1) {
            $db->free_result();
            api_fail(404, 'Benutzer nicht gefunden');
        }
        $db->free_result();

        $values[] = $targetId;
        $db->query_params("UPDATE vs_user SET " . implode(',', $sets) . " WHERE user_id = \$$i", $values);
        if ($db->result === false) {
            api_fail(422, 'Ändern fehlgeschlagen: ungültige Werte. Bitte Eingaben prüfen.');
        }
        $db->free_result();
        echo json_encode(['success' => true, 'id' => $targetId]);
    } elseif ($method === 'DELETE' && $action === 'delete' && $id) {
        if (!$perm['is_sysadmin']) api_fail(403, 'Nur für Systemadministratoren');
        if ($id === $perm['user_id']) api_fail(422, 'Der eigene Account kann nicht gelöscht werden');

        $db->query_params("SELECT db_user FROM vs_user WHERE user_id = $1", [$id]);
        $row = $db->fetch_row();
        $db->free_result();
        if (!$row) api_fail(404, 'Benutzer nicht gefunden');

        $db->query_params("DELETE FROM vs_user WHERE user_id = $1", [$id]);
        $db->free_result();
        echo json_encode(['success' => true, 'id' => $id]);
    } else {
        api_fail(400, 'Ungültige Anfrage');
    }

    $db->close();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
