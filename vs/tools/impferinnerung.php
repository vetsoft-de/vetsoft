<?php
/*
 *      impferinnerung.php
 *      Impferinnerungen mit Vue.js & Bootstrap 5. Neben,
 *      nicht anstelle von tools/impferinnerung.php (klassisch bleibt
 *      unveraendert). Reiner Report+Aktion-Screen (siehe Kopfkommentar in
 *      impferinnerung-api.php) - kein Anlegen/Bearbeiten-Formular.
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
    <title>Impferinnerungen - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <style>
        .ie-preview { background: #fff; border: 1px solid #dee2e6; border-radius: 0.375rem; padding: 1.25rem; min-height: 200px; }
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
                    <i class="bi bi-bell"></i> Impferinnerungen
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="row g-4">
                <div class="col-lg-4">
                    <app-loading v-if="loading"></app-loading>
                    <div v-else-if="list.length === 0" class="empty-state">
                        <i class="bi bi-check-circle"></i>
                        <p>Keine fälligen Impferinnerungen vorhanden</p>
                    </div>
                    <div v-else class="sidebar-list list-group">
                        <div v-for="ie in list" :key="ie.id" class="list-group-item"
                             :class="{ active: selected && selected.id === ie.id }" @click="loadItem(ie.id)">
                            <div class="fw-500">{{ ie.besitzer_name }}, {{ ie.besitzer_vorname }}</div>
                            <small class="text-muted d-block">{{ ie.patient_name }} ({{ ie.patient_rasse }}) &middot; {{ ie.impfung }}</small>
                            <small class="d-block">
                                <span class="badge bg-secondary">fällig {{ ie.nachimpfung }}</span>
                                <i v-if="!ie.hat_email" class="bi bi-envelope-slash text-muted ms-1" title="Keine E-Mail-Adresse hinterlegt"></i>
                            </small>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div v-if="!selected" class="empty-state form-card">
                        <i class="bi bi-bell"></i>
                        <p>Impferinnerung auswählen</p>
                    </div>
                    <div v-else class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3>Erinnerung für {{ selected.patient_name }}</h3>
                            <div class="d-flex gap-2">
                                <a v-if="selected.email" class="btn btn-sm btn-primary" :href="mailtoHref">
                                    <i class="bi bi-envelope"></i> Per E-Mail senden
                                </a>
                                <span v-else class="text-muted small align-self-center">Keine E-Mail-Adresse hinterlegt</span>
                                <button type="button" class="btn btn-sm btn-outline-secondary" @click="print">
                                    <i class="bi bi-printer"></i> Drucken
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-success" :disabled="saving" @click="markSent">
                                    <i class="bi bi-check2"></i> Als versendet markieren
                                </button>
                            </div>
                        </div>
                        <div class="ie-preview" v-html="selected.text_html"></div>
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
                    saving: false,
                    message: null,
                };
            },
            computed: {
                mailtoHref() {
                    if (!this.selected || !this.selected.email) return '#';
                    const subject = encodeURIComponent('Impferinnerung');
                    const body = encodeURIComponent(this.selected.text_plain);
                    return `mailto:${this.selected.email}?subject=${subject}&body=${body}`;
                }
            },
            methods: {
                async loadList() {
                    this.loading = true;
                    try {
                        const res = await this.apiFetch('./impferinnerung-api.php?action=impferinnerung/list');
                        this.list = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                async loadItem(id) {
                    try {
                        const res = await this.apiFetch(`./impferinnerung-api.php?action=impferinnerung/get/${id}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.selected = data;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                print() {
                    const w = window.open('', '_blank');
                    w.document.write(`<html><head><title>Impferinnerung</title></head><body>${this.selected.text_html}</body></html>`);
                    w.document.close();
                    w.print();
                },
                async markSent() {
                    if (!await this.confirmText('Diese Impferinnerung als versendet markieren?', 'Als versendet markieren', false)) return;
                    this.saving = true;
                    try {
                        const res = await this.apiFetch(`./impferinnerung-api.php?action=impferinnerung/mark_sent/${this.selected.id}`, { method: 'POST' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Markieren');
                        this.showMessage('Als versendet markiert', 'success');
                        this.selected = null;
                        await this.loadList();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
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
