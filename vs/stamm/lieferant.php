<?php
/*
 *      lieferant.php
 *      Lieferantenverwaltung mit Vue.js & Bootstrap 5.
 *      Neben, nicht anstelle von stamm/lieferant.php (klassisch bleibt
 *      unveraendert). Formular wird aus lieferant-config.php
 *      gerendert - dieselbe Konfiguration, die lieferant-api.php
 *      nutzt.
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";
include_once "lieferant-config.php";

$db = new vs_db();
$db->connect();
office_login($db);
$db->close();

$fields = lieferant_fields();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lieferanten - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <style>
        .verwendet-card { background: #f8f9fa; border-radius: 0.375rem; padding: 0.75rem 1rem; height: 100%; }
        .verwendet-card .count { font-size: 1.3rem; font-weight: 600; }
        .verwendet-card ul { margin: 0.25rem 0 0; padding-left: 1.1rem; font-size: 0.85rem; }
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
                    <i class="bi bi-truck"></i> Lieferanten
                    <a href="../hilfe/handbuch.html#lieferanten" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="row g-4">
                <div class="col-lg-3">
                    <div class="search-box mb-2">
                        <i class="bi bi-search"></i>
                        <input type="text" class="form-control" placeholder="Suchen (Name, Ort)..." v-model="searchQuery">
                    </div>
                    <button v-if="perms.can_insert" class="btn btn-sm btn-primary w-100 mb-2" @click="newItem">
                        <i class="bi bi-plus-circle"></i> Neuer Lieferant
                    </button>

                    <app-loading v-if="loading"></app-loading>
                    <div v-else-if="filtered.length === 0" class="empty-state">
                        <i class="bi bi-inbox"></i>
                        <p>Keine Lieferanten gefunden</p>
                    </div>
                    <div v-else class="sidebar-list list-group">
                        <div v-for="l in filtered" :key="l.id" class="list-group-item"
                             :class="{ active: selected && selected.id === l.id }" @click="loadItem(l.id)">
                            <div class="fw-500">{{ l.name || '(ohne Name)' }}</div>
                            <small class="text-muted d-block">{{ l.ort }}</small>
                        </div>
                    </div>
                </div>

                <div class="col-lg-9">
                    <div v-if="!selected" class="empty-state form-card">
                        <i class="bi bi-truck"></i>
                        <p>Lieferant auswählen, oder einen neuen anlegen</p>
                    </div>

                    <div v-else class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3>
                                <span v-if="selected.id">{{ selected.name || '(ohne Name)' }}</span>
                                <span v-else>Neuer Lieferant</span>
                            </h3>
                            <button v-if="selected.id && perms.can_delete" class="btn btn-sm btn-outline-danger" @click="deleteItem">
                                <i class="bi bi-trash2"></i> Löschen
                            </button>
                        </div>

                        <form @submit.prevent="saveItem">
                            <div class="row g-3">
                                <div v-for="(def, name) in fields" :key="name" :class="def.type === 'longtext' ? 'col-12' : 'col-md-4'">
                                    <label class="form-label">{{ def.label }}<span v-if="def.required"> *</span></label>
                                    <textarea v-if="def.type === 'longtext'" class="form-control" rows="3" v-model="selected[name]"></textarea>
                                    <input v-else-if="def.type === 'float'" type="number" step="0.01" class="form-control" v-model.number="selected[name]">
                                    <input v-else type="text" class="form-control" v-model="selected[name]" :maxlength="def.maxlength" :required="def.required">
                                </div>
                            </div>

                            <div class="d-flex gap-2 pt-4">
                                <button type="submit" class="btn btn-primary" :disabled="saving">
                                    <span v-if="saving"><span class="loading-spinner me-2"></span>Wird gespeichert...</span>
                                    <span v-else><i class="bi bi-check-lg"></i> {{ selected.id ? 'Änderungen speichern' : 'Erstellen' }}</span>
                                </button>
                                <button type="button" class="btn btn-secondary" @click="cancelEdit">Abbrechen</button>
                            </div>
                        </form>

                        <div v-if="selected.id && verwendet" class="mt-4">
                            <h6>Von {{ selected.name }} bezogene Artikel</h6>
                            <div class="row g-2">
                                <div v-for="(v, key) in verwendet" :key="key" class="col-md-3 col-6">
                                    <div class="verwendet-card">
                                        <div class="text-muted" style="font-size:0.8rem;">{{ v.label }}</div>
                                        <div class="count" :class="v.count > 0 ? 'text-primary' : 'text-muted'">{{ v.count }}</div>
                                        <a v-if="v.href && v.count > 0" :href="v.href" target="_blank">öffnen →</a>
                                        <ul v-if="v.items.length">
                                            <li v-for="it in v.items" :key="it.id">
                                                <a v-if="v.module" :href="`./stamm.php?module=${v.module}`" target="_blank">{{ it.bezeichnung }}</a>
                                                <span v-else>{{ it.bezeichnung }}</span>
                                            </li>
                                        </ul>
                                        <small v-if="v.count > v.items.length" class="text-muted">... und {{ v.count - v.items.length }} weitere</small>
                                    </div>
                                </div>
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
        const PERMS = {
            can_insert: <?php echo json_encode($can_insert === '1'); ?>,
            can_edit: <?php echo json_encode($can_edit === '1'); ?>,
            can_delete: <?php echo json_encode($can_delete === '1'); ?>,
        };

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    fields: FIELDS,
                    perms: PERMS,
                    list: [],
                    selected: null,
                    verwendet: null,
                    searchQuery: '',
                    loading: false,
                    saving: false,
                    message: null,
                };
            },
            computed: {
                filtered() {
                    const q = this.searchQuery.trim().toLowerCase();
                    if (!q) return this.list;
                    return this.list.filter(l =>
                        (l.name && l.name.toLowerCase().includes(q)) ||
                        (l.ort && l.ort.toLowerCase().includes(q))
                    );
                }
            },
            methods: {
                async loadList() {
                    this.loading = true;
                    try {
                        const res = await this.apiFetch('./lieferant-api.php?action=lieferant/list');
                        this.list = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                async loadItem(id) {
                    try {
                        const res = await this.apiFetch(`./lieferant-api.php?action=lieferant/get/${id}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.selected = data.item;
                        this.verwendet = data.verwendet;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                newItem() {
                    const blank = { id: null };
                    for (const [name, def] of Object.entries(this.fields)) {
                        blank[name] = def.type === 'float' ? 0 : '';
                    }
                    this.selected = blank;
                    this.verwendet = null;
                },
                async saveItem() {
                    const missing = Object.entries(this.fields).some(
                        ([name, def]) => def.required && !String(this.selected[name] || '').trim()
                    );
                    if (missing) {
                        this.showMessage('Bitte alle Pflichtfelder ausfüllen', 'warning');
                        return;
                    }
                    this.saving = true;
                    try {
                        const isNew = !this.selected.id;
                        const url = isNew
                            ? './lieferant-api.php?action=lieferant/create'
                            : `./lieferant-api.php?action=lieferant/update/${this.selected.id}`;
                        const res = await this.apiFetch(url, {
                            method: isNew ? 'POST' : 'PUT',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(this.selected)
                        });
                        const result = await res.json();
                        if (!res.ok) throw new Error(result.error || 'Fehler beim Speichern');
                        await this.loadList();
                        if (isNew) {
                            this.showMessage('Lieferant angelegt', 'success');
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
                    this.verwendet = null;
                },
                async deleteItem() {
                    if (!await this.confirmText(`"${this.selected.name}" wirklich löschen?`, 'Löschen')) return;
                    try {
                        const res = await this.apiFetch(`./lieferant-api.php?action=lieferant/delete/${this.selected.id}`, { method: 'DELETE' });
                        const result = await res.json();
                        if (!res.ok) throw new Error(result.error || 'Fehler beim Löschen');
                        this.showMessage('Lieferant gelöscht', 'success');
                        this.cancelEdit();
                        await this.loadList();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                }
            },
            mounted() {
                this.loadList();
            }
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
