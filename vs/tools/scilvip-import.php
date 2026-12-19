<?php
/*
 *      scilvip-import.php
 *      scil-vIP-Ergebnis-Import mit Vue.js & Bootstrap 5.
 *      Neben, nicht anstelle von tools/scilvip_import.php (klassisch bleibt
 *      unveraendert). Nur is_sysadmin - siehe Kopfkommentar in
 *      scilvip-import-api.php.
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
    <title>scil vIP - Ergebnisse einlesen - VS-Office</title>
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
                    <i class="bi bi-clipboard2-pulse"></i> scil vIP - Ergebnisse einlesen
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
                                <input type="file" class="form-control" ref="fileInput" accept=".xml" @change="onFileChange">
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm" :disabled="!file || uploading">
                                <span v-if="uploading"><span class="loading-spinner me-2"></span>Wird eingelesen...</span>
                                <span v-else><i class="bi bi-upload"></i> Einlesen</span>
                            </button>
                        </form>
                    </div>

                    <div class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h5 class="mb-0">scil vIP Ergebnis-XML-Dateien</h5>
                            <button v-if="files.length" class="btn btn-sm btn-outline-secondary" :disabled="reloadingAll" @click="reloadAll">
                                <i class="bi bi-arrow-repeat"></i> Alle einlesen
                            </button>
                        </div>
                        <app-loading v-if="loading"></app-loading>
                        <div v-else-if="files.length === 0" class="empty-state">
                            <i class="bi bi-inbox"></i>
                            <p>Keine XML-Dateien vorhanden</p>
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
                    <div v-if="results.length === 0" class="empty-state form-card">
                        <i class="bi bi-clipboard2-pulse"></i>
                        <p>Noch kein Import-/Verteilungsprotokoll in dieser Sitzung</p>
                    </div>
                    <div v-else-if="erfolgreicheAnzahl > 0" class="d-flex justify-content-between align-items-center mb-3">
                        <div class="form-check mb-0">
                            <input type="checkbox" class="form-check-input" id="nurProbleme" v-model="nurProbleme">
                            <label class="form-check-label small" for="nurProbleme">Nur Fehler &amp; offene Zuordnungen anzeigen</label>
                        </div>
                        <span class="small text-muted">
                            {{ erfolgreicheAnzahl }} erfolgreich eingelesene Meldung(en){{ nurProbleme ? ' ausgeblendet' : '' }}
                        </span>
                    </div>
                    <div v-for="res in sichtbareResults" :key="res.filename" class="form-card mb-3">
                        <h6>Protokoll: {{ res.filename }}</h6>
                        <div class="text-wrap" v-html="res.protokoll || '(keine Meldungen)'"></div>

                        <div v-if="res.needs_assign" class="border rounded p-2 mt-2 bg-light">
                            <label class="form-label small mb-1">Patient manuell zuordnen</label>
                            <input type="text" class="form-control form-control-sm" placeholder="Patient suchen..."
                                   v-model="res.searchQuery" @input="searchPatient(res)">
                            <div v-if="res.searching" class="small text-muted mt-1">Suche...</div>
                            <div v-else-if="res.searchHits && res.searchHits.length === 0 && res.searchQuery && res.searchQuery.length >= 2" class="small text-muted mt-1">
                                Keine Treffer
                            </div>
                            <div v-else-if="res.searchHits && res.searchHits.length" class="list-group mt-1" style="max-height:160px; overflow-y:auto;">
                                <button v-for="hit in res.searchHits" :key="hit.patient_id" type="button"
                                        class="list-group-item list-group-item-action py-1 px-2 small"
                                        @click="assignPatient(res, hit.patient_id)">
                                    {{ hit.name }} [ID {{ hit.patient_id }}] ({{ hit.rasse }}) - Besitzer: {{ hit.besitzer_name }}, {{ hit.besitzer_vorname }}
                                    <span v-if="hit.wohnort">({{ hit.wohnort }})</span>
                                </button>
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
                    loading: false,
                    uploading: false,
                    reloadingAll: false,
                    results: [],
                    message: null,
                    nurProbleme: false,
                };
            },
            computed: {
                // "erfolgreich eingelesen" = kein Fehler UND keine manuelle Zuordnung mehr
                // noetig - diese Meldungen sind fuer den Nutzer nach "Alle einlesen"
                // uninteressant und lassen sich ausblenden (siehe nurProbleme).
                erfolgreicheAnzahl() {
                    return this.results.filter(r => r.ok !== false && !r.needs_assign).length;
                },
                sichtbareResults() {
                    if (!this.nurProbleme) return this.results;
                    return this.results.filter(r => r.ok === false || r.needs_assign);
                },
            },
            methods: {
                onFileChange(e) {
                    this.file = e.target.files[0] || null;
                },
                pushResult(data) {
                    data.searchQuery = '';
                    data.searchHits = [];
                    data.searching = false;
                    data.searchTimer = null;
                    this.results = this.results.filter(r => r.filename !== data.filename);
                    this.results.unshift(data);
                },
                async loadFiles() {
                    if (!this.perms.is_sysadmin) return;
                    this.loading = true;
                    try {
                        const res = await this.apiFetch('./scilvip-import-api.php?action=xml/list');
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
                        fd.append('scilvip_file', this.file);
                        const res = await this.apiFetch('./scilvip-import-api.php?action=xml/upload', { method: 'POST', body: fd });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Einlesen');
                        this.pushResult(data);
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
                        const res = await this.apiFetch('./scilvip-import-api.php?action=xml/reload', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ filename }),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim erneuten Einlesen');
                        this.pushResult(data);
                        this.showMessage('Datei erneut eingelesen', 'success');
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async reloadAll() {
                    this.reloadingAll = true;
                    try {
                        const res = await this.apiFetch('./scilvip-import-api.php?action=xml/reload_all', { method: 'POST' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Einlesen');
                        data.results.forEach(r => this.pushResult(r));
                        const s = data.summary;
                        this.showMessage(`Alle Dateien eingelesen: ${s.ok} ok, ${s.fehler} fehlerhaft (von ${s.gesamt})`,
                                s.fehler > 0 ? 'warning' : 'success');
                        // Nach "Alle einlesen" ist die Liste am vollsten - Filter direkt
                        // aktivieren, wenn es ueberhaupt etwas Erfolgreiches zum
                        // Ausblenden gibt, damit nur die klickbeduerftigen Faelle uebrig
                        // bleiben (Nutzerwunsch: kuerzere Liste zum Durchklicken).
                        if (this.erfolgreicheAnzahl > 0) this.nurProbleme = true;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.reloadingAll = false;
                    }
                },
                async deleteFile(filename) {
                    if (!await this.confirmText(`Datei "${filename}" wirklich löschen?`, 'Löschen')) return;
                    try {
                        const res = await this.apiFetch(`./scilvip-import-api.php?action=xml/delete&filename=${encodeURIComponent(filename)}`, { method: 'DELETE' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Löschen');
                        this.showMessage('Datei gelöscht', 'success');
                        await this.loadFiles();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                searchPatient(res) {
                    if (res.searchTimer) clearTimeout(res.searchTimer);
                    const wert = (res.searchQuery || '').trim();
                    if (wert.length < 2) {
                        res.searchHits = [];
                        return;
                    }
                    res.searchTimer = setTimeout(() => this.doSearchPatient(res, wert), 250);
                },
                async doSearchPatient(res, wert) {
                    res.searching = true;
                    try {
                        const r = await this.apiFetch(`./scilvip-import-api.php?action=patient/search&q=${encodeURIComponent(wert)}`);
                        res.searchHits = await r.json();
                    } catch (error) {
                        res.searchHits = [];
                    } finally {
                        res.searching = false;
                    }
                },
                async assignPatient(res, patientId) {
                    try {
                        const r = await this.apiFetch('./scilvip-import-api.php?action=xml/assign', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ filename: res.filename, patient_id: patientId }),
                        });
                        const data = await r.json();
                        if (!r.ok) throw new Error(data.error || 'Fehler bei der Zuordnung');
                        this.pushResult(data);
                        this.showMessage('Patient zugeordnet', 'success');
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
            },
            mounted() {
                this.loadFiles();
            }
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
