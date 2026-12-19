<?php
/*
 *      dsfinvk.php
 *      DSFinV-K-Export-Interface (Neubau, siehe Plan "DSFinV-K-Export —
 *      Neubau (Phasenplan)", Plan-Datei außerhalb des Repos).
 *      Export-Trigger/-Liste/-Download (Phase C) + Zeitraum-Massenkorrektur
 *      (Phase D). Kein klassisches Pendant - ersetzt die defekte Legacy-
 *      Funktion get_json_for_cash_point_closing() komplett.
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
    <title>DSFinV-K-Export - VS-Office</title>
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
                    <i class="bi bi-file-earmark-arrow-down"></i> DSFinV-K-Export
                    <a href="../hilfe/handbuch.html#dsfinvk-export" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <div v-if="!perms.can_view_umsatz" class="alert alert-warning">
                Für DSFinV-K-Exporte wird die Berechtigung "Umsatz einsehen" benötigt.
            </div>

            <template v-else>
                <app-alert :message="message" @close="message = null"></app-alert>

                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="form-card p-3 mb-4">
                            <h5><i class="bi bi-file-earmark-zip"></i> Export erzeugen</h5>
                            <p class="text-muted small">
                                Erzeugt einen DSFinV-K-Export (ZIP/TAR) über alle in diesem
                                Zeitraum eingereichten Kassenabrechnungen (Geschäftsdatum).
                            </p>
                            <div class="row g-2">
                                <div class="col-6">
                                    <label class="form-label">Von</label>
                                    <input type="date" class="form-control" v-model="exportForm.date_start">
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Bis</label>
                                    <input type="date" class="form-control" v-model="exportForm.date_end">
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Format</label>
                                    <select class="form-select" v-model="exportForm.format">
                                        <option value="zip">ZIP</option>
                                        <option value="tar">TAR</option>
                                    </select>
                                </div>
                                <div class="col-6 d-flex align-items-end">
                                    <button class="btn btn-primary w-100" :disabled="exporting" @click="createExport">
                                        <i class="bi bi-play-circle"></i> Export erzeugen
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="form-card p-3 border-danger">
                            <h5><i class="bi bi-exclamation-triangle text-danger"></i> Zeitraum korrigieren</h5>
                            <p class="text-muted small">
                                Setzt alle Kassenabrechnungen in diesem Zeitraum, für die bereits eine
                                DSFinV-K-Einreichung vorliegt, bei Fiskaly ungültig und ersetzt sie durch
                                neu berechnete Einreichungen (z.B. nach einer nachträglich behobenen
                                Berechnungskorrektur). Anschließend wird automatisch ein neuer Export für
                                den tatsächlich betroffenen Zeitraum ausgelöst. Reicht der gewählte
                                Zeitraum weiter zurück als Daten vorhanden sind, wird automatisch nur die
                                tatsächlich vorhandene Teilmenge korrigiert.
                            </p>
                            <div class="row g-2">
                                <div class="col-6">
                                    <label class="form-label">Von</label>
                                    <input type="date" class="form-control" v-model="korrekturForm.date_start">
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Bis</label>
                                    <input type="date" class="form-control" v-model="korrekturForm.date_end">
                                </div>
                                <div class="col-12">
                                    <button class="btn btn-outline-danger w-100" :disabled="korrigiere" @click="bulkRecorrect">
                                        <i class="bi bi-arrow-repeat"></i> Zeitraum korrigieren
                                    </button>
                                </div>
                            </div>
                            <div v-if="korrekturErgebnis" class="alert alert-info mt-3 mb-0">
                                <div>Gefunden: {{ korrekturErgebnis.anzahl_gefunden }}, korrigiert: {{ korrekturErgebnis.anzahl_korrigiert }}</div>
                                <div v-if="korrekturErgebnis.actual_date_start">Tatsächlicher Zeitraum: {{ korrekturErgebnis.actual_date_start }} – {{ korrekturForm.date_end }}</div>
                                <div v-if="korrekturErgebnis.export_id">Neuer Export ausgelöst: {{ korrekturErgebnis.export_id }}</div>
                                <div v-if="korrekturErgebnis.fehler" class="text-danger">
                                    <div v-for="f in korrekturErgebnis.fehler" :key="f">{{ f }}</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="form-card p-3 mb-3">
                            <h5><i class="bi bi-shield-exclamation"></i> Signiert, aber nicht gebucht</h5>
                            <p class="text-muted small">
                                TSE-Belege, die bei Fiskaly signiert wurden, zu denen in Vetsoft aber keine
                                Zahlung oder Kassenbewegung gespeichert ist - etwa weil die Buchung nach einem
                                TSE-Fehler in einem späteren Schritt zurückgenommen wurde. Sie stehen im
                                TSE-Export, fehlen aber im DSFinV-K-Abschluss. Bitte prüfen, ob der Vorgang
                                danach korrekt neu gebucht wurde, und das in der Verfahrensdokumentation vermerken.
                            </p>
                            <button class="btn btn-outline-secondary btn-sm" :disabled="waisenLaedt" @click="loadWaisen">
                                <i class="bi bi-search"></i> Prüfen
                            </button>
                            <div v-if="waisen !== null" class="mt-3">
                                <div v-if="waisen.length === 0" class="text-success small"><i class="bi bi-check-circle"></i> Keine solchen Belege gefunden.</div>
                                <table v-else class="table table-sm small mb-0">
                                    <thead><tr><th>Zeit</th><th>Nr.</th><th>Vorgang</th><th>Bezug</th><th class="text-end">Zahlung</th></tr></thead>
                                    <tbody>
                                        <tr v-for="w in waisen" :key="w.transaction_id" :title="w.transaction_id">
                                            <td>{{ w.zeit }}</td>
                                            <td>{{ w.nummer }}</td>
                                            <td>{{ w.gv_typ }}</td>
                                            <td>{{ waisenBezug(w) }}</td>
                                            <td class="text-end">{{ w.zahlung.toFixed(2) }} €</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <app-loading v-if="loading"></app-loading>
                        <table v-else class="table table-sm table-hover">
                            <thead><tr><th>Zeitraum</th><th>Format</th><th>Status</th><th></th></tr></thead>
                            <tbody>
                                <tr v-for="e in exports" :key="e.export_id">
                                    <td>{{ e.date_start }} – {{ e.date_end }}</td>
                                    <td>{{ e.format.toUpperCase() }}</td>
                                    <td>
                                        <span class="badge" :class="e.state === 'COMPLETED' ? 'bg-success' : (e.state === 'ERROR' || e.state === 'FAILED' ? 'bg-danger' : 'bg-secondary')">
                                            {{ e.state }}
                                        </span>
                                    </td>
                                    <td>
                                        <a v-if="e.state === 'COMPLETED'" class="btn btn-sm btn-outline-primary"
                                           :href="`./dsfinvk-api.php?action=export/download/${e.export_id}`">
                                            <i class="bi bi-download"></i> Download
                                        </a>
                                    </td>
                                </tr>
                                <tr v-if="!loading && exports.length === 0">
                                    <td colspan="4" class="text-muted text-center py-3">Noch keine Exporte erzeugt</td>
                                </tr>
                            </tbody>
                        </table>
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
            can_view_umsatz: <?php echo json_encode($can_view_umsatz === '1'); ?>,
        };

        createApp({
            mixins: [app26Mixin],
            data() {
                const today = new Date().toISOString().slice(0, 10);
                return {
                    perms: PERMS,
                    exports: [],
                    loading: false,
                    exporting: false,
                    korrigiere: false,
                    message: null,
                    exportForm: { date_start: today, date_end: today, format: 'zip' },
                    korrekturForm: { date_start: today, date_end: today },
                    korrekturErgebnis: null,
                    waisen: null,
                    waisenLaedt: false,
                };
            },
            methods: {
                async loadList() {
                    this.loading = true;
                    try {
                        const res = await this.apiFetch('./dsfinvk-api.php?action=export/list');
                        this.exports = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                async loadWaisen() {
                    this.waisenLaedt = true;
                    try {
                        const res = await this.apiFetch('./dsfinvk-api.php?action=journal/waisen');
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Prüfung fehlgeschlagen');
                        this.waisen = data;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.waisenLaedt = false;
                    }
                },
                waisenBezug(w) {
                    if (w.ref_typ === 'rechnung') return `Rechnung ${w.ref_id}` + (w.behandlung_id ? `, Behandlung ${w.behandlung_id}` : '');
                    if (w.ref_typ === 'behandlung') return `Behandlung ${w.ref_id} (Karteikarte)`;
                    if (w.ref_typ === 'kasseb') return `Kassenbewegung ${w.ref_id}`;
                    return w.tse_rnr || '–';
                },
                async createExport() {
                    this.exporting = true;
                    try {
                        const res = await this.apiFetch('./dsfinvk-api.php?action=export/create', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(this.exportForm),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Export fehlgeschlagen');
                        this.showMessage('Export ausgelöst', 'success');
                        await this.loadList();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.exporting = false;
                    }
                },
                async bulkRecorrect() {
                    if (!await this.confirmText('Setzt alle Kassenabrechnungen in diesem Zeitraum ungültig und ersetzt sie - nicht rückgängig zu machen. Fortfahren?', 'Ersetzen')) return;
                    this.korrigiere = true;
                    this.korrekturErgebnis = null;
                    try {
                        const res = await this.apiFetch('./dsfinvk-api.php?action=export/bulk_recorrect', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(this.korrekturForm),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Korrektur fehlgeschlagen');
                        this.korrekturErgebnis = data;
                        this.showMessage(`${data.anzahl_korrigiert} Kassenabrechnung(en) korrigiert`, 'success');
                        await this.loadList();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.korrigiere = false;
                    }
                },
            },
            mounted() {
                if (this.perms.can_view_umsatz) this.loadList();
            }
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
