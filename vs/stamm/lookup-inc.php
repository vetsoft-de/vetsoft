<?php
/*
 *      lookup-inc.php
 *      Gemeinsame Seite fuer die Lookup-Tabellen-Verwaltung von
 *      Besitzerkarte, Karteikarte und Patientenkarte - vorher in
 *      besitzerkarte.php/karteikarte.php/patientenkarte.php
 *      wortgleich dupliziert (nur Titel/Icon/Modul-Konfiguration
 *      unterschieden sich). Der aufrufende Wrapper setzt $vs_lookup_title,
 *      $vs_lookup_icon und $modules vor dem Include.
 *
 *      Formular und Modul-Tabs werden dynamisch aus der Modul-/Feld-
 *      konfiguration gerendert - derselben Konfiguration, die
 *      zentral-api.php als Whitelist fuer Tabellen-/Spaltennamen nutzt.
 */

// Nur ueber die Wrapper erreichbar, die vorher den Login pruefen.
if (!isset($vs_lookup_title)) { http_response_code(404); exit; }
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($vs_lookup_title); ?> - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <style>
        body {
            background-color: #f8f9fa;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
        }

        .nav-tabs {
            border-bottom: 2px solid #dee2e6;
            overflow-x: auto;
            flex-wrap: nowrap;
        }

        .nav-tabs .nav-link {
            color: #6c757d;
            border: none;
            border-bottom: 3px solid transparent;
            font-weight: 500;
            padding: 0.75rem 1rem;
            transition: all 0.2s;
            white-space: nowrap;
        }

        .nav-tabs .nav-link:hover {
            color: #0d6efd;
            border-bottom-color: #dee2e6;
        }

        .nav-tabs .nav-link.active {
            color: #0d6efd;
            border-bottom-color: #0d6efd;
            background-color: transparent;
        }

        .toolbar {
            background: white;
            padding: 1rem;
            border-radius: 0.375rem;
            box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,0.075);
            margin-bottom: 1rem;
        }

        .sidebar-list {
            height: calc(100vh - 380px);
            min-height: 260px;
            overflow-y: auto;
            background: white;
            border-radius: 0.375rem;
            box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,0.075);
        }

        .sidebar-list .list-group-item {
            border: none;
            border-left: 3px solid transparent;
            padding: 0.75rem 1rem;
            cursor: pointer;
            transition: all 0.2s;
        }

        .sidebar-list .list-group-item:hover {
            background-color: #f1f3f5;
            border-left-color: #0d6efd;
        }

        .sidebar-list .list-group-item.active {
            background-color: #e7f1ff;
            border-left-color: #0d6efd;
            color: #0d6efd;
            font-weight: 500;
        }

        .form-card {
            background: white;
            border-radius: 0.375rem;
            box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,0.075);
            padding: 2rem;
        }

        .search-box {
            position: relative;
        }

        .search-box input {
            padding-left: 2.5rem;
        }

        .search-box i {
            position: absolute;
            left: 0.75rem;
            top: 50%;
            transform: translateY(-50%);
            color: #6c757d;
        }

        .empty-state {
            text-align: center;
            padding: 3rem 1rem;
            color: #6c757d;
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            opacity: 0.5;
        }

        .loading-spinner {
            display: inline-block;
            width: 1rem;
            height: 1rem;
            border: 2px solid #dee2e6;
            border-right-color: #0d6efd;
            border-radius: 50%;
            animation: spin 0.6s linear infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        @media (max-width: 768px) {
            .form-card {
                padding: 1rem;
            }

            .sidebar-list {
                height: 300px;
                margin-bottom: 1rem;
            }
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
        <!-- Header -->
        <nav class="navbar navbar-expand-lg navbar-light bg-light border-bottom">
            <div class="container-fluid">
                <h1 class="navbar-brand mb-0">
                    <i class="bi bi-<?php echo htmlspecialchars($vs_lookup_icon); ?>"></i> <?php echo htmlspecialchars($vs_lookup_title); ?>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <!-- Module Tabs -->
            <ul class="nav nav-tabs mb-4">
                <li class="nav-item" v-for="(mod, key) in modules" :key="key">
                    <a class="nav-link" :class="{ active: activeModule === key }"
                       href="#" @click.prevent="switchModule(key)">
                        <i :class="'bi bi-' + mod.icon"></i> {{ mod.label }}
                    </a>
                </li>
            </ul>

            <!-- Alert Messages -->
            <app-alert :message="message" @close="message = null"></app-alert>

            <!-- Toolbar -->
            <div class="toolbar">
                <div class="row g-2 align-items-center">
                    <div class="col-md-6">
                        <div class="search-box">
                            <i class="bi bi-search"></i>
                            <input type="text" class="form-control" placeholder="Suchen..." v-model="searchQuery">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="d-flex gap-2 justify-content-md-end flex-wrap">
                            <button class="btn btn-sm btn-outline-secondary" @click="exportData" :disabled="items.length === 0">
                                <i class="bi bi-download"></i> CSV
                            </button>
                            <button v-if="perms.can_delete && items.length > 1" class="btn btn-sm" :class="batchMode ? 'btn-warning' : 'btn-outline-warning'" @click="toggleBatchMode">
                                <i class="bi bi-checkbox2"></i> Batch
                            </button>
                            <button v-if="batchMode && selectedCount > 0" class="btn btn-sm btn-danger" @click="batchDelete">
                                <i class="bi bi-trash"></i> {{ selectedCount }} löschen
                            </button>
                            <button v-if="perms.can_insert" class="btn btn-sm btn-success" @click="newItem">
                                <i class="bi bi-plus-circle"></i> Neu
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row g-4">
                <!-- Sidebar: Liste -->
                <div class="col-lg-3">
                    <app-loading v-if="loading"></app-loading>

                    <div v-else-if="filtered.length === 0" class="empty-state">
                        <i class="bi bi-inbox"></i>
                        <p>Keine Einträge gefunden</p>
                    </div>

                    <div v-else class="sidebar-list list-group">
                        <div
                            v-for="item in filtered"
                            :key="item.id"
                            class="list-group-item d-flex gap-2 align-items-start"
                            :class="{ active: !batchMode && selected?.id === item.id, 'bg-warning-subtle': batchMode && selectedIds.includes(item.id) }"
                        >
                            <input v-if="batchMode" type="checkbox" class="form-check-input mt-1" :checked="selectedIds.includes(item.id)" @change="toggleSelected(item.id)">
                            <div @click="selectItem(item)" class="flex-grow-1" style="cursor: pointer;">
                                <div class="fw-500">{{ item[primaryField] }}</div>
                                <small v-for="f in secondaryFields" :key="f" class="text-muted d-block">{{ currentFields[f].label }}: {{ item[f] }}</small>
                            </div>
                        </div>
                    </div>

                    <div v-if="batchMode && filtered.length > 0" class="mt-3">
                        <button class="btn btn-sm btn-outline-primary w-100" @click="selectAll">
                            <i class="bi bi-check2-all"></i> Alle auswählen
                        </button>
                    </div>
                </div>

                <!-- Main Content: Formular -->
                <div class="col-lg-9">
                    <div v-if="!selected" class="empty-state form-card">
                        <i class="bi bi-cursor-text"></i>
                        <p>Wählen Sie einen Eintrag aus oder erstellen Sie einen neuen</p>
                    </div>

                    <div v-else class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3>
                                <span v-if="selected.id">{{ selected[primaryField] }}</span>
                                <span v-else>Neuer Eintrag ({{ currentModule.label }})</span>
                            </h3>
                            <button v-if="selected.id && perms.can_delete" class="btn btn-danger btn-sm" @click="deleteItem" :disabled="saving">
                                <i class="bi bi-trash"></i> Löschen
                            </button>
                        </div>

                        <form @submit.prevent="saveItem">
                            <div class="row g-3">
                                <div v-for="(def, name) in currentFields" :key="name" :class="def.type === 'longtext' ? 'col-12' : 'col-md-6'">
                                    <label class="form-label">{{ def.label }}<span v-if="def.required"> *</span></label>

                                    <textarea v-if="def.type === 'longtext'" class="form-control" rows="3" v-model="selected[name]"></textarea>

                                    <select v-else-if="def.type === 'select'" class="form-select" v-model="selected[name]">
                                        <option v-for="(label, val) in def.options" :key="val" :value="val">{{ label }}</option>
                                    </select>

                                    <input v-else-if="def.type === 'float'" type="number" step="0.01" class="form-control" v-model.number="selected[name]">

                                    <input v-else-if="def.type === 'int'" type="number" step="1" class="form-control" v-model.number="selected[name]">

                                    <input v-else type="text" class="form-control"
                                           v-model="selected[name]" :maxlength="def.maxlength" :required="def.required">
                                </div>
                            </div>

                            <div class="d-flex gap-2 pt-4">
                                <button type="submit" class="btn btn-primary" :disabled="saving || !canSave">
                                    <span v-if="saving">
                                        <span class="loading-spinner me-2"></span>
                                        Wird gespeichert...
                                    </span>
                                    <span v-else>
                                        <i class="bi bi-check-lg"></i>
                                        {{ selected.id ? 'Änderungen speichern' : 'Erstellen' }}
                                    </span>
                                </button>
                                <button type="button" class="btn btn-secondary" @click="cancelEdit">
                                    Abbrechen
                                </button>
                            </div>
                        </form>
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
        const MODULES = <?php echo json_encode($modules, JSON_UNESCAPED_UNICODE); ?>;
        const PERMS = {
            can_insert: <?php echo json_encode($can_insert === '1'); ?>,
            can_edit: <?php echo json_encode($can_edit === '1'); ?>,
            can_delete: <?php echo json_encode($can_delete === '1'); ?>
        };

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    modules: MODULES,
                    perms: PERMS,
                    activeModule: Object.keys(MODULES)[0],
                    items: [],
                    selected: null,
                    searchQuery: '',
                    loading: false,
                    saving: false,
                    message: null,
                    batchMode: false,
                    selectedIds: [],
                };
            },
            computed: {
                currentModule() {
                    return this.modules[this.activeModule];
                },
                currentFields() {
                    return this.currentModule.fields;
                },
                primaryField() {
                    return Object.keys(this.currentFields)[0];
                },
                secondaryFields() {
                    return Object.keys(this.currentFields).slice(1);
                },
                filtered() {
                    const q = this.searchQuery.toLowerCase();
                    const pf = this.primaryField;
                    if (!q) return this.items;
                    return this.items.filter(item => String(item[pf] ?? '').toLowerCase().includes(q));
                },
                selectedCount() {
                    return this.selectedIds.length;
                },
                canSave() {
                    if (!this.selected) return false;
                    return this.selected.id ? this.perms.can_edit : this.perms.can_insert;
                }
            },
            methods: {
                switchModule(key) {
                    this.activeModule = key;
                    this.selected = null;
                    this.searchQuery = '';
                    this.batchMode = false;
                    this.selectedIds = [];
                    this.loadItems();
                },
                async loadItems() {
                    this.loading = true;
                    try {
                        const res = await this.apiFetch(`./zentral-api.php?action=${this.activeModule}/list`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.items = data;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                toggleBatchMode() {
                    this.batchMode = !this.batchMode;
                    this.selectedIds = [];
                    if (this.batchMode) this.selected = null;
                },
                toggleSelected(id) {
                    const idx = this.selectedIds.indexOf(id);
                    if (idx > -1) this.selectedIds.splice(idx, 1);
                    else this.selectedIds.push(id);
                },
                selectAll() {
                    this.selectedIds = this.filtered.map(item => item.id);
                },
                selectItem(item) {
                    if (this.batchMode) {
                        this.toggleSelected(item.id);
                        return;
                    }
                    this.selected = JSON.parse(JSON.stringify(item));
                },
                newItem() {
                    const blank = { id: null };
                    for (const [name, def] of Object.entries(this.currentFields)) {
                        blank[name] = def.default !== undefined ? def.default : (def.type === 'float' || def.type === 'int' ? 0 : '');
                    }
                    this.selected = blank;
                    this.batchMode = false;
                },
                async saveItem() {
                    const missing = Object.entries(this.currentFields).some(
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
                            ? `./zentral-api.php?action=${this.activeModule}/create`
                            : `./zentral-api.php?action=${this.activeModule}/update/${this.selected.id}`;

                        const res = await this.apiFetch(url, {
                            method: isNew ? 'POST' : 'PUT',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(this.selected)
                        });
                        const result = await res.json();
                        if (!res.ok) throw new Error(result.error || 'Fehler beim Speichern');

                        if (isNew) {
                            this.selected.id = result.id;
                            this.items.push(JSON.parse(JSON.stringify(this.selected)));
                        } else {
                            const idx = this.items.findIndex(i => i.id === this.selected.id);
                            if (idx >= 0) this.items[idx] = JSON.parse(JSON.stringify(this.selected));
                        }
                        this.showMessage(isNew ? 'Eintrag erstellt' : 'Änderungen gespeichert', 'success');
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                async deleteItem() {
                    if (!(await this.confirmDialog('Diesen Eintrag wirklich löschen?'))) return;

                    this.saving = true;
                    try {
                        const res = await this.apiFetch(
                            `./zentral-api.php?action=${this.activeModule}/delete/${this.selected.id}`,
                            { method: 'DELETE' }
                        );
                        const result = await res.json();
                        if (!res.ok) throw new Error(result.error || 'Fehler beim Löschen');

                        this.items = this.items.filter(i => i.id !== this.selected.id);
                        this.selected = null;
                        this.showMessage('Eintrag gelöscht', 'success');
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                async batchDelete() {
                    if (!(await this.confirmDialog(`${this.selectedIds.length} Einträge wirklich löschen?`))) return;

                    this.saving = true;
                    try {
                        const res = await this.apiFetch('./zentral-api.php?action=batch/delete', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ module: this.activeModule, ids: this.selectedIds })
                        });
                        const result = await res.json();
                        if (!res.ok) throw new Error(result.error || 'Fehler beim Löschen');

                        this.items = this.items.filter(i => !this.selectedIds.includes(i.id));
                        this.selectedIds = [];
                        this.batchMode = false;
                        this.showMessage(`${result.deleted} Einträge gelöscht`, 'success');
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                exportData() {
                    window.location.href = `./zentral-api.php?action=export&module=${this.activeModule}`;
                },
                cancelEdit() {
                    this.selected = null;
                    this.batchMode = false;
                    this.selectedIds = [];
                }
            },
            mounted() {
                this.loadItems();
            }
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
