<?php
/*
 *      kasse.php
 *      Kassenabrechnung/Tagesabschluss (Phase 2 des
 *      Kassenbereich-Plans, siehe Plan-Datei außerhalb des Repos).
 *      Neben, nicht anstelle von kasse.php (klassisch bleibt unveraendert).
 *      Praxisweit, nicht besitzerbezogen. Noch OHNE DSFinV-K-Export (Phase 3).
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";
include_once "kasse-config.php";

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
    <title>Kassenabrechnung - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <style>
        .zaehl-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(110px, 1fr)); gap: 0.5rem; }
        .zaehl-grid label { font-size: 0.8rem; color: #6c757d; }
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
                    <i class="bi bi-safe"></i> Kassenabrechnung
                    <a href="../hilfe/handbuch.html#kassenbewegung-kassenabrechnung" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="row g-4">
                <div class="col-lg-4">
                    <button v-if="perms.can_insert" class="btn btn-sm btn-primary w-100 mb-2" @click="newItem">
                        <i class="bi bi-plus-circle"></i> Neue Kassenabrechnung
                    </button>

                    <app-loading v-if="loading"></app-loading>
                    <table v-else class="table table-sm table-hover">
                        <thead><tr><th>Datum</th><th class="text-end">Ist</th><th></th></tr></thead>
                        <tbody>
                            <tr v-for="k in list" :key="k.id" :class="{ 'table-active': selected && selected.id === k.id }" @click="loadItem(k.id)" style="cursor:pointer">
                                <td>{{ k.datum }} <span v-if="k.storno" class="badge bg-secondary">Storno</span></td>
                                <td class="text-end">{{ k.ist.toFixed(2) }} €</td>
                                <td><i v-if="k.abgeschlossen" class="bi bi-check-circle text-success" title="Abgeschlossen"></i></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="col-lg-8">
                    <div v-if="!selected" class="empty-state form-card">
                        <i class="bi bi-safe"></i>
                        <p>Kassenabrechnung auswählen, oder eine neue anlegen</p>
                    </div>

                    <div v-else class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3>{{ selected.id ? 'Kassenabrechnung ' + selected.datum : 'Neue Kassenabrechnung' }}</h3>
                            <button v-if="selected.id && selected.kann_stornieren && perms.can_edit" class="btn btn-sm btn-outline-warning" @click="stornoItem">
                                <i class="bi bi-x-octagon"></i> Stornieren
                            </button>
                            <span v-else-if="selected.id && selected.storno" class="badge bg-secondary">Storniert</span>
                        </div>

                        <div v-if="sollInfo" class="row g-3 mb-4">
                            <div class="col-md-3"><div class="stat-card"><div class="stat-value">{{ sollInfo.vortag.toFixed(2) }} €</div><div class="stat-label">Vortag</div></div></div>
                            <div class="col-md-3"><div class="stat-card"><div class="stat-value">{{ sollInfo.einnahme.toFixed(2) }} €</div><div class="stat-label">Einnahmen</div></div></div>
                            <div class="col-md-3"><div class="stat-card"><div class="stat-value">{{ sollInfo.bewegungen.toFixed(2) }} €</div><div class="stat-label">Bewegungen</div></div></div>
                            <div class="col-md-3"><div class="stat-card"><div class="stat-value">{{ sollInfo.soll.toFixed(2) }} €</div><div class="stat-label">Soll</div></div></div>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Datum</label>
                                <input type="date" class="form-control" v-model="selected.datum" :disabled="!!selected.id">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Ist-Bestand €</label>
                                <input type="number" step="0.01" class="form-control" v-model.number="selected.ist" :disabled="selected.abgeschlossen">
                            </div>
                            <div class="col-md-4" v-if="selected.differenzsollist !== null && selected.differenzsollist !== undefined">
                                <label class="form-label">Differenz</label>
                                <input type="text" class="form-control" :value="selected.differenzsollist.toFixed(2) + ' €'" disabled>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Bemerkung</label>
                                <textarea class="form-control" rows="2" v-model="selected.bemerkung" :disabled="selected.abgeschlossen"></textarea>
                            </div>
                        </div>

                        <div v-if="!selected.abgeschlossen" class="mt-3">
                            <h6>Münzen / Scheine zählen</h6>
                            <div class="zaehl-grid mb-2">
                                <div v-for="d in denominationen" :key="d.wert">
                                    <label>{{ d.label }}</label>
                                    <input type="number" min="0" class="form-control form-control-sm" v-model.number="zaehl[d.wert]" @input="ausZaehltischUebernehmen">
                                </div>
                            </div>
                            <small class="text-muted">Summe aus Zähltisch: {{ zaehlSumme.toFixed(2) }} €</small>
                        </div>

                        <div class="d-flex gap-2 pt-3">
                            <button v-if="!selected.id" type="button" class="btn btn-primary" :disabled="saving" @click="createItem">
                                <i class="bi bi-check-lg"></i> Anlegen
                            </button>
                            <template v-else-if="!selected.abgeschlossen">
                                <button type="button" class="btn btn-secondary" :disabled="saving" @click="saveItem(false)">
                                    Bemerkung/Ist speichern
                                </button>
                                <button v-if="perms.can_view_umsatz" type="button" class="btn btn-primary" :disabled="saving" @click="saveItem(true)">
                                    <i class="bi bi-check-lg"></i> Abschließen (an TSE senden)
                                </button>
                                <small v-else class="text-muted align-self-center">Für den TSE-Abschluss fehlt die Berechtigung (can_view_umsatz).</small>
                            </template>
                            <template v-else>
                                <button type="button" class="btn btn-secondary" :disabled="saving" @click="saveItem(false)">
                                    Bemerkung speichern
                                </button>
                            </template>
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
            can_view_umsatz: <?php echo json_encode($can_view_umsatz === '1'); ?>,
        };
        const DENOMINATIONEN = [
            { wert: 0.01, label: '1 Ct' }, { wert: 0.02, label: '2 Ct' }, { wert: 0.05, label: '5 Ct' },
            { wert: 0.10, label: '10 Ct' }, { wert: 0.20, label: '20 Ct' }, { wert: 0.50, label: '50 Ct' },
            { wert: 1, label: '1 €' }, { wert: 2, label: '2 €' },
            { wert: 5, label: '5 €' }, { wert: 10, label: '10 €' }, { wert: 20, label: '20 €' },
            { wert: 50, label: '50 €' }, { wert: 100, label: '100 €' }, { wert: 200, label: '200 €' },
        ];

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    perms: PERMS,
                    denominationen: DENOMINATIONEN,
                    zaehl: {},
                    list: [],
                    selected: null,
                    sollInfo: null,
                    loading: false,
                    saving: false,
                    message: null,
                };
            },
            computed: {
                zaehlSumme() {
                    return DENOMINATIONEN.reduce((sum, d) => sum + (this.zaehl[d.wert] || 0) * d.wert, 0);
                }
            },
            methods: {
                todayIso() {
                    return new Date().toISOString().slice(0, 10);
                },
                ausZaehltischUebernehmen() {
                    if (this.selected) this.selected.ist = Math.round(this.zaehlSumme * 100) / 100;
                },
                async loadList() {
                    this.loading = true;
                    try {
                        const res = await this.apiFetch('./kasse-api.php?action=kasse/list');
                        this.list = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                async loadItem(id) {
                    try {
                        const res = await this.apiFetch(`./kasse-api.php?action=kasse/get/${id}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.selected = data;
                        this.sollInfo = data.soll_info || null;
                        this.zaehl = {};
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async newItem() {
                    this.zaehl = {};
                    this.selected = { id: null, datum: this.todayIso(), ist: 0, bemerkung: '' };
                    try {
                        const res = await this.apiFetch('./kasse-api.php?action=kasse/soll');
                        this.sollInfo = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async createItem() {
                    this.saving = true;
                    try {
                        const res = await this.apiFetch('./kasse-api.php?action=kasse/create', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(this.selected),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Anlegen');
                        this.showMessage('Kassenabrechnung angelegt', 'success');
                        await this.loadList();
                        await this.loadItem(data.id);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                async saveItem(tse) {
                    this.saving = true;
                    try {
                        const res = await this.apiFetch(`./kasse-api.php?action=kasse/update/${this.selected.id}`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ ...this.selected, tse }),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Speichern');
                        if (tse && data.dsfinvk_export_id) {
                            this.showMessage('Kassenabrechnung an TSE gesendet, DSFinV-K-Export automatisch erzeugt', 'success');
                        } else if (tse && data.dsfinvk_export_fehler) {
                            this.showMessage('Kassenabrechnung an TSE gesendet, DSFinV-K-Export konnte nicht automatisch erzeugt werden (kann später auf der Export-Seite nachgeholt werden)', 'warning');
                        } else {
                            this.showMessage(tse ? 'Kassenabrechnung an TSE gesendet' : 'Gespeichert', 'success');
                        }
                        await this.loadList();
                        await this.loadItem(this.selected.id);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                async stornoItem() {
                    if (!this.selected || !this.selected.id) return;
                    if (!await this.confirmText('Diese Kassenabrechnung wirklich stornieren?', 'Stornieren')) return;
                    try {
                        const res = await this.apiFetch(`./kasse-api.php?action=kasse/storno/${this.selected.id}`, { method: 'POST' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Stornieren');
                        this.showMessage('Kassenabrechnung storniert', 'success');
                        await this.loadList();
                        await this.loadItem(this.selected.id);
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
