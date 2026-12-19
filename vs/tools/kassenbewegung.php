<?php
/*
 *      kassenbewegung.php
 *      Kassenbewegungen (Phase 1 des Kassenbereich-Plans,
 *      siehe Plan-Datei außerhalb des Repos). Neben,
 *      nicht anstelle von kassenbewegung.php (klassisch bleibt unveraendert).
 *      Praxisweit, nicht besitzerbezogen - kein Kunden-/Patientenkontext.
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";
include_once "kassenbewegung-config.php";

$db = new vs_db();
$db->connect();
office_login($db);
$db->close();

$fields = kassenbewegung_fields();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kassenbewegungen - VS-Office</title>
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
                    <i class="bi bi-cash-coin"></i> Kassenbewegungen
                    <a href="../hilfe/handbuch.html#kassenbewegung-kassenabrechnung" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="row g-4">
                <div class="col-lg-5">
                    <button v-if="perms.can_insert" class="btn btn-sm btn-primary w-100 mb-2" @click="newItem">
                        <i class="bi bi-plus-circle"></i> Neue Kassenbewegung
                    </button>

                    <app-loading v-if="loading"></app-loading>
                    <div v-else-if="list.length === 0" class="empty-state">
                        <i class="bi bi-inbox"></i>
                        <p>Keine Kassenbewegungen gefunden</p>
                    </div>
                    <table v-else class="table table-sm table-hover">
                        <thead>
                            <tr><th>Datum</th><th>Bewegung</th><th class="text-end">Betrag</th><th></th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="b in list" :key="b.id" :class="{ 'table-active': selected && selected.id === b.id }" @click="loadItem(b.id)" style="cursor:pointer">
                                <td>{{ b.datum }}</td>
                                <td>{{ b.bewegungsart }} <span v-if="b.storno" class="badge bg-secondary">Storno</span></td>
                                <td class="text-end">{{ b.betrag.toFixed(2) }} €</td>
                                <td><small class="text-muted">{{ b.transaction_id ? '✓ TSE' : '' }}</small></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="col-lg-7">
                    <div v-if="!selected" class="empty-state form-card">
                        <i class="bi bi-cash-coin"></i>
                        <p>Kassenbewegung auswählen, oder eine neue anlegen</p>
                    </div>

                    <div v-else class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3>{{ selected.id ? 'Kassenbewegung #' + selected.id : 'Neue Kassenbewegung' }}</h3>
                            <button v-if="selected.id && !selected.storno && perms.can_edit" class="btn btn-sm btn-outline-warning" @click="stornoItem">
                                <i class="bi bi-x-octagon"></i> Stornieren
                            </button>
                            <span v-else-if="selected.id && selected.storno" class="badge bg-secondary">Storniert</span>
                        </div>

                        <form v-if="!selected.id" @submit.prevent="saveItem">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label">Datum *</label>
                                    <input type="date" class="form-control" v-model="selected.datum" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Bewegung *</label>
                                    <select class="form-select" v-model="selected.bewegungsart" required>
                                        <option value="">–</option>
                                        <option v-for="opt in lookups.bewegungsart || []" :key="opt" :value="opt">{{ opt }}</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Betrag € *</label>
                                    <input type="number" step="0.01" min="0.01" class="form-control" v-model.number="selected.betrag" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Beschreibung</label>
                                    <textarea class="form-control" rows="3" v-model="selected.beschreibung"></textarea>
                                </div>
                            </div>
                            <div class="d-flex gap-2 pt-3">
                                <button type="submit" class="btn btn-primary" :disabled="saving">
                                    <span v-if="saving"><span class="loading-spinner me-2"></span>Wird gebucht...</span>
                                    <span v-else><i class="bi bi-check-lg"></i> Buchen</span>
                                </button>
                                <button type="button" class="btn btn-secondary" @click="selected = null">Abbrechen</button>
                            </div>
                        </form>

                        <div v-else class="row g-3">
                            <div class="col-md-4"><strong>Datum:</strong> {{ selected.datum }}</div>
                            <div class="col-md-4"><strong>Bewegung:</strong> {{ selected.bewegungsart }}</div>
                            <div class="col-md-4"><strong>Betrag:</strong> {{ selected.betrag.toFixed(2) }} €</div>
                            <div class="col-12"><strong>Beschreibung:</strong> {{ selected.beschreibung || '–' }}</div>
                            <div class="col-12"><small class="text-muted">TSE-Transaktion: {{ selected.transaction_id || '–' }}</small></div>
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
            can_insert: <?php echo json_encode($can_insert === '1'); ?>,
            can_edit: <?php echo json_encode($can_edit === '1'); ?>,
        };

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    perms: PERMS,
                    lookups: {},
                    list: [],
                    selected: null,
                    loading: false,
                    saving: false,
                    message: null,
                };
            },
            methods: {
                todayIso() {
                    return new Date().toISOString().slice(0, 10);
                },
                async loadLookups() {
                    const res = await this.apiFetch('./kassenbewegung-api.php?action=lookups');
                    this.lookups = await res.json();
                },
                async loadList() {
                    this.loading = true;
                    try {
                        const res = await this.apiFetch('./kassenbewegung-api.php?action=bewegung/list');
                        this.list = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                async loadItem(id) {
                    try {
                        const res = await this.apiFetch(`./kassenbewegung-api.php?action=bewegung/get/${id}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.selected = data;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                newItem() {
                    this.selected = { id: null, datum: this.todayIso(), bewegungsart: '', betrag: 0, beschreibung: '' };
                },
                async saveItem() {
                    this.saving = true;
                    try {
                        const res = await this.apiFetch('./kassenbewegung-api.php?action=bewegung/create', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(this.selected),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Buchen');
                        this.showMessage('Kassenbewegung gebucht', 'success');
                        await this.loadList();
                        await this.loadItem(data.id);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                async stornoItem() {
                    if (!this.selected || !this.selected.id) return;
                    if (!await this.confirmText('Diese Kassenbewegung wirklich stornieren?', 'Stornieren')) return;
                    try {
                        const res = await this.apiFetch(`./kassenbewegung-api.php?action=bewegung/storno/${this.selected.id}`, { method: 'POST' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Stornieren');
                        this.showMessage('Kassenbewegung storniert', 'success');
                        await this.loadList();
                        await this.loadItem(this.selected.id);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                }
            },
            mounted() {
                this.loadLookups();
                this.loadList();
            }
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
