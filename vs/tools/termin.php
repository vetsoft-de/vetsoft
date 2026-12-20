<?php
/*
 *      termin.php
 *      Terminkalender - neues Modul, keine Klassik-Entsprechung.
 *
 *      Tages-/Wochenraster als selbstgebautes Vue+CSS-Layout (keine neue
 *      npm-Abhaengigkeit, siehe ARCHITEKTUR.md "kein Build-Step"). Termine
 *      werden absolut innerhalb ihrer Spalte positioniert (1 Minute = 1px),
 *      nicht ueber CSS-Grid-Row-Spans, weil Doppelbuchungen bewusst erlaubt
 *      sind (layoutColumn() ordnet ueberlappende Termine nebeneinander in
 *      "Bahnen" an).
 *
 *      Besitzer-/Patientenzuordnung nutzt dieselben Endpunkte wie die
 *      Karteikarte (kartei-api.php?action=besitzer/list bzw.
 *      ?action=patient/list) - siehe doBesitzerSearch()/
 *      loadPatientsForBesitzer().
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";

$db = new vs_db();
$db->connect();
office_login($db);
$db->close();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Terminkalender - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <style>
        .besitzer-results { max-height: 220px; overflow-y: auto; border: 1px solid #dee2e6; border-radius: 0.375rem; margin-top: 0.25rem; }
        .besitzer-results .list-group-item { cursor: pointer; }

        .termin-grid { display: flex; border: 1px solid #dee2e6; border-radius: 0.375rem; background: #fff; overflow-x: auto; }
        .termin-grid-time { width: 52px; flex-shrink: 0; border-right: 1px solid #dee2e6; position: relative; }
        .termin-grid-time-header { height: 2.5rem; border-bottom: 1px solid #dee2e6; }
        .termin-grid-time-label { position: absolute; left: 4px; transform: translateY(-50%); font-size: 0.72rem; color: #868e96; }
        .termin-grid-columns { display: flex; flex: 1; min-width: 0; }
        .termin-grid-col { flex: 1; min-width: 140px; border-right: 1px solid #eee; }
        .termin-grid-col:last-child { border-right: none; }
        .termin-grid-col-header { height: 2.5rem; display: flex; align-items: center; justify-content: center; font-weight: 500; border-bottom: 1px solid #dee2e6; background: #f8f9fa; text-align: center; padding: 0 0.25rem; }
        .termin-grid-col-body { position: relative; cursor: crosshair; }
        .termin-hour-line { position: absolute; left: 0; right: 0; border-top: 1px solid #f1f3f5; }
        .termin-block { position: absolute; border-radius: 4px; color: #fff; font-size: 0.72rem; line-height: 1.15; padding: 2px 4px; overflow: hidden; cursor: pointer; box-shadow: 0 1px 2px rgba(0,0,0,.2); }
        .termin-block:hover { outline: 2px solid rgba(0,0,0,.25); z-index: 2; }
        .termin-block.is-selected { outline: 2px solid #212529; z-index: 3; }
        .terminart-swatch { display: inline-block; width: 0.7rem; height: 0.7rem; border-radius: 2px; margin-right: 0.35rem; vertical-align: middle; }

        .abwesenheit-block {
            position: absolute; left: 0; right: 0; z-index: 1; cursor: pointer;
            background: repeating-linear-gradient(45deg, #ced4da, #ced4da 8px, #dee2e6 8px, #dee2e6 16px);
            color: #495057; font-size: 0.72rem; padding: 2px 6px; overflow: hidden;
            border-top: 1px solid #adb5bd; border-bottom: 1px solid #adb5bd;
        }
        .abwesenheit-block:hover { outline: 2px solid rgba(0,0,0,.25); z-index: 2; }
        .abwesenheit-block.is-selected { outline: 2px solid #212529; z-index: 3; }
    </style>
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
                    <i class="bi bi-calendar3"></i> Terminkalender
                    <a href="../hilfe/handbuch.html#terminkalender" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="toolbar d-flex flex-wrap align-items-center gap-2 mb-3">
                <div class="btn-group" role="group">
                    <button type="button" class="btn btn-outline-secondary" :class="{ active: viewMode === 'day' }" @click="setView('day')">Tag</button>
                    <button type="button" class="btn btn-outline-secondary" :class="{ active: viewMode === 'week' }" @click="setView('week')">Woche</button>
                </div>
                <div class="btn-group" role="group">
                    <button type="button" class="btn btn-outline-secondary" @click="prevPeriod"><i class="bi bi-chevron-left"></i></button>
                    <button type="button" class="btn btn-outline-secondary" @click="goToday">Heute</button>
                    <button type="button" class="btn btn-outline-secondary" @click="nextPeriod"><i class="bi bi-chevron-right"></i></button>
                </div>
                <div class="fw-500">{{ rangeLabel }}</div>
                <select v-if="viewMode === 'week'" class="form-select form-select-sm" style="width: auto;" v-model="taFilter">
                    <option value="">Alle Behandler</option>
                    <option v-for="t in meta.ta_options" :key="t" :value="t">{{ t }}</option>
                </select>
                <button v-if="perms.can_insert" type="button" class="btn btn-sm btn-outline-secondary ms-auto" @click="newAbwesenheit">
                    <i class="bi bi-airplane"></i> Abwesenheit eintragen
                </button>
                <button v-if="perms.can_insert" type="button" class="btn btn-sm btn-success" @click="newItem({ datum: anchorDate, start_zeit: '09:00', ta: '' })">
                    <i class="bi bi-plus-circle"></i> Neuer Termin
                </button>
            </div>

            <div class="row g-3">
                <div :class="(selected || selectedAbwesenheit) ? 'col-lg-9' : 'col-12'">
                    <app-loading v-if="loading"></app-loading>
                    <div v-else class="termin-grid">
                        <div class="termin-grid-time">
                            <div class="termin-grid-time-header"></div>
                            <div class="termin-grid-col-body" :style="{ height: gridBodyHeight }">
                                <div v-for="m in hourMarks" :key="m.label" class="termin-grid-time-label" :style="{ top: m.top }">{{ m.label }}</div>
                            </div>
                        </div>
                        <div class="termin-grid-columns">
                            <div v-for="col in gridColumns" :key="col.key" class="termin-grid-col">
                                <div class="termin-grid-col-header">{{ col.label }}</div>
                                <div class="termin-grid-col-body" :style="{ height: gridBodyHeight }" @click="onColumnBodyClick(col, $event)">
                                    <div v-for="m in hourMarks" :key="m.label" class="termin-hour-line" :style="{ top: m.top }"></div>
                                    <div v-for="a in abwesenheitenForColumn(col)" :key="a.id" class="abwesenheit-block"
                                         :class="{ 'is-selected': selectedAbwesenheit && selectedAbwesenheit.id === a.id }"
                                         :style="{ height: gridBodyHeight }" :title="abwesenheitTitle(a)"
                                         @click.stop="loadAbwesenheit(a)">
                                        <i class="bi bi-airplane"></i> {{ a.bezeichnung }}
                                    </div>
                                    <div v-for="item in slotsForColumn(col)" :key="item.id" class="termin-block"
                                         :class="{ 'is-selected': selected && selected.id === item.id }"
                                         :style="blockStyle(item)" :title="blockTitle(item)"
                                         @click.stop="loadItem(item.id)">
                                        <strong>{{ item.start_zeit }}</strong> {{ item.besitzer_name || item.terminart_bezeichnung || 'Ohne Besitzer' }}<br v-if="item.patient_name">
                                        <template v-if="item.patient_name">{{ item.patient_name }}</template>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="selected" class="col-lg-3">
                    <div class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3 class="mb-0">{{ selected.id ? 'Termin' : 'Neuer Termin' }}</h3>
                            <div class="d-flex gap-1">
                                <button v-if="selected.besitzer_id" type="button" class="btn btn-sm btn-outline-secondary" title="Zur Karteikarte" @click="goToKarteikarte">
                                    <i class="bi bi-box-arrow-up-right"></i>
                                </button>
                                <button v-if="selected.id && perms.can_delete" type="button" class="btn btn-sm btn-outline-danger" @click="deleteItem">
                                    <i class="bi bi-trash2"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" @click="selected = null">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label">Besitzer{{ besitzerErforderlich ? '' : ' (optional)' }}</label>
                                <div v-if="selected.besitzer_id" class="d-flex align-items-center gap-2 mb-2">
                                    <span class="form-control-plaintext flex-grow-1 border rounded px-2 py-1 bg-light">{{ selected.besitzer_name }}</span>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="besitzerQuery = ''; besitzerResults = []; besitzerHighlight = -1; pickingBesitzer = true">
                                        Ändern
                                    </button>
                                </div>
                                <div v-if="pickingBesitzer || !selected.besitzer_id" class="search-box">
                                    <i class="bi bi-search"></i>
                                    <input type="text" class="form-control" placeholder="Besitzer suchen (mind. 2 Zeichen)..." v-model="besitzerQuery" @keydown="onBesitzerKeydown">
                                </div>
                                <div v-if="(pickingBesitzer || !selected.besitzer_id) && besitzerResults.length > 0" class="besitzer-results list-group">
                                    <div v-for="(r, i) in besitzerResults" :key="r.id" class="list-group-item"
                                         :class="{ active: i === besitzerHighlight }" @click="pickBesitzer(r)" @mouseenter="besitzerHighlight = i">
                                        <div class="fw-500">{{ r.name }}, {{ r.vorname }}</div>
                                        <small class="text-muted">{{ r.plz }} {{ r.wohnort }}</small>
                                    </div>
                                </div>
                                <div v-if="!besitzerErforderlich && !selected.besitzer_id" class="form-text">
                                    <i class="bi bi-info-circle"></i> Kein Besitzer nötig – Name/Telefon bitte im Memo notieren.
                                </div>
                            </div>

                            <div class="col-12">
                                <label class="form-label">Patient</label>
                                <select class="form-select" v-model="selected.patient_id" :disabled="!selected.besitzer_id">
                                    <option :value="null">Neuer Patient</option>
                                    <option v-for="p in patientOptions" :key="p.id" :value="p.id" :disabled="p.tot">{{ p.name }} ({{ p.tierart }}{{ p.tot ? ', verstorben' : '' }})</option>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Datum</label>
                                <input type="date" class="form-control" v-model="selected.datum">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Uhrzeit</label>
                                <input type="time" class="form-control" v-model="selected.start_zeit">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Dauer</label>
                                <select class="form-select" v-model.number="selected.dauer_min">
                                    <option v-for="d in [10,15,20,30,45,60,90,120]" :key="d" :value="d">{{ d }} Min.</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Behandler</label>
                                <select class="form-select" v-model="selected.ta">
                                    <option value="">Nicht zugewiesen</option>
                                    <option v-for="t in meta.ta_options" :key="t" :value="t">{{ t }}</option>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Terminart</label>
                                <div class="d-flex gap-2">
                                    <select class="form-select" v-model.number="selected.terminart_id">
                                        <option :value="null">Keine</option>
                                        <option v-for="a in meta.terminart_options" :key="a.id" :value="a.id">{{ a.bezeichnung }}</option>
                                    </select>
                                    <button type="button" class="btn btn-outline-secondary flex-shrink-0" title="Neue Terminart anlegen" @click="createTerminart">
                                        <i class="bi bi-plus-lg"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Status</label>
                                <select class="form-select" v-model="selected.status">
                                    <option v-for="s in meta.status_options" :key="s.value" :value="s.value">{{ s.label }}</option>
                                </select>
                            </div>

                            <div class="col-12">
                                <label class="form-label">Memo</label>
                                <textarea class="form-control" rows="3" v-model="selected.memo"></textarea>
                            </div>
                        </div>

                        <div class="d-flex gap-2 pt-3">
                            <button v-if="!selected.id && perms.can_insert" type="button" class="btn btn-primary" :disabled="saving || (besitzerErforderlich && !selected.besitzer_id)" @click="createItem">
                                <i class="bi bi-check-lg"></i> Anlegen
                            </button>
                            <button v-else-if="selected.id && perms.can_edit" type="button" class="btn btn-primary" :disabled="saving" @click="saveItem">
                                <i class="bi bi-check-lg"></i> Speichern
                            </button>
                        </div>
                    </div>
                </div>

                <div v-if="selectedAbwesenheit" class="col-lg-3">
                    <div class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3 class="mb-0">{{ selectedAbwesenheit.id ? 'Abwesenheit' : 'Neue Abwesenheit' }}</h3>
                            <div class="d-flex gap-1">
                                <button v-if="selectedAbwesenheit.id && perms.can_delete" type="button" class="btn btn-sm btn-outline-danger" @click="deleteAbwesenheit">
                                    <i class="bi bi-trash2"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" @click="selectedAbwesenheit = null">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Von</label>
                                <input type="date" class="form-control" v-model="selectedAbwesenheit.von" :disabled="!!selectedAbwesenheit.id">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Bis</label>
                                <input type="date" class="form-control" v-model="selectedAbwesenheit.bis" :disabled="!!selectedAbwesenheit.id">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Bereich</label>
                                <select class="form-select" v-model="selectedAbwesenheit.ta" :disabled="!!selectedAbwesenheit.id">
                                    <option value="">Ganze Praxis</option>
                                    <option v-for="t in meta.ta_options" :key="t" :value="t">{{ t }}</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Bezeichnung</label>
                                <input type="text" class="form-control" v-model="selectedAbwesenheit.bezeichnung" placeholder="z.B. Urlaub" :disabled="!!selectedAbwesenheit.id">
                            </div>
                            <div v-if="!selectedAbwesenheit.id" class="col-12 text-muted small">
                                <i class="bi bi-info-circle"></i> Im gewählten Zeitraum lassen sich für den gewählten Bereich (ganze Praxis bzw. Behandler) danach keine neuen Termine mehr anlegen.
                            </div>
                        </div>

                        <div v-if="!selectedAbwesenheit.id" class="d-flex gap-2 pt-3">
                            <button type="button" class="btn btn-primary" :disabled="savingAbwesenheit" @click="createAbwesenheit">
                                <i class="bi bi-check-lg"></i> Anlegen
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="../node_modules/vue/dist/vue.global.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../vs_office_inc/app.js?v=<?php echo $vs_app26_js_version; ?>"></script>
    <script>
        const { createApp } = Vue;
        const PERMS = {
            can_insert: <?php echo json_encode($can_insert === '1'); ?>,
            can_edit: <?php echo json_encode($can_edit === '1'); ?>,
            can_delete: <?php echo json_encode($can_delete === '1'); ?>,
        };

        function pad2(n) { return String(n).padStart(2, '0'); }

        createApp({
            mixins: [app26Mixin],
            data() {
                const today = new Date();
                return {
                    perms: PERMS,
                    meta: { ta_options: [], terminart_options: [], status_options: [] },
                    viewMode: 'day',
                    anchorDate: `${today.getFullYear()}-${pad2(today.getMonth() + 1)}-${pad2(today.getDate())}`,
                    taFilter: '',
                    termine: [],
                    abwesenheiten: [],
                    selected: null,
                    selectedAbwesenheit: null,
                    savingAbwesenheit: false,
                    patientOptions: [],
                    besitzerQuery: '',
                    besitzerResults: [],
                    besitzerHighlight: -1,
                    pickingBesitzer: false,
                    searchTimer: null,
                    hourStart: 8,
                    hourEnd: 19,
                    slotMinutes: 15,
                    loading: false,
                    saving: false,
                    message: null,
                };
            },
            watch: {
                besitzerQuery() {
                    clearTimeout(this.searchTimer);
                    this.searchTimer = setTimeout(() => this.doBesitzerSearch(), 300);
                },
                anchorDate() { this.loadList(); },
                viewMode() { this.loadList(); },
                taFilter() { if (this.viewMode === 'week') this.loadList(); },
            },
            computed: {
                visibleRange() {
                    if (this.viewMode === 'day') return { von: this.anchorDate, bis: this.anchorDate };
                    const monday = this.mondayOf(this.anchorDate);
                    return { von: monday, bis: this.addDays(monday, 6) };
                },
                gridDays() {
                    if (this.viewMode === 'day') return [this.anchorDate];
                    const { von } = this.visibleRange;
                    return [0, 1, 2, 3, 4, 5, 6].map(n => this.addDays(von, n));
                },
                gridColumns() {
                    if (this.viewMode === 'day') {
                        const cols = this.meta.ta_options.map(t => ({ key: t, label: t }));
                        cols.push({ key: '', label: 'Nicht zugewiesen' });
                        return cols;
                    }
                    return this.gridDays.map(d => ({
                        key: d,
                        label: this.parseDate(d).toLocaleDateString('de-DE', { weekday: 'short', day: '2-digit', month: '2-digit' }),
                    }));
                },
                gridBodyHeight() {
                    return ((this.hourEnd - this.hourStart) * 60) + 'px';
                },
                hourMarks() {
                    const marks = [];
                    for (let h = this.hourStart; h <= this.hourEnd; h++) {
                        marks.push({ label: pad2(h) + ':00', top: ((h - this.hourStart) * 60) + 'px' });
                    }
                    return marks;
                },
                rangeLabel() {
                    if (this.viewMode === 'day') {
                        return this.parseDate(this.anchorDate).toLocaleDateString('de-DE', { weekday: 'long', day: '2-digit', month: '2-digit', year: 'numeric' });
                    }
                    const { von, bis } = this.visibleRange;
                    return this.parseDate(von).toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit' }) +
                        ' – ' + this.parseDate(bis).toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric' });
                },
                // Manche Terminarten (z.B. "Neukunde") sind ohne bestehenden
                // Besitzer-Datensatz buchbar - siehe vs_terminart.ohne_besitzer
                // bzw. termin-api.php.
                besitzerErforderlich() {
                    if (!this.selected) return true;
                    const ta = this.meta.terminart_options.find(t => t.id === this.selected.terminart_id);
                    return !(ta && ta.ohne_besitzer);
                },
            },
            methods: {
                // ---- Datum-Hilfsfunktionen (bewusst ohne Zusatzbibliothek,
                // vgl. ARCHITEKTUR.md "kein Build-Step") ----
                parseDate(s) { return new Date(s + 'T00:00:00'); },
                formatDate(d) { return `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`; },
                addDays(s, n) { const d = this.parseDate(s); d.setDate(d.getDate() + n); return this.formatDate(d); },
                mondayOf(s) { const d = this.parseDate(s); const dow = (d.getDay() + 6) % 7; d.setDate(d.getDate() - dow); return this.formatDate(d); },
                timeToMinutes(t) { if (!t) return 0; const [h, m] = t.split(':').map(Number); return h * 60 + m; },

                setView(mode) { this.viewMode = mode; },
                prevPeriod() { this.anchorDate = this.addDays(this.anchorDate, this.viewMode === 'day' ? -1 : -7); },
                nextPeriod() { this.anchorDate = this.addDays(this.anchorDate, this.viewMode === 'day' ? 1 : 7); },
                goToday() { this.anchorDate = this.formatDate(new Date()); },

                // Terminarten sind sonst nur ueber die separate
                // Stammdaten-Verwaltung (stamm.php?module=terminart)
                // anlegbar - dieser Schnellweg spart bei der Terminerfassung
                // den Umweg, analog zu createMedTyp() in stamm.php.
                async createTerminart() {
                    const bezeichnung = window.prompt('Bezeichnung der neuen Terminart:');
                    if (!bezeichnung || !bezeichnung.trim()) return;
                    try {
                        const res = await this.apiFetch('../stamm/zentral-api.php?action=terminart/create', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ bezeichnung: bezeichnung.trim() }),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Anlegen der Terminart');
                        const neu = { id: data.id, bezeichnung: bezeichnung.trim(), farbe: '#4e79a7', ohne_besitzer: false };
                        this.meta.terminart_options = [...this.meta.terminart_options, neu];
                        this.selected.terminart_id = data.id;
                        this.showMessage('Terminart angelegt', 'success');
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async loadMeta() {
                    try {
                        const res = await this.apiFetch('./termin-api.php?action=termin/meta');
                        this.meta = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async loadList() {
                    this.loading = true;
                    try {
                        const { von, bis } = this.visibleRange;
                        let url = `./termin-api.php?action=termin/list&von=${von}&bis=${bis}`;
                        if (this.viewMode === 'week' && this.taFilter) url += `&ta=${encodeURIComponent(this.taFilter)}`;
                        const res = await this.apiFetch(url);
                        this.termine = await res.json();
                        const abwesenheitRes = await this.apiFetch(`./termin-api.php?action=abwesenheit/list&von=${von}&bis=${bis}`);
                        this.abwesenheiten = await abwesenheitRes.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                async loadItem(id) {
                    this.pickingBesitzer = false;
                    this.selectedAbwesenheit = null;
                    try {
                        const res = await this.apiFetch(`./termin-api.php?action=termin/get/${id}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.selected = data;
                        await this.loadPatientsForBesitzer(data.besitzer_id);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                newItem(prefill) {
                    this.selectedAbwesenheit = null;
                    this.pickingBesitzer = true;
                    this.besitzerQuery = '';
                    this.besitzerResults = [];
                    this.besitzerHighlight = -1;
                    this.patientOptions = [];
                    this.selected = {
                        id: null, besitzer_id: null, besitzer_name: '', patient_id: null, patient_name: '',
                        datum: prefill.datum, start_zeit: prefill.start_zeit, dauer_min: this.slotMinutes >= 15 ? 15 : this.slotMinutes,
                        ta: prefill.ta || '', terminart_id: null, status: 'geplant', memo: '',
                    };
                },

                // ---- Abwesenheiten (Urlaub/Praxisschliessung): echte
                // Buchungssperre, siehe termin-api.php-Kopfkommentar zu
                // Modul `abwesenheit`. Anders als Termine gibt es hier kein
                // Update, nur Anlegen/Loeschen (Zeitraum aendern = neu anlegen). ----
                abwesenheitenForColumn(col) {
                    const datum = this.viewMode === 'day' ? this.anchorDate : col.key;
                    return this.abwesenheiten.filter(a => datum >= a.von && datum <= a.bis && this.abwesenheitMatchesColumn(a, col));
                },
                // Tagesansicht: eine Spalte pro Behandler (bzw. "Nicht
                // zugewiesen") - praxisweite Abwesenheit (ta '') blockiert
                // alle Spalten, eine behandlerspezifische nur ihre eigene.
                // Wochenansicht: Spalten sind Tage, keine Behandler - eine
                // behandlerspezifische Abwesenheit wird deshalb nur
                // angezeigt, wenn gerade genau auf diesen Behandler gefiltert
                // ist, sonst waere die Vollbreiten-Sperre irrefuehrend (an
                // dem Tag koennten andere Behandler noch buchbar sein).
                abwesenheitMatchesColumn(a, col) {
                    if (this.viewMode === 'day') return !a.ta || a.ta === col.key;
                    return !a.ta || a.ta === this.taFilter;
                },
                abwesenheitTitle(a) {
                    return `${a.von} – ${a.bis}${a.ta ? ' · ' + a.ta : ' · ganze Praxis'} · ${a.bezeichnung}`;
                },
                newAbwesenheit() {
                    this.selected = null;
                    this.selectedAbwesenheit = { id: null, von: this.anchorDate, bis: this.anchorDate, ta: '', bezeichnung: '' };
                },
                loadAbwesenheit(a) {
                    this.selected = null;
                    this.selectedAbwesenheit = { ...a };
                },
                async createAbwesenheit() {
                    this.savingAbwesenheit = true;
                    try {
                        const res = await this.apiFetch('./termin-api.php?action=abwesenheit/create', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(this.selectedAbwesenheit),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Anlegen');
                        this.showMessage('Abwesenheit angelegt', 'success');
                        this.selectedAbwesenheit = null;
                        await this.loadList();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.savingAbwesenheit = false;
                    }
                },
                async deleteAbwesenheit() {
                    if (!this.selectedAbwesenheit || !this.selectedAbwesenheit.id) return;
                    if (!(await this.confirmDialog('Diese Abwesenheit wirklich löschen?', { title: 'Abwesenheit löschen', confirmLabel: 'Löschen', confirmClass: 'btn-danger' }))) return;
                    try {
                        const res = await this.apiFetch(`./termin-api.php?action=abwesenheit/delete/${this.selectedAbwesenheit.id}`, { method: 'DELETE' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Löschen');
                        this.showMessage('Abwesenheit gelöscht', 'success');
                        this.selectedAbwesenheit = null;
                        await this.loadList();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async loadPatientsForBesitzer(besitzerId) {
                    this.patientOptions = [];
                    if (!besitzerId) return;
                    try {
                        const res = await this.apiFetch(`../kartei/kartei-api.php?action=patient/list&besitzer_id=${besitzerId}`);
                        this.patientOptions = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async doBesitzerSearch(force = false) {
                    const q = this.besitzerQuery.trim();
                    if (!force && q.length < 2) { this.besitzerResults = []; this.besitzerHighlight = -1; return; }
                    try {
                        const forceParam = force ? '&force=1' : '';
                        const res = await this.apiFetch(`../kartei/kartei-api.php?action=besitzer/list&q=${encodeURIComponent(q)}${forceParam}`);
                        this.besitzerResults = await res.json();
                        this.besitzerHighlight = this.besitzerResults.length > 0 ? 0 : -1;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                // Pfeiltasten navigieren durch die Ergebnisliste, Enter loest
                // "Los" auf dem markierten Eintrag aus - wie in der Klassik/
                // kartei-suchen.php::onKeydown(). Ist noch nichts markiert
                // (Feld noch leer/unter Mindestlaenge, oder Debounce noch
                // nicht durchgelaufen), entspricht Enter dem alten "Ok"-
                // Button: sofortige Suche ohne Mindestlaenge (force=1).
                onBesitzerKeydown(e) {
                    if (e.key === 'ArrowDown') {
                        if (this.besitzerResults.length === 0) return;
                        e.preventDefault();
                        this.besitzerHighlight = Math.min(this.besitzerHighlight + 1, this.besitzerResults.length - 1);
                    } else if (e.key === 'ArrowUp') {
                        if (this.besitzerResults.length === 0) return;
                        e.preventDefault();
                        this.besitzerHighlight = Math.max(this.besitzerHighlight - 1, 0);
                    } else if (e.key === 'Enter') {
                        e.preventDefault();
                        if (this.besitzerHighlight >= 0 && this.besitzerResults.length > 0) {
                            this.pickBesitzer(this.besitzerResults[this.besitzerHighlight]);
                        } else {
                            clearTimeout(this.searchTimer);
                            this.doBesitzerSearch(true);
                        }
                    }
                },
                pickBesitzer(r) {
                    this.selected.besitzer_id = r.id;
                    this.selected.besitzer_name = `${r.name}, ${r.vorname}`;
                    this.selected.patient_id = null;
                    this.pickingBesitzer = false;
                    this.besitzerQuery = '';
                    this.besitzerResults = [];
                    this.besitzerHighlight = -1;
                    this.loadPatientsForBesitzer(r.id);
                },

                // ---- Kalenderraster: Layout & Positionierung ----
                slotsForColumn(col) {
                    let items;
                    if (this.viewMode === 'day') {
                        items = this.termine.filter(t => t.datum === this.anchorDate && (t.ta || '') === col.key);
                    } else {
                        items = this.termine.filter(t => t.datum === col.key);
                    }
                    return this.layoutColumn(items);
                },
                // Ordnet zeitlich ueberlappende Termine nebeneinander in
                // "Bahnen" an (noetig, weil Doppelbuchung bewusst erlaubt
                // ist - siehe Plan). Greedy-Clustering nach Startzeit.
                layoutColumn(items) {
                    const sorted = [...items].sort((a, b) => this.timeToMinutes(a.start_zeit) - this.timeToMinutes(b.start_zeit) || a.id - b.id);
                    const result = [];
                    let cluster = [];
                    let clusterEnd = -1;
                    const flush = () => {
                        if (!cluster.length) return;
                        const lanesCount = Math.max(...cluster.map(c => c._lane)) + 1;
                        cluster.forEach(c => { result.push({ ...c, _lanesCount: lanesCount }); });
                        cluster = [];
                    };
                    for (const item of sorted) {
                        const start = this.timeToMinutes(item.start_zeit);
                        const end = start + item.dauer_min;
                        if (cluster.length && start >= clusterEnd) { flush(); clusterEnd = -1; }
                        const usedLanes = cluster
                            .filter(c => start < (this.timeToMinutes(c.start_zeit) + c.dauer_min))
                            .map(c => c._lane);
                        let lane = 0;
                        while (usedLanes.includes(lane)) lane++;
                        cluster.push({ ...item, _lane: lane });
                        clusterEnd = Math.max(clusterEnd, end);
                    }
                    flush();
                    return result;
                },
                blockStyle(item) {
                    const top = Math.max(0, this.timeToMinutes(item.start_zeit) - this.hourStart * 60);
                    const height = Math.max(item.dauer_min, 15);
                    const lanes = item._lanesCount || 1;
                    const widthPct = 100 / lanes;
                    const leftPct = widthPct * (item._lane || 0);
                    return {
                        top: top + 'px',
                        height: height + 'px',
                        left: leftPct + '%',
                        width: Math.max(widthPct - 2, 10) + '%',
                        backgroundColor: item.terminart_farbe || '#adb5bd',
                    };
                },
                blockTitle(item) {
                    let t = `${item.start_zeit} · ${item.besitzer_name || item.terminart_bezeichnung || 'Ohne Besitzer'}`;
                    if (item.patient_name) t += ` · ${item.patient_name}`;
                    if (item.ta) t += ` · ${item.ta}`;
                    return t;
                },
                onColumnBodyClick(col, evt) {
                    if (!this.perms.can_insert) return;
                    // Ein Klick auf den Sperrbalken selbst erreicht diesen
                    // Handler wegen @click.stop auf .abwesenheit-block nie -
                    // deckt bei einer Abwesenheit die ganze Spaltenhoehe ab
                    // (siehe abwesenheitenForColumn()), es gibt in dem Fall
                    // also gar keine anklickbare freie Flaeche mehr in der
                    // Spalte an diesem Tag. Serverseitige Sperre siehe
                    // abwesenheit_block() in termin-api.php.
                    if (evt.target.closest('.termin-block') || evt.target.closest('.abwesenheit-block')) return;
                    const datum = this.viewMode === 'day' ? this.anchorDate : col.key;
                    const rect = evt.currentTarget.getBoundingClientRect();
                    let minutes = this.hourStart * 60 + (evt.clientY - rect.top);
                    minutes = Math.round(minutes / this.slotMinutes) * this.slotMinutes;
                    minutes = Math.max(this.hourStart * 60, Math.min(minutes, this.hourEnd * 60 - this.slotMinutes));
                    const start_zeit = `${pad2(Math.floor(minutes / 60))}:${pad2(minutes % 60)}`;
                    const ta = this.viewMode === 'day' ? col.key : this.taFilter;
                    this.newItem({ datum, start_zeit, ta });
                },

                goToKarteikarte() {
                    if (!this.selected || !this.selected.besitzer_id) return;
                    let url = `../kartei/karteikarte.php?besitzer_id=${this.selected.besitzer_id}`;
                    if (this.selected.patient_id) url += `&patient_id=${this.selected.patient_id}`;
                    window.open(url, '_blank');
                },

                // ---- Speichern: Pre-Flight-Ueberlappungspruefung vor
                // create/update (siehe termin-api.php-Kopfkommentar) ----
                async checkOverlap() {
                    if (!this.selected.ta) return [];
                    const params = new URLSearchParams({
                        ta: this.selected.ta, datum: this.selected.datum, start_zeit: this.selected.start_zeit,
                        dauer_min: this.selected.dauer_min, exclude_id: this.selected.id || 0,
                    });
                    try {
                        const res = await this.apiFetch(`./termin-api.php?action=termin/check-overlap&${params}`);
                        return await res.json();
                    } catch (error) {
                        return [];
                    }
                },
                async confirmOverlap(conflicts) {
                    if (conflicts.length === 0) return true;
                    const items = conflicts.map(c => {
                        const patient = c.patient_name ? ` (${this.escapeHtml(c.patient_name)})` : '';
                        return `<li>${this.escapeHtml(c.start_zeit)} – ${this.escapeHtml(c.besitzer_name)}${patient}</li>`;
                    }).join('');
                    const message = `<p>Terminüberschneidung mit Behandler „${this.escapeHtml(this.selected.ta)}":</p><ul class="mb-0">${items}</ul>`;
                    return this.confirmDialog(message, { title: 'Terminüberschneidung', confirmLabel: 'Trotzdem speichern', confirmClass: 'btn-warning' });
                },
                async createItem() {
                    this.saving = true;
                    try {
                        if (!(await this.confirmOverlap(await this.checkOverlap()))) { this.saving = false; return; }
                        const res = await this.apiFetch('./termin-api.php?action=termin/create', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(this.selected),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Anlegen');
                        this.showMessage('Termin angelegt', 'success');
                        await this.loadList();
                        await this.loadItem(data.id);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                async saveItem() {
                    this.saving = true;
                    try {
                        if (!(await this.confirmOverlap(await this.checkOverlap()))) { this.saving = false; return; }
                        const res = await this.apiFetch(`./termin-api.php?action=termin/update/${this.selected.id}`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(this.selected),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Speichern');
                        this.showMessage('Gespeichert', 'success');
                        await this.loadList();
                        await this.loadItem(this.selected.id);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                async deleteItem() {
                    if (!this.selected || !this.selected.id) return;
                    if (!(await this.confirmDialog('Diesen Termin wirklich löschen?', { title: 'Termin löschen', confirmLabel: 'Löschen', confirmClass: 'btn-danger' }))) return;
                    try {
                        const res = await this.apiFetch(`./termin-api.php?action=termin/delete/${this.selected.id}`, { method: 'DELETE' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Löschen');
                        this.showMessage('Termin gelöscht', 'success');
                        this.selected = null;
                        await this.loadList();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
            },
            mounted() {
                this.loadMeta();
                this.loadList();
            },
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
