<?php
/*
 *      offene-behandlungen.php
 *      Übersicht offener Behandlungen mit Vue.js &
 *      Bootstrap 5. Neben, nicht anstelle von
 *      kartei/offene_behandlungen.php (klassisch bleibt unveraendert).
 *      Reiner Report - Abrechnen passiert per Deep-Link in
 *      rechnung/rechnung.php?besitzer_id=X (dort bereits vorhandene
 *      "Offene Behandlungen des Besitzers"-Ansicht).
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
    <title>Offene Behandlungen - VS-Office</title>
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
                    <i class="bi bi-receipt-cutoff"></i> Offene Behandlungen
                    <a href="../hilfe/handbuch.html#offene-behandlungen" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <app-loading v-if="loading"></app-loading>
            <div v-else-if="items.length === 0" class="empty-state">
                <i class="bi bi-check-circle"></i>
                <p>Keine offenen Behandlungen vorhanden</p>
            </div>
            <div v-else class="form-card">
                <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
                    <h5 class="mb-0">{{ items.length }} Besitzer mit offenen Behandlungen</h5>
                    <div class="stat-card text-end">
                        <div class="stat-value fs-5 fw-semibold text-primary">{{ gesamtsumme.toFixed(2) }} €</div>
                        <div class="stat-label">Gesamt offen</div>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle offene-liste">
                        <thead>
                            <tr>
                                <th>Besitzer</th>
                                <th>Ort</th>
                                <th>Letzter Besuch</th>
                                <th class="text-end">Anzahl</th>
                                <th class="text-end">Offen</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="i in items" :key="i.besitzer_id">
                                <td class="fw-semibold">{{ i.name }}, {{ i.vorname }}</td>
                                <td class="offene-ort">{{ i.wohnort }}</td>
                                <td><span class="d-sm-none">Letzter Besuch · </span>{{ i.letzterbesuch }}</td>
                                <td class="text-end"><span class="d-sm-none">Anzahl · </span>{{ i.anzahl }}</td>
                                <td class="text-end fw-semibold text-nowrap"><span class="d-sm-none">Offen · </span>{{ i.offen_summe.toFixed(2) }} €</td>
                                <td class="text-end">
                                    <a class="btn btn-sm btn-outline-secondary" :href="`../kartei/karteikarte.php?besitzer_id=${i.besitzer_id}`" target="_blank" title="Karteikarte öffnen">
                                        <i class="bi bi-clipboard2-pulse"></i>
                                    </a>
                                    <a class="btn btn-sm btn-outline-primary" :href="`../rechnung/rechnung.php?besitzer_id=${i.besitzer_id}`" target="_blank" title="Rechnung erstellen">
                                        <i class="bi bi-receipt"></i> Abrechnen
                                    </a>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="../node_modules/vue/dist/vue.global.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../vs_office_inc/app.js?v=<?php echo $vs_app26_js_version; ?>"></script>
    <script>
        const { createApp } = Vue;

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    items: [],
                    gesamtsumme: 0,
                    loading: false,
                    message: null,
                };
            },
            methods: {
                async loadList() {
                    this.loading = true;
                    try {
                        const res = await this.apiFetch('./offene-behandlungen-api.php?action=offene_behandlungen/list');
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.items = data.items;
                        this.gesamtsumme = data.gesamtsumme;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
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
