<?php
/*
 *      karteikarte.php
 *      Karteikarte mit Vue.js & Bootstrap 5 - der grosse,
 *      urspruenglich zurueckgestellte Schritt nach Besitzerkarte/Patientenkarte
 *      (siehe kartei-api.php, besitzerkarte.php,
 *      patientenkarte.php).
 *
 *      Alle 5 Tabs (Behandlungen/Leistungen/Dokumente/Roentgen/Labor)
 *      vollstaendig eigenstaendig implementiert - kein Fallback auf
 *      kartei.php mehr noetig (Stand 2026-08-10; der frühere
 *      "noch im klassischen Design"-Platzhalter samt classicUrl() war
 *      seit dem letzten fehlenden Tab toter Code und wurde entfernt).
 *
 *      Aufruf: ?patient_id=NNN (direkt) oder ?besitzer_id=NNN (zeigt eine
 *      Patientenauswahl, falls mehrere Patienten vorhanden sind), jeweils
 *      optional +&behandlung_id=NNN um eine bestimmte Behandlung vorzuwaehlen.
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";

$db = new vs_db();
$db->connect();
office_login($db);
define('KARTEI26_SEITE', true); // Template-Teile unter karteikarte-teile/ brechen ohne ab

// Deep-Link-Aufloesung fuer Aufrufer, die nur bezahlt_id oder behandlung_id
// kennen (a_karte_show_by_bezahlt_id/a_karte_show_by_behandlung_id im
// geloeschten kartei.php sowie dessen mittlerweile ebenfalls geloeschten
// Satelliten zahlung.php/zahlung_baroq.php/zahlung_abgabe.php/
// umsatz_bilanz_2026.php - nur umsatz_bilanz.php ["alt, vor 2026"] bleibt
// bestehen) - diese Seite selbst
// braucht besitzer_id/patient_id, deshalb hier wie im Original aus
// vs_bezahlt bzw. vs_behandlung nachschlagen. Klassik-Ziel war
// show_abrechnung()/show_behposition() - gibt es hier nicht mehr
// (Abrechnung laeuft seit der rechnung.php-Umstellung ueber die
// Sammelrechnung), naechstbester Tab ist "leistungen" (zeigt Preise/
// Bezahlstatus der Behandlung).
$resolvedBesitzerId = $_GET['besitzer_id'] ?? null;
$resolvedPatientId = $_GET['patient_id'] ?? null;
$resolvedBehandlungId = $_GET['behandlung_id'] ?? null;
$resolvedTab = $_GET['tab'] ?? null;

if (isset($_GET['bezahlt_id']) && $resolvedBesitzerId === null) {
    $db->query_params(
        "SELECT b.besitzer_id, p.patient_id, h.behandlung_id " .
        "FROM vs_bezahlt z, vs_behandlung h, vs_patient p, vs_besitzer b " .
        "WHERE z.behandlung_id = h.behandlung_id AND h.patient_id = p.patient_id " .
        "AND p.besitzer_id = b.besitzer_id AND z.bezahlt_id = $1",
        [$_GET['bezahlt_id']]
    );
    $row = $db->fetch_row();
    $db->free_result();
    if ($row) {
        $resolvedBesitzerId = $row[0];
        $resolvedPatientId = $row[1];
        $resolvedBehandlungId = $row[2];
        $resolvedTab = $resolvedTab ?? 'leistungen';
    }
} elseif ($resolvedBehandlungId !== null && $resolvedBesitzerId === null) {
    $db->query_params(
        "SELECT b.besitzer_id, p.patient_id " .
        "FROM vs_behandlung h, vs_patient p, vs_besitzer b " .
        "WHERE h.patient_id = p.patient_id AND p.besitzer_id = b.besitzer_id " .
        "AND h.behandlung_id = $1",
        [$resolvedBehandlungId]
    );
    $row = $db->fetch_row();
    $db->free_result();
    if ($row) {
        $resolvedBesitzerId = $row[0];
        $resolvedPatientId = $row[1];
        $resolvedTab = $resolvedTab ?? 'leistungen';
    }
}

$db->close();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Karteikarte - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <link rel="stylesheet" href="karteikarte.css?v=<?php echo @filemtime(__DIR__ . '/karteikarte.css') ?: time(); ?>">
</head>
<body>
    <?php
    echo '<div class="container border-1 bg-secondary bg-opacity-50">';
    include "../vs_office_inc/bs_navbar.php";
    echo '</div>';
    ?>
    <div id="app">
        <nav class="navbar navbar-expand-lg navbar-light bg-light border-bottom">
            <div class="container-fluid">
                <h1 class="navbar-brand mb-0">
                    <i class="bi bi-journal-medical"></i> Karteikarte
                    <a v-if="hilfeAnker" :href="'../hilfe/handbuch.html#' + hilfeAnker" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null">
                <a v-for="(link, index) in message?.lagerLinks || []" :key="link"
                   :href="link" target="_blank" rel="noopener" class="alert-link d-inline-block mx-2">
                    Bestandskorrektur öffnen<span v-if="message.lagerLinks.length > 1"> ({{ index + 1 }})</span>
                </a>
            </app-alert>

            <app-loading v-if="loading" padding="py-5"></app-loading>

            <!-- Patientenauswahl, falls nur besitzer_id bekannt - wie der
                 Patienten-Umschalter unten (lebend/verstorben getrennt,
                 verstorbene am Ende), nur als Liste statt Pillen, da hier
                 noch keine Karteikarte im Hintergrund steht. -->
            <div v-else-if="!patientId" class="head-card">
                <div class="d-flex justify-content-between align-items-start">
                    <h5><i class="bi bi-person-vcard"></i> {{ besitzer?.name }}, {{ besitzer?.vorname }}</h5>
                    <a class="btn btn-sm btn-outline-primary" :href="'besitzerkarte.php?id=' + besitzerId" target="_blank">
                        <i class="bi bi-box-arrow-up-right"></i> Besitzerkarte
                    </a>
                </div>
                <p v-if="lebendePatienten.length || verstorbenePatienten.length" class="text-muted">Bitte einen Patienten wählen:</p>
                <p v-else class="text-muted">Für diesen Besitzer sind noch keine Tiere erfasst.</p>
                <div class="list-group">
                    <div v-for="p in lebendePatienten" :key="p.id" class="list-group-item list-group-item-action" style="cursor:pointer" @click="choosePatient(p.id)">
                        {{ p.name }} <small class="text-muted">({{ p.tierart }}<span v-if="p.rasse">, {{ p.rasse }}</span>)</small>
                    </div>
                </div>
                <template v-if="verstorbenePatienten.length">
                    <div class="text-muted small mt-3 mb-1">Verstorben</div>
                    <div class="list-group">
                        <div v-for="p in verstorbenePatienten" :key="p.id" class="list-group-item list-group-item-action text-muted" style="cursor:pointer" @click="choosePatient(p.id)">
                            {{ p.name }} <small class="text-muted">({{ p.tierart }}<span v-if="p.rasse">, {{ p.rasse }}</span>)</small>
                            <span class="badge bg-secondary ms-1">verstorben</span>
                        </div>
                    </div>
                </template>
                <div v-if="perms.can_insert" class="mt-3 pt-3 border-top">
                    <button v-if="!neuerPatientOpen" type="button" class="btn btn-sm btn-outline-secondary" @click="toggleNeuerPatient">
                        <i class="bi bi-person-plus"></i> Neuen Patienten anlegen
                    </button>
                    <form v-else @submit.prevent="saveNeuerPatient" class="d-flex flex-column gap-2" style="max-width: 320px;">
                        <input type="text" class="form-control form-control-sm" v-model="neuerPatientForm.name" placeholder="Name *" required>
                        <select class="form-select form-select-sm" v-model="neuerPatientForm.tierart">
                            <option value="">Tierart –</option>
                            <option v-for="ta in tierartOptions" :key="ta" :value="ta">{{ ta }}</option>
                        </select>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-sm btn-primary" :disabled="saving">Anlegen</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" @click="toggleNeuerPatient">Abbrechen</button>
                        </div>
                    </form>
                </div>
            </div>

            <template v-else>
                <!-- Patienten-Umschalter: wie make_patient_tabs() in
                     patient_functions.php (klassisch) - horizontal
                     scrollbare Pillen, lebende Tiere zuerst, verstorbene
                     gruppiert am Ende. Nur bei mehr als einem Patienten
                     ueberhaupt sichtbar. -->
                <div v-if="patients.length > 1" class="patient-switcher mb-3">
                    <button type="button" class="patient-switcher-arrow" v-show="patientArrows.prev" @click="scrollPatients(-1)" aria-label="Vorherige Patienten">
                        <i class="bi bi-chevron-left"></i>
                    </button>
                    <div class="patient-switcher-scroll" ref="patientScroll" @scroll="updatePatientArrows">
                        <button v-for="p in lebendePatienten" :key="p.id" type="button" class="patient-tab" :class="{ active: p.id === patientId }" @click="choosePatient(p.id)">
                            {{ p.name }}
                        </button>
                        <template v-if="verstorbenePatienten.length">
                            <span class="patient-switcher-sep">Verstorben</span>
                            <button v-for="p in verstorbenePatienten" :key="p.id" type="button" class="patient-tab patient-tab-deceased" :class="{ active: p.id === patientId }" @click="choosePatient(p.id)">
                                {{ p.name }}
                            </button>
                        </template>
                    </div>
                    <button type="button" class="patient-switcher-arrow" v-show="patientArrows.next" @click="scrollPatients(1)" aria-label="Weitere Patienten">
                        <i class="bi bi-chevron-right"></i>
                    </button>
                </div>

<?php include __DIR__ . '/karteikarte-teile/kopf.php'; ?>
                    <!-- Behandlungen-Auswahl -->
                    <div class="col-lg-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="mb-0">Behandlungen</h6>
                            <button v-if="perms.can_insert" class="btn btn-sm btn-outline-secondary" @click="newBehandlung" title="Neue Behandlung">
                                <i class="bi bi-plus-lg"></i>
                            </button>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary mb-2"
                                :disabled="loading || !patient" @click="openBericht">
                            <i class="bi bi-file-earmark-text"></i> Bericht aus Historie erzeugen
                        </button>
                        <div v-if="behandlungen.length === 0" class="empty-state">
                            <i class="bi bi-inbox"></i>
                            <p>Keine Behandlungen</p>
                        </div>
                        <div v-else class="sidebar-list behandlung-list list-group">
                            <div v-for="b in behandlungen" :key="b.id" class="list-group-item"
                                 :class="{ active: selectedBehandlung && selectedBehandlung.id === b.id }" @click="selectBehandlung(b)">
                                <div class="fw-500">
                                    {{ displayDate(b.datum) }}
                                    <a v-if="b.kosten_ampel" :href="'behandlung_bwa.php?behandlung_id=' + b.id" target="_blank" @click.stop
                                       :title="'Kosten dieser Behandlung: ' + b.kosten_prozent + ' %'">
                                        <i :class="{
                                            'bi bi-check-circle text-success': b.kosten_ampel === 'gruen',
                                            'bi bi-exclamation-circle text-warning': b.kosten_ampel === 'gelb',
                                            'bi bi-exclamation-octagon text-danger': b.kosten_ampel === 'rot',
                                        }"></i>
                                    </a>
                                    <template v-for="m in anhangMarker" :key="m.tab">
                                        <i v-if="b[m.feld] > 0" :class="'bi ' + m.icon + ' anhang-marker'"
                                           :title="anhangTitel(m, b[m.feld])"></i>
                                    </template>
                                </div>
                                <small class="text-muted d-block">{{ b.diagnose || '(ohne Diagnose)' }}</small>
                                <small class="text-muted">{{ b.tierarzt }}</small>
                            </div>
                        </div>
                    </div>

                    <!-- Tabs -->
                    <div class="col-lg-9">
                        <div v-if="!selectedBehandlung && !behandlungForm" class="empty-state form-card">
                            <i class="bi bi-journal-medical"></i>
                            <p>Behandlung links auswählen oder neu anlegen</p>
                        </div>
                        <div v-else class="form-card">
                            <ul class="nav nav-tabs karte-tabs mb-3">
                                <li class="nav-item" v-for="t in tabs" :key="t.key">
                                    <a class="nav-link" :class="{ active: activeTab === t.key }" href="#" @click.prevent="activeTab = t.key">
                                        <i :class="'bi ' + t.icon"></i> {{ t.label }}
                                        <span v-if="activeTab !== t.key && anhangAnzahl[t.key] > 0"
                                              class="badge rounded-pill bg-primary anhang-badge"
                                              :title="anhangTitel(anhangMarker.find(m => m.tab === t.key), anhangAnzahl[t.key]) + ' vorhanden'">{{ anhangAnzahl[t.key] }}</span>
                                    </a>
                                </li>
                            </ul>

                            <!-- Behandlungsleiste: wie behandlungleiste() in position_functions.php,
                                 auf allen Tabs sichtbar. Rechnung/Bezahlen-Links wie im Original:
                                 "Rechnung" sobald die Behandlung einer Sammelrechnung zugeordnet ist
                                 (rechnung_id>0), zusaetzlich "Bezahlen" (direkt zum Abrechnung-Tab),
                                 solange noch etwas offen ist.
                                 "Heute"-Datum rechtsbuendig wie in make_patient_tabs()
                                 (patient_functions.php, "vs_kartei_date"). -->
                            <div v-if="selectedBehandlung" class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <div class="d-flex flex-wrap gap-2">
                                    <span class="badge text-bg-light border">Behandlungsdatum: {{ displayDate(selectedBehandlung.datum) }}</span>
                                    <span class="badge text-bg-light border">Diagnose: {{ selectedBehandlung.diagnose || '–' }}</span>
                                    <span class="badge text-bg-light border">Brutto: {{ (selectedBehandlung.brutto || 0).toFixed(2) }} €</span>
                                    <span class="badge border" :class="selectedBehandlung.offen > 0 ? 'text-bg-danger' : 'text-bg-light'">Offen: {{ (selectedBehandlung.offen || 0).toFixed(2) }} €</span>
                                    <a v-if="selectedBehandlung.rechnung_id" class="badge text-bg-light border text-decoration-none"
                                       :href="'../rechnung/rechnung.php?besitzer_id=' + besitzerId + '&rechnung_id=' + selectedBehandlung.rechnung_id + '&tab=positionen'"
                                       target="_blank" title="Die der Behandlung zugehörige Rechnung zeigen">
                                        <i class="bi bi-receipt"></i> Rechnung
                                    </a>
                                    <a v-if="selectedBehandlung.rechnung_id && selectedBehandlung.offen > 0" class="badge text-bg-danger text-decoration-none"
                                       :href="'../rechnung/rechnung.php?besitzer_id=' + besitzerId + '&rechnung_id=' + selectedBehandlung.rechnung_id + '&tab=abrechnung'"
                                       target="_blank" title="Die der Behandlung zugehörige Rechnung bezahlen">
                                        <i class="bi bi-credit-card"></i> Bezahlen
                                    </a>
                                    <!-- Wie behandlungleiste() in position_functions.php (Zeile 368-396,
                                         "Bezahlen (Einzelabrechnung)"-Badge bei rechnung_id==0 und
                                         er_possible==0): legt trotz des Namens KEINE alte Einzelrechnung/
                                         Quittung an, sondern eine normale Sammelrechnung fuer genau diese
                                         Behandlung und leitet direkt zur Zahlung weiter (a_ins_einzelrechnung
                                         in rechnung.php macht dasselbe klassisch) - siehe
                                         bezahleEinzelabrechnung(). -->
                                    <button v-if="!selectedBehandlung.rechnung_id && selectedBehandlung.brutto > 0 && perms.can_insert"
                                            type="button" class="badge text-bg-danger border-0" @click="bezahleEinzelabrechnung"
                                            title="Rechnung für diese Behandlung anlegen und direkt bezahlen">
                                        <i class="bi bi-credit-card"></i> Bezahlen (Einzelabrechnung)
                                    </button>
                                    <!-- Wie behbez_dialog.php (frueher ueber besitzer_functions.php::
                                         bottom_menu() erreichbar): direkte Kassen-Quittierung offener
                                         Behandlungen OHNE Rechnung anzulegen - anders als "Bezahlen
                                         (Einzelabrechnung)" oben. -->
                                    <button v-if="perms.can_insert" type="button" class="badge text-bg-primary border-0"
                                            @click="openSammelzahlung" title="Offene Behandlungen des Besitzers/Patienten direkt bezahlen (Kasse)">
                                        <i class="bi bi-cash-coin"></i> Sammelzahlung
                                    </button>
                                    <button v-if="perms.can_insert" type="button" class="badge text-bg-success border-0"
                                            @click="startHumanrezept" title="Heimtier-Rezept für diese Behandlung erstellen">
                                        <i class="bi bi-prescription2"></i> Rezept erstellen
                                    </button>
                                    <button v-if="perms.can_insert" type="button" class="btn btn-sm btn-outline-primary"
                                            @click="toggleRueckruf" title="Nachkontrolle oder Rückruf aus dieser Behandlung vormerken">
                                        <i class="bi bi-alarm"></i> Rückruf<span v-if="patientRueckrufe.length" class="badge rounded-pill text-bg-primary ms-1">{{ patientRueckrufe.length }}</span>
                                    </button>
                                </div>
                                <span class="badge text-bg-secondary">Heute: {{ heuteAnzeige }}</span>
                            </div>

<?php include __DIR__ . '/karteikarte-teile/sammelzahlung.php'; ?>

<?php include __DIR__ . '/karteikarte-teile/rueckruf.php'; ?>

<?php include __DIR__ . '/karteikarte-teile/tab-behandlungen.php'; ?>

<?php include __DIR__ . '/karteikarte-teile/tab-leistungen.php'; ?>

<?php include __DIR__ . '/karteikarte-teile/tab-dokumente.php'; ?>

<?php include __DIR__ . '/karteikarte-teile/tab-roentgen.php'; ?>

<?php include __DIR__ . '/karteikarte-teile/tab-labor.php'; ?>

                        </div>
                    </div>
                </div>
<?php include __DIR__ . '/karteikarte-teile/bericht.php'; ?>
            </template>
        </div>
    </div>

    <script src="../node_modules/vue/dist/vue.global.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../vs_lib/tinymce/js/tinymce/tinymce.min.js"></script>
    <script src="../vs_office_inc/app.js?v=<?php echo $vs_app26_js_version; ?>"></script>
    <!-- Tab-Methoden ausgelagert (vorher ueber 1000 Zeilen methods-Block in
         einer Datei) - je eine Mixin-Datei pro Tab, gleiches Prinzip wie
         app26Mixin. -->
    <script src="karteikarte-berichte.js?v=<?php echo filemtime(__DIR__ . '/karteikarte-berichte.js'); ?>"></script>
    <script src="karteikarte-behandlungen.js?v=<?php echo @filemtime(__DIR__ . '/karteikarte-behandlungen.js') ?: time(); ?>"></script>
    <script src="karteikarte-dokumente.js?v=<?php echo @filemtime(__DIR__ . '/karteikarte-dokumente.js') ?: time(); ?>"></script>
    <script src="karteikarte-roentgen.js?v=<?php echo @filemtime(__DIR__ . '/karteikarte-roentgen.js') ?: time(); ?>"></script>
    <script src="karteikarte-leistungen.js?v=<?php echo @filemtime(__DIR__ . '/karteikarte-leistungen.js') ?: time(); ?>"></script>
    <script src="karteikarte-labor.js?v=<?php echo @filemtime(__DIR__ . '/karteikarte-labor.js') ?: time(); ?>"></script>
    <script src="karteikarte-zahlung.js?v=<?php echo @filemtime(__DIR__ . '/karteikarte-zahlung.js') ?: time(); ?>"></script>
    <script src="karteikarte-rueckruf.js?v=<?php echo @filemtime(__DIR__ . '/karteikarte-rueckruf.js') ?: time(); ?>"></script>
    <script src="karteikarte-patient.js?v=<?php echo @filemtime(__DIR__ . '/karteikarte-patient.js') ?: time(); ?>"></script>
    <script>
        const { createApp } = Vue;
        const PERMS = {
            can_insert: <?php echo json_encode($can_insert === '1'); ?>,
            can_edit: <?php echo json_encode($can_edit === '1'); ?>,
            can_delete: <?php echo json_encode($can_delete === '1'); ?>,
        };
        // Aktive Erweiterungsmodule (vs_lib/module.php): blendet Geraete-Knoepfe ein/aus
        const VS_MODULE = <?php require_once __DIR__ . '/../vs_lib/module.php'; echo json_encode(vs_module_status()); ?>;
        const INITIAL_PATIENT_ID = <?php echo json_encode($resolvedPatientId); ?>;
        const INITIAL_BESITZER_ID = <?php echo json_encode($resolvedBesitzerId); ?>;
        const INITIAL_BEHANDLUNG_ID = <?php echo json_encode($resolvedBehandlungId); ?>;
        // Deep-Link auf einen bestimmten Reiter (z.B. von roe_worklist.php
        // ?tab=roentgen aus, oder aufgeloest aus bezahlt_id/behandlung_id) -
        // faellt auf den Standard-Reiter zurueck, wenn kein gueltiger
        // tabs-Key uebergeben wurde.
        const INITIAL_TAB = <?php echo json_encode($resolvedTab); ?>;

        createApp({
            mixins: [
                app26Mixin,
                KarteiBehandlungenMixin, KarteiBerichteMixin, KarteiDokumenteMixin, KarteiRoentgenMixin,
                KarteiLeistungenMixin, KarteiLaborMixin, KarteiZahlungMixin, KarteiRueckrufMixin, KarteiPatientMixin,
            ],
            data() {
                return {
                    perms: PERMS,
                    module: VS_MODULE,
                    loading: true,
                    message: null,
                    besitzerId: INITIAL_BESITZER_ID ? Number(INITIAL_BESITZER_ID) : null,
                    patientId: INITIAL_PATIENT_ID ? Number(INITIAL_PATIENT_ID) : null,
                    besitzer: null,
                    besitzerRechnungsstatus: null,
                    defaultPatientId: null,
                    patient: null,
                    gewichtshistorie: [],
                    patients: [],
                    patientArrows: { prev: false, next: false },
                    lookups: {},
                    behandlungen: [],
                    selectedBehandlung: null,
                    behandlungForm: null,
                    textbausteinId: '',
                    mustertextId: '',
                    activeTab: ['behandlungen', 'leistungen', 'dokumente', 'roentgen', 'labor'].includes(INITIAL_TAB) ? INITIAL_TAB : 'behandlungen',
                    behdocs: [],
                    behdocForm: null,
                    behdocFile: null,
                    roentgenBilder: [],
                    roentgenForm: null,
                    roentgenFile: null,
                    behpositionen: [],
                    behpositionForm: null,
                    // Faktor, der im geladenen Einzelpreis von behpositionForm bereits
                    // eingerechnet ist (siehe behposVorschau()) - bei neuen Positionen 1
                    // (Einzelpreis ist dort noch roh), bei bestehenden Leistungen der beim
                    // Oeffnen des Formulars gueltige Faktor.
                    behposLoadedFaktor: 1,
                    behpositionSumme: {},
                    autoRefreshTimer: null,
                    allText: '',
                    allFaktor: 1,
                    allResults: [],
                    allSelectedIndex: 0,
                    allMeta: null,
                    allSearching: false,
                    allSearchSeq: 0,
                    allError: '',
                    allConfirming: false,
                    allTimer: null,
                    allPreview: null,
                    allPreviewTimer: null,
                    allPreviewSeq: 0,
                    humanUmwidmungForm: null,
                    humanUmwidmungItem: null,
                    humanrezeptForm: null,
                    humanrezeptPositionId: null,
                    humanrezeptOpen: false,
                    humanrezeptQueue: [],
                    humanrezeptSelectedMedIds: [],
                    humanrezeptManualName: '',
                    humanrezeptActiveItem: null,
                    humanrezepte: [],
                    humanrezeptVorlage: '',
                    humanrezeptStornoLaeuft: false,
                    rueckrufOpen: false,
                    rueckrufForm: null,
                    patientRueckrufe: [],
                    rueckrufSaving: false,
                    umwidmungExpandedId: null,
                    laborusListe: [],
                    laborusForm: null,
                    scilvipForm: null,
                    geraetForm: null,
                    // Feld-Reihenfolge/Kurzlabel wie in kartei/vetabc_dialog.php bzw.
                    // kartei/reflovet_dialog.php - die Feldkeys muessen exakt zu
                    // VETABC_FELDER/REFLOVET_FELDER in karteikarte-api.php passen.
                    vetabcFelder: [
                        ['WBC', 'WBC'], ['MCV', 'MCV'], ['RBC', 'RBC'], ['MCH', 'MCH'],
                        ['HGB', 'HGB'], ['MCHC', 'MCHC'], ['HCT', 'HCT'], ['RDW', 'RDW'],
                        ['PLT', 'PLT'], ['MPV', 'MPV'],
                        ['pLYM', '%LYM'], ['aLYM', '#LYM'], ['pMO', '%MO'], ['aMO', '#MO'],
                        ['pGRA', '%GRA'], ['aGRA', '#GRA'], ['pEOS', '%EOS'], ['aEOS', '#EOS'],
                    ],
                    reflovetFelder: [
                        ['con_alp', 'ALP'], ['con_amylase', 'AMY'], ['con_bilirubin', 'BIL'], ['con_cholesterin', 'CHO'],
                        ['con_kreatinin', 'CREA'], ['con_ck', 'CK'], ['con_glukose', 'GLU'], ['con_ggt', 'GGT'],
                        ['con_got', 'GOT'], ['con_gpt', 'GPT'], ['con_hb', 'HB'], ['con_k', 'K'],
                        ['con_tri', 'TRI'], ['con_urea', 'UREA'], ['con_bun', 'BUN'],
                    ],
                    sammelzahlungForm: null,
                    zahlweiseListe: [],
                    wartezimmer: null,
                    impfungen: [],
                    patientStats: null,
                    patientInfoOpen: false,
                    neuerPatientOpen: false,
                    neuerPatientForm: null,
                    tierartOptions: [],
                    besitzerwechselOpen: false,
                    wechselQuery: '',
                    wechselResults: [],
                    wechselTimer: null,
                    saving: false,
                    tabs: [
                        { key: 'behandlungen', label: 'Behandlungen', icon: 'bi-clipboard2-pulse' },
                        { key: 'leistungen', label: 'Leistungen', icon: 'bi-receipt' },
                        { key: 'dokumente', label: 'Dokumente', icon: 'bi-file-earmark-text' },
                        { key: 'roentgen', label: 'Röntgen', icon: 'bi-radioactive' },
                        { key: 'labor', label: 'Labor', icon: 'bi-eyedropper' },
                    ],
                    // Anhang-Marker (Sidebar-Icons + Tab-Badges): Icon wie
                    // der jeweilige Tab, feld = Zaehler aus behandlung/list.
                    anhangMarker: [
                        { tab: 'dokumente', feld: 'dokumente_anzahl', icon: 'bi-file-earmark-text', einzahl: 'Dokument', mehrzahl: 'Dokumente' },
                        { tab: 'roentgen', feld: 'roentgen_anzahl', icon: 'bi-radioactive', einzahl: 'Röntgenbild', mehrzahl: 'Röntgenbilder' },
                        { tab: 'labor', feld: 'labor_anzahl', icon: 'bi-eyedropper', einzahl: 'Laborwert', mehrzahl: 'Laborwerte' },
                    ],
                };
            },
            computed: {
                gewichtsverlauf() {
                    const letzte = this.gewichtshistorie.at(-1);
                    if (!letzte) return 'Stammwert ohne Messdatum';
                    const datum = this.displayDate(letzte.datum);
                    const vorherige = this.gewichtshistorie.at(-2);
                    if (!vorherige) return 'Messung vom ' + datum;

                    const differenz = letzte.gewicht - vorherige.gewicht;
                    const format = (wert, stellen) => wert.toLocaleString('de-DE', {
                        maximumFractionDigits: stellen,
                        signDisplay: 'exceptZero',
                    });
                    return datum + ' · ' + format(differenz, 3) + ' kg (' +
                        format(100 * differenz / vorherige.gewicht, 1) + ' %) seit ' +
                        this.displayDate(vorherige.datum);
                },
                // Anhang-Anzahlen der gewaehlten Behandlung je Tab-Key - aus
                // dem Sidebar-Eintrag (behandlung/list liefert *_anzahl),
                // damit die Tab-Badges ohne Extra-Request erscheinen.
                anhangAnzahl() {
                    const result = {};
                    const b = this.selectedBehandlung
                        ? this.behandlungen.find(x => x.id === this.selectedBehandlung.id)
                        : null;
                    for (const m of this.anhangMarker) {
                        result[m.tab] = b ? (b[m.feld] || 0) : 0;
                    }
                    return result;
                },
                // Kontextsensitiver Hilfe-Link (kleines "?"-Icon oben, siehe
                // Template) - liefert den zum gerade aktiven Reiter
                // passenden Anker im Anwenderhandbuch.
                hilfeAnker() {
                    const anker = {
                        behandlungen: 'behandlungen', leistungen: 'kartei-leistungen',
                        dokumente: 'dokumente', roentgen: 'rontgen', labor: 'labor',
                    };
                    return anker[this.activeTab] || null;
                },
                // Wie today() in bs_form_objects.php (deutsches Format), fuer
                // die "Heute"-Anzeige in der Behandlungsleiste.
                heuteAnzeige() {
                    const d = new Date();
                    const pad = n => String(n).padStart(2, '0');
                    return `${pad(d.getDate())}.${pad(d.getMonth() + 1)}.${d.getFullYear()}`;
                },
                // GOT-Standard-Faktor-Vorschlag: praxisweiter Faktor
                // (vs_config.faktor) * individueller Besitzer-Faktor - wie
                // make_pos_kurz()/make_pos_all() in position_functions.php
                // ("Faktor: voreingestellter Faktor * Besitzerfaktor").
                defaultFaktor() {
                    const global = this.lookups.faktor_global ?? 1;
                    // besitzer/get liefert ein leeres Feld als 0 (Typ float in
                    // kartei-config.php), patient/get als null - beides heisst
                    // "kein eigener Faktor", wie in kartei-anlage.php (<= 0 -> 1).
                    const bf = Number(this.besitzer?.faktor);
                    const besitzerFaktor = bf > 0 ? bf : 1;
                    return Math.round(global * besitzerFaktor * 100) / 100;
                },
                // Patienten-Umschalter: wie make_patient_tabs() in
                // patient_functions.php - lebende zuerst, verstorbene
                // gruppiert am Ende (gleiche Erkennung: tot-Flag ODER "+" im
                // Namen).
                lebendePatienten() {
                    return this.patients.filter(p => !(p.tot || p.name.includes('+')));
                },
                verstorbenePatienten() {
                    return this.patients.filter(p => p.tot || p.name.includes('+'));
                },
                // Faehigkeiten (Profil/Parameter erlaubt/Pflicht) des im
                // scil-vIP-Auftragsformular gewaehlten Geraets, siehe
                // scilvip_order_devices() (kartei/scilvip.php).
                scilvipDeviceInfo() {
                    if (!this.scilvipForm) return null;
                    return (this.scilvipForm.devices || []).find(d => d.device === this.scilvipForm.device) || null;
                },
                scilvipCanSubmit() {
                    if (!this.scilvipForm || this.scilvipForm.species_id === null) return false;
                    if (this.scilvipForm.mount_issue) return false;
                    const info = this.scilvipDeviceInfo;
                    if (!info) return false;
                    const hatProfil = !!this.scilvipForm.profile_name;
                    const hatParameter = !!this.scilvipForm.params_text.trim();
                    if (info.profil_pflicht && !hatProfil) return false;
                    if (info.profil_oder_parameter_pflicht && !hatProfil && !hatParameter) return false;
                    return true;
                },
                // Live-Vorschau fuer das Neue-Position-/Bearbeiten-Formular -
                // spiegelt berechne_position() (behandlung_position_lib.php) fuer
                // den Vorwaerts-Zweig menge*einzelpreis. Faktor wirkt sich wie im
                // Original nur bei typ='L' aus. Treibt per Watcher (s.
                // syncBehposBrutto()) auch das editierbare Endpreis(Brutto)-Feld,
                // solange der Anwender es nicht selbst ueberschrieben hat - die
                // massgebliche Berechnung (inkl. Ueberschreiben durch einen
                // manuell eingegebenen Endpreis) passiert weiterhin serverseitig
                // beim Speichern.
                //
                // Bei einer bestehenden Leistung (behpositionForm.id gesetzt) ist im
                // geladenen einzelpreis bereits der beim letzten Speichern gueltige
                // Faktor eingerechnet (siehe Kommentar zu behposition/update in
                // karteikarte-api.php) - ohne das Herausrechnen von
                // behposLoadedFaktor wuerde die Vorschau den Faktor ein zweites Mal
                // anwenden (Basis*Faktor²) und dieser ueberhoehte Wert liefe beim
                // blossen Oeffnen+Speichern (ganz ohne Aenderung) ungewollt als neuer
                // Endpreis in berechne_position() zurueck an den Server - jedes
                // erneute Bearbeiten haette den Preis weiter aufgeblaeht
                // (Kundenmeldung 2026-08-25).
                behposVorschau() {
                    const f = this.behpositionForm;
                    if (!f) return { netto: 0, brutto: 0 };
                    const menge = Number(f.menge) || 0;
                    let einzelpreis = Number(f.einzelpreis) || 0;
                    const mwst = Number(f.mwst) || 0;
                    const faktor = f.typ === 'L' ? (Number(f.faktor) || 1) : 1;
                    if (f.id && f.typ === 'L' && this.behposLoadedFaktor > 0) {
                        einzelpreis = einzelpreis / this.behposLoadedFaktor;
                    }
                    // Auf Cent runden: Menge/Einzelpreis/Faktor/MwSt sind beliebige
                    // Dezimalzahlen (z.B. Faktor 1.15) - deren Produkt hat oft mehr
                    // als 2 Nachkommastellen (rein rechnerisch, nicht nur durch
                    // Fliesskomma-Ungenauigkeit) und lief bisher ungerundet direkt in
                    // das editierbare Endpreis(Brutto)-Feld (anders als die
                    // Netto-Anzeige daneben, die schon immer .toFixed(2) nutzt) -
                    // zeigte dort z.B. "11.426975" statt "11.43" (Nutzer-Hinweis
                    // 2026-08-25: "Cent-Betraege mit 4 Stellen").
                    const round2 = v => Math.round((v + Number.EPSILON) * 100) / 100;
                    const netto = round2(menge * einzelpreis * faktor);
                    const brutto = round2(netto * (1 + mwst / 100));
                    return { netto, brutto };
                },
                // Identifiziert den aktuell hervorgehobenen Schnellerfassungs-
                // Treffer inkl. der Werte, die den Vorschau-Preis beeinflussen
                // (GOT-Faktor) - dient als Watcher-Trigger fuer loadAllPreview().
                allPreviewKey() {
                    const item = this.allResults[this.allSelectedIndex];
                    if (!item || !this.allMeta) return '';
                    return `${this.allMeta.typ}:${this.allMeta.tp}:${this.allMeta.menge}:${item.id}:${this.allFaktor}`;
                },
                // Wie awauswahlchange() in behbez_dialog.js - Summe passend zur
                // gewaehlten Auswahl (bes/pat/beh) im Sammelzahlungs-Dialog.
                sammelzahlungSumme() {
                    if (!this.sammelzahlungForm) return 0;
                    const key = { bes: 'bes_sum', pat: 'pat_sum', beh: 'beh_sum' }[this.sammelzahlungForm.auswahl];
                    return this.sammelzahlungForm.summen[key] || 0;
                },
                // Wie geg_onkeyup() in behbez_dialog.js.
                sammelzahlungZurueck() {
                    if (!this.sammelzahlungForm) return 0;
                    return (Number(this.sammelzahlungForm.gegeben) || 0) - this.sammelzahlungSumme;
                },
            },
            methods: {
                todayIso() {
                    return new Date().toISOString().slice(0, 10);
                },
                // Wie patient_area() in patient_functions.php.
                geschlechtSymbol(geschlecht) {
                    if (!geschlecht) return '';
                    if (geschlecht.includes('männlich')) return '♂';
                    if (geschlecht.includes('weiblich')) return '♀';
                    return '';
                },
                // behandlung/list liefert das Datum deutsch (reine Anzeige),
                // behandlung/get dagegen ISO (fuer <input type="date"> im
                // Bearbeiten-Formular) - nach dem Nachladen der Vollansicht
                // (selectBehandlung) fuer die Kopfzeile wieder einheitlich
                // deutsch darstellen.
                displayDate(value) {
                    if (!value) return '';
                    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
                    return m ? `${m[3]}.${m[2]}.${m[1]}` : value;
                },
                async loadLookups() {
                    const res = await this.apiFetch('./karteikarte-api.php?action=lookups');
                    this.lookups = await res.json();
                },
                async loadBesitzer() {
                    const res = await this.apiFetch(`./kartei-api.php?action=besitzer/get/${this.besitzerId}`);
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.error || 'Fehler beim Laden des Besitzers');
                    this.besitzer = data.item;
                    this.patients = data.patients;
                    this.besitzerRechnungsstatus = data.stats || null;
                    this.defaultPatientId = data.default_patient_id || null;
                },
                async loadPatient() {
                    const res = await this.apiFetch(`./kartei-api.php?action=patient/get/${this.patientId}`);
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.error || 'Fehler beim Laden des Patienten');
                    this.patient = data.item;
                    this.gewichtshistorie = data.gewichtshistorie || [];
                    this.impfungen = data.impfungen || [];
                    this.patientStats = data.stats || null;
                    if (!this.besitzerId) this.besitzerId = data.besitzer.id;
                    if (!this.besitzer) this.besitzer = data.besitzer;
                    this.besitzerRechnungsstatus = data.besitzer_rechnungsstatus || null;
                    this.patients = data.patients || [];
                },
                async loadBehandlungen() {
                    const res = await this.apiFetch(`./karteikarte-api.php?action=behandlung/list&patient_id=${this.patientId}`);
                    this.behandlungen = await res.json();
                    if (this.behandlungen.length > 0) {
                        const preselect = INITIAL_BEHANDLUNG_ID
                            ? this.behandlungen.find(b => b.id === Number(INITIAL_BEHANDLUNG_ID))
                            : null;
                        this.selectBehandlung(preselect || this.behandlungen[0]);
                    }
                },
                // Tooltip-Text fuer Anhang-Marker, z.B. "3 Röntgenbilder"
                anhangTitel(m, n) {
                    return n + ' ' + (n === 1 ? m.einzahl : m.mehrzahl);
                },
                // Nach dem (Neu-)Laden eines Anhang-Tabs den Zaehler im
                // Sidebar-Eintrag aktualisieren, damit Icon und Tab-Badge
                // nach Anlegen/Loeschen ohne Seiten-Reload stimmen.
                setAnhangAnzahl(feld, anzahl) {
                    // Fehlerantwort ({error: ...}) liefert keine Laenge
                    if (!this.selectedBehandlung || typeof anzahl !== 'number') return;
                    const b = this.behandlungen.find(x => x.id === this.selectedBehandlung.id);
                    if (b) b[feld] = anzahl;
                },
                async selectBehandlung(b) {
                    // Kopie statt Referenz: b ist oft dasselbe Objekt wie der
                    // Eintrag in this.behandlungen (Sidebar-Liste) - der
                    // anschliessende Object.assign() mit dem vollen Datensatz
                    // (u.a. ISO- statt deutsches Datum) darf diesen Eintrag
                    // nicht mit-veraendern.
                    this.selectedBehandlung = { ...b };
                    this.behandlungForm = null;
                    if (this.activeTab === 'dokumente') this.loadBehdocs();
                    if (this.activeTab === 'roentgen') this.loadRoentgenBilder();
                    if (this.activeTab === 'leistungen') this.loadBehpositionen();
                    if (this.activeTab === 'labor') this.loadLaborus();
                    // Liste liefert nur eine gekuerzte Vorschau (siehe
                    // karteikarte-api.php behandlung/list); vollen
                    // Datensatz (Text ungekuerzt, wiederbestellt, Gewicht,
                    // _version) nachladen und in dasselbe Objekt einmischen.
                    try {
                        const res = await this.apiFetch(`./karteikarte-api.php?action=behandlung/get/${b.id}`);
                        const data = await res.json();
                        if (res.ok && this.selectedBehandlung && this.selectedBehandlung.id === b.id) {
                            Object.assign(this.selectedBehandlung, data);
                        }
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                // Fuegt insertText an der aktuellen Cursorposition von el in
                // formObj[field] ein (bzw. ersetzt die Selektion) - wie
                // txt_insert() in behandlung.js/behdoc.js, hier fuer Vue
                // nachgebaut (v-model-Feld statt direkter DOM-Manipulation).
                insertAtCursor(el, formObj, field, insertText) {
                    const current = formObj[field] || '';
                    if (!el) { formObj[field] = current + insertText; return; }
                    const start = el.selectionStart ?? current.length;
                    const end = el.selectionEnd ?? current.length;
                    formObj[field] = current.slice(0, start) + insertText + current.slice(end);
                    this.$nextTick(() => {
                        el.focus();
                        el.selectionStart = el.selectionEnd = start + insertText.length;
                    });
                },
                async init(skipPatientReset = false) {
                    this.loading = true;
                    this.patientInfoOpen = false;
                    this.neuerPatientOpen = false;
                    this.besitzerwechselOpen = false;
                    try {
                        if (this.patientId) {
                            await this.loadPatient();
                            await this.loadBehandlungen();
                            await this.loadPatientRueckrufe();
                        } else if (this.besitzerId) {
                            await this.loadBesitzer();
                            // Wie kartei.php::a_karte_show_behandlung in der
                            // Klassik: bei reiner besitzer_id (z.B. aus der
                            // Suche) NICHT erst einen Auswahlbildschirm
                            // zeigen, sondern direkt in einen Patienten
                            // springen. Anders als die Klassik (die dafuer
                            // die erste Zeile einer UNsortierten Abfrage
                            // nimmt, faktisch zufaellig) hier deterministisch
                            // der zuletzt behandelte Patient
                            // (default_patient_id, siehe besitzer/get) - der
                            // Patienten-Umschalter oben bleibt trotzdem
                            // nutzbar, falls das der falsche war.
                            if (this.defaultPatientId) {
                                this.patientId = this.defaultPatientId;
                                const url = new URL(window.location.href);
                                url.searchParams.set('patient_id', this.patientId);
                                history.replaceState({}, '', url);
                                await this.loadPatient();
                                await this.loadBehandlungen();
                                await this.loadPatientRueckrufe();
                            }
                        } else {
                            throw new Error('patient_id oder besitzer_id fehlt in der URL');
                        }
                        this.loadWartezimmer();
                        this.scrollActivePatientIntoView();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                }
            },
            watch: {
                activeTab(key) {
                    if (key === 'dokumente') this.loadBehdocs();
                    if (key === 'roentgen') this.loadRoentgenBilder();
                    if (key === 'leistungen') this.loadBehpositionen();
                    if (key === 'labor') this.loadLaborus();
                },
                'selectedBehandlung.id'() {
                    this.cancelHumanUmwidmung();
                    this.umwidmungExpandedId = null;
                    this.allText = '';
                    this.humanrezeptForm = null;
                    this.humanrezeptPositionId = null;
                    this.humanrezeptActiveItem = null;
                    this.humanrezeptQueue = [];
                    this.humanrezeptSelectedMedIds = [];
                    this.humanrezeptOpen = false;
                    this.rueckrufOpen = false;
                    this.rueckrufForm = null;
                },
                allText() {
                    const seq = ++this.allSearchSeq;
                    this.allSearching = false;
                    this.allError = '';
                    this.allResults = [];
                    this.allMeta = null;
                    this.cancelHumanUmwidmung();
                    clearTimeout(this.allTimer);
                    this.allTimer = setTimeout(() => this.doAllSearch(seq), 300);
                },
                allPreviewKey(key) {
                    clearTimeout(this.allPreviewTimer);
                    if (this.allConfirming || this.humanUmwidmungForm) return;
                    if (!key) {
                        this.allPreview = null;
                        return;
                    }
                    this.allPreviewTimer = setTimeout(() => this.loadAllPreview(), 200);
                },
                wechselQuery() {
                    clearTimeout(this.wechselTimer);
                    this.wechselTimer = setTimeout(() => this.doWechselSearch(), 300);
                },
                // Wie make_title() in besitzer_functions.php: Besitzername +
                // Adresse im Browser-Tab-Titel, damit man bei vielen offenen
                // Tabs den richtigen wiederfindet.
                besitzer(b) {
                    document.title = b
                        ? `Karte [${b.titel || ''} ${b.name}, ${b.vorname}, ${b.strasse}, ${b.wohnort}, ${b.telefon_1}]`
                        : 'Karteikarte[unbenannt]';
                },
                // defaultFaktor haengt von zwei getrennt geladenen Quellen ab
                // (lookups.faktor_global, besitzer.faktor) - ueber den
                // berechneten Wert selbst beobachten statt ueber eine der
                // beiden Einzelquellen, damit die Vorbelegung unabhaengig
                // davon greift, welche zuerst eintrifft.
                defaultFaktor(v) {
                    this.allFaktor = v;
                },
                // behposVorschau aendert sich nur, wenn Menge/Einzelpreis/MwSt/
                // Faktor des offenen Positionsformulars sich aendern (siehe dortige
                // computed) - hier genutzt, um behpositionForm.brutto automatisch
                // nachzuziehen, solange der Anwender es nicht selbst ueberschrieben
                // hat (siehe syncBehposBrutto()).
                behposVorschau() {
                    this.syncBehposBrutto();
                },
            },
            mounted() {
                this.loadLookups();
                this.init();
                window.addEventListener('resize', this.updatePatientArrows);
                this.autoRefreshTimer = setInterval(() => this.refreshBehpositionenSilently(), 15000);
            }
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).component('app-recent', App26RecentSearches).mount('#app');
    </script>
</body>
</html>
