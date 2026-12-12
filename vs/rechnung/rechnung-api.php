<?php
/*
 *      rechnung-api.php
 *      REST-API fuer die Seite Rechnung (rechnung.php).
 *
 *      Phase 1 + 2 + 3 (siehe Plan-Datei außerhalb des Repos):
 *      Rechnung-Kern (Liste/Angaben/Positionen) + Zahlungen inkl. TSE +
 *      Storno. Ein echtes "Loeschen" (Phase 1b) gibt es NICHT mehr - auf
 *      Nutzerwunsch abgeschafft, weil ein Hard-Delete einer bereits
 *      nummerierten Rechnung eine dauerhafte, unerklaerbare Luecke in der
 *      fortlaufenden Rechnungsnummer hinterlassen wuerde (GoBD-Risiko).
 *      Stattdessen deckt "storno" jetzt zwei Faelle ab (siehe
 *      ZahlungService::stornoStatus()): "einfach" (noch keine Zahlung erfasst -
 *      markiert nur storno_aktiv, keine TSE-Buchung/Stornorechnung noetig,
 *      ersetzt das fruehere Loeschen) und "gegenbuchung" (genau eine
 *      Vollzahlung erfasst - wie bisher eine echte Stornorechnung mit
 *      TSE-Gegenbuchung). Testdaten werden ueber den separaten, hart an
 *      AUTOTEST_ gekoppelten Endpunkt rechnung/test_cleanup entfernt (siehe
 *      dort), nicht mehr ueber rechnung/delete. Druck/e-Invoicing/
 *      Mahnungsdruck bleiben dauerhaft klassisch-only (rech_ausdruck.php &
 *      Co., nur als Link erreichbar).
 *
 *      - "bezahlung" (Phase 2, Abrechnung-Tab): reimplementiert
 *        a_post_ins_bez (Klassik-rechnung.php:2946-3200) - Betragsvalidierung
 *        (0 < betrag <= offen), vs_rech_bez-Eintrag (immer quittiert),
 *        Verteilung des Betrags ueber die Behandlungen der Rechnung (erst
 *        brutto_a, dann Rest in brutto_b, ein vs_bezahlt-Datensatz je
 *        beruehrter Behandlung, gemeinsame time_id), behandlung_summe() je
 *        Behandlung neu berechnen (wiederverwendet). TSE-Anbindung (siehe
 *        tse_*()-Funktionen unten) 1:1 nach demselben gv_typ-Modell wie
 *        make_transaction() in Klassik-rechnung.php - das ist KEINE interne
 *        Buchhaltungsdetail-Entscheidung, sondern von vs/rechnung/
 *        rech_transaction_data.php (DSFinV-K-Export, gesetzlich
 *        vorgeschriebenes Kassensicherungsverordnung-Exportformat) exakt so
 *        erwartet:
 *          - Vollzahlung ohne vorherige Teilzahlung -> gv_typ "Umsatz",
 *            eine TSE-Transaktion (Init+Finish).
 *          - Erste Teilzahlung einer Rechnung -> gv_typ "Forderungsentstehung"
 *            (negative Forderungs-Transaktion ueber den GESAMTEN Rechnungs-
 *            betrag) GEFOLGT von einer zweiten, verknuepften Transaktion
 *            "Forderungsaufloesung" ueber den tatsaechlichen Teilbetrag.
 *          - Jede weitere Teilzahlung -> nur noch "Forderungsaufloesung",
 *            per Metadata (Basistransaktion) mit der urspruenglichen
 *            Forderungsentstehung verknuepft.
 *        Die Implementierung selbst ist bewusst NEU geschrieben (sauberer
 *        HTTP-Status-Check statt Fehlertext-Praefix-Matching wie im
 *        Original, parametrisiertes vs_transaction-Insert statt der rohen
 *        String-Verkettung in fisk_cli_v2/fisk_cli_lib_v2.php::work_tx()),
 *        aber die gv_typ-Werte/JSON-Struktur/Verknuepfungslogik sind 1:1
 *        identisch zum Original uebernommen (DSFinV-K-Kompatibilitaet).
 *        "TSE-Fehler ignorieren"-Option (im Original ein unbeschriftetes
 *        "ZZ"-Checkbox-Feld ohne jede Doku): bucht die Zahlung trotz eines
 *        TSE-Fehlers durch und haengt den Fehlertext an vs_bezahlt.tse_error
 *        an, statt die ganze DB-Transaktion zurueckzurollen - fuer den Fall,
 *        dass die TSE/Verbindung gerade nicht erreichbar ist und die Praxis
 *        trotzdem weiterarbeiten muss.
 *
 *      - "rechnung": list (Filter alle/unbezahlt/bezahlt/ueberfaellig/storno,
 *        optional besitzer_id) gegen die bestehende, bereits aggregierende
 *        View vs_v_rechnung (brutto/netto/offen/bezahlt je Rechnung sind dort
 *        schon vorberechnet - keine eigene Aggregation noetig). get/create/
 *        update wie Klassik-rechnung.php's a_browse/a_post_ins/a_post_edit - NICHT
 *        editierbar sind rechnungnummer (wird bei Anlage einmalig vergeben)
 *        und besitzer_id (nur bei Anlage gesetzt), siehe rechnung-
 *        config.php-Kommentar.
 *        Nummerierung: das Original ermittelt die naechste Rechnungsnummer
 *        per "select max(int_rn)+1 from vs_rechnung" ohne jede Sperre - bei
 *        zwei quasi gleichzeitigen Anlagen koennten so zwei Rechnungen
 *        dieselbe Nummer bekommen. Hier stattdessen mit einer Postgres-
 *        Session-Advisory-Lock (pg_advisory_xact_lock) um den kritischen
 *        Abschnitt (Nummer ermitteln + Insert) serialisiert - aendert das
 *        Nummernschema selbst nicht, verhindert nur den Doppelvergabe-Fall.
 *        Schuetzt nur gleichzeitige Aufrufe DIESER API untereinander, nicht
 *        gegen die unveraenderte Klassik (die denselben Lock nicht nimmt) -
 *        ein Eingriff dort ist laut Plan bewusst ausgeschlossen.
 *        storno (Phase 3, "einfach"-Zweig): ersetzt das fruehere Loeschen -
 *        nur moeglich, solange keine Zahlungen (vs_rech_bez) erfasst wurden
 *        (ZahlungService::stornoStatus()), UND setzt dabei - anders als das
 *        Original-a_del, ein bestaetigter Bug - vs_behandlung.rechnung_id der
 *        betroffenen Behandlungen kaskadierend auf 0 zurueck, statt sie mit
 *        einer verwaisten rechnung_id dauerhaft gesperrt zu lassen.
 *      - "position": Behandlungen einer Rechnung zuordnen/entziehen, wie
 *        rechnung_position()/a_add_position/a_del_position/a_add_all_positions/
 *        a_del_all_positions in Klassik-rechnung.php. Setzt/loescht
 *        vs_behandlung.rechnung_id + haengt denselben Protokolltext an
 *        vs_behandlung.text an wie im Original - das ist exakt das Signal,
 *        das die bereits gebaute Karteikarte-Sperre (behandlung_hat_rechnung(),
 *        behposition_sperr_status() in karteikarte-api.php) auslöst,
 *        keine doppelte Implementierung noetig. Wie im Original gesperrt,
 *        sobald fuer die Rechnung bereits Zahlungen (vs_rech_bez) erfasst
 *        wurden (rechnung_position_sperr_status()).
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php"; // wg. changedateformat()/ctp() (field_to_json, Mahngebuehr-Defaults)
include_once "../vs_office_inc/config.inc.php";
include_once "../kartei/position_functions.php"; // wg. behandlung_summe() (Phase 2, Zahlungsverteilung)
include_once "../vs_lib/tse_lib.php"; // wg. tse_buchung() fuer den ZahlungService
include_once "rechnung-config.php";

define('RECHNUNG26_API', true);
require_once __DIR__ . '/rechnung-api/lib_rechnung.php';

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? 'list';
    $id = $path[2] ?? null;

    $rechnungCols = ['rechnung_id', 'besitzer_id', 'rechnungnummer', 'storno_aktiv', 'storno_datum'];
    foreach (rechnung_fields() as $name => $def) {
        $rechnungCols[] = field_column($name, $def);
    }

    // Die Module liegen in rechnung-api/<modul>.php und laufen im selben
    // Scope, damit $db, $perm usw. dort verfuegbar sind. Nur diese Liste ist
    // erreichbar; lookups antwortet nur auf GET.
    $module_liste = ['lookups', 'rechnung', 'position', 'bezahlung'];
    if (in_array($module, $module_liste, true) && ($module !== 'lookups' || $method === 'GET')) {
        require __DIR__ . '/rechnung-api/' . $module . '.php';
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
