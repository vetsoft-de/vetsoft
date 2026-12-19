<?php
/*
 *      roe_worklist.php
 *      Röntgen-Worklist mit Vue.js & Bootstrap 5. Neben,
 *      nicht anstelle von kartei/roe_worklist.php (klassisch bleibt
 *      unveraendert).
 *
 *      Reine Übersicht/Pflege der Aufträge - neue Einträge entstehen über
 *      den "In Röntgen-Worklist aufnehmen"-Button auf der Karteikarte
 *      (karteikarte.php, Reiter Röntgen), siehe Kopfkommentar in
 *      roe_worklist-api.php.
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";

$db = new vs_db();
$db->connect();
office_login($db, $can_insert, $can_edit, $can_delete);
$db->close();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Röntgen-Worklist - VS-Office</title>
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
                    <i class="bi bi-radioactive"></i> Röntgen-Worklist
                    <a href="../hilfe/handbuch.html#roe_worklist" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
                <button class="btn btn-sm btn-outline-secondary" @click="loadList" title="Liste neu laden">
                    <i class="bi bi-arrow-clockwise"></i> Neu laden
                </button>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="row g-4">
                <div class="col-lg-5">
                    <app-loading v-if="loading"></app-loading>
                    <div v-else-if="list.length === 0" class="empty-state">
                        <i class="bi bi-inbox"></i>
                        <p>Keine Aufträge in der Worklist</p>
                    </div>
                    <table v-else class="table table-sm table-hover">
                        <thead>
                            <tr><th>Datum</th><th>Bezeichnung</th><th>Patient</th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="w in list" :key="w.id" :class="{ 'table-active': selected && selected.id === w.id }" @click="loadItem(w.id)" style="cursor:pointer">
                                <td>{{ w.datum }}</td>
                                <td>{{ w.bezeichnung }}</td>
                                <td>{{ w.patient_name }} <small class="text-muted">({{ w.besitzer_name }}, {{ w.besitzer_vorname }})</small></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="col-lg-7">
                    <div v-if="!selected" class="empty-state form-card">
                        <i class="bi bi-radioactive"></i>
                        <p>Auftrag links auswählen</p>
                    </div>

                    <div v-else class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3>{{ selected.bezeichnung }}</h3>
                            <div class="d-flex gap-2">
                                <a class="btn btn-sm btn-outline-secondary"
                                   :href="`karteikarte.php?besitzer_id=${selected.besitzer_id}&patient_id=${selected.patient_id}&behandlung_id=${selected.behandlung_id}&tab=roentgen`"
                                   target="_blank" title="Zur Karteikarte des Patienten wechseln">
                                    <i class="bi bi-clipboard2-pulse"></i> Zur Karteikarte
                                </a>
                                <button v-if="perms.can_delete" class="btn btn-sm btn-outline-danger" @click="deleteItem">
                                    <i class="bi bi-trash"></i> Löschen
                                </button>
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-12">
                                <strong>Besitzer:</strong>
                                {{ selected.besitzer_titel }} {{ selected.besitzer_vorname }} {{ selected.besitzer_name }},
                                {{ selected.besitzer_strasse }}, {{ selected.besitzer_plz }} {{ selected.besitzer_wohnort }}
                            </div>
                            <div class="col-12">
                                <strong>Patient:</strong>
                                {{ selected.patient_name }}, {{ selected.patient_rasse }}, * {{ selected.patient_geburtstag }}, {{ selected.patient_geschlecht }}
                                <span v-if="selected.patient_ident"> (ID {{ selected.patient_ident }})</span>
                            </div>
                            <div class="col-12"><strong>Auftragsdatum:</strong> {{ selected.datum }}</div>
                        </div>

                        <form @submit.prevent="saveItem">
                            <label class="form-label">Auftragsdetails</label>
                            <textarea class="form-control" rows="6" v-model="selected.memo" :disabled="!perms.can_edit"></textarea>
                            <div class="d-flex gap-2 pt-3" v-if="perms.can_edit">
                                <button type="submit" class="btn btn-primary" :disabled="saving">
                                    <span v-if="saving"><span class="loading-spinner me-2"></span>Wird gespeichert...</span>
                                    <span v-else><i class="bi bi-check-lg"></i> Speichern</span>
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
        const PERMS = {
            can_edit: <?php echo json_encode($can_edit === '1'); ?>,
            can_delete: <?php echo json_encode($can_delete === '1'); ?>,
        };

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    perms: PERMS,
                    list: [],
                    selected: null,
                    loading: false,
                    saving: false,
                    message: null,
                };
            },
            methods: {
                async loadList() {
                    this.loading = true;
                    try {
                        const res = await this.apiFetch('./roe_worklist-api.php?action=roe_worklist/list');
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.list = data;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                async loadItem(id) {
                    try {
                        const res = await this.apiFetch(`./roe_worklist-api.php?action=roe_worklist/get/${id}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.selected = data;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async saveItem() {
                    this.saving = true;
                    try {
                        const res = await this.apiFetch(`./roe_worklist-api.php?action=roe_worklist/update/${this.selected.id}`, {
                            method: 'PUT',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ memo: this.selected.memo }),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Speichern');
                        this.showMessage('Auftragsdetails gespeichert', 'success');
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                async deleteItem() {
                    if (!await this.confirmText('Diesen Auftrag wirklich aus der Worklist löschen?', 'Löschen')) return;
                    try {
                        const res = await this.apiFetch(`./roe_worklist-api.php?action=roe_worklist/delete/${this.selected.id}`, { method: 'DELETE' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Löschen');
                        this.showMessage('Auftrag gelöscht', 'success');
                        this.selected = null;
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
