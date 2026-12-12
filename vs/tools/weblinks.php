<?php
/*
 *      weblinks.php
 *      Weblink-Launcher (Liste + Öffnen), analog zu
 *      tools/showlink.php - reiner Browser/Launcher fuer die Links, die
 *      unter Stammdaten ("Zentrale Verwaltung" -> Weblinks, siehe
 *      stamm.php?module=wwwlink) gepflegt werden. Kein eigenes
 *      API-File - nutzt stamm/zentral-api.php rein lesend
 *      (action=wwwlink/list), da vs_wwwlink dort bereits als Modul
 *      registriert ist.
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
    <title>Weblinks - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <style>
        .weblink-iframe { width: 100%; height: calc(100vh - 280px); min-height: 400px; border: 1px solid #dee2e6; border-radius: 0.375rem; }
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
                    <i class="bi bi-link-45deg"></i> Weblinks
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="row g-4">
                <div class="col-lg-3">
                    <app-loading v-if="loading"></app-loading>
                    <div v-else-if="list.length === 0" class="empty-state">
                        <i class="bi bi-link-45deg"></i>
                        <p>Keine Weblinks gepflegt</p>
                    </div>
                    <div v-else class="sidebar-list list-group">
                        <div v-for="l in list" :key="l.id" class="list-group-item"
                             :class="{ active: selected && selected.id === l.id }" @click="openLink(l)">
                            <div class="fw-500">{{ l.bezeichnung }}</div>
                            <small v-if="l.gruppe" class="text-info d-block">{{ l.gruppe }}</small>
                        </div>
                    </div>
                </div>

                <div class="col-lg-9">
                    <div v-if="!selected" class="empty-state form-card">
                        <i class="bi bi-link-45deg"></i>
                        <p>Weblink auswählen</p>
                    </div>
                    <div v-else class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h3>{{ selected.bezeichnung }}</h3>
                            <a :href="selected.adresse" target="_blank" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-box-arrow-up-right"></i> In neuem Tab öffnen
                            </a>
                        </div>
                        <p v-if="selected.text" class="text-muted">{{ selected.text }}</p>
                        <iframe v-if="selected.show_iframe === '1'" :src="selected.adresse" class="weblink-iframe"></iframe>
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

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    list: [],
                    selected: null,
                    loading: false,
                    message: null,
                };
            },
            methods: {
                async loadList() {
                    this.loading = true;
                    try {
                        const res = await this.apiFetch('../stamm/zentral-api.php?action=wwwlink/list');
                        this.list = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                openLink(l) {
                    // Wie im Original (showlink.php): show_iframe='1' bettet
                    // die Zieladresse im Fenster ein, sonst neuer Tab.
                    if (l.show_iframe === '1') {
                        this.selected = l;
                    } else {
                        this.selected = l;
                        window.open(l.adresse, '_blank');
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
