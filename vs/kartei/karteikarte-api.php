<?php
/*
 *      karteikarte-api.php
 *      REST-API fuer die Seite Karteikarte (karteikarte.php).
 *
 *      Ausbaustand, analog zum Vorgehen bei Besitzer-/Patientenkarte:
 *      - "behandlung": voll editierbar (Anlegen/Aendern/Loeschen/Kopieren),
 *        aber bewusst nur die Stammdaten der Behandlung selbst (datum/
 *        diagnose/tierarzt/wiederbestellt/pat_gewicht/abgeschlossen/text) -
 *        NICHT die Abrechnungsfelder (rechnung_id/netto/brutto/offen/
 *        bezahlt/betragmwst/epreis/apotheke), die weiterhin ausschliesslich
 *        von Leistungen/Rechnung gepflegt werden. Loeschen (behandlung/delete)
 *        wie a_karte_del_behandlung in kartei.php: Kernbedingung ist, dass
 *        noch KEINE Rechnung fuer die Behandlung erstellt wurde
 *        (rechnung_id/rechnung_neu = 0), zusaetzlich duerfen keine
 *        Dokumente/Roentgenbilder/Laborwerte/Leistungen mehr existieren (wie
 *        im Original per FK ON DELETE RESTRICT erzwungen, hier vorab klar
 *        gemeldet). Kopieren (behandlung/copy) wie a_karte_copy_behandlung:
 *        neues Datum, Text mit " --Kopie!"-Suffix, Positionen (vs_behposition)
 *        werden mitkopiert (ohne bezahlt_id/rechbezeichnung) - ein
 *        Copy-Paste-Fehler im Original (offen wurde faelschlich mit dem
 *        Wert von brutto ueberschrieben) ist hier korrigiert. Die
 *        Textbaustein-Einfuegung in den Behandlungstext (behandlung/merge-
 *        textbaustein) nutzt denselben parametrisierten Merge-Helper wie das
 *        Mustertext-Mail-Merge bei Dokumenten (merge_placeholders()).
 *      - "behdoc" / "roentgen": voll editierbar (Dokumente bzw. Roentgen-
 *        bilder je Behandlung), inkl. Datei-Upload. Dokumente koennen per
 *        Mustertext-Mail-Merge (behdoc/merge-mustertext, wie handle_vorlage_
 *        insert.php) befuellt/ersetzt werden. Roentgen: "In Worklist
 *        aufnehmen" (roentgen/worklist) legt wie im Original einen
 *        vs_roe_worklist-Eintrag an und schreibt bei aktivierter
 *        Config-Konstante "digital" zusaetzlich eine GDT-Datei fuer die
 *        Geraete-Worklist (gdt_functions.php unveraendert wiederverwendet).
 *        NICHT nachgebaut bleibt die eigenstaendige Worklist-Verwaltung
 *        (roe_worklist.php als Liste aller Auftraege).
 *      - "behposition" (Leistungen): voll editierbar (manueller Eintragspfad,
 *        typ/bezeichnung/menge/einzelpreis/mwst/epreis, wie kartei.php
 *        a_karte_post_ins_behposition's "sonst"-Zweig) PLUS die "Alles"-
 *        Freitextsuche (action=behposition/all-search fuer die Live-
 *        Trefferliste waehrend des Tippens, behposition/all-confirm zum
 *        Uebernehmen eines angeklickten Treffers) wie analyze_all()/
 *        insert_from_kurz() in position_functions.php - deckt bewusst auch
 *        den Katalog-Auswahl-Fall fuer Standardbehandlungen (Typ "s") ab,
 *        die eigene make_pos_standard()-Dropdown aus dem Original wird
 *        dadurch nicht separat nachgebaut. Die Kuerzel-Schnellerfassung
 *        (exakter Kurz-Code, analyze_kurz()) wurde bewusst NICHT gebaut -
 *        auf Nutzerwunsch verworfen, da Mitarbeiter die Kuerzel-Codes fuer
 *        hunderte Katalogeintraege nicht auswendig lernen. Preis-/MwSt-
 *        Berechnung, die insert_*()-Funktionen je Typ und die Behandlungs-
 *        Summen-Aktualisierung nutzen die BESTEHENDEN, ungeaenderten
 *        Funktionen aus behandlung_position_lib.php (per include
 *        wiederverwendet, nicht neu implementiert - urspruenglich Teil von
 *        position_functions.php, siehe dortiger Kopfkommentar) - damit
 *        bleibt die Rechnungs-Kopplung
 *        (vs_behandlung.netto/brutto/offen/betragmwst, von vs/rechnung/*.php
 *        direkt gelesen) exakt wie im Original. NUR das Freitext-Parsing ist
 *        neu geschrieben (parametrisierte ILIKE-Suche statt roh interpoliert
 *        wie im Original analyze_all() - siehe Sicherheitshinweis bei
 *        parse_all_text()). Hinzufuegen/Aendern/Loeschen (behposition/create,
 *        update, delete UND all-confirm) sind wie im Original
 *        (show_behposition() in position_functions.php) gesperrt, sobald die
 *        zugehoerige Behandlung eine Rechnung/Quittung hat ODER bereits
 *        gebuchte Zahlungen (vs_bezahlt.gebucht='1') zu ihr vorliegen -
 *        genau der Text aus dem Original wird dann zurueckgegeben (siehe
 *        behposition_sperr_status()). Im Original ist diese Pruefung nur in
 *        der Positions-ANZEIGE verankert, in a_karte_del_behposition selbst
 *        fehlt sie komplett - hier bewusst fuer alle vier Aktionen ergaenzt,
 *        da sonst bereits abgerechnete/gebuchte Summen nachtraeglich
 *        veraendert werden koennten.
 *      - "laborus" (Labor): voll editierbar, aber nur die manuelle Werteingabe
 *        (datum/laborwert_id/ergebnistext/wert/labor/bemerkung) wie
 *        labus_functions.php::neue_laborus(). bezeichnung/einheit/bewertung
 *        werden serverseitig aus dem gewaehlten Laborwert-Katalogeintrag +
 *        der Tierart des Patienten abgeleitet (compute_laborus_bewertung(),
 *        parametrisiert statt roh interpoliert wie im Original
 *        labor_before_save()). scil-vIP-Geraeteanbindung ("scilvip"-Modul,
 *        2026-08-10) sowie die Vet-ABC-/Reflovet-Schnelleingabe
 *        ("geraet_labor"-Modul, 2026-08-13) sind ebenfalls portiert. NICHT
 *        nachgebaut: LDT-Import (ldt.php) - das bleibt der klassischen
 *        Ansicht vorbehalten.
 *      - "wartezimmer": nur das Status-Mini-Widget aus der klassischen Karte
 *        (besitzer_wartezimmer() / a_karte_post_change_wartezimmer in
 *        kartei.php) - zeigt an, ob der Besitzer heute in der Wartezimmerliste
 *        steht, und erlaubt Status-Aenderung + Notiz. NICHT nachgebaut: die
 *        eigentliche Wartezimmerlisten-Verwaltung (Eintragen/"hat Praxis
 *        verlassen"/Liste aller Wartenden) aus tools/Klassik-wartezimmer.php.
 *
 *      Sicherheitshinweis Datei-Upload: die klassische Kette
 *      (kartei.php a_karte_post_ins_behdoc -> vs_lib/bs_form_objects.php::upload())
 *      speichert hochgeladene Dateien unter dem vom Client gesendeten
 *      Original-Dateinamen ab, ohne jede Pruefung auf ".."/Sonderzeichen/
 *      Endung - ein klassischer Path-Traversal- bzw. beliebiger-Datei-
 *      Upload-Bug (bis hin zu potenzieller Remote-Code-Execution, falls
 *      datadir im Webroot liegt). Hier bewusst NICHT wiederholt: Endung wird
 *      gegen eine Positivliste geprueft (behdoc_allowed_extensions()), der
 *      gespeicherte Dateiname wird serverseitig zufaellig neu vergeben (der
 *      Original-Name bleibt nur als "bezeichnung" in der DB erhalten), und
 *      move_uploaded_file() statt copy() wird verwendet (verifiziert, dass
 *      die Datei tatsaechlich per HTTP-Upload kam).
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php"; // wg. changedateformat() (field_to_json fuer 'date'-Felder)
include_once "../vs_office_inc/config.inc.php";
include_once __DIR__ . "/karteikarte-config.php";
include_once "behandlung_position_lib.php"; // wg. berechne_position()/behandlung_summe()/insert_*()
include_once "../vs_lib/impfstoff_verfall_lib.php"; // Warnung bei abgelaufener Impfstoff-Charge
include_once "pos_info.php"; // wg. preis_standard() fuer die Schnellerfassungs-Vorschau (all-preview)
include_once "scilvip.php"; // wg. scilvip_send_order() fuer das scilvip-Modul
include_once "scilvip_soap_client.php"; // wg. scilvip_get_device_infos()/scilvip_device_info()
include_once "../vs_lib/tse_lib.php"; // wg. tse_buchung() fuer den SammelzahlungService (Befund B11)

// Aufteilung (2026-11): Diese Datei macht nur noch Login, Routing und
// Fehlerbehandlung. Die Modul-Zweige liegen in karteikarte-api/<modul>.php,
// gemeinsame Hilfsfunktionen in karteikarte-api/lib_*.php. Die Teildateien
// brechen ohne diese Konstante ab (Direktaufruf per URL -> 404).
define('KARTEI26_API', true);
require_once __DIR__ . '/karteikarte-api/lib_dokumente.php';
require_once __DIR__ . '/karteikarte-api/lib_behandlung.php';
require_once __DIR__ . '/karteikarte-api/lib_behposition.php';
require_once __DIR__ . '/karteikarte-api/lib_labor.php';
require_once __DIR__ . '/patient-gewicht.php';

// Sammelzahlung (Summen + Buchung inkl. TSE) liegt seit TSE Phase 4 in
// Vetsoft\Kasse\SammelzahlungService (vs_lib/Kasse/).
function sammelzahlung_service($db): \Vetsoft\Kasse\SammelzahlungService
{
    return new \Vetsoft\Kasse\SammelzahlungService($db, tse_buchung($db), 'behandlung_summe');
}

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);
    // Die wiederverwendeten insert_*()-Funktionen aus behandlung_position_lib.php
    // (insert_leistung/insert_medikament/...) greifen per "global $user_id;"
    // auf den eingeloggten Benutzer zu - ohne das hier zu setzen, wuerde ihr
    // INSERT ein leeres Feld an der user_id-Spaltenposition erzeugen (String-
    // Interpolation "...,$user_id,..." mit undefiniertem $user_id -> ",,",
    // also ungueltiges SQL) und dadurch fehlschlagen, ohne dass die
    // aufrufende Funktion das bemerkt.
    $user_id = $perm['user_id'];

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? 'list';
    $id = $path[2] ?? null;

    // ========== MODULE ==========
    // Jedes Modul liegt in karteikarte-api/<modul>.php und laeuft im selben
    // Gueltigkeitsbereich wie dieser Block (nur Namen aus der Liste, also nie
    // ein vom Client bestimmter Dateipfad). lookups nur per GET, wie bisher.
    $module_liste = ['lookups', 'behandlung', 'bericht', 'behdoc', 'roentgen', 'behposition', 'humanrezept', 'laborus', 'geraet_labor', 'scilvip', 'wartezimmer', 'sammelzahlung'];
    if (in_array($module, $module_liste, true) && ($module !== 'lookups' || $method === 'GET')) {
        require __DIR__ . '/karteikarte-api/' . $module . '.php';
    } else {
        api_fail(400, 'Unbekannte Ressource');
    }

    $db->close();
} catch (\Vetsoft\Kasse\KasseFehler $e) {
    api_fail($e->status, $e->getMessage());
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
