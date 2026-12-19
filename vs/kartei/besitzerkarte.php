<?php
/*
 *      besitzerkarte.php
 *      Besitzerkarte (Kunden-Stammdaten, vs_besitzer) mit
 *      Vue.js & Bootstrap 5, im selben Aufbau wie stamm.php und
 *      .../stamm/besitzerkarte.php (dort aber nur die Lookup-Tabellen
 *      Anrede/Titel/... - hier die eigentlichen Besitzer-Datensaetze).
 *
 *      Formular wird aus der Feldkonfiguration in kartei-config.php
 *      gerendert - dieselbe Konfiguration, die kartei-api.php nutzt.
 *      Loeschen nur, wenn der Besitzer keine Patienten mehr hat (wie
 *      a_del_besitzer in kartei.php, dort per FK ON DELETE RESTRICT
 *      erzwungen - siehe Kommentar bei besitzer/delete in kartei-api.php).
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";
include_once "kartei-config.php";

$db = new vs_db();
$db->connect();
office_login($db);
$db->close();

$fields = besitzerkarte_fields();
$groups = besitzerkarte_groups();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Besitzerkarte - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <style>
        /* Seitenspezifisch: Themenblock-Fieldsets und Statistik-Kacheln,
           nicht Teil des gemeinsamen app.css. */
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
                    <i class="bi bi-person-vcard"></i> Besitzerkarte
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
                            <input type="text" class="form-control" placeholder="Besitzer suchen (Name, Vorname oder Wohnort, mind. 2 Zeichen)..." v-model="searchQuery">
                        </div>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <button v-if="perms.can_insert" class="btn btn-sm btn-primary" @click="newItem">
                            <i class="bi bi-plus-circle"></i> Neu
                        </button>
                    </div>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-lg-3">
                    <app-loading v-if="loading"></app-loading>
                    <div v-else-if="searchQuery.trim().length < 2" class="empty-state">
                        <i class="bi bi-search"></i>
                        <p>Namen oder Wohnort eingeben, um Besitzer zu finden</p>
                    </div>
                    <div v-else-if="results.length === 0" class="empty-state">
                        <i class="bi bi-inbox"></i>
                        <p>Keine Besitzer gefunden</p>
                    </div>
                    <div v-else class="sidebar-list list-group">
                        <div v-for="r in results" :key="r.id" class="list-group-item"
                             :class="{ active: selected && selected.id === r.id }" @click="loadItem(r.id)">
                            <div class="fw-500">{{ r.name }}, {{ r.vorname }}</div>
                            <small class="text-muted d-block">{{ r.plz }} {{ r.wohnort }}</small>
                            <small class="text-muted" v-if="r.telefon_1">{{ r.telefon_1 }}</small>
                        </div>
                    </div>
                </div>

                <div class="col-lg-9">
                    <div v-if="!selected" class="empty-state form-card">
                        <i class="bi bi-person-vcard"></i>
                        <p>Besitzer suchen und auswählen, oder einen neuen anlegen</p>
                    </div>

                    <div v-else class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3>
                                <span v-if="selected.id">{{ selected.name }}, {{ selected.vorname }}</span>
                                <span v-else>Neuer Besitzer</span>
                            </h3>
                            <div class="d-flex gap-2">
                                <a v-if="selected.id" class="btn btn-sm btn-outline-primary" :href="'../rechnung/rechnung.php?besitzer_id=' + selected.id" target="_blank">
                                    <i class="bi bi-receipt"></i> Rechnungen
                                </a>
                                <button v-if="selected.id && perms.can_delete && selected.kann_loeschen" class="btn btn-sm btn-outline-danger" @click="deleteItem" title="Besitzer löschen">
                                    <i class="bi bi-trash2"></i> Löschen
                                </button>
                                <small v-else-if="selected.id && perms.can_delete" class="text-muted" title="Kann nicht gelöscht werden: es gibt noch Patienten zu diesem Besitzer">
                                    <i class="bi bi-lock"></i> Löschen
                                </small>
                            </div>
                        </div>

                        <div v-if="selected.id && stats" class="row g-3 mb-4">
                            <div class="col-md-4">
                                <div class="stat-card">
                                    <div class="stat-value">{{ stats.gesamtumsatz.toFixed(2) }} €</div>
                                    <div class="stat-label">Gesamtumsatz</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="stat-card">
                                    <div class="stat-value">{{ stats.anzahl_behandlungen }}</div>
                                    <div class="stat-label">Behandlungen</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="stat-card">
                                    <div class="stat-value">{{ stats.umsatz_pro_behandlung.toFixed(2) }} €</div>
                                    <div class="stat-label">Umsatz / Behandlung</div>
                                </div>
                            </div>
                        </div>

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
                                                <label class="form-label">{{ def.label }}<span v-if="def.required"> *</span></label>
                                                <textarea v-if="def.type === 'longtext'" class="form-control" rows="3" v-model="selected[name]"></textarea>
                                                <select v-else-if="def.type === 'select'" class="form-select" v-model="selected[name]">
                                                    <option value="">–</option>
                                                    <option v-for="opt in selectOptions(def.options)" :key="optValue(opt)" :value="optValue(opt)">{{ optLabel(opt) }}</option>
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

                        <div v-if="selected.id" class="mt-4">
                            <h5><i class="bi bi-clipboard2-pulse"></i> Patienten dieses Besitzers</h5>
                            <div v-if="patients.length === 0" class="text-muted small mb-2">Noch keine Patienten angelegt.</div>
                            <ul class="list-group mb-2">
                                <li v-for="p in patients" :key="p.id" class="list-group-item d-flex justify-content-between align-items-center">
                                    <a :href="'patientenkarte.php?id=' + p.id" target="_blank">
                                        {{ p.name }} <small class="text-muted">({{ p.tierart }}<span v-if="p.rasse">, {{ p.rasse }}</span>)</small>
                                        <span v-if="p.tot" class="badge bg-secondary ms-1">verstorben</span>
                                    </a>
                                </li>
                            </ul>
                            <a v-if="perms.can_insert" class="btn btn-sm btn-outline-primary" :href="'patientenkarte.php?new_for_besitzer=' + selected.id" target="_blank">
                                <i class="bi bi-plus-circle"></i> Neuen Patienten für diesen Besitzer anlegen
                            </a>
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
                    patients: [],
                    stats: null,
                    searchQuery: '',
                    loading: false,
                    saving: false,
                    message: null,
                    searchTimer: null,
                };
            },
            computed: {
                canSave() {
                    if (!this.selected) return false;
                    return this.selected.id ? this.perms.can_edit : this.perms.can_insert;
                }
            },
            watch: {
                searchQuery() {
                    clearTimeout(this.searchTimer);
                    this.searchTimer = setTimeout(() => this.doSearch(), 300);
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
                // Auswahllisten sind entweder flache String-Arrays (Anrede,
                // Titel, ...) oder - wenn Anzeigetext und gespeicherter Wert
                // auseinanderfallen, wie bei der Rechnungsart - eine Liste aus
                // {value, label}-Objekten.
                optValue(opt) {
                    return (opt && typeof opt === 'object') ? opt.value : opt;
                },
                optLabel(opt) {
                    return (opt && typeof opt === 'object') ? opt.label : opt;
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
                        const res = await this.apiFetch(`./kartei-api.php?action=besitzer/list&q=${encodeURIComponent(q)}`);
                        this.results = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                async loadItem(id) {
                    this.loading = true;
                    try {
                        const res = await this.apiFetch(`./kartei-api.php?action=besitzer/get/${id}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.selected = data.item;
                        this.patients = data.patients;
                        this.stats = data.stats;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                todayIso() {
                    return new Date().toISOString().slice(0, 10);
                },
                newItem() {
                    const blank = { id: null };
                    for (const [name, def] of Object.entries(this.fields)) {
                        if (def.default !== undefined) { blank[name] = def.default; continue; }
                        blank[name] = def.type === 'bool' ? false : (def.type === 'float' ? 0 : (def.type === 'date' ? this.todayIso() : ''));
                    }
                    this.selected = blank;
                    this.patients = [];
                    this.stats = null;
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
                            ? './kartei-api.php?action=besitzer/create'
                            : `./kartei-api.php?action=besitzer/update/${this.selected.id}`;
                        const res = await this.apiFetch(url, {
                            method: isNew ? 'POST' : 'PUT',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(this.selected)
                        });
                        const result = await res.json();
                        if (!res.ok) throw new Error(result.error || 'Fehler beim Speichern');
                        if (isNew) {
                            this.showMessage('Besitzer angelegt', 'success');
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
                    this.patients = [];
                    this.stats = null;
                },
                async deleteItem() {
                    if (!this.selected || !this.selected.id) return;
                    this.saving = true;
                    try {
                        const res = await this.apiFetch(`./kartei-api.php?action=besitzer/delete/${this.selected.id}`, { method: 'DELETE' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Löschen');
                        this.showMessage('Besitzer gelöscht', 'success');
                        this.cancelEdit();
                        this.doSearch();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                }
            },
            mounted() {
                this.loadLookups();
                if (INITIAL_ID) this.loadItem(INITIAL_ID);
            }
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
