<?php
/*
 *      zentral-api.php
 *      Zentrale REST-API fuer alle Stammdaten-Module: Leistungen (Gebuehren,
 *      Medikamente, Waren, Verbrauchsmaterial, Impfungen, Futter, Fremd-
 *      leistungen), Besitzerkarte, Patientenkarte und Karteikarte.
 *
 *      Generisches CRUD ueber die Modul-/Feldkonfiguration aus den *-config.php
 *      Dateien: Tabellen-, Spalten- und Feldnamen kommen ausschliesslich aus
 *      dieser festen Konfiguration (nie direkt aus der Anfrage), das schuetzt
 *      vor SQL-Injection ueber den Modulnamen. Login/Rechte werden hier separat
 *      geprueft (nicht office_login(), das bei fehlendem Login per
 *      HTML-Redirect + exit() reagiert - fuer eine JSON-API ungeeignet).
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php"; // wg. changedateformat() (field_to_json fuer 'date'-Felder, z.B. vs_medikament.verfalldatum)
include_once "../vs_office_inc/config.inc.php";
include_once "stamm-config.php";
include_once "besitzerkarte-config.php";
include_once "patientenkarte-config.php";
include_once __DIR__ . "/karteikarte-config.php";

// Manche Module haben rein optische Trenner im Feldformular (type =>
// 'divider', z.B. die "TEILABGABE"-Ueberschrift bei Medikamenten - siehe
// stamm-config.php), die keine echte DB-Spalte sind. Ebenso 'virtual_table'
// (z.B. medikament.art/gruppe/lieferant_id - liegen real auf vs_med_typ,
// werden aber im Medikamente-Formular mit angezeigt, siehe stamm-config.php).
// Ueberall dort herausfiltern, wo $fields fuer SQL-Spaltennamen des
// EIGENEN Moduls benutzt wird - die virtuellen Felder schreibt/liest
// stamm.php separat gegen ihr eigentliches Modul (hier: 'med_typ').
function stamm_data_fields($fields)
{
    return array_filter($fields, fn($d) => ($d['type'] ?? '') !== 'divider' && !isset($d['virtual_table']));
}

// AMPreisV-Preisstaffel (GOT) fuer Vetarzneimittel bzw. die Formel fuer
// Humanarzneimittel - 1:1 aus stamm/medikament.php (Funktion vk()).
function medikament_vk($ek, $human)
{
    if ($human) {
        return ($ek * 1.03) + 8.1;
    }
    $vk = null;
    if ($ek <= 1.22) $vk = $ek * 1.68;
    if ($ek > 1.22 && $ek <= 1.34) $vk = $ek + 0.83;
    if ($ek > 1.35 && $ek <= 3.88) $vk = $ek * 1.62;
    if ($ek > 3.88 && $ek <= 4.22) $vk = $ek + 2.41;
    if ($ek > 4.22 && $ek <= 7.30) $vk = $ek * 1.57;
    if ($ek > 7.30 && $ek <= 8.67) $vk = $ek + 4.16;
    if ($ek > 8.67 && $ek <= 12.14) $vk = $ek * 1.48;
    if ($ek > 12.14 && $ek <= 13.55) $vk = $ek + 5.83;
    if ($ek > 13.55 && $ek <= 19.42) $vk = $ek * 1.43;
    if ($ek > 19.42 && $ek <= 22.57) $vk = $ek + 8.35;
    if ($ek > 22.58 && $ek <= 29.14) $vk = $ek * 1.37;
    if ($ek > 29.14 && $ek <= 35.94) $vk = $ek + 10.78;
    if ($ek > 35.94 && $ek <= 51.13) $vk = $ek * 1.3;
    if ($ek > 51.13 && $ek <= 127.82) $vk = 66.47 + (($ek - 51.13) * 1.25);
    if ($ek > 127.83) $vk = 66.47 + 95.85 + (($ek - 127.83) * 1.2);
    return $vk;
}

// Berechnet preis/t_vk/t_anteil/t_ek eines Medikaments nach demselben
// Verfahren wie stamm/medikament.php (a_post_ins_detail/a_post_edit_detail) -
// diese Berechnung ging beim Portieren auf das generische CRUD-Framework
// komplett verloren: preis/t_vk blieben beim Neuanlegen/Aendern einfach auf
// dem eingegebenen (meist 0) Wert stehen, t_anteil/t_ek wurden nie
// geschrieben (t_anteil ist u.a. wichtig fuer die Medikament-Bilanz).
//
// Liefert [$data, $extraCols] - $data mit ergaenztem t_ek sowie ggf.
// berechnetem preis/t_vk (t_ek/preis/t_vk sind bereits generische Felder in
// stamm-config.php, werden hier nur ueberschrieben), $extraCols mit
// t_anteil als zusaetzliche, nicht generisch abgebildete Spalte fuer die
// aufrufende INSERT/UPDATE-Query (laut stamm-config.php absichtlich kein
// editierbares Feld).
//
// Bewusste Korrektur eines Bugs im Original: dort teilen sich die beiden
// vk()-Aufrufe (fuer t_vk bzw. preis) denselben Ausgabe-Variablennamen - der
// erste Aufruf (fuer t_vk) ueberschreibt darum per Referenz-Nebeneffekt auch
// schon preis, wodurch die anschliessende "if (preis == 0)"-Pruefung nicht
// mehr zutrifft und der zweite, $human-bewusste Aufruf bei
// Humanarzneimitteln (vs_med_typ.zulassung enthaelt "Mensch") uebersprungen
// wird - preis landet dann faelschlich nach der Tierarznei- statt der
// Humanarznei-Formel. Hier bekommt jeder Aufruf eigene Werte, damit der
// $human-Fall korrekt greift.
// $isCreate steuert den Bezeichnungs-Autofill weiter unten (nur beim
// Neuanlegen aus dem Original uebernommen, siehe dortiger Kommentar).
function medikament_berechne_preise($db, $data, $isCreate = false)
{
    $human = false;
    $nurName = '';
    if (!empty($data['med_typ_id'])) {
        $db->query_params("SELECT bezeichnung, zulassung, humanarzneimittel FROM vs_med_typ WHERE med_typ_id = $1", [$data['med_typ_id']]);
        $row = $db->fetch_row();
        $db->free_result();
        if ($row) {
            $nurName = (string)$row[0];
            $human = ist_humanarzneimittel($row[2], $row[1]);
        }
    }

    $epreis = (float)($data['epreis'] ?? 0);
    // Darf nicht 0 sein (Division durch 0 bei t_anteil) - Original normiert
    // hier ebenfalls auf 1 und schreibt diesen normierten Wert mit weg
    // (a_post_ins_detail/a_post_edit_detail: "if ($vso_op_menge_tp == 0)
    // $vso_op_menge_tp = 1;"), nicht nur fuer die Berechnung selbst.
    $opMenge = (int)($data['op_menge_tp'] ?? 0);
    if ($opMenge === 0) $opMenge = 1;
    $data['op_menge_tp'] = $opMenge;
    $tAnteil = 1 / $opMenge;
    // t_ek wird im Original bei jedem Speichern unbedingt neu berechnet
    // (nicht nur wenn 0), anders als preis/t_vk unten.
    $data['t_ek'] = $epreis * $tAnteil;

    if ((float)($data['t_vk'] ?? 0) == 0) {
        $data['t_vk'] = ($epreis * $tAnteil * 2) + (float)($data['t_verpackung'] ?? 0);
    }
    if ((float)($data['preis'] ?? 0) == 0) {
        $data['preis'] = medikament_vk($epreis, $human);
    }

    // Bezeichnung/Rechnungstext (Hauptdatensatz UND Teilabgabe = "minimale
    // Abgabeeinheit", z.B. "Metacam 1 Tab" aus einer 100-Tab-Packung)
    // automatisch aus dem Praeparatnamen (vs_med_typ.bezeichnung) bilden,
    // wenn leer gelassen - 1:1 aus stamm/medikament.php::a_post_ins_detail()
    // (nur beim Neuanlegen, siehe $isCreate-Kommentar oben; a_post_edit_detail
    // hatte diesen Block nicht). Beim Portieren auf das generische
    // CRUD-Framework komplett verlorengegangen (stamm-config.php-Kommentar
    // bei 'medikament': das Framework kennt den vs_med_typ-Bezeichnungswert
    // nicht) - dadurch blieb "bezeichnung" (Pflichtfeld) leer und
    // require_fields() lehnte das Anlegen komplett ab ("nichts wird
    // erzeugt"), waehrend "t_bezeichnung" (kein Pflichtfeld) still leer
    // gespeichert wurde ("Bezeichnung fehlt"). Kundenmeldung 2026-09-03.
    if ($isCreate && $nurName !== '') {
        $einheit = (string)($data['tp_einheit'] ?? '');
        if (trim((string)($data['bezeichnung'] ?? '')) === '') {
            $data['bezeichnung'] = trim("$nurName $opMenge $einheit");
        }
        if (trim((string)($data['rechbezeichnung'] ?? '')) === '') {
            $data['rechbezeichnung'] = trim("$nurName $opMenge $einheit");
        }
        if (trim((string)($data['t_bezeichnung'] ?? '')) === '') {
            $data['t_bezeichnung'] = trim("$nurName 1 $einheit");
        }
        if (trim((string)($data['t_rechbezeichnung'] ?? '')) === '') {
            $data['t_rechbezeichnung'] = trim("$nurName 1 $einheit");
        }
    }

    return [$data, ['t_anteil' => $tAnteil]];
}

// Berechnet den Preis netto (VK) einer Impfung nach derselben AMPreisV-
// Preisstaffel wie bei Medikamenten (medikament_vk()), wenn preis auf 0
// steht - anders als bei medikament_berechne_preise() ist das hier KEINE
// Wiederherstellung verlorengegangenen Original-Verhaltens, sondern eine
// Neuerung (Nutzerwunsch): stamm/impfung.php hatte diese Berechnung nie.
// Keine "Humanarznei"-Sonderformel noetig - vs_impfung hat kein
// zulassung-Feld/keinen vs_med_typ-Bezug, also immer die Tierarznei-Formel.
// Kein t_ek/t_vk-Gegenstueck (Impfungen kennen keine Teilabgabe).
function impfung_berechne_preis($data)
{
    if ((float)($data['preis'] ?? 0) == 0) {
        $data['preis'] = medikament_vk((float)($data['epreis'] ?? 0), false);
    }
    return $data;
}

try {
    $MODULES = stamm_modules() + besitzerkarte_modules() + patientenkarte_modules() + karteikarte_modules();

    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? 'list';
    $id = $path[2] ?? null;

    // ========== EXPORT ==========
    if ($module === 'export' && $method === 'GET') {
        $mod = $_GET['module'] ?? '';
        if (!isset($MODULES[$mod])) api_fail(400, 'Unbekanntes Modul');
        $cfg = $MODULES[$mod];
        $cols = array_merge([$cfg['id']], array_keys(stamm_data_fields($cfg['fields'])));

        $db->query("SELECT " . implode(',', $cols) . " FROM " . $cfg['table'] . " ORDER BY " . $cfg['order']);
        $data = [];
        while ($row = $db->fetch_array()) {
            // fetch_array() liefert sowohl numerische als auch benannte Keys
            // (pg_fetch_array-Default) - fuer den Export nur die benannten behalten,
            // sonst stehen die Werte doppelt in CSV/JSON.
            $clean = [];
            foreach ($cols as $c) {
                $clean[$c] = $row[$c];
            }
            $data[] = $clean;
        }
        $db->free_result();

        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"$mod-export.csv\"");
        $fp = fopen('php://output', 'w');
        fputcsv($fp, $cols, ';', '"', '');
        foreach ($data as $row) {
            fputcsv($fp, $row, ';', '"', '');
        }
        fclose($fp);
        $db->close();
        exit();
    }

    // ========== BATCH DELETE ==========
    if ($module === 'batch' && $method === 'POST' && $action === 'delete') {
        if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $mod = $data['module'] ?? '';
        $ids = $data['ids'] ?? [];
        if (!isset($MODULES[$mod])) api_fail(400, 'Unbekanntes Modul');
        $cfg = $MODULES[$mod];

        $deleted = 0;
        foreach ($ids as $itemId) {
            if (!is_numeric($itemId)) continue;
            if ($mod === 'leistung') {
                $db->query_params("DELETE FROM vs_stapos WHERE position_id = $1 AND typ = 'L'", [$itemId]);
                $db->free_result();
            } elseif ($mod === 'medikament') {
                $db->query_params("DELETE FROM vs_stapos WHERE position_id = $1 AND typ IN ('M','A')", [$itemId]);
                $db->free_result();
            }
            $db->query_params("DELETE FROM " . $cfg['table'] . " WHERE " . $cfg['id'] . " = $1", [$itemId]);
            // Blockierte Einzel-Loeschungen (FK-Constraint) werden einfach
            // uebersprungen statt faelschlich mitgezaehlt - siehe Kommentar
            // beim Einzel-Loeschen weiter unten fuer denselben Bug.
            if ($db->result !== false) $deleted++;
            $db->free_result();
        }
        echo json_encode(['success' => true, 'deleted' => $deleted]);
        $db->close();
        exit();
    }

    // ========== MEDIKAMENT: REFERENZ-ZAEHLUNG ==========
    // Zeigt an, wie viele Behandlungspositionen/Wareneingaenge/Standard-
    // behandlungen an einer Abgabeeinheit haengen, wann sie zuletzt
    // verwendet wurde und (Stichprobe) in welchen Behandlungen - vor allem
    // fuer die "Nicht zugeordnet"-Ansicht in stamm.php gedacht (die
    // ~343 verwaisten vs_medikament-Zeilen sehen wie Datenmuell aus, haben
    // auf der Produktiv-DB aber zehntausende Referenzen, siehe Untersuchung
    // im Zuge des Medikamente-Master-Detail-Umbaus) - genauso nuetzlich vor
    // dem Loeschen einer normalen Abgabeeinheit. Gleiche Grundidee wie
    // praeparat_bereinigung_zaehle_kinder() in admin/migrationstool-
    // api.php, hier aber fuer beliebig viele Einzel-IDs auf einmal per
    // GROUP BY/Window-Funktion statt einer Schleife pro Praeparat - reine
    // Anzeige, aendert nichts, kein Rechte-Gate noetig ueber den
    // bestehenden Login hinaus.
    //
    // vs_behposition hat kein eigenes Datum, aber patient_id UND
    // behandlung_id direkt als Spalte (kein Zwischenschritt noetig, um die
    // betroffene Behandlung/den Patienten zu finden) - das Datum kommt ueber
    // den Join auf vs_behandlung.datum. "Zuletzt verwendet" ist das Maximum
    // aus dieser Behandlungs-Historie und vs_med_zugang.datum (das Feld hat
    // sein Datum direkt). Die "Stichprobe" liefert je Abgabeeinheit die 5
    // zuletzt verwendeten Behandlungen (Window-Funktion statt Schleife),
    // damit man sich das im Zweifel in der Karteikarte ansehen kann
    // (karteikarte.php?patient_id=X&behandlung_id=Y springt direkt
    // dorthin).
    if ($module === 'medikament' && $method === 'POST' && $action === 'referenzen') {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $ids = array_values(array_unique(array_filter(array_map('intval', $data['ids'] ?? []))));

        $result = [];
        foreach ($ids as $id) {
            $result[$id] = [
                'vs_behposition' => 0, 'vs_med_zugang' => 0, 'vs_stapos' => 0,
                'letzte_verwendung' => null, 'beispiele' => [],
            ];
        }
        if (!empty($ids)) {
            // $ids kommt ausschliesslich aus array_map('intval', ...) oben -
            // echte Integer, kein Request-Input direkt interpoliert, keine
            // SQL-Injection-Flaeche.
            $idArray = '{' . implode(',', $ids) . '}';
            $db->query_params("SELECT faktor, COUNT(*) FROM vs_behposition WHERE typ IN ('M','A') AND faktor = ANY($1::int[]) GROUP BY faktor", [$idArray]);
            while ($row = $db->fetch_row()) $result[(int)$row[0]]['vs_behposition'] = (int)$row[1];
            $db->free_result();

            $db->query_params("SELECT medikament_id, COUNT(*) FROM vs_med_zugang WHERE medikament_id = ANY($1::int[]) GROUP BY medikament_id", [$idArray]);
            while ($row = $db->fetch_row()) $result[(int)$row[0]]['vs_med_zugang'] = (int)$row[1];
            $db->free_result();

            $db->query_params("SELECT position_id, COUNT(*) FROM vs_stapos WHERE typ IN ('M','A') AND position_id = ANY($1::int[]) GROUP BY position_id", [$idArray]);
            while ($row = $db->fetch_row()) $result[(int)$row[0]]['vs_stapos'] = (int)$row[1];
            $db->free_result();

            // WICHTIG: die Kombination "juengstes Datum aus Behandlung ODER
            // Zugang" muss in SQL passieren (echter Datumsvergleich auf dem
            // nativen date-Typ), NICHT per PHP max() auf den bereits zu
            // Text formatierten Werten - die Verbindung liefert Datumswerte
            // lokalisiert als "DD.MM.YYYY" zurueck, und ein simples
            // string-max() waere damit chronologisch falsch (z.B. wuerde
            // "29.02.2016" faelschlich als "groesser" als "07.06.2017"
            // gelten).
            $db->query_params("
                SELECT mid, MAX(datum) FROM (
                    SELECT bp.faktor AS mid, beh.datum AS datum
                    FROM vs_behposition bp
                    JOIN vs_behandlung beh ON beh.behandlung_id = bp.behandlung_id
                    WHERE bp.typ IN ('M','A') AND bp.faktor = ANY($1::int[])
                    UNION ALL
                    SELECT medikament_id AS mid, datum FROM vs_med_zugang WHERE medikament_id = ANY($1::int[])
                ) x GROUP BY mid
            ", [$idArray]);
            while ($row = $db->fetch_row()) $result[(int)$row[0]]['letzte_verwendung'] = $row[1];
            $db->free_result();

            // Stichprobe: je Abgabeeinheit die 5 zuletzt verwendeten
            // Behandlungen (ROW_NUMBER()-Fensterfunktion statt einer
            // Schleife pro ID).
            $db->query_params("
                SELECT medikament_id, patient_id, behandlung_id, datum, patient_name FROM (
                    SELECT bp.faktor AS medikament_id, bp.patient_id, bp.behandlung_id, beh.datum,
                           p.name AS patient_name,
                           ROW_NUMBER() OVER (PARTITION BY bp.faktor ORDER BY beh.datum DESC) AS rn
                    FROM vs_behposition bp
                    JOIN vs_behandlung beh ON beh.behandlung_id = bp.behandlung_id
                    LEFT JOIN vs_patient p ON p.patient_id = bp.patient_id
                    WHERE bp.typ IN ('M','A') AND bp.faktor = ANY($1::int[])
                ) t WHERE rn <= 5
                ORDER BY medikament_id, datum DESC
            ", [$idArray]);
            while ($row = $db->fetch_row()) {
                $mid = (int)$row[0];
                $result[$mid]['beispiele'][] = [
                    'patient_id' => (int)$row[1],
                    'behandlung_id' => (int)$row[2],
                    'datum' => $row[3],
                    'patient_name' => $row[4],
                ];
            }
            $db->free_result();
        }
        echo json_encode($result);
        $db->close();
        exit();
    }

    // ========== MODUL-CRUD (leistung, medikament, waren, verbrauch, impfung, futter, fremdleistung) ==========
    if (!isset($MODULES[$module])) {
        api_fail(400, 'Unbekanntes Modul');
    }
    $cfg = $MODULES[$module];
    $table = $cfg['table'];
    $idCol = $cfg['id'];
    $fields = stamm_data_fields($cfg['fields']);

    if (in_array($module, ['med_typ','medikament'], true)) {
        require_once __DIR__ . '/../vs_lib/umwidmung.php';
        ensure_umwidmung_schema($db);
    }

    if (($cfg['readonly'] ?? false) && $method !== 'GET') {
        api_fail(403, 'Dieses Modul ist nur lesbar (z.B. Datenbank-Versionshistorie).');
    }

    if ($method === 'GET' && $action === 'list') {
        $cols = array_merge([$idCol], array_keys($fields));
        $db->query("SELECT " . implode(',', $cols) . " FROM $table ORDER BY " . $cfg['order']);

        $result = [];
        while ($row = $db->fetch_array()) {
            $item = ['id' => $row[$idCol]];
            foreach ($fields as $name => $def) {
                $item[$name] = field_to_json($row[$name], $def);
            }
            $result[] = $item;
        }
        $db->free_result();
        echo json_encode($result);
    } elseif ($method === 'POST' && $action === 'create') {
        if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];

        // Vor require_fields(): der Medikament-Autofill unten befuellt u.a.
        // das Pflichtfeld "bezeichnung", falls leer gelassen - danach erst
        // pruefen, sonst schlaegt die Validierung faelschlich fehl, obwohl
        // der Autofill den Wert gleich nachliefern wuerde.
        $extraCols = [];
        if ($module === 'medikament') {
            [$data, $extraCols] = medikament_berechne_preise($db, $data, true);
        } elseif ($module === 'impfung') {
            $data = impfung_berechne_preis($data);
        }

        require_fields($fields, $data);

        $cols = array_merge(array_keys($fields), array_keys($extraCols));
        $placeholders = [];
        $values = [];
        foreach (array_keys($fields) as $name) {
            $placeholders[] = '$' . (count($placeholders) + 1);
            $values[] = field_from_request($data[$name] ?? null, $fields[$name]);
        }
        foreach ($extraCols as $val) {
            $placeholders[] = '$' . (count($placeholders) + 1);
            $values[] = $val;
        }
        $db->query_params(
            "INSERT INTO $table (" . implode(',', $cols) . ") VALUES (" . implode(',', $placeholders) . ") RETURNING $idCol",
            $values
        );
        // Verschiedene Ursachen moeglich - UNIQUE-Verletzung
        // (vs_textbaustein.bezeichnung), zu lange Werte (varchar-Limit) etc.
        // $db->last_error() liefert hier trotz vorangegangenem pg_query_params()
        // -Fehlschlag leer zurueck (Eigenheit der bestehenden query_params()-
        // Implementierung, siehe Untersuchung in der Entwicklungs-Session -
        // deshalb bewusst kein Versuch, die konkrete DB-Fehlermeldung
        // durchzureichen). Ohne diese Pruefung wuerde das anschliessende
        // fetch_array() auf einem false-Result crashen (siehe der
        // con_datum-Fix in kasse-api.php fuer denselben Bug woanders).
        if ($db->result === false) {
            api_fail(422, 'Anlegen fehlgeschlagen: ungültige Werte (z. B. zu lang oder bereits vergeben). Bitte Eingaben prüfen.');
        }
        if ($row = $db->fetch_array()) {
            http_response_code(201);
            echo json_encode(['id' => $row[$idCol], 'success' => true]);
        } else {
            api_fail(500, 'Anlegen fehlgeschlagen');
        }
        $db->free_result();
    } elseif ($method === 'PUT' && $action === 'update' && $id) {
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        require_fields($fields, $data);

        $extraCols = [];
        if ($module === 'medikament') {
            [$data, $extraCols] = medikament_berechne_preise($db, $data);
        } elseif ($module === 'impfung') {
            $data = impfung_berechne_preis($data);
        }

        $sets = [];
        $values = [];
        $i = 1;
        foreach ($fields as $name => $def) {
            $sets[] = "$name = \$$i";
            $values[] = field_from_request($data[$name] ?? null, $def);
            $i++;
        }
        foreach ($extraCols as $name => $val) {
            $sets[] = "$name = \$$i";
            $values[] = $val;
            $i++;
        }
        $values[] = $id;
        $db->query_params("UPDATE $table SET " . implode(',', $sets) . " WHERE $idCol = \$$i", $values);
        // Ohne diese Pruefung wuerde eine Constraint-Verletzung (z.B.
        // doppelte vs_textbaustein.bezeichnung) hier bisher stillschweigend
        // als Erfolg gemeldet - die UPDATE-Query schlaegt fehl, aber es gab
        // keinen fetch_array()-Aufruf, der das sichtbar gemacht haette.
        if ($db->result === false) {
            api_fail(422, 'Ändern fehlgeschlagen: ungültige Werte (z. B. zu lang oder bereits vergeben). Bitte Eingaben prüfen.');
        }
        $db->free_result();
        echo json_encode(['success' => true, 'id' => $id]);
    } elseif ($method === 'DELETE' && $action === 'delete' && $id) {
        if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
        // Standardpositionen loeschen, die diesen Datensatz enthalten - wie
        // das Original (medikament.php a_del_detail loescht typ='M' UND
        // typ='A', da ein Medikament sowohl als "angewendet" wie auch als
        // "Abgabe" in einer Standardbehandlung stecken kann).
        if ($module === 'leistung') {
            $db->query_params("DELETE FROM vs_stapos WHERE position_id = $1 AND typ = 'L'", [$id]);
            $db->free_result();
        } elseif ($module === 'medikament') {
            $db->query_params("DELETE FROM vs_stapos WHERE position_id = $1 AND typ IN ('M','A')", [$id]);
            $db->free_result();
        }
        $db->query_params("DELETE FROM $table WHERE $idCol = $1", [$id]);
        // Regressionsfall: bisher wurde hier nie geprueft, ob die DELETE-Query
        // ueberhaupt erfolgreich war - eine durch FK-Constraint blockierte
        // Loeschung (z.B. vs_med_zugang.medikament_id, ON DELETE RESTRICT)
        // wurde bisher als "success: true" gemeldet, obwohl der Datensatz
        // gar nicht geloescht wurde. Gleiche Fehlerklasse wie der
        // con_datum-Fix in kasse-api.php.
        if ($db->result === false) {
            api_fail(422, 'Löschen fehlgeschlagen: es gibt noch verknüpfte Datensätze, die zuerst entfernt werden müssen.');
        }
        $db->free_result();
        echo json_encode(['success' => true, 'id' => $id]);
    } else {
        api_fail(400, 'Ungültige Anfrage');
    }

    $db->close();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
