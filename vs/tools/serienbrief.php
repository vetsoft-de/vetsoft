<?php
/*
 *      serienbrief.php
 *      Serienbrief-/Datenexport mit Vue.js & Bootstrap 5.
 *      Neben, nicht anstelle von tools/serienbrief.php (klassisch bleibt
 *      unveraendert). Nur is_sysadmin - siehe Kopfkommentar in
 *      serienbrief-api.php.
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
    <title>Serienbriefe - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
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
                    <i class="bi bi-envelope-paper"></i> Serienbriefe / Datenexport
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4" v-if="!perms.is_sysadmin">
            <div class="alert alert-warning">Dieses Werkzeug ist nur für Systemadministratoren zugänglich.</div>
        </div>

        <div class="container-fluid py-4" v-else>
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="row g-4">
                <div class="col-lg-4">
                    <button class="btn btn-sm btn-primary w-100 mb-2" @click="newVorlage">
                        <i class="bi bi-plus-circle"></i> Neue Vorlage
                    </button>
                    <app-loading v-if="loading"></app-loading>
                    <div v-else-if="vorlagen.length === 0" class="empty-state">
                        <i class="bi bi-inbox"></i>
                        <p>Noch keine Vorlagen angelegt</p>
                    </div>
                    <div v-else class="sidebar-list list-group">
                        <div v-for="v in vorlagen" :key="v.id" class="list-group-item" style="cursor:pointer"
                             :class="{ active: selected && selected.id === v.id }" @click="selectVorlage(v)">
                            {{ v.bezeichnung }}
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div v-if="!selected" class="empty-state form-card">
                        <i class="bi bi-envelope-paper"></i>
                        <p>Vorlage links auswählen oder eine neue anlegen</p>
                    </div>

                    <div v-else class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3>{{ selected.id ? selected.bezeichnung : 'Neue Vorlage' }}</h3>
                            <button v-if="selected.id" class="btn btn-sm btn-outline-danger" @click="deleteVorlage">
                                <i class="bi bi-trash"></i> Löschen
                            </button>
                        </div>

                        <form @submit.prevent="saveVorlage" class="mb-4">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label">Bezeichnung *</label>
                                    <input type="text" class="form-control" v-model="selected.bezeichnung" maxlength="80" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">SQL-Abfrage (nur eine lesende SELECT-Abfrage)</label>
                                    <textarea class="form-control font-monospace" rows="3" v-model="selected.sql" placeholder="select name, vorname, strasse, plz, wohnort from vs_besitzer order by name"></textarea>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Notiz/Text (informativ, wird nicht exportiert)</label>
                                    <textarea class="form-control" rows="2" v-model="selected.content"></textarea>
                                </div>
                            </div>
                            <div class="d-flex gap-2 pt-3">
                                <button type="submit" class="btn btn-primary btn-sm" :disabled="saving">
                                    <i class="bi bi-check-lg"></i> {{ selected.id ? 'Änderungen speichern' : 'Vorlage erstellen' }}
                                </button>
                            </div>
                        </form>

                        <hr>
                        <h5>Export</h5>
                        <div class="row g-3 align-items-end mb-2">
                            <div class="col-md-2">
                                <label class="form-label">Trennzeichen</label>
                                <select class="form-select" v-model="trenner">
                                    <option value=";">;</option>
                                    <option value=",">,</option>
                                    <option value=":">:</option>
                                    <option value=" ">Leerzeichen</option>
                                    <option value="#">#</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Textbegrenzer</label>
                                <select class="form-select" v-model="limiter">
                                    <option value='"'>"</option>
                                    <option value="'">'</option>
                                    <option value="">(keiner)</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <div class="form-check mt-4">
                                    <input type="checkbox" class="form-check-input" id="feldnamen" v-model="feldnamen">
                                    <label class="form-check-label" for="feldnamen">Spaltenüberschriften</label>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Dateiname</label>
                                <input type="text" class="form-control" v-model="dateiname">
                            </div>
                            <div class="col-md-2">
                                <button type="button" class="btn btn-primary w-100" :disabled="exporting || !selected.sql" @click="runExport">
                                    <span v-if="exporting"><span class="loading-spinner me-2"></span></span>
                                    <span v-else><i class="bi bi-play-circle"></i> Ausführen</span>
                                </button>
                            </div>
                        </div>

                        <div v-if="exportError" class="alert alert-danger">{{ exportError }}</div>

                        <div v-if="result">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="text-muted small">{{ result.rows.length }} Zeile(n), {{ result.columns.length }} Spalte(n)</span>
                                <button class="btn btn-sm btn-outline-secondary" @click="downloadCsv">
                                    <i class="bi bi-download"></i> Als Textdatei herunterladen
                                </button>
                            </div>
                            <div class="table-responsive" style="max-height:400px;">
                                <table class="table table-sm table-bordered">
                                    <thead>
                                        <tr><th v-for="c in result.columns" :key="c">{{ c }}</th></tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="(row, i) in result.rows" :key="i">
                                            <td v-for="(cell, j) in row" :key="j">{{ cell }}</td>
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
        const PERMS = {
            is_sysadmin: <?php echo json_encode($is_sysadmin === '1'); ?>,
        };

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    perms: PERMS,
                    vorlagen: [],
                    selected: null,
                    loading: false,
                    saving: false,
                    exporting: false,
                    exportError: null,
                    result: null,
                    trenner: ';',
                    limiter: '"',
                    feldnamen: true,
                    dateiname: 'export.txt',
                    message: null,
                };
            },
            methods: {
                async loadVorlagen() {
                    if (!this.perms.is_sysadmin) return;
                    this.loading = true;
                    try {
                        const res = await this.apiFetch('./serienbrief-api.php?action=vorlage/list');
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.vorlagen = data;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                selectVorlage(v) {
                    this.selected = { ...v };
                    this.result = null;
                    this.exportError = null;
                    this.dateiname = (v.bezeichnung || 'export').toLowerCase().replace(/\s+/g, '_') + '.txt';
                },
                newVorlage() {
                    this.selected = { id: null, bezeichnung: '', sql: '', content: '' };
                    this.result = null;
                    this.exportError = null;
                },
                async saveVorlage() {
                    this.saving = true;
                    try {
                        const isNew = !this.selected.id;
                        const url = isNew ? './serienbrief-api.php?action=vorlage/create' : `./serienbrief-api.php?action=vorlage/update/${this.selected.id}`;
                        const res = await this.apiFetch(url, {
                            method: isNew ? 'POST' : 'PUT',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(this.selected),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Speichern');
                        this.showMessage(isNew ? 'Vorlage angelegt' : 'Änderungen gespeichert', 'success');
                        await this.loadVorlagen();
                        this.selected = this.vorlagen.find(v => v.id === data.id) || this.selected;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                async deleteVorlage() {
                    if (!await this.confirmText(`Vorlage "${this.selected.bezeichnung}" wirklich löschen?`, 'Löschen')) return;
                    try {
                        const res = await this.apiFetch(`./serienbrief-api.php?action=vorlage/delete/${this.selected.id}`, { method: 'DELETE' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Löschen');
                        this.showMessage('Vorlage gelöscht', 'success');
                        this.selected = null;
                        await this.loadVorlagen();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async runExport() {
                    this.exporting = true;
                    this.exportError = null;
                    this.result = null;
                    try {
                        const res = await this.apiFetch('./serienbrief-api.php?action=export', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ sql: this.selected.sql }),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Export fehlgeschlagen');
                        this.result = data;
                    } catch (error) {
                        this.exportError = error.message;
                    } finally {
                        this.exporting = false;
                    }
                },
                downloadCsv() {
                    if (!this.result) return;
                    const q = this.limiter;
                    const wrap = (v) => q + String(v ?? '').replaceAll(q, q + q) + q;
                    const lines = [];
                    if (this.feldnamen) lines.push(this.result.columns.map(wrap).join(this.trenner));
                    for (const row of this.result.rows) {
                        lines.push(row.map(wrap).join(this.trenner));
                    }
                    const blob = new Blob([lines.join('\r\n')], { type: 'text/plain;charset=utf-8' });
                    const url = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = this.dateiname || 'export.txt';
                    a.click();
                    URL.revokeObjectURL(url);
                }
            },
            mounted() {
                this.loadVorlagen();
            }
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
