<?php
/*
 *      wartezimmer.php
 *      Wartezimmer (Vue/REST, analog zu den bestehenden
 *      Karteikarte-/Kassenabrechnung-Entwuerfen).
 *
 *      Besitzerzuordnung nutzt dieselbe Suche wie die Besitzerkarte
 *      (kartei-api.php?action=besitzer/list), damit hier keine
 *      zweite Besitzer-Autocomplete-Logik entsteht.
 *
 *      2026-08-10: wartezimmer.php (Klassik) geloescht. Deren Schnell-
 *      Hinzufuegen-Buttons (kartei_suchen.php, direkt aus der Patienten-
 *      suche "in Wartezimmer eintragen") wurden auf ?besitzer_id=&ta=
 *      hier umgestellt - siehe autoCreateFromUrl() unten, ruft dieselbe
 *      createItem()-Logik wie das manuelle Formular auf.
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
    <title>Wartezimmer - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <style>
        .besitzer-results { max-height: 220px; overflow-y: auto; border: 1px solid #dee2e6; border-radius: 0.375rem; margin-top: 0.25rem; }
        .besitzer-results .list-group-item { cursor: pointer; }
        .memo-box { white-space: pre-wrap; font-size: 0.9rem; background: #f8f9fa; border-radius: 0.375rem; padding: 0.75rem; max-height: 220px; overflow-y: auto; }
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
                    <i class="bi bi-people"></i> Wartezimmer
                    <a href="../hilfe/handbuch.html#das-wartezimmer" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="row g-4">
                <div class="col-lg-4">
                    <button v-if="perms.can_insert" class="btn btn-sm btn-primary w-100 mb-2" @click="newItem">
                        <i class="bi bi-plus-circle"></i> Neuer Besitzer im Wartezimmer
                    </button>

                    <app-loading v-if="loading"></app-loading>
                    <div v-else-if="list.length === 0" class="empty-state">
                        <i class="bi bi-people"></i>
                        <p>Aktuell niemand im Wartezimmer</p>
                    </div>
                    <div v-else class="sidebar-list list-group">
                        <div v-for="w in list" :key="w.id" class="list-group-item"
                             :class="{ active: selected && selected.id === w.id }" @click="loadItem(w.id)">
                            <div class="d-flex justify-content-between">
                                <span class="fw-500">{{ w.besitzer_name }}</span>
                                <span class="text-muted">{{ w.ankunft }}</span>
                            </div>
                            <small class="d-block" :class="wartezeitKlasse(w)" title="Zeit seit Ankunft"><i class="bi bi-hourglass-split"></i> seit {{ wartezeitText(w) }}</small>
                            <small class="text-muted d-block">{{ w.ta }} &middot; {{ w.status }}</small>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div v-if="!selected" class="empty-state form-card">
                        <i class="bi bi-people"></i>
                        <p>Wartenden Besitzer auswählen, oder einen neuen eintragen</p>
                    </div>

                    <div v-else class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3>{{ selected.id ? selected.besitzer_name : 'Neuer Eintrag' }}</h3>
                            <div class="btn-group" v-if="selected.id">
                                <!-- Verlinkung zur Karteikarte fehlte hier bisher
                                     komplett (in der Klassik: wartezimmer.php, Icon
                                     pro Zeile -> kartei.php?action=a_karte_show_
                                     behandlung&besitzer_id=..., Nutzer-Hinweis
                                     2026-08-06). Nur besitzer_id, kein patient_id -
                                     ein Wartezimmer-Eintrag ist pro Besitzer, nicht
                                     pro Tier; karteikarte.php waehlt ohne
                                     patient_id selbst den zuletzt behandelten
                                     Patienten (siehe besitzer/get in
                                     kartei-api.php). -->
                                <a v-if="selected.besitzer_id" class="btn btn-sm btn-outline-primary"
                                   :href="'../kartei/karteikarte.php?besitzer_id=' + selected.besitzer_id"
                                   target="_blank">
                                    <i class="bi bi-journal-medical"></i> Zur Karteikarte
                                </a>
                                <button v-if="perms.can_delete" class="btn btn-sm btn-outline-danger" @click="deleteItem">
                                    <i class="bi bi-trash2"></i> Entfernen
                                </button>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label">Besitzer</label>
                                <div v-if="selected.besitzer_id" class="d-flex align-items-center gap-2 mb-2">
                                    <span class="form-control-plaintext flex-grow-1 border rounded px-2 py-1 bg-light">
                                        {{ selected.besitzer_name }} <small class="text-muted" v-if="selected.besitzer_wohnort">({{ selected.besitzer_wohnort }})</small>
                                    </span>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="besitzerQuery = ''; besitzerResults = []; besitzerHighlight = -1; pickingBesitzer = true">
                                        Ändern
                                    </button>
                                </div>
                                <div v-if="pickingBesitzer || !selected.besitzer_id" class="search-box">
                                    <i class="bi bi-search"></i>
                                    <input type="text" class="form-control" placeholder="Besitzer suchen (Name, Vorname oder Wohnort, mind. 2 Zeichen)..." v-model="besitzerQuery" @keydown="onBesitzerKeydown" @focus="besitzerFocused = true" @blur="onBesitzerBlur">
                                </div>
                                <app-recent v-if="(pickingBesitzer || !selected.besitzer_id) && recentBesitzer.length > 0"
                                            :items="recentBesitzer" @pick="pickRecentBesitzer" class="besitzer-results mb-2"></app-recent>
                                <div v-if="(pickingBesitzer || !selected.besitzer_id) && besitzerResults.length > 0" class="besitzer-results list-group">
                                    <div v-for="(r, i) in besitzerResults" :key="r.id" class="list-group-item"
                                         :class="{ active: i === besitzerHighlight }" @click="pickBesitzer(r)" @mouseenter="besitzerHighlight = i">
                                        <div class="fw-500">{{ r.name }}, {{ r.vorname }}</div>
                                        <small class="text-muted">{{ r.plz }} {{ r.wohnort }}</small>
                                    </div>
                                </div>
                            </div>

                            <template v-if="selected.id">
                                <div class="col-md-6">
                                    <label class="form-label">Datum</label>
                                    <input type="text" class="form-control" :value="selected.datum" disabled>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Ankunft</label>
                                    <input type="text" class="form-control" :value="selected.ankunft" disabled>
                                </div>
                            </template>

                            <div class="col-md-6">
                                <label class="form-label">TA</label>
                                <select class="form-select" v-model="selected.ta">
                                    <option v-for="t in meta.ta_options" :key="t" :value="t">{{ t }}</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Status</label>
                                <select class="form-select" v-model="selected.status">
                                    <option v-for="s in meta.status_options" :key="s" :value="s">{{ s }}</option>
                                    <option value="exit">hat Praxis verlassen</option>
                                </select>
                            </div>

                            <div v-if="selected.id" class="col-12">
                                <label class="form-label">Text hinzufügen</label>
                                <textarea class="form-control" rows="2" v-model="zusatz" placeholder="Wird der Dokumentation mit Zeitstempel hinzugefügt"></textarea>
                            </div>

                            <div v-if="selected.id" class="col-12">
                                <label class="form-label">Dokumentation</label>
                                <div class="memo-box">{{ selected.memo }}</div>
                            </div>
                        </div>

                        <div class="d-flex gap-2 pt-3">
                            <button v-if="!selected.id" type="button" class="btn btn-primary" :disabled="saving || !selected.besitzer_id" @click="createItem">
                                <i class="bi bi-check-lg"></i> Eintragen
                            </button>
                            <button v-else-if="perms.can_edit" type="button" class="btn btn-primary" :disabled="saving" @click="saveItem">
                                <i class="bi bi-check-lg"></i> Ändern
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

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    perms: PERMS,
                    meta: { ta_options: [], status_options: [] },
                    list: [],
                    selected: null,
                    zusatz: '',
                    besitzerQuery: '',
                    besitzerResults: [],
                    besitzerHighlight: -1,
                    besitzerFocused: false,
                    pickingBesitzer: false,
                    searchTimer: null,
                    autoRefreshTimer: null,
                    loading: false,
                    saving: false,
                    message: null,
                };
            },
            watch: {
                besitzerQuery() {
                    clearTimeout(this.searchTimer);
                    this.searchTimer = setTimeout(() => this.doBesitzerSearch(), 300);
                }
            },
            computed: {
                recentBesitzer() {
                    return this.besitzerFocused && !this.besitzerQuery.trim()
                        ? this.recentSearchGet('wartezimmer_besitzer')
                        : [];
                }
            },
            methods: {
                async loadMeta() {
                    try {
                        const res = await this.apiFetch('./wartezimmer-api.php?action=wartezimmer/meta');
                        this.meta = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async loadList() {
                    this.loading = true;
                    try {
                        const res = await this.apiFetch('./wartezimmer-api.php?action=wartezimmer/list');
                        this.list = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                // Wie loadList(), aber ohne den Spinner umzuschalten - fuer
                // den periodischen Hintergrund-Refresh (analog zur alten
                // Klassik-<meta refresh>), damit die Liste nicht alle 15s
                // sichtbar flackert. Fehler bleiben hier bewusst still,
                // sonst stoert ein kurzer Netzwerk-Haenger alle 15s mit
                // einer Meldung.
                async refreshListSilently() {
                    try {
                        const res = await this.apiFetch('./wartezimmer-api.php?action=wartezimmer/list');
                        this.list = await res.json();
                    } catch (error) {
                        // still
                    }
                },
                async loadItem(id) {
                    this.pickingBesitzer = false;
                    this.zusatz = '';
                    try {
                        const res = await this.apiFetch(`./wartezimmer-api.php?action=wartezimmer/get/${id}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.selected = data;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                newItem() {
                    this.pickingBesitzer = true;
                    this.besitzerQuery = '';
                    this.besitzerResults = [];
                    this.besitzerHighlight = -1;
                    this.zusatz = '';
                    this.selected = { id: null, besitzer_id: null, besitzer_name: '', besitzer_wohnort: '', ta: 'EGAL', status: this.meta.status_options[0] || '' };
                },
                async doBesitzerSearch() {
                    const q = this.besitzerQuery.trim();
                    if (q.length < 2) { this.besitzerResults = []; this.besitzerHighlight = -1; return; }
                    try {
                        const res = await this.apiFetch(`../kartei/kartei-api.php?action=besitzer/list&q=${encodeURIComponent(q)}`);
                        this.besitzerResults = await res.json();
                        this.besitzerHighlight = this.besitzerResults.length > 0 ? 0 : -1;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                // Pfeil hoch/runter blaettert durch die Ergebnisliste, Enter
                // uebernimmt den markierten Treffer - wie kk_search_edit_key()
                // in kartei_suchen.js (dortiges Ereignis-basiertes Tastatur-
                // Handling fuer das select "lb_result").
                onBesitzerKeydown(e) {
                    if (this.besitzerResults.length === 0) return;
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        this.besitzerHighlight = Math.min(this.besitzerHighlight + 1, this.besitzerResults.length - 1);
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        this.besitzerHighlight = Math.max(this.besitzerHighlight - 1, 0);
                    } else if (e.key === 'Enter') {
                        e.preventDefault();
                        if (this.besitzerHighlight >= 0) this.pickBesitzer(this.besitzerResults[this.besitzerHighlight]);
                    }
                },
                pickBesitzer(r) {
                    this.recentSearchSave('wartezimmer_besitzer', this.besitzerQuery);
                    this.selected.besitzer_id = r.id;
                    this.selected.besitzer_name = `${r.name}, ${r.vorname}`;
                    this.selected.besitzer_wohnort = r.wohnort;
                    this.pickingBesitzer = false;
                    this.besitzerQuery = '';
                    this.besitzerResults = [];
                    this.besitzerHighlight = -1;
                },
                onBesitzerBlur() {
                    this.recentSearchSave('wartezimmer_besitzer', this.besitzerQuery);
                    this.besitzerFocused = false;
                },
                pickRecentBesitzer(v) {
                    clearTimeout(this.searchTimer);
                    this.besitzerQuery = v;
                    this.besitzerFocused = false;
                    this.doBesitzerSearch();
                },
                async createItem() {
                    this.saving = true;
                    try {
                        const res = await this.apiFetch('./wartezimmer-api.php?action=wartezimmer/create', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(this.selected),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Eintragen');
                        this.showMessage('Besitzer im Wartezimmer eingetragen', 'success');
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
                        const res = await this.apiFetch(`./wartezimmer-api.php?action=wartezimmer/update/${this.selected.id}`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ ...this.selected, zusatz: this.zusatz }),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Speichern');
                        this.showMessage('Gespeichert', 'success');
                        const wasExit = this.selected.status === 'exit';
                        await this.loadList();
                        if (wasExit) {
                            this.selected = null;
                        } else {
                            await this.loadItem(this.selected.id);
                        }
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                async deleteItem() {
                    if (!this.selected || !this.selected.id) return;
                    if (!await this.confirmText('Diesen Wartezimmereintrag wirklich entfernen?', 'Entfernen')) return;
                    try {
                        const res = await this.apiFetch(`./wartezimmer-api.php?action=wartezimmer/delete/${this.selected.id}`, { method: 'DELETE' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Entfernen');
                        this.showMessage('Eintrag entfernt', 'success');
                        this.selected = null;
                        await this.loadList();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                // Ersatz fuer den Klassik-Schnell-Hinzufuegen-Link aus
                // kartei_suchen.php (?besitzer_id=&ta=) - legt sofort einen
                // Eintrag an, wie es der alte "in Wartezimmer eintragen"-Button
                // direkt aus der Patientensuche tat. Nutzt dieselbe createItem()
                // wie das manuelle Formular, damit kein zweiter Anlage-Pfad
                // entsteht. URL wird danach bereinigt, damit ein Reload nicht
                // nochmal eintraegt.
                async autoCreateFromUrl() {
                    const params = new URLSearchParams(location.search);
                    const besitzerId = parseInt(params.get('besitzer_id'), 10);
                    if (!besitzerId) return;
                    history.replaceState(null, '', location.pathname);
                    this.selected = {
                        id: null,
                        besitzer_id: besitzerId,
                        ta: params.get('ta') || 'EGAL',
                        status: this.meta.status_options[0] || '',
                    };
                    await this.createItem();
                }
            },
            async mounted() {
                await this.loadMeta();
                this.loadList();
                this.autoCreateFromUrl();
                this.autoRefreshTimer = setInterval(() => this.refreshListSilently(), 15000);
            }
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).component('app-recent', App26RecentSearches).mount('#app');
    </script>
</body>
</html>
