<?php
/*
 *      patientenkarte.php
 *      Patientenkarte (Patienten-Stammdaten, vs_patient)
 *      mit Vue.js & Bootstrap 5, siehe besitzerkarte.php fuer den
 *      Hintergrund (analoger Aufbau, gemeinsame Konfiguration in
 *      kartei-config.php und API in kartei-api.php).
 *
 *      Ein Patient gehoert immer zu genau einem Besitzer (vs_patient.besitzer_id,
 *      NOT NULL in der Praxis, siehe FK). Beim Neuanlegen muss deshalb zuerst
 *      ein Besitzer gesucht/gewaehlt werden. Besitzerwechsel (wie
 *      patient_neuer_besitzer() in patient_functions.php) und Foto-Upload
 *      (wie das "bild"-Feld in kartei.php a_post_edit_patient) sind Teil
 *      dieses Entwurfs - siehe kartei-api.php fuer Details.
 *      Loeschen nur, wenn der Patient keine Behandlungen mehr hat (wie
 *      a_del_patient in kartei.php, dort per FK ON DELETE RESTRICT erzwungen).
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";
include_once "kartei-config.php";

$db = new vs_db();
$db->connect();
office_login($db);
$db->close();

$fields = patientenkarte_fields();
$groups = patientenkarte_groups();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patientenkarte - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <style>
        /* Seitenspezifisch: Themenblock-Fieldsets, Statistik-Kacheln und die
           Besitzer-Info-Karte, nicht Teil des gemeinsamen app.css. */
        .field-group {
            border: 1px solid #e9ecef;
            border-radius: 0.375rem;
            padding: 1.25rem;
            margin-bottom: 1.25rem;
        }

        .field-group legend {
            font-size: 0.95rem;
            font-weight: 600;
            color: #495057;
            width: auto;
            padding: 0 0.5rem;
            margin-bottom: 0.75rem;
        }

        .field-group legend i {
            color: var(--bs-primary);
            margin-right: 0.35rem;
        }

        .stat-card {
            background: #f8f9fa;
            border-radius: 0.375rem;
            padding: 1rem;
            text-align: center;
        }

        .stat-card .stat-value {
            font-size: 1.4rem;
            font-weight: 600;
            color: var(--bs-primary);
        }

        .stat-card .stat-label {
            font-size: 0.8rem;
            color: #6c757d;
        }

        .owner-card {
            background: #f8f9fa;
            border-radius: 0.375rem;
            padding: 1rem 1.25rem;
        }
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
                    <i class="bi bi-clipboard2-pulse"></i> Patientenkarte
                    <a href="../hilfe/handbuch.html#der-kopf-der-karteikarte" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="toolbar">
                <div class="row g-2 align-items-center">
                    <div class="col-md-8">
                        <div class="search-box">
                            <i class="bi bi-search"></i>
                            <input type="text" class="form-control" placeholder="Patient oder Besitzer suchen (mind. 2 Zeichen)..." v-model="searchQuery" @focus="searchFocused = true" @blur="onSearchBlur">
                        </div>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <button v-if="perms.can_insert" class="btn btn-sm btn-primary" @click="startNew">
                            <i class="bi bi-plus-circle"></i> Neu
                        </button>
                    </div>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-lg-3">
                    <app-loading v-if="loading"></app-loading>
                    <app-recent v-else-if="recentSearch.length > 0" :items="recentSearch" @pick="pickRecentSearch" class="sidebar-list mb-2"></app-recent>
                    <div v-else-if="searchQuery.trim().length < 2" class="empty-state">
                        <i class="bi bi-search"></i>
                        <p>Patient- oder Besitzername eingeben</p>
                    </div>
                    <div v-else-if="results.length === 0" class="empty-state">
                        <i class="bi bi-inbox"></i>
                        <p>Keine Patienten gefunden</p>
                    </div>
                    <div v-else class="sidebar-list list-group">
                        <div v-for="r in results" :key="r.id" class="list-group-item"
                             :class="{ active: selected && selected.id === r.id }" @click="loadItem(r.id)">
                            <div class="fw-500">{{ r.name }} <span v-if="r.tot" class="badge bg-secondary">verstorben</span></div>
                            <small class="text-muted d-block">{{ r.tierart }}<span v-if="r.rasse">, {{ r.rasse }}</span></small>
                            <small class="text-muted">Besitzer: {{ r.besitzer_name }}, {{ r.besitzer_vorname }}</small>
                        </div>
                    </div>
                </div>

                <div class="col-lg-9">
                    <div v-if="!selected && !pickingOwner" class="empty-state form-card">
                        <i class="bi bi-clipboard2-pulse"></i>
                        <p>Patient suchen und auswählen, oder einen neuen anlegen</p>
                    </div>

                    <!-- Besitzer-Auswahl fuer neuen Patienten -->
                    <div v-else-if="pickingOwner" class="form-card">
                        <h3 class="mb-3">Neuer Patient – Besitzer wählen</h3>
                        <div class="search-box mb-3">
                            <i class="bi bi-search"></i>
                            <input type="text" class="form-control" placeholder="Besitzer suchen (Name, Vorname oder Wohnort)..." v-model="ownerQuery">
                        </div>
                        <div v-if="ownerResults.length" class="list-group">
                            <div v-for="o in ownerResults" :key="o.id" class="list-group-item list-group-item-action" style="cursor:pointer" @click="chooseOwner(o)">
                                {{ o.name }}, {{ o.vorname }} <small class="text-muted">– {{ o.plz }} {{ o.wohnort }}</small>
                            </div>
                        </div>
                        <div class="mt-3">
                            <button type="button" class="btn btn-secondary btn-sm" @click="pickingOwner = false">Abbrechen</button>
                        </div>
                    </div>

                    <!-- Besitzer-Auswahl fuer Besitzerwechsel eines bestehenden Patienten -->
                    <div v-else-if="wechselMode" class="form-card">
                        <h3 class="mb-3">Besitzerwechsel – neuen Besitzer wählen</h3>
                        <div class="search-box mb-3">
                            <i class="bi bi-search"></i>
                            <input type="text" class="form-control" placeholder="Besitzer suchen (Name, Vorname oder Wohnort)..." v-model="ownerQuery">
                        </div>
                        <div v-if="ownerResults.length" class="list-group">
                            <div v-for="o in ownerResults" :key="o.id" class="list-group-item list-group-item-action" style="cursor:pointer" @click="doBesitzerwechsel(o)">
                                {{ o.name }}, {{ o.vorname }} <small class="text-muted">– {{ o.plz }} {{ o.wohnort }}</small>
                            </div>
                        </div>
                        <div class="mt-3">
                            <button type="button" class="btn btn-secondary btn-sm" @click="wechselMode = false">Abbrechen</button>
                        </div>
                    </div>

                    <div v-else class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3>
                                <span v-if="selected.id">{{ selected.name }}</span>
                                <span v-else>Neuer Patient <small class="text-muted fs-6">für {{ ownerForNew.name }}, {{ ownerForNew.vorname }}</small></span>
                            </h3>
                            <button v-if="selected.id && perms.can_delete && selected.kann_loeschen" class="btn btn-sm btn-outline-danger" @click="deleteItem" title="Patient löschen">
                                <i class="bi bi-trash2"></i> Löschen
                            </button>
                            <small v-else-if="selected.id && perms.can_delete" class="text-muted" title="Kann nicht gelöscht werden: es gibt noch Behandlungen zu diesem Patienten">
                                <i class="bi bi-lock"></i> Löschen
                            </small>
                        </div>

                        <div v-if="selected.id" class="mb-4 d-flex align-items-center gap-3 flex-wrap">
                            <img v-if="selected.has_foto" :src="fotoUrl()" alt="Foto" style="width:96px;height:96px;object-fit:cover;border-radius:0.375rem;">
                            <div v-else class="d-flex align-items-center justify-content-center text-muted bg-light" style="width:96px;height:96px;border-radius:0.375rem;">
                                <i class="bi bi-camera fs-3"></i>
                            </div>
                            <div v-if="perms.can_edit" class="d-flex align-items-center gap-2 flex-wrap mw-100">
                                <input type="file" class="form-control form-control-sm" accept="image/*" @change="onFotoChange" style="width:auto;max-width:100%">
                                <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="!fotoFile" @click="uploadFoto">Foto hochladen</button>
                                <button v-if="selected.has_foto" type="button" class="btn btn-sm btn-outline-danger" @click="deleteFoto">
                                    <i class="bi bi-trash2"></i>
                                </button>
                            </div>
                        </div>

                        <div v-if="besitzer" class="owner-card mb-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div>
                                <i class="bi bi-person-vcard"></i>
                                <strong>{{ besitzer.name }}, {{ besitzer.vorname }}</strong>
                                <span class="text-muted"> – {{ besitzer.strasse }}, {{ besitzer.plz }} {{ besitzer.wohnort }}</span>
                                <span class="text-muted" v-if="besitzer.telefon_1"> · Tel. {{ besitzer.telefon_1 }}</span>
                            </div>
                            <div class="d-flex gap-2">
                                <button v-if="perms.can_edit" class="btn btn-sm btn-outline-secondary" @click="startWechsel" title="Diesen Patienten einem anderen Besitzer zuordnen">
                                    <i class="bi bi-arrow-left-right"></i> Besitzerwechsel
                                </button>
                                <a class="btn btn-sm btn-outline-primary" :href="'besitzerkarte.php?id=' + besitzer.id" target="_blank">
                                    <i class="bi bi-box-arrow-up-right"></i> Zur Besitzerkarte
                                </a>
                            </div>
                        </div>

                        <div v-if="selected.id && stats" class="row g-3 mb-4">
                            <div class="col-md-4">
                                <div class="stat-card">
                                    <div class="stat-value">{{ stats.umsatz_letztes_jahr.toFixed(2) }} €</div>
                                    <div class="stat-label">Umsatz letztes Jahr</div>
                                </div>
                            </div>
                        </div>

                        <section v-if="selected.id" id="gewichtskurve" class="mb-4">
                            <h5><i class="bi bi-activity"></i> Gewichtshistorie</h5>
                            <p v-if="gewichtshistorie.length === 0" class="text-muted small">
                                Noch keine Gewichte bei Behandlungen erfasst.
                            </p>
                            <template v-else>
                                <div class="border rounded p-2 mb-3">
                                    <svg viewBox="0 0 800 260" class="w-100" role="img" aria-label="Gewichtskurve">
                                        <line x1="52" y1="20" x2="52" y2="224" stroke="#adb5bd"></line>
                                        <line x1="52" y1="224" x2="780" y2="224" stroke="#adb5bd"></line>
                                        <text x="45" y="28" text-anchor="end" class="small">{{ gewichtChart.max.toFixed(1) }} kg</text>
                                        <text x="45" y="224" text-anchor="end" class="small">{{ gewichtChart.min.toFixed(1) }} kg</text>
                                        <polyline v-if="gewichtChart.points.length > 1"
                                                  :points="gewichtChart.points.map(p => `${p.x},${p.y}`).join(' ')"
                                                  fill="none" stroke="var(--bs-primary)" stroke-width="3"></polyline>
                                        <g v-for="(p, index) in gewichtChart.points" :key="index">
                                            <circle :cx="p.x" :cy="p.y" r="5" fill="var(--bs-primary)">
                                                <title>{{ p.datumText }}: {{ p.gewicht.toFixed(2) }} kg</title>
                                            </circle>
                                            <text v-if="index === 0 || index === gewichtChart.points.length - 1"
                                                  :x="p.x" y="248" text-anchor="middle" class="small">{{ p.datumText }}</text>
                                        </g>
                                    </svg>
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-sm">
                                        <thead><tr><th>Datum</th><th>Gewicht</th></tr></thead>
                                        <tbody>
                                            <tr v-for="(g, index) in [...gewichtshistorie].reverse()" :key="index">
                                                <td>{{ formatDatum(g.datum) }}</td>
                                                <td>{{ Number(g.gewicht).toFixed(2) }} kg</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </template>
                        </section>

                        <form @submit.prevent="saveItem">
                            <fieldset class="field-group" v-for="(icon, groupName) in groups" :key="groupName">
                                <legend><i :class="icon"></i>{{ groupName }}</legend>
                                <div class="row g-3">
                                    <template v-for="(def, name) in fieldsByGroup(groupName)" :key="name">
                                        <div :class="def.type === 'longtext' ? 'col-12' : 'col-md-4'">
                                            <template v-if="def.type === 'bool'">
                                                <div class="form-check mt-4">
                                                    <input type="checkbox" class="form-check-input" :id="'f_' + name" v-model="selected[name]">
                                                    <label class="form-check-label" :for="'f_' + name">{{ def.label }}</label>
                                                </div>
                                            </template>
                                            <template v-else>
                                                <label class="form-label">{{ name === 'gewicht' ? 'Aktuelles Gewicht (kg)' : def.label }}<span v-if="def.required"> *</span></label>
                                                <textarea v-if="def.type === 'longtext'" class="form-control" rows="3" v-model="selected[name]"></textarea>
                                                <input v-else-if="name === 'gewicht'" type="number" step="0.01" class="form-control" :value="selected[name] || ''" readonly>
                                                <select v-else-if="name === 'rasse'" class="form-select" v-model="selected[name]">
                                                    <option value="">–</option>
                                                    <option v-for="r in rasseOptions" :key="r" :value="r">{{ r }}</option>
                                                </select>
                                                <select v-else-if="def.type === 'select'" class="form-select" v-model="selected[name]"
                                                        @change="name === 'tierart' ? onTierartChange() : null">
                                                    <option value="">–</option>
                                                    <option v-for="opt in selectOptions(def.options)" :key="opt" :value="opt">{{ opt }}</option>
                                                </select>
                                                <input v-else-if="def.type === 'date'" type="date" class="form-control" v-model="selected[name]">
                                                <input v-else-if="def.type === 'float'" type="number" step="0.01" class="form-control" v-model.number="selected[name]">
                                                <input v-else type="text" class="form-control" v-model="selected[name]" :maxlength="def.maxlength" :required="def.required">
                                            </template>
                                        </div>
                                    </template>
                                </div>
                            </fieldset>

                            <div class="d-flex gap-2 pt-2">
                                <button type="submit" class="btn btn-primary" :disabled="saving || !canSave">
                                    <span v-if="saving"><span class="loading-spinner me-2"></span>Wird gespeichert...</span>
                                    <span v-else><i class="bi bi-check-lg"></i> {{ selected.id ? 'Änderungen speichern' : 'Anlegen' }}</span>
                                </button>
                                <button type="button" class="btn btn-secondary" @click="cancelEdit">Abbrechen</button>
                            </div>
                        </form>

                        <div v-if="selected.id && impfungen.length" class="mt-4">
                            <h5><i class="bi bi-eyedropper"></i> Impfungen</h5>
                            <div class="table-responsive">
                                <table class="table table-sm">
                                    <thead><tr><th>Datum</th><th>Text</th><th>Charge</th><th>Nachimpfung</th></tr></thead>
                                    <tbody>
                                        <tr v-for="i in impfungen" :key="i.id">
                                            <td>{{ i.datum }}</td><td>{{ i.text }}</td><td>{{ i.charge }}</td><td>{{ i.nachimpfung }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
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
        const FIELDS = <?php echo json_encode($fields, JSON_UNESCAPED_UNICODE); ?>;
        const GROUPS = <?php echo json_encode($groups, JSON_UNESCAPED_UNICODE); ?>;
        const PERMS = {
            can_insert: <?php echo json_encode($can_insert === '1'); ?>,
            can_edit: <?php echo json_encode($can_edit === '1'); ?>,
            can_delete: <?php echo json_encode($can_delete === '1'); ?>,
        };
        const INITIAL_ID = <?php echo json_encode($_GET['id'] ?? null); ?>;
        const NEW_FOR_BESITZER = <?php echo json_encode($_GET['new_for_besitzer'] ?? null); ?>;

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    fields: FIELDS,
                    groups: GROUPS,
                    perms: PERMS,
                    lookups: {},
                    results: [],
                    selected: null,
                    besitzer: null,
                    impfungen: [],
                    gewichtshistorie: [],
                    stats: null,
                    searchQuery: '',
                    searchFocused: false,
                    loading: false,
                    saving: false,
                    message: null,
                    searchTimer: null,
                    pickingOwner: false,
                    ownerQuery: '',
                    ownerResults: [],
                    ownerTimer: null,
                    ownerForNew: null,
                    wechselMode: false,
                    fotoFile: null,
                    fotoVersion: 0,
                };
            },
            computed: {
                gewichtChart() {
                    const values = this.gewichtshistorie.map(g => Number(g.gewicht)).filter(w => Number.isFinite(w) && w > 0);
                    if (!values.length) return { min: 0, max: 0, points: [] };
                    const rawMin = Math.min(...values);
                    const rawMax = Math.max(...values);
                    const padding = rawMax === rawMin ? Math.max(rawMax * 0.05, 0.5) : (rawMax - rawMin) * 0.1;
                    const min = Math.max(0, rawMin - padding);
                    const max = rawMax + padding;
                    const times = this.gewichtshistorie.map(g => new Date(g.datum + 'T00:00:00').getTime());
                    const firstTime = times[0];
                    const lastTime = times[times.length - 1];
                    const points = this.gewichtshistorie.map((g, index) => {
                        const x = lastTime === firstTime
                            ? 416
                            : 56 + ((times[index] - firstTime) / (lastTime - firstTime)) * 720;
                        const y = 220 - ((Number(g.gewicht) - min) / (max - min)) * 190;
                        return { x, y, gewicht: Number(g.gewicht), datumText: this.formatDatum(g.datum) };
                    });
                    return { min, max, points };
                },
                canSave() {
                    if (!this.selected) return false;
                    return this.selected.id ? this.perms.can_edit : this.perms.can_insert;
                },
                rasseOptions() {
                    const all = this.lookups.rasse || [];
                    const tierart = this.selected ? this.selected.tierart : '';
                    const filtered = tierart ? all.filter(r => r.tierart === tierart) : all;
                    return filtered.map(r => r.bezeichnung);
                },
                recentSearch() {
                    return this.searchFocused && !this.searchQuery.trim()
                        ? this.recentSearchGet('patientenkarte_search')
                        : [];
                }
            },
            watch: {
                searchQuery() {
                    clearTimeout(this.searchTimer);
                    this.searchTimer = setTimeout(() => this.doSearch(), 300);
                },
                ownerQuery() {
                    clearTimeout(this.ownerTimer);
                    this.ownerTimer = setTimeout(() => this.doOwnerSearch(), 300);
                }
            },
            methods: {
                fieldsByGroup(groupName) {
                    const out = {};
                    for (const [name, def] of Object.entries(this.fields)) {
                        if (def.group === groupName) out[name] = def;
                    }
                    return out;
                },
                selectOptions(key) {
                    return this.lookups[key] || [];
                },
                todayIso() {
                    return new Date().toISOString().slice(0, 10);
                },
                formatDatum(value) {
                    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
                    return m ? `${m[3]}.${m[2]}.${m[1]}` : (value || '');
                },
                // Rasse ist nach Tierart gefiltert (rasseOptions) - wird die
                // Tierart geaendert, kann die zuvor gewaehlte Rasse zu einer
                // anderen Art gehoeren und muss zurueckgesetzt werden, statt
                // unsichtbar als ungueltige Kombination gespeichert zu bleiben.
                onTierartChange() {
                    if (this.selected && this.selected.rasse && !this.rasseOptions.includes(this.selected.rasse)) {
                        this.selected.rasse = '';
                    }
                },
                async loadLookups() {
                    const res = await this.apiFetch('./kartei-api.php?action=lookups');
                    this.lookups = await res.json();
                },
                async doSearch() {
                    const q = this.searchQuery.trim();
                    if (q.length < 2) { this.results = []; return; }
                    this.loading = true;
                    try {
                        const res = await this.apiFetch(`./kartei-api.php?action=patient/list&q=${encodeURIComponent(q)}`);
                        this.results = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                onSearchBlur() {
                    this.recentSearchSave('patientenkarte_search', this.searchQuery);
                    this.searchFocused = false;
                },
                pickRecentSearch(v) {
                    clearTimeout(this.searchTimer);
                    this.searchQuery = v;
                    this.searchFocused = false;
                    this.doSearch();
                },
                async doOwnerSearch() {
                    const q = this.ownerQuery.trim();
                    if (q.length < 2) { this.ownerResults = []; return; }
                    try {
                        const res = await this.apiFetch(`./kartei-api.php?action=besitzer/list&q=${encodeURIComponent(q)}`);
                        this.ownerResults = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async loadItem(id) {
                    this.loading = true;
                    this.pickingOwner = false;
                    this.wechselMode = false;
                    this.fotoFile = null;
                    try {
                        const res = await this.apiFetch(`./kartei-api.php?action=patient/get/${id}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.selected = data.item;
                        this.besitzer = data.besitzer;
                        this.impfungen = data.impfungen;
                        this.gewichtshistorie = data.gewichtshistorie || [];
                        this.stats = data.stats;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                startNew() {
                    this.selected = null;
                    this.besitzer = null;
                    this.pickingOwner = true;
                    this.wechselMode = false;
                    this.ownerQuery = '';
                    this.ownerResults = [];
                },
                async chooseOwner(owner) {
                    this.ownerForNew = owner;
                    this.pickingOwner = false;
                    const blank = { id: null, besitzer_id: owner.id };
                    for (const [name, def] of Object.entries(this.fields)) {
                        if (def.default !== undefined) { blank[name] = def.default; continue; }
                        blank[name] = def.type === 'bool' ? false : (def.type === 'float' ? 0 : (def.type === 'date' ? this.todayIso() : ''));
                    }
                    this.selected = blank;
                    this.selected.gewicht = null;
                    this.impfungen = [];
                    this.gewichtshistorie = [];
                    this.stats = null;
                    this.besitzer = null;
                },
                async saveItem() {
                    const missing = Object.entries(this.fields).some(
                        ([name, def]) => def.required && String(this.selected[name] ?? '').trim() === ''
                    );
                    if (missing) {
                        this.showMessage('Bitte alle Pflichtfelder ausfüllen', 'warning');
                        return;
                    }
                    this.saving = true;
                    try {
                        const isNew = !this.selected.id;
                        const url = isNew
                            ? './kartei-api.php?action=patient/create'
                            : `./kartei-api.php?action=patient/update/${this.selected.id}`;
                        const res = await this.apiFetch(url, {
                            method: isNew ? 'POST' : 'PUT',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(this.selected)
                        });
                        const result = await res.json();
                        if (!res.ok) throw new Error(result.error || 'Fehler beim Speichern');
                        if (isNew) {
                            this.showMessage('Patient angelegt', 'success');
                            await this.loadItem(result.id);
                        } else {
                            this.showMessage('Änderungen gespeichert', 'success');
                            await this.loadItem(this.selected.id);
                        }
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                cancelEdit() {
                    this.selected = null;
                    this.besitzer = null;
                    this.impfungen = [];
                    this.gewichtshistorie = [];
                    this.stats = null;
                    this.pickingOwner = false;
                },
                async deleteItem() {
                    if (!this.selected || !this.selected.id) return;
                    this.saving = true;
                    try {
                        const res = await this.apiFetch(`./kartei-api.php?action=patient/delete/${this.selected.id}`, { method: 'DELETE' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Löschen');
                        this.showMessage('Patient gelöscht', 'success');
                        this.cancelEdit();
                        this.doSearch();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                fotoUrl() {
                    return `./kartei-api.php?action=patient/foto/${this.selected.id}&v=${this.fotoVersion}`;
                },
                onFotoChange(e) {
                    this.fotoFile = e.target.files[0] || null;
                },
                async uploadFoto() {
                    if (!this.fotoFile || !this.selected) return;
                    this.saving = true;
                    try {
                        const fd = new FormData();
                        fd.append('foto', this.fotoFile);
                        const res = await this.apiFetch(`./kartei-api.php?action=patient/foto/${this.selected.id}`, { method: 'POST', body: fd });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Hochladen');
                        this.selected.has_foto = true;
                        this.fotoFile = null;
                        this.fotoVersion++;
                        this.showMessage('Foto hochgeladen', 'success');
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                async deleteFoto() {
                    if (!this.selected) return;
                    this.saving = true;
                    try {
                        const res = await this.apiFetch(`./kartei-api.php?action=patient/foto/${this.selected.id}`, { method: 'DELETE' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Löschen');
                        this.selected.has_foto = false;
                        this.fotoVersion++;
                        this.showMessage('Foto gelöscht', 'success');
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                startWechsel() {
                    this.wechselMode = true;
                    this.ownerQuery = '';
                    this.ownerResults = [];
                },
                async doBesitzerwechsel(owner) {
                    if (!this.selected) return;
                    this.saving = true;
                    try {
                        const res = await this.apiFetch(`./kartei-api.php?action=patient/besitzerwechsel/${this.selected.id}`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ besitzer_id_neu: owner.id }),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Besitzerwechsel');
                        this.showMessage('Besitzerwechsel durchgeführt', 'success');
                        this.wechselMode = false;
                        await this.loadItem(this.selected.id);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                }
            },
            async mounted() {
                await this.loadLookups();
                if (INITIAL_ID) {
                    await this.loadItem(INITIAL_ID);
                    if (window.location.hash === '#gewichtskurve') {
                        await this.$nextTick();
                        document.getElementById('gewichtskurve')?.scrollIntoView();
                    }
                } else if (NEW_FOR_BESITZER) {
                    this.loading = true;
                    try {
                        const res = await this.apiFetch(`./kartei-api.php?action=besitzer/get/${NEW_FOR_BESITZER}`);
                        const data = await res.json();
                        if (res.ok) this.chooseOwner(data.item);
                    } finally {
                        this.loading = false;
                    }
                }
            }
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).component('app-recent', App26RecentSearches).mount('#app');
    </script>
</body>
</html>
