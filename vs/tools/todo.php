<?php
/*
 *      todo.php
 *      Aufgabenverwaltung mit Vue.js & Bootstrap 5.
 *      Neben, nicht anstelle von tools/todo.php (klassisch bleibt
 *      unveraendert).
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
    <title>Aufgaben - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <style>
        .memo-box { white-space: pre-wrap; font-size: 0.9rem; background: #f8f9fa; border-radius: 0.375rem; padding: 0.75rem; max-height: 260px; overflow-y: auto; }
        .prio-1 { color: #dc3545; }
        .prio-2 { color: #6c757d; }
        .prio-3 { color: #adb5bd; }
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
                    <i class="bi bi-list-check"></i> Aufgaben
                    <a href="../hilfe/handbuch.html#aufgaben" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="row g-4">
                <div class="col-lg-4">
                    <button v-if="perms.can_insert" class="btn btn-sm btn-primary w-100 mb-2" @click="newItem">
                        <i class="bi bi-plus-circle"></i> Neue Aufgabe
                    </button>
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" id="nurOffene" v-model="nurOffene">
                        <label class="form-check-label" for="nurOffene">Nur offene anzeigen</label>
                    </div>

                    <app-loading v-if="loading"></app-loading>
                    <div v-else-if="filtered.length === 0" class="empty-state">
                        <i class="bi bi-inbox"></i>
                        <p>Keine Aufgaben gefunden</p>
                    </div>
                    <div v-else class="sidebar-list list-group">
                        <div v-for="t in filtered" :key="t.id" class="list-group-item"
                             :class="{ active: selected && selected.id === t.id }" @click="loadItem(t.id)">
                            <div class="d-flex justify-content-between">
                                <span class="fw-500" :class="'prio-' + t.prioritaet">{{ t.bezeichnung || '(ohne Bezeichnung)' }}</span>
                                <i v-if="t.erledigt" class="bi bi-check-circle text-success" title="Erledigt"></i>
                            </div>
                            <small class="text-muted d-block">Ziel: {{ t.ziel }}</small>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div v-if="!selected" class="empty-state form-card">
                        <i class="bi bi-list-check"></i>
                        <p>Aufgabe auswählen, oder eine neue anlegen</p>
                    </div>

                    <div v-else class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3>{{ selected.id ? (selected.bezeichnung || '(ohne Bezeichnung)') : 'Neue Aufgabe' }}</h3>
                            <button v-if="selected.id && perms.can_delete" class="btn btn-sm btn-outline-danger" @click="deleteItem">
                                <i class="bi bi-trash2"></i> Löschen
                            </button>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Bezeichnung</label>
                                <input type="text" class="form-control" v-model="selected.bezeichnung" maxlength="30">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Ziel</label>
                                <input type="date" class="form-control" v-model="selected.ziel">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Von</label>
                                <input type="text" class="form-control" :value="selected.eingetragen_von" disabled>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Priorität</label>
                                <select class="form-select" v-model.number="selected.prioritaet">
                                    <option :value="1">Dringend</option>
                                    <option :value="2">Normal</option>
                                    <option :value="3">Gelegentlich</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Ort</label>
                                <select class="form-select" v-model="selected.ort">
                                    <option value="Praxis">Praxis</option>
                                    <option value="Bank">Bank</option>
                                    <option value="Steuerberater">Steuerberater</option>
                                    <option value="Hausbesuch">Hausbesuch</option>
                                    <option value="Sonstiger">Sonstiger</option>
                                </select>
                            </div>
                            <div class="col-md-4 d-flex align-items-end">
                                <div v-if="selected.id && selected.erledigt" class="text-success">
                                    <i class="bi bi-check-circle"></i> Erledigt am {{ selected.erledigt_am }} [{{ selected.erledigt_durch }}]
                                </div>
                                <div v-else class="form-check">
                                    <input class="form-check-input" type="checkbox" id="erledigt" v-model="erledigtFlag">
                                    <label class="form-check-label" for="erledigt">als erledigt vermerken</label>
                                </div>
                            </div>

                            <div v-if="selected.id" class="col-12">
                                <label class="form-label">Zusatz zum Ablauf</label>
                                <textarea class="form-control" rows="2" v-model="zusatz" placeholder="Wird dem Ablauf mit Zeitstempel hinzugefügt"></textarea>
                            </div>

                            <div v-if="selected.id" class="col-12">
                                <label class="form-label">Ablauf</label>
                                <div class="memo-box">{{ selected.verlauf }}</div>
                            </div>
                        </div>

                        <div class="d-flex gap-2 pt-3">
                            <button v-if="!selected.id" type="button" class="btn btn-primary" :disabled="saving" @click="createItem">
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
        // Deep-Link von der Startseite (Dashboard-Kachel "Aufgaben"), analog
        // zu INITIAL_BESITZER_ID in karteikarte.php.
        const INITIAL_TODO_ID = <?php echo json_encode($_GET['todo_id'] ?? null); ?>;

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    perms: PERMS,
                    list: [],
                    selected: null,
                    zusatz: '',
                    erledigtFlag: false,
                    nurOffene: true,
                    loading: false,
                    saving: false,
                    message: null,
                };
            },
            computed: {
                filtered() {
                    return this.nurOffene ? this.list.filter(t => !t.erledigt) : this.list;
                }
            },
            methods: {
                todayIso() {
                    return new Date().toISOString().slice(0, 10);
                },
                async loadList() {
                    this.loading = true;
                    try {
                        const res = await this.apiFetch('./todo-api.php?action=todo/list');
                        this.list = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                async loadItem(id) {
                    this.zusatz = '';
                    try {
                        const res = await this.apiFetch(`./todo-api.php?action=todo/get/${id}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.selected = data;
                        this.erledigtFlag = false;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                newItem() {
                    this.zusatz = '';
                    this.erledigtFlag = false;
                    this.selected = { id: null, bezeichnung: '', ziel: this.todayIso(), prioritaet: 2, ort: 'Praxis' };
                },
                async createItem() {
                    this.saving = true;
                    try {
                        const res = await this.apiFetch('./todo-api.php?action=todo/create', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ ...this.selected, zusatz: this.zusatz, erledigt: this.erledigtFlag }),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Anlegen');
                        this.showMessage('Aufgabe angelegt', 'success');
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
                        const res = await this.apiFetch(`./todo-api.php?action=todo/update/${this.selected.id}`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ ...this.selected, zusatz: this.zusatz, erledigt: this.erledigtFlag }),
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
                    if (!await this.confirmText('Diese Aufgabe wirklich löschen?', 'Löschen')) return;
                    try {
                        const res = await this.apiFetch(`./todo-api.php?action=todo/delete/${this.selected.id}`, { method: 'DELETE' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Löschen');
                        this.showMessage('Aufgabe gelöscht', 'success');
                        this.selected = null;
                        await this.loadList();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                }
            },
            async mounted() {
                await this.loadList();
                if (INITIAL_TODO_ID) {
                    await this.loadItem(INITIAL_TODO_ID);
                }
            }
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
