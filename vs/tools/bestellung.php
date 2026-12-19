<?php
/*
 *      bestellung.php
 *      Bestellungsverwaltung mit Vue.js & Bootstrap 5.
 *      2026-08-10: tools/bestellung.php (Klassik) geloescht - dies ist
 *      jetzt die einzige Bestellungsverwaltung. Lieferantensuche
 *      wiederverwendet stamm/lieferant-api.php (wie die Besitzersuche
 *      in wartezimmer.php).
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
    <title>Bestellungen - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <style>
        .besitzer-results { max-height: 220px; overflow-y: auto; border: 1px solid #dee2e6; border-radius: 0.375rem; margin-top: 0.25rem; }
        .besitzer-results .list-group-item { cursor: pointer; }
        .status-badge-0 { background: #6c757d; }
        .status-badge-1 { background: var(--bs-primary); }
        .status-badge-2 { background: #198754; }
        .status-badge-3 { background: #adb5bd; }
        .katalog-list { max-height: 160px; overflow-y: auto; border: 1px solid #dee2e6; border-radius: 0.375rem; }
        .katalog-list .list-group-item { cursor: pointer; font-size: 0.85rem; }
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
                    <i class="bi bi-cart"></i> Bestellungen
                    <a href="../hilfe/handbuch.html#bestellungen" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="row g-4">
                <div class="col-lg-4">
                    <button v-if="perms.can_insert" class="btn btn-sm btn-primary w-100 mb-2" @click="newItem">
                        <i class="bi bi-plus-circle"></i> Neue Bestellung
                    </button>
                    <select class="form-select form-select-sm mb-2" v-model="statusFilter">
                        <option value="">Alle</option>
                        <option value="0">Wartend</option>
                        <option value="1">Bestellt</option>
                        <option value="2">Geliefert</option>
                        <option value="3">Sonstige</option>
                    </select>

                    <app-loading v-if="loading"></app-loading>
                    <div v-else-if="filtered.length === 0" class="empty-state">
                        <i class="bi bi-inbox"></i>
                        <p>Keine Bestellungen gefunden</p>
                    </div>
                    <div v-else class="sidebar-list list-group">
                        <div v-for="b in filtered" :key="b.id" class="list-group-item"
                             :class="{ active: selected && selected.id === b.id }" @click="loadItem(b.id)">
                            <div class="d-flex justify-content-between">
                                <span class="fw-500">{{ b.lieferant_name }}</span>
                                <span class="badge" :class="'status-badge-' + b.status">{{ statusLabel(b.status) }}</span>
                            </div>
                            <small class="text-muted d-block">Ziel: {{ b.datum_ziel }}</small>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div v-if="!selected" class="empty-state form-card">
                        <i class="bi bi-cart"></i>
                        <p>Bestellung auswählen, oder eine neue anlegen</p>
                    </div>

                    <div v-else class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3>{{ selected.id ? (selected.lieferant_name || 'Bestellung') : 'Neue Bestellung' }}</h3>
                            <div class="d-flex gap-2">
                                <a v-if="selected.id && selected.lieferant_kontakt && selected.lieferant_kontakt.email" class="btn btn-sm btn-outline-primary" :href="mailtoHref">
                                    <i class="bi bi-envelope"></i> Per E-Mail bestellen
                                </a>
                                <button v-if="selected.id && perms.can_delete" class="btn btn-sm btn-outline-danger" @click="deleteItem">
                                    <i class="bi bi-trash2"></i> Löschen
                                </button>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label">Lieferant</label>
                                <div v-if="selected.lieferant_id" class="d-flex align-items-center gap-2 mb-2">
                                    <span class="form-control-plaintext flex-grow-1 border rounded px-2 py-1 bg-light">{{ selected.lieferant_name }}</span>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="lieferantQuery = ''; lieferantResults = []; pickingLieferant = true">Ändern</button>
                                </div>
                                <div v-if="pickingLieferant || !selected.lieferant_id" class="search-box">
                                    <i class="bi bi-search"></i>
                                    <input type="text" class="form-control" placeholder="Lieferant suchen..." v-model="lieferantQuery">
                                </div>
                                <div v-if="(pickingLieferant || !selected.lieferant_id) && lieferantResults.length > 0" class="besitzer-results list-group">
                                    <div v-for="r in lieferantResults" :key="r.id" class="list-group-item" @click="pickLieferant(r)">
                                        <div class="fw-500">{{ r.name }}</div>
                                        <small class="text-muted">{{ r.ort }}</small>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Ziel</label>
                                <input type="date" class="form-control" v-model="selected.datum_ziel">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Bestellart</label>
                                <select class="form-select" v-model="selected.bestellart">
                                    <option value="Außendienst">Außendienst</option>
                                    <option value="Telefon">Telefon</option>
                                    <option value="email">E-Mail</option>
                                    <option value="online">Online</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Status</label>
                                <select class="form-select" v-model.number="selected.status" :disabled="!selected.id">
                                    <option :value="0">wartet</option>
                                    <option :value="1">bestellt</option>
                                    <option :value="2">geliefert</option>
                                    <option :value="3">anderer</option>
                                </select>
                            </div>

                            <div v-if="selected.id && selected.status >= 1" class="col-12">
                                <small class="text-muted">Bestellt am {{ selected.datum_bestellt }} von [{{ selected.bestellt_durch }}]</small>
                            </div>

                            <div class="col-12">
                                <label class="form-label">Bemerkung</label>
                                <input type="text" class="form-control" v-model="selected.bemerkung" maxlength="255">
                            </div>

                            <div class="col-12">
                                <label class="form-label">Bestelltext</label>
                                <textarea class="form-control" rows="8" v-model="selected.bestelltext"></textarea>
                            </div>

                            <template v-if="selected.id && selected.lieferant_id && selected.status < 1">
                                <div class="col-12"><hr><h6>Schnell hinzufügen (von {{ selected.lieferant_name }})</h6></div>
                                <div class="col-md-3" v-for="typ in katalogTypen" :key="typ.key">
                                    <label class="form-label small">{{ typ.label }}</label>
                                    <select class="form-select form-select-sm" @change="quickAdd(typ.key, $event)">
                                        <option value="">wählen...</option>
                                        <option v-for="art in (katalog[typ.key] || [])" :key="art.id" :value="art.id">{{ art.bezeichnung }}</option>
                                    </select>
                                </div>
                            </template>

                            <div v-if="!selected.id" class="col-12 form-check">
                                <input class="form-check-input" type="checkbox" id="erledigt" v-model="erledigtFlag">
                                <label class="form-check-label" for="erledigt">als bestellt/erledigt vermerken</label>
                            </div>
                        </div>

                        <div class="d-flex gap-2 pt-3">
                            <button v-if="!selected.id" type="button" class="btn btn-primary" :disabled="saving || !selected.lieferant_id" @click="createItem">
                                <i class="bi bi-check-lg"></i> Anlegen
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
        // Deep-Link von der Startseite (Dashboard-Kachel "Bestellungen"), analog
        // zu INITIAL_BESITZER_ID in karteikarte.php.
        const INITIAL_BESTELLUNG_ID = <?php echo json_encode($_GET['bestellung_id'] ?? null); ?>;
        const KATALOG_TYPEN = [
            { key: 'impfung', label: 'Impfstoffe' },
            { key: 'medikament', label: 'Medikamente' },
            { key: 'verbrauchsmaterial', label: 'Verbrauchsmaterial' },
            { key: 'futter', label: 'Futter' },
        ];
        const STATUS_LABELS = { 0: 'wartet', 1: 'bestellt', 2: 'geliefert', 3: 'anderer' };

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    perms: PERMS,
                    katalogTypen: KATALOG_TYPEN,
                    list: [],
                    selected: null,
                    katalog: {},
                    erledigtFlag: false,
                    lieferantQuery: '',
                    lieferantResults: [],
                    pickingLieferant: false,
                    searchTimer: null,
                    statusFilter: '0',
                    loading: false,
                    saving: false,
                    message: null,
                };
            },
            computed: {
                filtered() {
                    if (this.statusFilter === '') return this.list;
                    return this.list.filter(b => String(b.status) === this.statusFilter);
                },
                mailtoHref() {
                    if (!this.selected || !this.selected.lieferant_kontakt) return '#';
                    const email = this.selected.lieferant_kontakt.email;
                    if (!email) return '#';
                    const body = encodeURIComponent(
                        `Kundennummer: ${this.selected.lieferant_kontakt.kundennummer || '-'}\n\nBESTELLUNG\n\n${this.selected.bestelltext}`
                    );
                    return `mailto:${email}?subject=${encodeURIComponent('Bestellung')}&body=${body}`;
                }
            },
            watch: {
                lieferantQuery() {
                    clearTimeout(this.searchTimer);
                    this.searchTimer = setTimeout(() => this.doLieferantSearch(), 300);
                }
            },
            methods: {
                statusLabel(s) { return STATUS_LABELS[s] || s; },
                todayIso() { return new Date().toISOString().slice(0, 10); },
                async loadList() {
                    this.loading = true;
                    try {
                        const res = await this.apiFetch('./bestellung-api.php?action=bestellung/list');
                        this.list = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                async loadItem(id) {
                    this.pickingLieferant = false;
                    this.erledigtFlag = false;
                    try {
                        const res = await this.apiFetch(`./bestellung-api.php?action=bestellung/get/${id}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.selected = data;
                        this.katalog = {};
                        if (data.lieferant_id && data.status < 1) await this.loadKatalog();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async loadKatalog() {
                    for (const typ of this.katalogTypen) {
                        try {
                            const res = await this.apiFetch(`./bestellung-api.php?action=bestellung/katalog/${this.selected.id}&typ=${typ.key}`);
                            this.katalog[typ.key] = await res.json();
                        } catch (error) {
                            this.showMessage(error.message, 'danger');
                        }
                    }
                },
                newItem() {
                    this.pickingLieferant = true;
                    this.lieferantQuery = '';
                    this.lieferantResults = [];
                    this.erledigtFlag = false;
                    this.katalog = {};
                    this.selected = { id: null, lieferant_id: null, lieferant_name: '', datum_ziel: this.todayIso(), bestellart: 'Telefon', status: 0, bemerkung: '', bestelltext: '' };
                },
                async doLieferantSearch() {
                    const q = this.lieferantQuery.trim();
                    if (q.length < 2) { this.lieferantResults = []; return; }
                    try {
                        const res = await this.apiFetch(`../stamm/lieferant-api.php?action=lieferant/list`);
                        const all = await res.json();
                        this.lieferantResults = all.filter(l => l.name.toLowerCase().includes(q.toLowerCase())).slice(0, 20);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                pickLieferant(r) {
                    this.selected.lieferant_id = r.id;
                    this.selected.lieferant_name = r.name;
                    this.pickingLieferant = false;
                    this.lieferantQuery = '';
                    this.lieferantResults = [];
                    if (this.selected.id) this.loadKatalog();
                },
                async quickAdd(typ, event) {
                    const itemId = event.target.value;
                    if (!itemId) return;
                    event.target.value = '';
                    try {
                        const res = await this.apiFetch(`./bestellung-api.php?action=bestellung/quick_add/${this.selected.id}`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ typ, item_id: itemId }),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Hinzufügen');
                        this.selected.bestelltext = data.bestelltext;
                        this.showMessage('Zur Bestellung hinzugefügt', 'success');
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async createItem() {
                    this.saving = true;
                    try {
                        const res = await this.apiFetch('./bestellung-api.php?action=bestellung/create', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ ...this.selected, erledigt: this.erledigtFlag }),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Anlegen');
                        this.showMessage('Bestellung angelegt', 'success');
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
                        const res = await this.apiFetch(`./bestellung-api.php?action=bestellung/update/${this.selected.id}`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ ...this.selected, erledigt: this.erledigtFlag }),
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
                    if (!await this.confirmText('Diese Bestellung wirklich löschen?', 'Löschen')) return;
                    try {
                        const res = await this.apiFetch(`./bestellung-api.php?action=bestellung/delete/${this.selected.id}`, { method: 'DELETE' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Löschen');
                        this.showMessage('Bestellung gelöscht', 'success');
                        this.selected = null;
                        await this.loadList();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                }
            },
            async mounted() {
                await this.loadList();
                if (INITIAL_BESTELLUNG_ID) {
                    await this.loadItem(INITIAL_BESTELLUNG_ID);
                }
            }
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
