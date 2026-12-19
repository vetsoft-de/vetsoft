<?php
/*
 *      admin.php
 *      Admin-Bereich (Vue3 + Bootstrap5, kein Build-Step). Neben,
 *      nicht anstelle von admin/admin.php (klassisch bleibt
 *      unveraendert). Siehe admin-api.php fuer die serverseitige
 *      Logik (Config-Editor, Demo-DB-Aktionen).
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
    <title>Einstellungen - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <style>
        .perm-group { background: #f8f9fa; border-radius: 0.375rem; padding: 0.75rem 1rem; margin-bottom: 0.75rem; }
        .menu-list-item { cursor: pointer; }
        .menu-major { background: #eef1f4; font-weight: 600; cursor: default; }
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
                    <i class="bi bi-gear"></i> Einstellungen
                    <a href="../hilfe/handbuch.html#einstellungen" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <div v-if="!perms.is_sysadmin" class="alert alert-warning">
                Dieser Bereich ist nur für Systemadministratoren zugänglich.
            </div>

            <template v-else>
                <app-alert :message="message" @close="message = null"></app-alert>

                <div v-if="status" class="toolbar d-flex flex-wrap gap-2 align-items-center justify-content-between">
                    <div><strong>Aktive Datenbank:</strong> {{ status.active_db }}</div>
                    <div class="d-flex gap-2 flex-wrap">
                        <button v-if="status.is_demo" class="btn btn-warning btn-sm" :disabled="busy" @click="resetDemo">
                            <i class="bi bi-arrow-counterclockwise"></i> Beispieldaten zurücksetzen
                        </button>
                        <button v-if="status.can_activate_demo" class="btn btn-outline-primary btn-sm" :disabled="busy" @click="activateDemo">
                            Beispieldaten-Zugang aktivieren
                        </button>
                    </div>
                </div>

                <div class="row g-4">
                    <div class="col-lg-3">
                        <div v-if="loadingMenu" class="text-center py-4"><div class="loading-spinner"></div></div>
                        <div v-else class="sidebar-list list-group">
                            <template v-for="grp in menu" :key="grp.major">
                                <div class="list-group-item menu-major">{{ grp.major }}</div>
                                <div v-for="minor in grp.minors" :key="grp.major + ':' + minor"
                                     class="list-group-item menu-list-item ps-4"
                                     :class="{ active: selectedClass === grp.major + ':' + minor }"
                                     @click="loadGroup(grp.major, minor)">
                                    {{ minor || '(allgemein)' }}
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="col-lg-9">
                        <div v-if="!selectedClass" class="empty-state form-card">
                            <i class="bi bi-sliders"></i>
                            <p>Kategorie links auswählen</p>
                        </div>
                        <div v-else class="form-card">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h5 class="mb-0">{{ selectedClass }}</h5>
                                <button class="btn btn-sm btn-outline-primary" @click="showNewForm = !showNewForm">
                                    <i class="bi bi-plus-circle"></i> Neue Variable
                                </button>
                            </div>

                            <div v-if="showNewForm" class="perm-group">
                                <div class="row g-2">
                                    <div class="col-md-4"><input class="form-control form-control-sm" placeholder="var_name" v-model="newVar.var_name"></div>
                                    <div class="col-md-4"><input class="form-control form-control-sm" placeholder="Titel" v-model="newVar.var_title"></div>
                                    <div class="col-md-4">
                                        <select class="form-select form-select-sm" v-model.number="newVar.var_type">
                                            <option :value="2">String</option>
                                            <option :value="0">Integer</option>
                                            <option :value="9">Floating Point</option>
                                            <option :value="1">Kommazahl</option>
                                            <option :value="3">Text</option>
                                            <option :value="4">HTML</option>
                                            <option :value="5">Email</option>
                                            <option :value="8">Boolean</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4"><input class="form-control form-control-sm" placeholder="Wert" v-model="newVar.var_value"></div>
                                    <div class="col-md-4"><input class="form-control form-control-sm" placeholder="Standardwert" v-model="newVar.var_default_value"></div>
                                    <div class="col-md-4"><input class="form-control form-control-sm" placeholder="Auswahlwerte (bei Boolean, z.B. nein:ja)" v-model="newVar.allowed_values"></div>
                                    <div class="col-12"><input class="form-control form-control-sm" placeholder="Beschreibung" v-model="newVar.description"></div>
                                </div>
                                <div class="mt-2 d-flex gap-2">
                                    <button class="btn btn-sm btn-primary" @click="createVar">Anlegen</button>
                                    <button class="btn btn-sm btn-secondary" @click="showNewForm = false">Abbrechen</button>
                                </div>
                            </div>

                            <div v-if="loadingVars" class="text-center py-4"><div class="loading-spinner"></div></div>
                            <div v-else-if="vars.length === 0" class="empty-state"><p>Keine Variablen in dieser Kategorie</p></div>
                            <div v-else v-for="v in vars" :key="v.id" class="perm-group">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <strong>{{ v.var_title }}</strong>
                                        <div class="text-muted small">
                                            {{ v.var_name }}<span v-if="v.description"> — {{ v.description }}</span>
                                        </div>
                                    </div>
                                    <span v-if="v.protected" class="badge bg-secondary">schreibgeschützt</span>
                                </div>
                                <div class="row g-2 align-items-center mt-2">
                                    <div class="col-md-6">
                                        <textarea v-if="v.var_type === 3 || v.var_type === 4" class="form-control" rows="3"
                                                  v-model="v.var_value" :disabled="v.protected"></textarea>
                                        <select v-else-if="v.var_type === 8" class="form-select" v-model="v.var_value" :disabled="v.protected">
                                            <option v-for="(label, idx) in boolLabels(v)" :key="idx" :value="String(idx)">{{ label }}</option>
                                        </select>
                                        <input v-else :type="[0, 1, 9].includes(v.var_type) ? 'number' : 'text'"
                                               class="form-control" v-model="v.var_value" :disabled="v.protected">
                                    </div>
                                    <div class="col-md-6 d-flex gap-2">
                                        <button class="btn btn-sm btn-primary" :disabled="v.protected || busy" @click="saveVar(v)">
                                            <i class="bi bi-check-lg"></i> Speichern
                                        </button>
                                        <button class="btn btn-sm btn-outline-secondary" :disabled="v.protected || busy" @click="resetVar(v)">
                                            Auf Standard zurücksetzen
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <script src="../node_modules/vue/dist/vue.global.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../vs_office_inc/app.js?v=<?php echo $vs_app26_js_version; ?>"></script>
    <script>
        const { createApp } = Vue;
        const PERMS = {
            is_sysadmin: <?php echo json_encode($is_sysadmin === '1'); ?>,
        };

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    perms: PERMS,
                    status: null,
                    menu: [],
                    selectedClass: '',
                    vars: [],
                    loadingMenu: false,
                    loadingVars: false,
                    busy: false,
                    showNewForm: false,
                    newVar: { var_name: '', var_title: '', var_type: 2, var_value: '', var_default_value: '', allowed_values: '', description: '' },
                    message: null,
                };
            },
            methods: {
                boolLabels(v) {
                    return (v.allowed_values || '').split(v.delimiter || ':');
                },
                async loadStatus() {
                    try {
                        const res = await this.apiFetch('./admin-api.php?action=system/status');
                        this.status = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async loadMenu() {
                    this.loadingMenu = true;
                    try {
                        const res = await this.apiFetch('./admin-api.php?action=config/menu');
                        this.menu = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loadingMenu = false;
                    }
                },
                async loadGroup(major, minor) {
                    this.selectedClass = major + ':' + minor;
                    this.newVar.menu_class = this.selectedClass;
                    this.loadingVars = true;
                    try {
                        const res = await this.apiFetch('./admin-api.php?action=config/list&menu_class=' + encodeURIComponent(this.selectedClass));
                        this.vars = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loadingVars = false;
                    }
                },
                async saveVar(v) {
                    this.busy = true;
                    try {
                        const res = await this.apiFetch(`./admin-api.php?action=config/update/${v.id}`, {
                            method: 'PUT',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ value: v.var_value }),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Speichern');
                        this.showMessage('Gespeichert: ' + v.var_title, 'success');
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.busy = false;
                    }
                },
                async resetVar(v) {
                    if (!await this.confirmText(`"${v.var_title}" auf den Standardwert zurücksetzen?`, 'Zurücksetzen')) return;
                    this.busy = true;
                    try {
                        const res = await this.apiFetch(`./admin-api.php?action=config/reset/${v.id}`, { method: 'POST' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Zurücksetzen');
                        v.var_value = data.value;
                        this.showMessage('Zurückgesetzt: ' + v.var_title, 'success');
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.busy = false;
                    }
                },
                async createVar() {
                    if (!this.newVar.var_name || !this.newVar.menu_class) {
                        this.showMessage('Name und Kategorie sind erforderlich', 'warning');
                        return;
                    }
                    this.busy = true;
                    try {
                        const res = await this.apiFetch('./admin-api.php?action=config/create', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(this.newVar),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Anlegen');
                        this.showMessage('Variable angelegt', 'success');
                        this.showNewForm = false;
                        this.newVar = { var_name: '', var_title: '', var_type: 2, var_value: '', var_default_value: '', allowed_values: '', description: '', menu_class: this.selectedClass };
                        await this.loadGroup(...this.selectedClass.split(':'));
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.busy = false;
                    }
                },
                async resetDemo() {
                    if (!await this.confirmText('Beispieldaten wirklich zurücksetzen? Alle Änderungen in der Lernversion gehen verloren.', 'Zurücksetzen')) return;
                    this.busy = true;
                    try {
                        const res = await this.apiFetch('./admin-api.php?action=demo/reset', { method: 'POST' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Zurücksetzen');
                        this.showMessage(data.message || 'Beispieldaten zurückgesetzt', 'success');
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.busy = false;
                    }
                },
                async activateDemo() {
                    if (!await this.confirmText('Beispieldaten-Zugang jetzt aktivieren? Legt eine neue Demo-Datenbank an.', 'Aktivieren', false)) return;
                    this.busy = true;
                    try {
                        const res = await this.apiFetch('./admin-api.php?action=demo/activate', { method: 'POST' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Aktivieren');
                        this.showMessage(data.message || 'Aktiviert', 'success');
                        await this.loadStatus();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.busy = false;
                    }
                },
            },
            mounted() {
                if (this.perms.is_sysadmin) {
                    this.loadStatus();
                    this.loadMenu();
                }
            }
        }).component('app-alert', App26Alert).mount('#app');
    </script>
</body>
</html>
