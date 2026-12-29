<?php
/*
 *      umsatzbilanz.php
 *      "Umsätze - Bilanzierung ab 2026" (Tagesuebersicht +
 *      Soll/Haben-Bilanzierungsexport). Neben, nicht anstelle von
 *      tools/umsatz_bilanz.php ("alt, vor 2026" - separate historische
 *      Daten, bleibt bestehen). tools/umsatz_bilanz_2026.php (Klassik-
 *      Vorlage fuer DIESE Seite) ist am 2026-08-14 geloescht worden,
 *      nachdem die Detailtabelle hier alle Spalten nachgezogen hatte.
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
    <title>Umsätze (Behandlungen) - VS-Office</title>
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
                    <i class="bi bi-graph-up"></i> Umsätze (Behandlungen)
                    <small class="text-muted" style="font-size: 0.6em;">bezahlt und unbezahlt · für die Steuerberatung</small>
                    <a href="../hilfe/handbuch.html#datenaustausch" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="row g-2 align-items-end mb-3">
                <div class="col-auto">
                    <label class="form-label">Von</label>
                    <input type="date" class="form-control" v-model="von" @change="loadAll">
                </div>
                <div class="col-auto">
                    <label class="form-label">Bis</label>
                    <input type="date" class="form-control" v-model="bis" @change="loadAll">
                </div>
                <div class="col-auto">
                    <div class="stat-card" style="min-width: 140px;">
                        <div class="stat-value">{{ summe.toFixed(2) }} €</div>
                        <div class="stat-label">Summe</div>
                    </div>
                </div>
                <div class="col-auto">
                    <div class="stat-card" style="min-width: 140px;">
                        <div class="stat-value">{{ bezahlt.toFixed(2) }} €</div>
                        <div class="stat-label">Bezahlt</div>
                    </div>
                </div>
                <div class="col-auto">
                    <div class="stat-card" style="min-width: 140px;">
                        <div class="stat-value">{{ offen.toFixed(2) }} €</div>
                        <div class="stat-label">Offen</div>
                    </div>
                </div>
            </div>

            <ul class="nav nav-tabs mb-3">
                <li class="nav-item">
                    <a class="nav-link" :class="{active: tab === 'tagesuebersicht'}" href="#" @click.prevent="tab = 'tagesuebersicht'">Tagesübersicht</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" :class="{active: tab === 'export'}" href="#" @click.prevent="tab = 'export'; loadBilanz()">Buchungszeilen</a>
                </li>
            </ul>

            <div v-if="tab === 'tagesuebersicht'" class="row g-4">
                <div class="col-lg-7">
                    <div class="form-card">
                        <div v-if="loadingTage" class="text-center py-4"><div class="loading-spinner"></div></div>
                        <div v-else-if="tage.length === 0" class="empty-state">
                            <i class="bi bi-inbox"></i>
                            <p>Keine Umsätze in diesem Zeitraum</p>
                        </div>
                        <div v-else class="table-responsive">
                            <table class="table table-sm table-hover align-middle">
                                <thead>
                                    <tr>
                                        <th>Datum</th>
                                        <th class="text-end">Brutto</th>
                                        <th class="text-end">TA-Leistung</th>
                                        <th class="text-end">Abgabe Med.</th>
                                        <th class="text-end">Bar</th>
                                        <th class="text-end">Karte</th>
                                        <th class="text-end">Offen</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="t in tage" :key="t.datum"
                                        class="cursor-pointer"
                                        :class="{'table-active': selectedDatum === t.datum}"
                                        @click="loadDetail(t.datum)">
                                        <td>{{ t.datum }}</td>
                                        <td class="text-end fw-500">{{ t.brutto.toFixed(2) }} €</td>
                                        <td class="text-end">{{ t.leistung.toFixed(2) }} €</td>
                                        <td class="text-end">{{ t.brutto_abgabemed.toFixed(2) }} €</td>
                                        <td class="text-end">{{ t.bar.toFixed(2) }} €</td>
                                        <td class="text-end">{{ t.karte.toFixed(2) }} €</td>
                                        <td class="text-end">{{ t.offen.toFixed(2) }} €</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="form-card">
                        <h5 v-if="selectedDatum">Behandlungen am {{ selectedDatum }}</h5>
                        <h5 v-else class="text-muted">Tag links auswählen für Details</h5>

                        <div v-if="loadingDetail" class="text-center py-4"><div class="loading-spinner"></div></div>
                        <div v-else-if="selectedDatum && detailItems.length === 0" class="empty-state">
                            <p>Keine Details gefunden</p>
                        </div>
                        <div v-else-if="detailItems.length" class="table-responsive">
                            <table class="table table-sm small">
                                <thead>
                                    <tr>
                                        <th>Besitzer</th>
                                        <th>Patient</th>
                                        <th>Diagnose</th>
                                        <th class="text-end">Brutto</th>
                                        <th class="text-end">Leistung</th>
                                        <th class="text-end">Futter (7%)</th>
                                        <th class="text-end">Abgabe Med.</th>
                                        <th class="text-end">Bar</th>
                                        <th class="text-end">Karte</th>
                                        <th class="text-end">Offen</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="d in detailItems" :key="d.behandlung_id">
                                        <td>{{ d.besitzer }}</td>
                                        <td>{{ d.patient }}</td>
                                        <td class="text-truncate" style="max-width: 160px;" :title="d.diagnose">{{ d.diagnose }}</td>
                                        <td class="text-end">{{ d.brutto.toFixed(2) }} €</td>
                                        <td class="text-end">{{ d.ta_leistung.toFixed(2) }} €</td>
                                        <td class="text-end">{{ d.brutto_b.toFixed(2) }} €</td>
                                        <td class="text-end">{{ d.brutto_abgabemed.toFixed(2) }} €</td>
                                        <td class="text-end">{{ d.bar.toFixed(2) }} €</td>
                                        <td class="text-end">{{ d.karte.toFixed(2) }} €</td>
                                        <td class="text-end">{{ d.offen.toFixed(2) }} €</td>
                                        <td class="text-end">
                                            <a class="btn btn-sm btn-outline-secondary"
                                               :href="`../kartei/karteikarte.php?besitzer_id=${d.besitzer_id}`"
                                               target="_blank" title="Karteikarte öffnen">
                                                <i class="bi bi-clipboard2-pulse"></i>
                                            </a>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div v-else-if="tab === 'export'" class="row">
                <div class="col-12">
                    <div class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="mb-0">Buchungszeilen (Soll/Haben) – ADDISON-Profil</h5>
                            <button class="btn btn-outline-primary" @click="downloadCsv">
                                <i class="bi bi-download"></i> CSV herunterladen
                            </button>
                        </div>
                        <p class="small text-muted">
                            „Soll“ und „Haben“ sind hier die beiden Buchungsseiten. Sie haben nichts mit
                            Ist- oder Soll-Versteuerung zu tun. Das Buchhaltungsformat wird nur beim
                            Zahlungsexport gewählt. Für das vollständige Journal steht auch der eigene
                            Menüpunkt <a href="buchhaltungsjournal.php">Buchhaltungsjournal</a> bereit.
                        </p>

                        <div v-if="loadingBilanz" class="text-center py-4"><div class="loading-spinner"></div></div>
                        <div v-else-if="bilanzItems.length === 0" class="empty-state">
                            <i class="bi bi-inbox"></i>
                            <p>Keine Buchungen in diesem Zeitraum</p>
                        </div>
                        <div v-else class="table-responsive">
                            <table class="table table-sm table-hover align-middle">
                                <thead>
                                    <tr>
                                        <th class="text-end">Umsatz</th>
                                        <th>Soll/Haben</th>
                                        <th class="text-end">Konto</th>
                                        <th class="text-end">Gegenkonto</th>
                                        <th>Behandlung_Id</th>
                                        <th>Datum</th>
                                        <th>Transaction</th>
                                        <th>Bezahlt_Id</th>
                                        <th>ReNr</th>
                                        <th>Besitzer</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(b, idx) in bilanzItems" :key="idx">
                                        <td class="text-end">{{ b.umsatz.toFixed(2) }}</td>
                                        <td>{{ b.soll_haben }}</td>
                                        <td class="text-end">{{ b.konto }}</td>
                                        <td class="text-end">{{ b.gegenkonto }}</td>
                                        <td>{{ b.behandlung_id }}</td>
                                        <td>{{ b.datum }}</td>
                                        <td>{{ b.transaction }}</td>
                                        <td>{{ b.bezahlt_id }}</td>
                                        <td>{{ b.rechnungnummer }}</td>
                                        <td>{{ b.besitzer }}</td>
                                    </tr>
                                </tbody>
                            </table>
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

        function heute() {
            return new Date().toISOString().slice(0, 10);
        }
        function monatsanfang() {
            const d = new Date();
            return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-01`;
        }

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    tab: 'tagesuebersicht',
                    von: monatsanfang(),
                    bis: heute(),
                    tage: [],
                    loadingTage: false,
                    summe: 0,
                    offen: 0,
                    bezahlt: 0,
                    selectedDatum: null,
                    detailItems: [],
                    loadingDetail: false,
                    bilanzItems: [],
                    loadingBilanz: false,
                    message: null,
                };
            },
            methods: {
                async loadAll() {
                    await this.loadTagesliste();
                    if (this.tab === 'export') {
                        await this.loadBilanz();
                    }
                },
                async loadTagesliste() {
                    this.loadingTage = true;
                    this.selectedDatum = null;
                    this.detailItems = [];
                    try {
                        const res = await this.apiFetch(`./umsatzbilanz-api.php?action=umsatzbilanz/tagesliste&von=${this.von}&bis=${this.bis}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.tage = data.items;
                        this.summe = data.summe;
                        this.offen = data.offen;
                        this.bezahlt = data.bezahlt;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loadingTage = false;
                    }
                },
                async loadDetail(datum) {
                    this.selectedDatum = datum;
                    this.loadingDetail = true;
                    try {
                        const res = await this.apiFetch(`./umsatzbilanz-api.php?action=umsatzbilanz/detail&datum=${datum}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.detailItems = data.items;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loadingDetail = false;
                    }
                },
                async loadBilanz() {
                    this.loadingBilanz = true;
                    try {
                        const res = await this.apiFetch(`./umsatzbilanz-api.php?action=umsatzbilanz/bilanz&von=${this.von}&bis=${this.bis}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.bilanzItems = data.items;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loadingBilanz = false;
                    }
                },
                downloadCsv() {
                    window.location.href = `./umsatzbilanz-api.php?action=umsatzbilanz/export&von=${this.von}&bis=${this.bis}`;
                },
            },
            mounted() {
                this.loadTagesliste();
            }
        }).component('app-alert', App26Alert).mount('#app');
    </script>
</body>
</html>
