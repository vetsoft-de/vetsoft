<?php
/*
 *      migrationstool-api.php
 *      REST-API fuer ein Frontend-Werkzeug, das die vorhandenen SQL-
 *      Migrationsdateien (vs/tools/sql/*.sql) auflistet und - per Klick,
 *      manuell ausgeloest, kein automatisches Anwenden - gegen die aktuell
 *      aktive Session-Datenbank ausfuehrt (vetsoft/vetsoft_neu, siehe
 *      vs_active_constring() in vs_db_objects_inc.php).
 *
 *      Hintergrund: Migrationen wurden bisher per Hand ("docker exec ...
 *      psql ... < datei.sql") angewendet - dabei wurde beim DSFinV-K-Export
 *      (2026-07-23) genau EINE der beiden DBs vergessen (vetsoft_neu), was zu
 *      einem Laufzeitfehler in Produktion fuehrte. Dieses Werkzeug macht
 *      sichtbar, welche Migration auf der GERADE AKTIVEN DB schon lief, und
 *      fuehrt sie ausschliesslich auf Anfrage (kein Auto-Apply) aus.
 *
 *      NICHT verwechseln mit der alten, seit Version 1.90 nicht mehr
 *      gepflegten `vs_db_version`-Tabelle (stamm/db_tabelle_db_version.php,
 *      grobe App-Versionsnummern) - `vs_migration_log` ist eine neue, davon
 *      unabhaengige Tabelle mit einer Zeile pro angewendeter Datei.
 *
 *      Sicherheitskritisch (fuehrt beliebige Dateien aus vs/tools/sql/ als
 *      Roh-SQL aus) - deshalb hart auf is_sysadmin gegated UND der
 *      Dateiname wird gegen eine Verzeichnis-Auflistung gewhitelistet (kein
 *      direkter Dateisystemzugriff auf beliebige Pfade moeglich).
 *
 *      Modul "migration": list, apply/:filename.
 *      Modul "config_check": siehe config_check_lib.php.
 *      Modul "praeparat_bereinigung": vorschlaege, zusammenfuehren - siehe
 *      Kopfkommentar bei praeparat_bereinigung_vorschlaege() weiter unten.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_office_inc/config.inc.php";
include_once "config_check_lib.php";
include_once "../vs_lib/lagerbestand_lib.php";

define('MIGRATION_SQL_DIR', __DIR__ . '/../tools/sql');

function migration_bootstrap_log_table($db)
{
    $db->query(
        "CREATE TABLE IF NOT EXISTS vs_migration_log (" .
        "filename character varying(255) PRIMARY KEY, " .
        "applied_at bigint NOT NULL, " .
        "applied_by character varying(100))"
    );
    $db->free_result();
}

// Whitelist direkt aus dem Dateisystem - verhindert, dass ueber den
// filename-Parameter ein beliebiger Pfad gelesen/ausgefuehrt werden kann.
function migration_list_files()
{
    $files = glob(MIGRATION_SQL_DIR . '/*.sql');
    $names = array_map('basename', $files);
    sort($names);
    return $names;
}

// Text vor der ersten Zahl PLUS die erste Zahl selbst (z.B. die
// Wirkstaerke/Dosierung) - alles DANACH (typischerweise die Packungsgroesse,
// z.B. "3er Pack"/"6 Tub") wird ignoriert. Wichtig: nur bis zur ersten Zahl
// abzuschneiden reicht NICHT - "Stronghold 60mg" und "Stronghold 120mg"
// haben beide das Praefix "Stronghold" vor der ersten Ziffer, sind aber
// unterschiedliche Wirkstaerken und duerfen NIE als ein Praeparat
// zusammengefuehrt werden. Erst Praefix UND erste Zahl zusammen ergeben die
// richtige Praeparat-Granularitaet (z.B. "Stronghold 60mg 3er Pack" und
// "Stronghold 60 mg 6er Pack" haben beide Praefix "Stronghold" + Zahl "60"
// -> gleiches Praeparat, unterschiedliche Teilpackungen). "Stronghold plus
// 5-10kg" bekommt Praefix "Stronghold plus" (das "plus" steht VOR der
// ersten Ziffer) - bleibt so von "Stronghold" getrennt, unabhaengig von der
// Zahl.
function praeparat_bereinigung_praefix_und_zahl($bezeichnung)
{
    if (preg_match('/^([^\d]*)(\d+(?:[.,]\d+)?)/', (string)$bezeichnung, $m)) {
        $praefix = trim($m[1]);
        $zahl = (float)str_replace(',', '.', $m[2]);
        return [$praefix, $zahl];
    }
    return [trim((string)$bezeichnung), null];
}

// Schlaegt einen generischen Namen vor (Praefix + Wirkstaerke samt Einheit,
// z.B. "Stronghold 60mg"), indem die Packungsgroesse hinter der Wirkstaerke
// abgeschnitten wird (z.B. "3er Pack"/"100 Tabletten"/"6 Stück"). Nur eine
// Anzeige-Vorschlag - der Admin sieht/bearbeitet ihn vor dem Bestaetigen,
// geaendert wird nur vs_med_typ.bezeichnung des Ziel-Praeparats (NIE
// vs_medikament.bezeichnung/t_bezeichnung - siehe TAMG-Kommentar bei
// praeparat_bereinigung_vorschlaege()). Liefert null, wenn keine anerkannte
// Einheit direkt auf die Zahl folgt (z.B. bei Gewichtsbereichen wie
// "2,5-5 kg") - dort ist automatisches Abschneiden nicht eindeutig genug,
// bleibt also unangetastet.
function praeparat_bereinigung_generischer_name($bezeichnung)
{
    if (!preg_match('/^([^\d]*)(\d+(?:[.,]\d+)?)\s*([a-zA-Zäöüß%]*)/u', (string)$bezeichnung, $m)) {
        return null;
    }
    $praefix = trim($m[1]);
    $zahl = $m[2];
    $einheit = $m[3] ?? '';
    $bekannteEinheiten = ['mg', 'ml', 'kg', 'g', 'ppm', '%'];
    if ($praefix === '' || !in_array(mb_strtolower($einheit), $bekannteEinheiten, true)) {
        return null;
    }
    return $praefix . ' ' . $zahl . $einheit;
}

// Zaehlt, wie viele Abgabeeinheiten (vs_medikament) an einem Praeparat
// haengen und wie viele historische Referenzen (vs_behposition/
// vs_med_zugang/vs_stapos) an diesen Abgabeeinheiten haengen - reine
// Anzeige-Information fuer die Bestaetigungs-Maske, keine Aenderung.
function praeparat_bereinigung_zaehle_kinder($db, $medTypId)
{
    $db->query_params("SELECT medikament_id FROM vs_medikament WHERE med_typ_id = $1", [$medTypId]);
    $medikamentIds = [];
    while ($row = $db->fetch_row()) $medikamentIds[] = (int)$row[0];
    $db->free_result();

    $behposition = 0;
    $medZugang = 0;
    $stapos = 0;
    if (!empty($medikamentIds)) {
        // $medikamentIds kommt ausschliesslich aus der eigenen DB-Abfrage
        // oben (echte Integer, kein Request-Input) - direkte Interpolation
        // hier unproblematisch, keine SQL-Injection-Flaeche.
        $idArray = '{' . implode(',', $medikamentIds) . '}';
        $db->query_params("SELECT COUNT(*) FROM vs_behposition WHERE typ IN ('M','A') AND faktor = ANY($1::int[])", [$idArray]);
        $behposition = (int)$db->fetch_row()[0];
        $db->free_result();

        $db->query_params("SELECT COUNT(*) FROM vs_med_zugang WHERE medikament_id = ANY($1::int[])", [$idArray]);
        $medZugang = (int)$db->fetch_row()[0];
        $db->free_result();

        $db->query_params("SELECT COUNT(*) FROM vs_stapos WHERE typ IN ('M','A') AND position_id = ANY($1::int[])", [$idArray]);
        $stapos = (int)$db->fetch_row()[0];
        $db->free_result();
    }
    return [
        'anzahl' => count($medikamentIds),
        'vs_behposition' => $behposition,
        'vs_med_zugang' => $medZugang,
        'vs_stapos' => $stapos,
    ];
}

// Gruppiert vs_med_typ-Zeilen zu Zusammenfuehrungs-Vorschlaegen - reine
// Anzeige, aendert nichts. Kandidaten muessen denselben Namens-Praefix UND
// dieselbe fuehrende Zahl (siehe praeparat_bereinigung_praefix_und_zahl())
// UND denselben Lieferanten teilen - die Zahl verhindert, dass
// unterschiedliche Wirkstaerken (z.B. "Stronghold 60mg" vs. "Stronghold
// 120mg") faelschlich zusammengefasst werden, Lieferant ist ein
// zusaetzliches Signal, dass es wirklich dasselbe Praeparat ist (nicht nur
// ein aehnlicher Name). 'art' (F/A/V/B) wird bewusst NICHT als
// Match-Bedingung verwendet - in den echten Bestandsdaten ist dieses Feld
// oft uneinheitlich gepflegt (z.B. bei Stronghold unterscheidet sich 'art'
// zwischen Packungsgroessen derselben Wirkstaerke, obwohl es sich um
// dasselbe verschreibungspflichtige Praeparat handelt) - als
// Match-Bedingung haette es also echte Kandidaten unterdrueckt, statt
// falsche auszuschliessen. Bleibt trotzdem als Info-Spalte sichtbar, damit
// abweichende Werte innerhalb einer Gruppe von Hand auffallen. Gruppen mit
// nur einem Mitglied sind kein Vorschlag (nichts zusammenzufuehren).
function praeparat_bereinigung_vorschlaege($db)
{
    $db->query("SELECT med_typ_id, bezeichnung, art, lieferant_id, wirkstoffe, zulassung FROM vs_med_typ ORDER BY bezeichnung");
    $rows = [];
    while ($row = $db->fetch_row()) {
        $rows[] = [
            'id' => (int)$row[0],
            'bezeichnung' => $row[1],
            'art' => $row[2],
            'lieferant_id' => $row[3] !== null && $row[3] !== '' ? (int)$row[3] : null,
            'wirkstoffe' => $row[4],
            'zulassung' => $row[5],
        ];
    }
    $db->free_result();

    $gruppen = [];
    foreach ($rows as $r) {
        [$praefix, $zahl] = praeparat_bereinigung_praefix_und_zahl($r['bezeichnung']);
        if ($praefix === '') continue;
        $key = mb_strtolower($praefix) . '|' . ($zahl !== null ? number_format($zahl, 2, '.', '') : 'null')
            . '|' . ($r['lieferant_id'] ?? 'null');
        $gruppen[$key][] = $r;
    }

    $result = [];
    foreach ($gruppen as $mitglieder) {
        if (count($mitglieder) < 2) continue;
        foreach ($mitglieder as &$m) {
            $m['abgabeeinheiten'] = praeparat_bereinigung_zaehle_kinder($db, $m['id']);
        }
        unset($m);
        [$praefix, ] = praeparat_bereinigung_praefix_und_zahl($mitglieder[0]['bezeichnung']);
        // Generischen Namen anhand des ersten Mitglieds versuchen, das eine
        // anerkannte Einheit direkt nach der Zahl hat (alle Mitglieder
        // teilen ohnehin Praefix+Zahl, siehe Gruppenschluessel oben) - null,
        // wenn keines eine eindeutig abschneidbare Einheit hat.
        $vorschlagBezeichnung = null;
        foreach ($mitglieder as $m) {
            $vorschlagBezeichnung = praeparat_bereinigung_generischer_name($m['bezeichnung']);
            if ($vorschlagBezeichnung !== null) break;
        }
        $result[] = [
            'praefix' => $praefix,
            'vorschlag_bezeichnung' => $vorschlagBezeichnung,
            'mitglieder' => $mitglieder,
        ];
    }
    return $result;
}

// Vorschau der Lager-/Verfuegbarkeits-Altlasten. Die Berechnung wird fuer jede
// Zeile ueber die gemeinsame Lagerlogik ausgefuehrt, damit Zugänge,
// Behandlungsabgänge und manuelle Ausbuchungen dieselben Werte liefern wie die
// Lagerbestandseite. Die Vorschau ist ausschliesslich lesend.
function lager_verfuegbarkeit_bereinigung_vorschau($db)
{
    $db->query("SELECT to_regclass('vs_lager_ausbuchung') IS NOT NULL");
    $regclassRow = $db->fetch_row();
    $ausbuchungVorhanden = $regclassRow && ($regclassRow[0] === true || $regclassRow[0] === 't');
    $db->free_result();

    $ausbuchungJoin = '';
    $ausbuchungSpalte = '0';
    $params = ['M', 'A'];
    if ($ausbuchungVorhanden) {
        $ausbuchungJoin =
            "LEFT JOIN (SELECT item_id, SUM(menge) AS menge " .
            "FROM vs_lager_ausbuchung WHERE typ = $3 GROUP BY item_id) x " .
            "ON x.item_id = m.medikament_id ";
        $ausbuchungSpalte = 'COALESCE(x.menge, 0)';
        $params[] = 'medikament';
    }

    $db->query_params(
        "SELECT m.medikament_id, m.bezeichnung, m.verfuegbar, mt.bezeichnung AS praeparat, " .
        "(COALESCE(z.menge, 0) - COALESCE(a.menge, 0) - " . $ausbuchungSpalte . ") AS bestand " .
        "FROM vs_medikament m " .
        "LEFT JOIN vs_med_typ mt ON mt.med_typ_id = m.med_typ_id " .
        "LEFT JOIN (SELECT medikament_id, SUM(menge) AS menge FROM vs_med_zugang GROUP BY medikament_id) z " .
        "ON z.medikament_id = m.medikament_id " .
        "LEFT JOIN (" .
        "SELECT p.faktor AS medikament_id, SUM(CASE WHEN p.ziffer = '1' " .
        "THEN p.menge * COALESCE(m2.t_anteil, 1) ELSE p.menge END) AS menge " .
        "FROM vs_behposition p " .
        "JOIN vs_behandlung b ON b.behandlung_id = p.behandlung_id " .
        "JOIN vs_medikament m2 ON m2.medikament_id = p.faktor " .
        "WHERE p.typ IN ($1, $2) GROUP BY p.faktor" .
        ") a ON a.medikament_id = m.medikament_id " .
        $ausbuchungJoin .
        "ORDER BY COALESCE(mt.bezeichnung, ''), m.bezeichnung, m.medikament_id",
        $params
    );
    if ($db->result === false) {
        throw new Exception('Lager-Vorschau SQL fehlgeschlagen: ' . $db->last_error());
    }
    $rows = [];
    while ($row = $db->fetch_array()) {
        $id = (int)$row['medikament_id'];
        $bezeichnung = trim((string)($row['bezeichnung'] ?? ''));
        $bestand = $row['bestand'] !== null ? (float)$row['bestand'] : null;
        $verfuegbar = (string)($row['verfuegbar'] ?? '0');
        $ohneBezeichnung = $bezeichnung === '';

        // Nach der Stapelbereinigung sind unbenannte Altlasten auf "nein".
        // Aus Vorschau und CSV sollen diese erledigten Faelle verschwinden.
        if ($ohneBezeichnung && $verfuegbar !== '1') {
            continue;
        }

        $kennzeichnungen = [];

        if ($ohneBezeichnung) {
            $kennzeichnungen[] = 'ohne_bezeichnung';
        } else {
            $kennzeichnungen[] = 'benannt';
        }
        if ($bestand === null || abs($bestand) < 0.000001) {
            $kennzeichnungen[] = 'bestand_null';
        }
        if ($bestand !== null && $bestand < -0.000001) {
            $kennzeichnungen[] = 'bestand_negativ';
        }

        $rows[] = [
            'id' => $id,
            'medikament_id' => $id,
            'praeparat' => $row['praeparat'] ?? '',
            'bezeichnung' => $bezeichnung,
            'verfuegbar' => $verfuegbar,
            'bestand' => $bestand,
            'kennzeichnungen' => $kennzeichnungen,
            'ohne_bezeichnung' => $bezeichnung === '',
            'benannt' => $bezeichnung !== '',
            'bestand_null' => $bestand === null || abs($bestand) < 0.000001,
            'bestand_negativ' => $bestand !== null && $bestand < -0.000001,
        ];
    }
    $db->free_result();

    $gesamt = count($rows);
    $zaehler = [
        'ohne_bezeichnung' => 0,
        'benannt' => 0,
        'bestand_null' => 0,
        'bestand_negativ' => 0,
    ];
    foreach ($rows as $row) {
        foreach ($zaehler as $name => $_) {
            if (in_array($name, $row['kennzeichnungen'], true)) $zaehler[$name]++;
        }
    }

    return [
        'database' => null,
        'items' => $rows,
        'faelle' => $rows,
        'gesamt' => $gesamt,
        'anzahl' => $gesamt,
        'zaehler' => $zaehler,
    ];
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
    $filename = $path[2] ?? null;

    if ($module === 'config_check') {
        // Eigene Verbindung, unabhaengig von der aktiven Session-DB - der
        // ganze Sinn dieses Reiters ist ja, eine ANDERE (i.d.R. gerade erst
        // per Dump wiederhergestellte) DB zu pruefen, siehe Kopfkommentar in
        // config_check_lib.php.
        if ($method !== 'POST' || $action !== 'run') {
            api_fail(400, 'Ungültige Anfrage');
        }
        if (!isset($_FILES['config_file']) || $_FILES['config_file']['error'] === UPLOAD_ERR_NO_FILE) {
            api_fail(422, 'Bitte eine config.inc.php auswählen');
        }
        if ($_FILES['config_file']['error'] !== UPLOAD_ERR_OK) {
            api_fail(422, 'Fehler beim Hochladen der Datei');
        }

        $target = $_POST['target'] ?? 'neu';
        if ($target === 'custom') {
            $constring = trim($_POST['constring'] ?? '');
            if ($constring === '') {
                api_fail(422, 'Bitte einen Connect-String angeben');
            }
        } elseif ($target === 'neu') {
            $constring = vs_constring_neu;
        } else {
            api_fail(422, 'Unbekanntes Ziel');
        }

        $fileValues = config_check_parse_file(file_get_contents($_FILES['config_file']['tmp_name']));
        if (empty($fileValues)) {
            api_fail(422, 'Keine define()-Aufrufe in der Datei gefunden - ist das wirklich die alte, statische config.inc.php?');
        }

        // vs_db::connect() ruft bei nicht erreichbarer/ungueltiger DB intern
        // bereits pg_query() mit dem (dann false) Link auf, was in aktuellen
        // PHP-Versionen einen TypeError wirft statt nur $this->link auf
        // false zu setzen - daher hier abfangen, statt sich auf die
        // "if (!$checkDb->link)"-Pruefung danach zu verlassen.
        try {
            $checkDb = new vs_db(vs_dbtyp, $constring);
            $checkDb->connect();
            if (!$checkDb->link) {
                throw new Exception('Verbindung fehlgeschlagen');
            }
            $checkDb->query("SELECT current_database()");
            $aktiveDb = $checkDb->fetch_row()[0];
            $checkDb->free_result();
            $dbValues = config_check_load_db_values($checkDb);
        } catch (Throwable $e) {
            api_fail(502, 'Verbindung zur Ziel-Datenbank fehlgeschlagen (Connect-String prüfen): ' . $e->getMessage());
        }
        // Kein $checkDb->close()/$db->close() hier: pg_connect() liefert bei
        // identischem Connect-String (z.B. wenn der eingegebene String
        // zufaellig dem der aktiven Session-DB entspricht) dieselbe
        // zugrunde liegende Verbindung zurueck - ein zweiter close() auf
        // dieselbe Ressource wirft dann "PostgreSQL connection has already
        // been closed". Das Skript endet direkt danach per exit(), PHP
        // raeumt die Verbindung(en) beim Prozessende ohnehin auf.
        $cmp = config_check_compare($fileValues, $dbValues);
        echo json_encode([
            'database' => $aktiveDb,
            'total_file_entries' => count($fileValues),
            'total_db_entries' => count($dbValues),
            'ok' => $cmp['ok'],
            'fehlend' => $cmp['fehlend'],
            'abweichend' => $cmp['abweichend'],
            'nicht_auswertbar' => $cmp['nicht_auswertbar'],
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    if ($module === 'praeparat_bereinigung') {
        if ($method === 'GET' && $action === 'vorschlaege') {
            echo json_encode(praeparat_bereinigung_vorschlaege($db), JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'POST' && $action === 'zusammenfuehren') {
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            $source = (int)($data['source_med_typ_id'] ?? 0);
            $target = (int)($data['target_med_typ_id'] ?? 0);
            if (!$source || !$target || $source === $target) {
                api_fail(422, 'source_med_typ_id/target_med_typ_id erforderlich und müssen unterschiedlich sein');
            }
            $db->query_params("SELECT 1 FROM vs_med_typ WHERE med_typ_id = $1", [$target]);
            $zielExistiert = (bool)$db->fetch_row();
            $db->free_result();
            if (!$zielExistiert) api_fail(404, 'Ziel-Präparat nicht gefunden');

            $db->query_params("SELECT 1 FROM vs_med_typ WHERE med_typ_id = $1", [$source]);
            $quelleExistiert = (bool)$db->fetch_row();
            $db->free_result();
            if (!$quelleExistiert) api_fail(404, 'Quell-Präparat nicht gefunden');

            // Haengt Abgabeeinheiten (vs_medikament) auf das Ziel-Praeparat
            // um und loescht das jetzt leere Quell-Praeparat. Ruehrt
            // absichtlich NIE vs_behposition/vs_med_zugang/vs_stapos an (die
            // referenzieren medikament_id, nie med_typ_id) und aendert NIE
            // bezeichnung/t_bezeichnung der verschobenen vs_medikament-
            // Zeilen (TAMG/HIT-Meldungen matchten bis 2026-10 ueber exakten
            // Text-Abgleich; kartei/tamg-meldungen-api.php geht seitdem
            // ueber die medikament_id, die Vorsicht bleibt) - kein Undo
            // ausser per kompletter DB-Ruecksicherung, siehe Kopfkommentar
            // der Datei.
            $db->query_params("UPDATE vs_medikament SET med_typ_id = $1 WHERE med_typ_id = $2", [$target, $source]);
            $db->free_result();
            $db->query_params("DELETE FROM vs_med_typ WHERE med_typ_id = $1", [$source]);
            $ok = $db->result !== false;
            if (!$ok) {
                api_fail(502, 'Zusammenführen fehlgeschlagen: ' . $db->last_error());
            }
            $db->free_result();

            // Optionaler, vom Admin bestaetigter/bearbeiteter generischer
            // Name (siehe praeparat_bereinigung_generischer_name()) - trifft
            // NUR vs_med_typ.bezeichnung des Ziel-Praeparats selbst, nicht
            // die Abgabeeinheiten (siehe Kommentar oben, TAMG-Text-Abgleich
            // haengt an vs_medikament, nicht an vs_med_typ).
            $neueBezeichnung = trim((string)($data['neue_bezeichnung'] ?? ''));
            if ($neueBezeichnung !== '') {
                $db->query_params("UPDATE vs_med_typ SET bezeichnung = $1 WHERE med_typ_id = $2", [$neueBezeichnung, $target]);
                $db->free_result();
            }

            echo json_encode(['success' => true]);
        } else {
            api_fail(400, 'Ungültige Anfrage');
        }
        $db->close();
        exit();
    }

    if (in_array($module, ['lagerbereinigung', 'lager_verfuegbarkeit_bereinigung', 'lager_verfuegbarkeit'], true)) {
        $previewActions = ['vorschau', 'vorschlaege', 'preview', 'list'];
        $csvActions = ['csv', 'export', 'export-csv'];
        $batchActions = ['bereinigen', 'bereinigen-ohne-bezeichnung', 'batch', 'set-ohne-bezeichnung'];

        if ($method === 'GET' && in_array($action, $previewActions, true)) {
            $db->query("SELECT current_database()");
            $aktiveDb = $db->fetch_row()[0];
            $db->free_result();
            $vorschau = lager_verfuegbarkeit_bereinigung_vorschau($db);
            $vorschau['database'] = $aktiveDb;
            echo json_encode($vorschau, JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'GET' && in_array($action, $csvActions, true)) {
            $vorschau = lager_verfuegbarkeit_bereinigung_vorschau($db);
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="lager-verfuegbarkeit-bereinigung-' . date('Y-m-d') . '.csv"');
            echo "\xEF\xBB\xBF";
            $out = fopen('php://output', 'w');
            fputcsv($out, ['ID', 'Präparat', 'Abgabeeinheit', 'Verfügbar', 'Bestand', 'Kennzeichnungen'], ';');
            foreach ($vorschau['items'] as $row) {
                fputcsv($out, [
                    $row['id'],
                    $row['praeparat'],
                    $row['bezeichnung'] !== '' ? $row['bezeichnung'] : '(ohne Bezeichnung)',
                    $row['verfuegbar'],
                    $row['bestand'] === null ? '' : number_format($row['bestand'], 2, ',', '.'),
                    implode(', ', $row['kennzeichnungen']),
                ], ';');
            }
            fclose($out);
        } elseif ($method === 'POST' && in_array($action, $batchActions, true)) {
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            $ids = null;
            foreach (['medikament_ids', 'ids', 'items'] as $key) {
                if (isset($data[$key]) && is_array($data[$key])) {
                    $rawIds = $data[$key];
                    $normalizedIds = [];
                    foreach ($rawIds as $rawId) {
                        $normalizedIds[] = is_array($rawId) ? (int)($rawId['id'] ?? 0) : (int)$rawId;
                    }
                    $ids = array_values(array_unique($normalizedIds));
                    break;
                }
            }

            if ($ids !== null) {
                if (!$ids) api_fail(422, 'Keine Medikament-ID übermittelt');
                foreach ($ids as $id) {
                    if ($id <= 0) api_fail(422, 'Ungültige Medikament-ID');
                }
                $placeholders = [];
                $params = [];
                foreach ($ids as $index => $id) {
                    $placeholders[] = '$' . ($index + 1);
                    $params[] = $id;
                }
                $db->query_params(
                    "SELECT medikament_id, bezeichnung FROM vs_medikament WHERE medikament_id IN (" .
                    implode(',', $placeholders) . ")",
                    $params
                );
                $named = [];
                $known = [];
                while ($row = $db->fetch_row()) {
                    $known[] = (int)$row[0];
                    if (trim((string)($row[1] ?? '')) !== '') {
                        $named[] = (int)$row[0];
                    }
                }
                $db->free_result();
                if (count($known) !== count($ids)) api_fail(404, 'Mindestens eine Abgabeeinheit wurde nicht gefunden');
                if ($named) api_fail(422, 'Stapelaktion ist nur für Altlasten ohne Bezeichnung erlaubt');
            }

            $db->query("BEGIN");
            if ($ids === null) {
                $db->query(
                    "UPDATE vs_medikament SET verfuegbar = '0' " .
                    "WHERE (bezeichnung IS NULL OR btrim(bezeichnung) = '')"
                );
            } else {
                $placeholders = [];
                $params = ['0'];
                foreach ($ids as $index => $id) {
                    $placeholders[] = '$' . ($index + 2);
                    $params[] = $id;
                }
                $db->query_params(
                    "UPDATE vs_medikament SET verfuegbar = $1 " .
                    "WHERE medikament_id IN (" . implode(',', $placeholders) . ") " .
                    "AND (bezeichnung IS NULL OR btrim(bezeichnung) = '')",
                    $params
                );
            }
            $updated = is_object($db->result) ? pg_affected_rows($db->result) : 0;
            $db->query("COMMIT");
            echo json_encode(['success' => true, 'updated' => $updated], JSON_UNESCAPED_UNICODE);
        } else {
            api_fail(400, 'Ungültige Aktion');
        }
        $db->close();
        exit();
    }

    if ($module !== 'migration') {
        api_fail(400, 'Unbekannte Ressource');
    }

    migration_bootstrap_log_table($db);

    $db->query("SELECT current_database()");
    $aktiveDb = $db->fetch_row()[0];
    $db->free_result();

    if ($method === 'GET' && $action === 'list') {
        $db->query("SELECT filename, applied_at, applied_by FROM vs_migration_log");
        $angewendet = [];
        while ($row = $db->fetch_row()) {
            $angewendet[$row[0]] = ['applied_at' => (int)$row[1], 'applied_by' => $row[2]];
        }
        $db->free_result();

        $result = [];
        foreach (migration_list_files() as $name) {
            $info = $angewendet[$name] ?? null;
            $result[] = [
                'filename' => $name,
                'applied' => $info !== null,
                'applied_at' => $info['applied_at'] ?? null,
                'applied_by' => $info['applied_by'] ?? null,
                'sql' => file_get_contents(MIGRATION_SQL_DIR . '/' . $name),
            ];
        }
        echo json_encode(['database' => $aktiveDb, 'migrations' => $result], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'apply' && $filename) {
        if (!in_array($filename, migration_list_files(), true)) {
            api_fail(404, 'Migrationsdatei nicht gefunden');
        }
        $db->query_params("SELECT 1 FROM vs_migration_log WHERE filename = $1", [$filename]);
        $bereitsAngewendet = (bool)$db->fetch_row();
        $db->free_result();
        if ($bereitsAngewendet) {
            api_fail(422, 'Diese Migration wurde auf dieser Datenbank bereits angewendet.');
        }

        $sql = file_get_contents(MIGRATION_SQL_DIR . '/' . $filename);
        $db->query($sql);
        $ok = $db->result !== false;
        if (!$ok) {
            api_fail(502, 'Migration fehlgeschlagen: ' . $db->last_error());
        }

        $db->query_params(
            "INSERT INTO vs_migration_log (filename, applied_at, applied_by) VALUES ($1,$2,$3)",
            [$filename, time(), $perm['user_name']]
        );
        $db->free_result();

        echo json_encode(['success' => true, 'database' => $aktiveDb], JSON_UNESCAPED_UNICODE);
    } else {
        api_fail(400, 'Ungültige Anfrage');
    }

    $db->close();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
