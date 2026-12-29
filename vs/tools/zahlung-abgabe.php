<?php
/*
 *      zahlung-abgabe.php
 *      Zahlungseingänge (Tagesliste + Export + Buchungszeitraum).
 *      Das Format des Buchhaltungsexports wird auf der Seite fuer jeden
 *      Download gewaehlt und an die API uebergeben. Siehe Kopfkommentar in
 *      zahlung-abgabe-api.php.
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";
include_once "../vs_lib/Buchhaltung/Exportformate.php";

$buchhaltung_exportformate = \Vetsoft\Buchhaltung\Exportformate::alle();
$datev_berater_nr = defined('datev_berater_nr') ? trim((string)constant('datev_berater_nr')) : '';
$datev_mandant_nr = defined('datev_mandant_nr') ? trim((string)constant('datev_mandant_nr')) : '';
$datev_platzhalter = $datev_berater_nr === '' || $datev_berater_nr === '1001'
    || $datev_mandant_nr === '' || $datev_mandant_nr === '1';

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
    <title>Zahlungseingänge - VS-Office</title>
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
                    <i class="bi bi-cash-stack"></i> Zahlungseingänge
                    <a href="../hilfe/handbuch.html#zahlungseingaenge" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <ul class="nav nav-tabs mb-3">
                <li class="nav-item">
                    <a class="nav-link" :class="{active: tab === 'liste'}" href="#" @click.prevent="tab = 'liste'">Tagesliste</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" :class="{active: tab === 'export'}" href="#" @click.prevent="tab = 'export'">Buchhaltungsexport</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" :class="{active: tab === 'buchung'}" href="#" @click.prevent="tab = 'buchung'">Buchungszeitraum</a>
                </li>
            </ul>

            <div v-if="tab === 'liste'" class="row g-4">
                <div class="col-lg-7">
                    <div class="form-card">
                        <div class="row g-2 align-items-end mb-3">
                            <div class="col-auto">
                                <label class="form-label">Von</label>
                                <input type="date" class="form-control" v-model="von" @change="loadListe">
                            </div>
                            <div class="col-auto">
                                <label class="form-label">Bis</label>
                                <input type="date" class="form-control" v-model="bis" @change="loadListe">
                            </div>
                            <div class="col-auto">
                                <div class="stat-card" style="min-width: 160px;">
                                    <div class="stat-value">{{ gesamtsumme.toFixed(2) }} €</div>
                                    <div class="stat-label">Gesamt</div>
                                </div>
                            </div>
                        </div>

                        <div v-if="loadingListe" class="text-center py-4"><div class="loading-spinner"></div></div>
                        <div v-else-if="items.length === 0" class="empty-state">
                            <i class="bi bi-inbox"></i>
                            <p>Keine Zahlungseingänge in diesem Zeitraum</p>
                        </div>
                        <div v-else class="table-responsive">
                            <table class="table table-sm table-hover align-middle">
                                <thead>
                                    <tr>
                                        <th>Datum</th>
                                        <th>Zahlweise</th>
                                        <th class="text-end">Anzahl</th>
                                        <th class="text-end">Summe</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="i in items" :key="i.datum + i.typ"
                                        class="cursor-pointer"
                                        :class="{'table-active': selected && selected.datum === i.datum && selected.typ === i.typ}"
                                        @click="loadDetail(i)">
                                        <td>{{ i.datum }}</td>
                                        <td>{{ i.typ_bezeichnung }}</td>
                                        <td class="text-end">{{ i.anzahl }}</td>
                                        <td class="text-end fw-500">{{ i.gesamt.toFixed(2) }} €</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="form-card">
                        <h5 v-if="selected">{{ selected.datum }} - {{ selected.typ_bezeichnung }}</h5>
                        <h5 v-else class="text-muted">Zeile links auswählen für Details</h5>

                        <div v-if="loadingDetail" class="text-center py-4"><div class="loading-spinner"></div></div>
                        <div v-else-if="selected && detailItems.length === 0" class="empty-state">
                            <p>Keine Details gefunden</p>
                        </div>
                        <div v-else-if="detailItems.length" class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Besitzer</th>
                                        <th>Patient</th>
                                        <th class="text-end">Betrag</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="d in detailItems" :key="d.bezahlt_id">
                                        <td>{{ d.besitzer_name }}, {{ d.besitzer_vorname }}</td>
                                        <td>{{ d.patient_name }}</td>
                                        <td class="text-end">{{ d.betrag.toFixed(2) }} €</td>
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
                <div class="col-lg-6">
                    <div class="form-card">
                        <h5>Buchhaltungsexport (Zahlungseingänge)</h5>
                        <p class="text-muted small">
                            Bar-, Karten- und Überweisungszahlungen im gewählten Zeitraum als
                            DATEV-EXTF-Buchungsstapel oder für die Lexware-Desktop-Buchhaltung.
                            Das Format wird jeweils beim Download gewählt und gilt nur für diese Datei.
                        </p>
                        <div class="alert alert-info small" role="alert">
                            Diese Teilausgabe enthält ausschließlich tatsächliche Zahlungseingänge.
                            Unbezahlte Behandlungserlöse und Kassenbewegungen sind nicht enthalten.
                            Für das vollständige, von der Steuerberatung eingerichtete ADDISON-Profil
                            steht das <a href="buchhaltungsjournal.php">Buchhaltungsjournal</a> bereit.
                            Eigene Übergaben lassen sich unter <a href="exportprofile.php">CSV-Exportprofile</a>
                            konfigurieren.
                        </div>
                        <?php if ($datev_platzhalter): ?>
                        <div v-if="exportFormat === 'datev-extf'" class="alert alert-warning small" role="alert">
                            Die DATEV-Berater- und Mandantennummer sind noch Platzhalter. Vor einem
                            Export an die Steuerkanzlei bitte unter <em>Stammdaten → Verwaltung →
                            Einstellungen, Firma:Fibu</em> eintragen.
                        </div>
                        <?php endif; ?>
                        <div class="mb-3">
                            <label class="form-label">Von</label>
                            <input type="date" class="form-control" v-model="exportVon">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Bis</label>
                            <input type="date" class="form-control" v-model="exportBis">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="buchhaltung-exportformat">Exportformat</label>
                            <select id="buchhaltung-exportformat" class="form-select" v-model="exportFormat">
                                <option value="" disabled>Bitte Format wählen …</option>
                                <?php foreach ($buchhaltung_exportformate as $kennung => $bezeichnung): ?>
                                <option value="<?php echo htmlspecialchars((string)$kennung, ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo htmlspecialchars($bezeichnung, ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">
                                DATEV EXTF und Lexware ASCII/ANSI erhalten hier ausschließlich
                                Zahlungseingänge. Unbezahlte Leistungen und Kassenbewegungen werden
                                nicht ergänzt. Ob der gesamte Buchungs- und Archivierungsablauf die
                                GoBD einhält, hängt von den beteiligten Programmen und Arbeitsabläufen ab.
                            </div>
                        </div>
                        <a class="btn btn-primary" :class="{disabled: !exportFormat}"
                           :href="exportFormat ? exportUrl : '#'" :aria-disabled="!exportFormat"
                           @click="blockUnselectedExport" target="_blank">
                            <i class="bi bi-download"></i> Datei herunterladen
                        </a>
                    </div>
                </div>
            </div>

            <div v-else-if="tab === 'buchung'" class="row">
                <div class="col-lg-6">
                    <div class="form-card">
                        <h5>Buchungszeitraum festlegen</h5>
                        <div class="mb-3">
                            <label class="form-label">Von</label>
                            <input type="date" class="form-control" v-model="buchungVon">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Bis</label>
                            <input type="date" class="form-control" v-model="buchungBis">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Art</label>
                            <select class="form-select" v-model="buchungGebucht">
                                <option :value="true">Zeitraum als gebucht festlegen</option>
                                <option :value="false">Zeitraum als nicht gebucht festlegen</option>
                            </select>
                        </div>
                        <button class="btn btn-primary" :disabled="savingBuchung" @click="setBuchung">
                            <i class="bi bi-check-circle"></i> Ändern
                        </button>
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
        const erlaubteTabs = ['liste', 'export', 'buchung'];
        const tabAusUrl = new URLSearchParams(window.location.search).get('tab');
        const startTab = erlaubteTabs.includes(tabAusUrl) ? tabAusUrl : 'liste';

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
                    tab: startTab,
                    von: monatsanfang(),
                    bis: heute(),
                    items: [],
                    gesamtsumme: 0,
                    loadingListe: false,
                    selected: null,
                    detailItems: [],
                    loadingDetail: false,
                    buchungVon: monatsanfang(),
                    buchungBis: heute(),
                    buchungGebucht: true,
                    savingBuchung: false,
                    exportVon: monatsanfang(),
                    exportBis: heute(),
                    exportFormat: '',
                    message: null,
                };
            },
            computed: {
                exportUrl() {
                    const parameter = new URLSearchParams({
                        action: 'zahlung_abgabe/export',
                        von: this.exportVon,
                        bis: this.exportBis,
                        format: this.exportFormat,
                    });
                    return `./zahlung-abgabe-api.php?${parameter.toString()}`;
                },
            },
            methods: {
                blockUnselectedExport(event) {
                    if (!this.exportFormat) event.preventDefault();
                },
                async loadListe() {
                    this.loadingListe = true;
                    this.selected = null;
                    this.detailItems = [];
                    try {
                        const res = await this.apiFetch(`./zahlung-abgabe-api.php?action=zahlung_abgabe/tagesliste&von=${this.von}&bis=${this.bis}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.items = data.items;
                        this.gesamtsumme = data.gesamtsumme;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loadingListe = false;
                    }
                },
                async loadDetail(i) {
                    this.selected = i;
                    this.loadingDetail = true;
                    try {
                        const res = await this.apiFetch(`./zahlung-abgabe-api.php?action=zahlung_abgabe/detail&datum=${i.datum}&typ=${i.typ}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.detailItems = data.items;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loadingDetail = false;
                    }
                },
                async setBuchung() {
                    this.savingBuchung = true;
                    try {
                        const res = await this.apiFetch('./zahlung-abgabe-api.php?action=zahlung_abgabe/set_buchung', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ von: this.buchungVon, bis: this.buchungBis, gebucht: this.buchungGebucht }),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Speichern');
                        this.showMessage(`Buchungszeitraum geändert (${data.anzahl} Zahlung(en))`, 'success');
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.savingBuchung = false;
                    }
                },
            },
            mounted() {
                this.loadListe();
            }
        }).component('app-alert', App26Alert).mount('#app');
    </script>
</body>
</html>
