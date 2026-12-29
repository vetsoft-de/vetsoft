<?php
/*
 *      ustva.php
 *      Vorbereitende Umsatzsteueruebersicht fuer Ist- und Soll-Versteuerung.
 *      Die massgebliche Versteuerungsart kommt aus den Praxiseinstellungen.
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
    <title>Umsatzsteuervoranmeldung - VS-Office</title>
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
                    <i class="bi bi-calculator"></i> Umsatzsteuervoranmeldung
                </h1>
                <span v-if="modusLabel" class="badge text-bg-primary">{{ modusLabel }}</span>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="alert alert-warning" role="alert">
                <strong>Vorbereitungsansicht.</strong> Diese Seite erstellt noch keine amtliche UStVA und übermittelt nichts an ELSTER.
                <span v-if="modusLabel">{{ modusLabel }}: {{ grundlageLabel }}.</span>
                Die Versteuerungsart wird aus den Praxiseinstellungen gelesen.
            </div>
            <div v-if="hinweis" class="alert alert-light border small" role="status">
                {{ hinweis }}
            </div>

            <div class="row g-2 align-items-end mb-3">
                <div class="col-auto">
                    <label class="form-label" for="ustva-von">Von</label>
                    <input id="ustva-von" type="date" class="form-control" v-model="von" :max="bis" @change="load">
                </div>
                <div class="col-auto">
                    <label class="form-label" for="ustva-bis">Bis</label>
                    <input id="ustva-bis" type="date" class="form-control" v-model="bis" :min="von" @change="load">
                </div>
                <div class="col-auto">
                    <button class="btn btn-outline-secondary" type="button" @click="vorigerMonat" title="Voriger Monat">
                        <i class="bi bi-chevron-left"></i>
                    </button>
                    <button class="btn btn-outline-secondary" type="button" @click="aktuellerMonat">
                        Aktueller Monat
                    </button>
                    <button class="btn btn-outline-secondary" type="button" @click="naechsterMonat" title="Nächster Monat">
                        <i class="bi bi-chevron-right"></i>
                    </button>
                </div>
                <div class="col-auto ms-lg-auto">
                    <a class="btn btn-outline-primary" :href="csvUrl" :class="{disabled: zeitraumFehler || loading}">
                        <i class="bi bi-download"></i> CSV herunterladen
                    </a>
                </div>
            </div>

            <div v-if="zeitraumFehler" class="alert alert-danger" role="alert">
                Das Enddatum liegt vor dem Startdatum.
            </div>
            <app-loading v-else-if="loading"></app-loading>
            <div v-else-if="!zeitraumFehler" class="row g-4">
                <div class="col-lg-8">
                    <div class="form-card">
                        <h5 class="mb-3">Steuerübersicht<span v-if="modusLabel"> – {{ modusLabel }}</span></h5>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle">
                                <thead>
                                    <tr>
                                        <th>Steuersatz</th>
                                        <th class="text-end">Brutto</th>
                                        <th class="text-end">Netto</th>
                                        <th class="text-end">Umsatzsteuer</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="zeile in zeilen" :key="zeile.satz">
                                        <td>{{ zeile.label }}</td>
                                        <td class="text-end">{{ euro(zeile.brutto) }}</td>
                                        <td class="text-end">{{ euro(zeile.netto) }}</td>
                                        <td class="text-end fw-semibold">{{ euro(zeile.steuer) }}</td>
                                    </tr>
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <th>Summe</th>
                                        <th class="text-end">{{ euro(summe.brutto) }}</th>
                                        <th class="text-end">{{ euro(summe.netto) }}</th>
                                        <th class="text-end">{{ euro(summe.steuer) }}</th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="stat-card mb-3">
                        <div class="stat-value">{{ euro(summe.brutto) }}</div>
                        <div class="stat-label">{{ grundlageLabel || 'Steuerpflichtige Umsätze brutto' }}</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value">{{ euro(summe.steuer) }}</div>
                        <div class="stat-label">Umsatzsteuer gesamt</div>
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

        function monatsanfang(offset = 0) {
            const d = new Date();
            d.setDate(1);
            d.setMonth(d.getMonth() + offset);
            return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-01`;
        }

        function monatsende(offset = 0) {
            const d = new Date();
            d.setDate(1);
            d.setMonth(d.getMonth() + offset + 1);
            d.setDate(0);
            return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
        }

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    von: monatsanfang(),
                    bis: monatsende(),
                    zeilen: [],
                    summe: {brutto: 0, netto: 0, steuer: 0},
                    modusLabel: '',
                    grundlageLabel: '',
                    hinweis: '',
                    loading: false,
                    message: null,
                    monatsOffset: 0,
                };
            },
            computed: {
                zeitraumFehler() {
                    return Boolean(this.von && this.bis && this.von > this.bis);
                },
                csvUrl() {
                    const params = new URLSearchParams({von: this.von, bis: this.bis});
                    return `./ustva-api.php?action=ustva/export&${params.toString()}`;
                },
            },
            methods: {
                euro(value) {
                    return `${Number(value).toLocaleString('de-DE', {minimumFractionDigits: 2, maximumFractionDigits: 2})} €`;
                },
                async load() {
                    if (this.zeitraumFehler) return;
                    this.loading = true;
                    try {
                        const params = new URLSearchParams({von: this.von, bis: this.bis});
                        const res = await this.apiFetch(`./ustva-api.php?action=ustva/uebersicht&${params.toString()}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.zeilen = data.zeilen;
                        this.summe = data.summe;
                        this.modusLabel = data.modus_label;
                        this.grundlageLabel = data.grundlage_label;
                        this.hinweis = data.hinweis || '';
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                setMonat(offset) {
                    this.monatsOffset = offset;
                    this.von = monatsanfang(offset);
                    this.bis = monatsende(offset);
                    this.load();
                },
                aktuellerMonat() {
                    this.setMonat(0);
                },
                vorigerMonat() {
                    this.setMonat(this.monatsOffset - 1);
                },
                naechsterMonat() {
                    this.setMonat(this.monatsOffset + 1);
                },
            },
            mounted() {
                this.load();
            },
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
