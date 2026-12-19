<?php
/*
 *      readldt.php
 *      LDT-Import mit Vue.js & Bootstrap 5. Neben, nicht
 *      anstelle von tools/readldt.php (klassisch bleibt unveraendert). Nur
 *      is_sysadmin - siehe Kopfkommentar in readldt-api.php.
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
    <title>LDT-Datei einlesen - VS-Office</title>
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
                    <i class="bi bi-file-earmark-arrow-up"></i> LDT-Datei einlesen
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4" v-if="!perms.is_sysadmin">
            <div class="alert alert-warning">Dieses Werkzeug ist nur für Systemadministratoren zugänglich.</div>
        </div>

        <div class="container-fluid py-4" v-else>
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="row g-4">
                <div class="col-lg-5">
                    <div class="form-card mb-3">
                        <h5>Importdatei auswählen</h5>
                        <form @submit.prevent="upload">
                            <div class="mb-2">
                                <input type="file" class="form-control" ref="fileInput" @change="onFileChange">
                            </div>
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input" id="teilbefund" v-model="teilbefund">
                                <label class="form-check-label" for="teilbefund">Teilbefunde auch einlesen</label>
                            </div>
                            <div class="form-check mb-2">
                                <input type="checkbox" class="form-check-input" id="ignore_error" v-model="ignoreError">
                                <label class="form-check-label" for="ignore_error">Fehler ignorieren</label>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm" :disabled="!file || uploading">
                                <span v-if="uploading"><span class="loading-spinner me-2"></span>Wird eingelesen...</span>
                                <span v-else><i class="bi bi-upload"></i> Einlesen</span>
                            </button>
                        </form>
                    </div>

                    <div class="form-card">
                        <h5>LDT-Dateien auf dem Server</h5>
                        <app-loading v-if="loading"></app-loading>
                        <div v-else-if="files.length === 0" class="empty-state">
                            <i class="bi bi-inbox"></i>
                            <p>Keine LDT-Dateien vorhanden</p>
                        </div>
                        <div v-else class="list-group">
                            <div v-for="f in files" :key="f" class="list-group-item d-flex justify-content-between align-items-center">
                                <span>{{ f }}</span>
                                <div class="d-flex gap-1">
                                    <button class="btn btn-sm btn-outline-secondary" title="Erneut einlesen" @click="reload(f)">
                                        <i class="bi bi-arrow-clockwise"></i>
                                    </button>
                                    <button class="btn btn-sm btn-outline-danger" title="Löschen" @click="deleteFile(f)">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-7">
                    <div v-if="!result" class="empty-state form-card">
                        <i class="bi bi-file-earmark-arrow-up"></i>
                        <p>Noch kein Import-/Verteilungsprotokoll in dieser Sitzung</p>
                    </div>
                    <div v-else class="form-card">
                        <h3>Protokoll: {{ result.filename }}</h3>
                        <pre class="text-wrap">{{ result.protokoll || '(keine Meldungen)' }}</pre>
                        <div v-if="result.berichte.length">
                            <h6 class="mt-3">Inhalt der Datei</h6>
                            <div v-for="(b, i) in result.berichte" :key="i" class="mb-3">
                                <div class="fw-500">{{ b.bericht_ident }}</div>
                                <table class="table table-sm">
                                    <thead><tr><th>Bezeichnung</th><th>Wert</th><th>Einheit</th><th>Indikator</th></tr></thead>
                                    <tbody>
                                        <tr v-for="(t, j) in b.tests" :key="j">
                                            <td>{{ t.bezeichnung }}</td>
                                            <td>{{ t.wert }}</td>
                                            <td>{{ t.einheit }}</td>
                                            <td>{{ t.indikator }}</td>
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
                    files: [],
                    file: null,
                    teilbefund: false,
                    ignoreError: false,
                    loading: false,
                    uploading: false,
                    result: null,
                    message: null,
                };
            },
            methods: {
                onFileChange(e) {
                    this.file = e.target.files[0] || null;
                },
                async loadFiles() {
                    if (!this.perms.is_sysadmin) return;
                    this.loading = true;
                    try {
                        const res = await this.apiFetch('./readldt-api.php?action=ldt/list');
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.files = data;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                async upload() {
                    if (!this.file) return;
                    this.uploading = true;
                    try {
                        const fd = new FormData();
                        fd.append('ldt_file', this.file);
                        fd.append('teilbefund', this.teilbefund ? '1' : '0');
                        fd.append('ignore_error', this.ignoreError ? '1' : '0');
                        const res = await this.apiFetch('./readldt-api.php?action=ldt/upload', { method: 'POST', body: fd });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Einlesen');
                        this.result = data;
                        this.file = null;
                        this.$refs.fileInput.value = '';
                        this.showMessage('Datei eingelesen', 'success');
                        await this.loadFiles();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.uploading = false;
                    }
                },
                async reload(filename) {
                    try {
                        const res = await this.apiFetch('./readldt-api.php?action=ldt/reload', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ filename, teilbefund: this.teilbefund, ignore_error: this.ignoreError }),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim erneuten Einlesen');
                        this.result = data;
                        this.showMessage('Datei erneut eingelesen', 'success');
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async deleteFile(filename) {
                    if (!await this.confirmText(`Datei "${filename}" wirklich löschen?`, 'Löschen')) return;
                    try {
                        const res = await this.apiFetch(`./readldt-api.php?action=ldt/delete&filename=${encodeURIComponent(filename)}`, { method: 'DELETE' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Löschen');
                        this.showMessage('Datei gelöscht', 'success');
                        await this.loadFiles();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                }
            },
            mounted() {
                this.loadFiles();
            }
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
