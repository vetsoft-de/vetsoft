<?php
/*
 *      serienbrief-api.php
 *      REST-API fuer die Seite Serienbrief-/Datenexport. Neben,
 *      nicht anstelle von tools/serienbrief.php (klassisch bleibt
 *      unveraendert).
 *
 *      Nur is_sysadmin: die Kernfunktion ist die Ausfuehrung einer frei
 *      editierbaren SQL-SELECT-Abfrage gegen die Praxisdatenbank (fuer
 *      Exporte/Mailmerge-Vorbereitung) - das umgeht die sonst ueblichen
 *      Modul-Rechte (can_insert/can_edit/...) komplett und kann beliebige
 *      Tabellen auslesen. Das Original gated das gar nicht; hier bewusst
 *      strenger (analog zu migrationstool-api.php) - eine
 *      Verschaerfung, kein Funktionsverlust fuer normale Nutzer:innen, die
 *      dieses Werkzeug ohnehin nicht brauchen.
 *
 *      "Etiketten"-Export (vso_typ=='E' im Original) war dort bereits ein
 *      leerer Stub (keine Implementierung) - hier bewusst nicht
 *      uebernommen. Das Original schreibt Exporte serverseitig fest nach
 *      sb_exportpath ("/tmp/") - hier stattdessen client-seitiger Download
 *      (Blob), das Original-Anlegen/-Bearbeiten von Vorlagen (a_ins/
 *      a_post_edit) war ebenfalls nur ein leerer Stub (nie implementiert,
 *      vs_serienbrief-Zeilen kamen bisher nur per Direkt-SQL zustande) -
 *      hier als echtes CRUD nachgeholt, sonst waere diese Seite ohne
 *      Datenbankzugriff komplett ungenutzbar.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_office_inc/config.inc.php";

// 1:1 aus dem Original (serienbrief.php::sb_is_safe_select) - nur eine
// einzelne, lesende Abfrage erlauben.
function sb_is_safe_select($sql)
{
    $sql = trim((string)$sql);
    if ($sql === "") return false;
    if (strpos(rtrim($sql, "; \t\n\r"), ';') !== false) return false;
    return (stripos($sql, "select") === 0);
}

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);
    if (!$perm['is_sysadmin']) {
        api_fail(403, 'Nur für Systemadministratoren');
    }

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? 'list';
    $id = $path[2] ?? null;

    if ($module === 'vorlage') {
        if ($method === 'GET' && $action === 'list') {
            $db->query("SELECT serienbrief_id, bezeichnung, sql, content FROM vs_serienbrief ORDER BY bezeichnung");
            $result = [];
            while ($row = $db->fetch_array()) {
                $result[] = [
                    'id' => (int)$row['serienbrief_id'],
                    'bezeichnung' => $row['bezeichnung'],
                    'sql' => $row['sql'],
                    'content' => $row['content'],
                ];
            }
            $db->free_result();
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'POST' && $action === 'create') {
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            if (trim((string)($data['bezeichnung'] ?? '')) === '') api_fail(422, 'Bezeichnung ist erforderlich');
            $db->query_params(
                "INSERT INTO vs_serienbrief (bezeichnung, sql, content) VALUES ($1,$2,$3) RETURNING serienbrief_id",
                [(string)$data['bezeichnung'], (string)($data['sql'] ?? ''), (string)($data['content'] ?? '')]
            );
            if ($db->result === false) api_fail(422, 'Anlegen fehlgeschlagen');
            $row = $db->fetch_row();
            $db->free_result();
            http_response_code(201);
            echo json_encode(['success' => true, 'id' => (int)$row[0]]);
        } elseif ($method === 'PUT' && $action === 'update' && $id) {
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            if (trim((string)($data['bezeichnung'] ?? '')) === '') api_fail(422, 'Bezeichnung ist erforderlich');
            $db->query_params(
                "UPDATE vs_serienbrief SET bezeichnung=$1, sql=$2, content=$3 WHERE serienbrief_id=$4",
                [(string)$data['bezeichnung'], (string)($data['sql'] ?? ''), (string)($data['content'] ?? ''), $id]
            );
            if ($db->result === false) api_fail(422, 'Speichern fehlgeschlagen');
            $db->free_result();
            echo json_encode(['success' => true, 'id' => (int)$id]);
        } elseif ($method === 'DELETE' && $action === 'delete' && $id) {
            $db->query_params("DELETE FROM vs_serienbrief WHERE serienbrief_id = $1", [$id]);
            if ($db->result === false) api_fail(422, 'Löschen fehlgeschlagen');
            $db->free_result();
            echo json_encode(['success' => true, 'id' => (int)$id]);
        } else {
            api_fail(400, 'Ungültige Anfrage');
        }
    } elseif ($module === 'export' && $method === 'POST') {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $sql = (string)($data['sql'] ?? '');
        if (!sb_is_safe_select($sql)) {
            api_fail(422, 'Nur eine einzelne, lesende SELECT-Abfrage ist erlaubt.');
        }
        // @-Operator wie im Original: eine fehlerhafte Abfrage (z.B. Tippfehler,
        // unbekannte Spalte) soll als normale Fehlermeldung zurueckkommen,
        // nicht als PHP-Warning/Fatal.
        // Die Textpruefung oben laesst trotzdem schreibende SELECTs durch
        // (SELECT ... INTO neue_tabelle, setval(), pg_terminate_backend() ...).
        // Darum in einer READ-ONLY-Transaktion ausfuehren und immer
        // zurueckrollen - PostgreSQL lehnt dann jede Aenderung selbst ab.
        $db->query("BEGIN TRANSACTION READ ONLY");
        $db->free_result();
        @$db->query($sql);
        if ($db->result === false) {
            $db->query("ROLLBACK");
            api_fail(422, 'Die Datenbankabfrage war nicht erfolgreich (Tippfehler in der Abfrage oder nicht nur lesend?).');
        }
        $numFields = $db->num_fields();
        $columns = [];
        for ($i = 0; $i < $numFields; $i++) {
            $columns[] = $db->field_name($i);
        }
        $rows = [];
        while ($row = $db->fetch_row()) {
            $rows[] = $row;
        }
        $db->free_result();
        $db->query("ROLLBACK");
        $db->free_result();
        echo json_encode(['columns' => $columns, 'rows' => $rows], JSON_UNESCAPED_UNICODE);
    } else {
        api_fail(400, 'Unbekannte Ressource');
    }

    $db->close();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
