<?php
/*
 *      migrationstool.php
 *      Frontend fuer das Migrations-Werkzeug (siehe
 *      migrationstool-api.php fuer den Hintergrund). Zeigt deutlich
 *      an, gegen welche Datenbank (vetsoft/vetsoft_neu) man gerade arbeitet -
 *      genau das hat beim DSFinV-K-Export gefehlt und zu einem vergessenen
 *      Migrationslauf auf der Produktiv-DB gefuehrt.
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
    <title>Migrationstool - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <style>
        .migrationen { table-layout: fixed; overflow-wrap: anywhere; }
        .migrationen .badge { white-space: normal; line-height: 1.4; }
        .migrationen .btn { margin-block: .2rem; }
        @media (max-width: 767.98px) {
            .migrationen thead { display: none; }
            .migrationen tr, .migrationen td { display: block; }
            .migrationen td:not(:last-child) { border-bottom: 0; padding-bottom: 0; }
            .migrationen td.text-end { text-align: left !important; }
        }
        pre.sql-preview { max-height: 260px; overflow: auto; font-size: 0.8rem; background: #f8f9fa; padding: 0.75rem; border-radius: 4px; }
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
                    <i class="bi bi-database-gear"></i> Migrationstool
                    <a href="../hilfe/handbuch.html#migrationstool" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <div v-if="!perms.is_sysadmin" class="alert alert-warning">
                Dieses Werkzeug ist nur für Systemadministratoren zugänglich.
            </div>

            <template v-else>
                <app-alert :message="message" @close="message = null"></app-alert>

                <ul class="nav nav-tabs mb-3">
                    <li class="nav-item">
                        <a class="nav-link" :class="{active: tab === 'migrationen'}" href="#" @click.prevent="selectTab('migrationen')">
                            <i class="bi bi-database-gear"></i> Migrationen
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" :class="{active: tab === 'config_check'}" href="#" @click.prevent="selectTab('config_check')">
                            <i class="bi bi-file-earmark-diff"></i> Konfig prüfen
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" :class="{active: tab === 'praeparat_bereinigung'}" href="#" @click.prevent="selectTab('praeparat_bereinigung')">
                            <i class="bi bi-capsule"></i> Präparate bereinigen
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" :class="{active: tab === 'lager_verfuegbarkeit'}" href="#" @click.prevent="selectTab('lager_verfuegbarkeit')">
                            <i class="bi bi-box-seam"></i> Verfügbarkeiten
                        </a>
                    </li>
                </ul>

                <template v-if="tab === 'migrationen'">
                    <div v-if="database" class="alert alert-info">
                        <i class="bi bi-hdd-stack"></i> Aktive Datenbank in dieser Sitzung:
                        <strong>{{ database }}</strong>
                        <span class="text-muted"> (Umschalten über den Link oben rechts im Menü, "Lernversion"/"eigene Praxis")</span>
                    </div>

                    <app-loading v-if="loading"></app-loading>
                    <table v-else class="table table-hover align-middle migrationen">
                        <thead>
                            <tr><th>Datei</th><th>Status</th><th></th></tr>
                        </thead>
                        <tbody>
                            <template v-for="m in migrations" :key="m.filename">
                                <tr>
                                    <td>{{ m.filename }}</td>
                                    <td>
                                        <span v-if="m.applied" class="badge bg-success">
                                            angewendet {{ formatTime(m.applied_at) }}<span v-if="m.applied_by"> von {{ m.applied_by }}</span>
                                        </span>
                                        <span v-else class="badge bg-secondary">noch nicht angewendet (auf dieser DB)</span>
                                    </td>
                                    <td class="text-end">
                                        <button class="btn btn-sm btn-outline-secondary me-2" @click="toggleSql(m.filename)">
                                            <i class="bi bi-code-slash"></i> SQL ansehen
                                        </button>
                                        <button v-if="!m.applied" class="btn btn-sm btn-primary" :disabled="applying === m.filename" @click="applyMigration(m)">
                                            <i class="bi bi-play-circle"></i> Anwenden
                                        </button>
                                    </td>
                                </tr>
                                <tr v-if="expanded === m.filename">
                                    <td colspan="3"><pre class="sql-preview">{{ m.sql }}</pre></td>
                                </tr>
                            </template>
                            <tr v-if="!loading && migrations.length === 0">
                                <td colspan="3" class="text-muted text-center py-3">Keine Migrationsdateien gefunden</td>
                            </tr>
                        </tbody>
                    </table>
                </template>

                <template v-else-if="tab === 'config_check'">
                    <p class="text-muted">
                        Vergleicht eine alte, statische <code>config.inc.php</code> (die heute nicht mehr
                        gepflegte, dateibasierte Vorgaengerversion) gegen die <code>vs_config</code>-Tabelle
                        einer Ziel-Datenbank - rein lesend, es wird nichts geschrieben. Gedacht fuer die
                        Pruefung vor/waehrend einer Kunden-Echtmigration: die alte Datei vom Kundenserver
                        holen und hier hochladen.
                    </p>

                    <div class="form-card mb-3">
                        <form @submit.prevent="runConfigCheck">
                            <div class="mb-2">
                                <label class="form-label">Alte config.inc.php</label>
                                <input type="file" class="form-control" ref="configFileInput" @change="onConfigFileChange">
                            </div>

                            <div class="mb-2">
                                <label class="form-label d-block">Ziel-Datenbank</label>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" id="target_neu" value="neu" v-model="target">
                                    <label class="form-check-label" for="target_neu">vetsoft_neu (dieser Container)</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" id="target_custom" value="custom" v-model="target">
                                    <label class="form-check-label" for="target_custom">Eigener Connect-String</label>
                                </div>
                            </div>

                            <div class="mb-2" v-if="target === 'custom'">
                                <input type="text" class="form-control" placeholder="host=... port=5432 dbname=... user=... password=..." v-model="constring">
                            </div>

                            <button type="submit" class="btn btn-primary btn-sm" :disabled="!configFile || checking">
                                <span v-if="checking"><span class="loading-spinner me-2"></span>Wird geprüft...</span>
                                <span v-else><i class="bi bi-search"></i> Prüfen</span>
                            </button>
                        </form>
                    </div>

                    <div v-if="checkResult" class="form-card">
                        <p>
                            Geprüft: {{ checkResult.total_file_entries }} Einträge aus der Datei gegen
                            <strong>{{ checkResult.database }}</strong> ({{ checkResult.total_db_entries }} Zeilen in vs_config).
                        </p>
                        <p class="text-success" v-if="!checkResult.fehlend.length && !checkResult.abweichend.length && !checkResult.nicht_auswertbar.length">
                            <i class="bi bi-check-circle"></i> Alle Werte aus der Datei stehen unverändert in vs_config ({{ checkResult.ok }} OK).
                        </p>
                        <template v-else>
                            <p class="text-muted">{{ checkResult.ok }} identisch.</p>

                            <div v-if="checkResult.fehlend.length" class="mb-3">
                                <h6 class="text-danger">Fehlt komplett in vs_config ({{ checkResult.fehlend.length }})</h6>
                                <table class="table table-sm">
                                    <tbody>
                                        <tr v-for="e in checkResult.fehlend" :key="e.name">
                                            <td>{{ e.name }}</td>
                                            <td><code>{{ e.file_value ?? e.raw }}</code></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div v-if="checkResult.abweichend.length" class="mb-3">
                                <h6 class="text-warning">Wert weicht ab ({{ checkResult.abweichend.length }})</h6>
                                <table class="table table-sm">
                                    <thead><tr><th>Name</th><th>Datei</th><th>DB</th></tr></thead>
                                    <tbody>
                                        <tr v-for="e in checkResult.abweichend" :key="e.name">
                                            <td>{{ e.name }}</td>
                                            <td><code>{{ e.file_value }}</code></td>
                                            <td><code>{{ e.db_value }}</code></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div v-if="checkResult.nicht_auswertbar.length" class="mb-3">
                                <h6>Nicht automatisch auswertbar - bitte manuell prüfen ({{ checkResult.nicht_auswertbar.length }})</h6>
                                <table class="table table-sm">
                                    <thead><tr><th>Name</th><th>Datei-Ausdruck</th><th>DB</th></tr></thead>
                                    <tbody>
                                        <tr v-for="e in checkResult.nicht_auswertbar" :key="e.name">
                                            <td>{{ e.name }}</td>
                                            <td><code>{{ e.raw }}</code></td>
                                            <td><code>{{ e.db_value }}</code></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </template>
                    </div>
                </template>

                <template v-else-if="tab === 'lager_verfuegbarkeit'">
                    <p class="text-muted">
                        Verfügbarkeit einzelner Medikament-Abgabeeinheiten verwalten und Altbestände bereinigen.
                    </p>

                    <div class="form-card mb-4">
                        <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
                            <div class="flex-grow-1">
                                <label class="form-label">Abgabeeinheit oder Präparat suchen</label>
                                <input type="search" class="form-control" v-model="verfuegbarkeitQ"
                                       @input="onVerfuegbarkeitSearch" placeholder="Bezeichnung eingeben">
                            </div>
                            <div>
                                <label class="form-label">Einträge je Seite</label>
                                <select class="form-select" v-model.number="verfuegbarkeitPerPage"
                                        @change="changeVerfuegbarkeitPerPage">
                                    <option :value="20">20</option>
                                    <option :value="50">50</option>
                                </select>
                            </div>
                        </div>

                        <div v-if="perms.is_sysadmin" class="d-flex flex-wrap justify-content-end gap-2 mb-3">
                            <a v-if="verfuegbarkeitBetroffene > 0"
                               class="btn btn-outline-secondary btn-sm"
                               href="../tools/medikament-verfuegbarkeit-api.php?action=medikament/export">
                                <i class="bi bi-download"></i> CSV betroffener benannter Medikamente
                                <span class="badge bg-secondary ms-1">{{ verfuegbarkeitBetroffene }}</span>
                            </a>
                            <button class="btn btn-outline-danger btn-sm"
                                    :disabled="verfuegbarkeitSaving || verfuegbarkeitOhneBezeichnung === 0"
                                    @click="setOhneBezeichnungUnverfuegbar">
                                Alle ohne Bezeichnung auf „nein“ setzen
                                <span v-if="verfuegbarkeitOhneBezeichnung > 0"
                                      class="badge bg-danger ms-1">{{ verfuegbarkeitOhneBezeichnung }}</span>
                            </button>
                        </div>

                        <app-loading v-if="verfuegbarkeitLoading"></app-loading>
                        <template v-else>
                            <div class="table-responsive">
                                <table class="table table-sm table-hover align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th>Präparat</th>
                                            <th>Abgabeeinheit</th>
                                            <th style="width: 180px;">Verfügbar</th>
                                            <th style="width: 100px;">Bestand</th>
                                            <th>Ausbuchung</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="item in verfuegbarkeitItems" :key="item.id">
                                            <td>{{ item.praeparat || '-' }}</td>
                                            <td>{{ item.bezeichnung || '(ohne Bezeichnung)' }}</td>
                                            <td>
                                                <input type="checkbox" class="form-check-input"
                                                       :checked="item.verfuegbar === '1'"
                                                       @change="toggleVerfuegbarkeit(item, $event)">
                                            </td>
                                            <td>
                                                <span v-if="item.verfuegbar === '1'">{{ item.bestand }}</span>
                                                <span v-else class="text-muted">–</span>
                                            </td>
                                            <td v-if="item.ausbuchung_sperre">
                                                <span class="text-danger small d-block">Bestand vorhanden; zuerst ausbuchen.</span>
                                                <a v-if="item.ausbuchung_url"
                                                   :href="'../tools/' + item.ausbuchung_url.replace('./', '')"
                                                   class="small">Lagerbestand öffnen</a>
                                            </td>
                                            <td v-else class="text-muted small">–</td>
                                        </tr>
                                        <tr v-if="verfuegbarkeitItems.length === 0">
                                            <td colspan="5" class="text-center text-muted py-3">Keine Abgabeeinheiten gefunden</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div class="d-flex flex-wrap justify-content-between align-items-center mt-3">
                                <div class="small text-muted">{{ verfuegbarkeitRangeText }}</div>
                                <div class="d-flex gap-2 align-items-center">
                                    <button class="btn btn-outline-secondary btn-sm"
                                            :disabled="verfuegbarkeitPage <= 1"
                                            @click="previousVerfuegbarkeitPage">Zurück</button>
                                    <span class="small">Seite {{ verfuegbarkeitPage }} von {{ verfuegbarkeitPageCount }}</span>
                                    <button class="btn btn-outline-secondary btn-sm"
                                            :disabled="verfuegbarkeitPage >= verfuegbarkeitPageCount"
                                            @click="nextVerfuegbarkeitPage">Weiter</button>
                                </div>
                                <button class="btn btn-primary"
                                        :disabled="verfuegbarkeitSaving || verfuegbarkeitDirtyCount === 0"
                                        @click="saveVerfuegbarkeit">
                                    <i class="bi bi-check-lg"></i> Speichern
                                </button>
                            </div>
                        </template>
                    </div>
                </template>

                <template v-else-if="tab === 'praeparat_bereinigung'">
                    <p class="text-muted">
                        Zeigt Präparate (<code>vs_med_typ</code>), die vermutlich dasselbe Präparat sind
                        (gleicher Namensanfang samt Wirkstärke, gleicher Lieferant, gleiche Art), aber als
                        mehrere separate Zeilen angelegt wurden - reine Vorschlagsliste, ändert nichts, bis
                        "Zusammenführen" bestätigt wird. Führt nur <code>vs_med_typ</code>/
                        <code>vs_medikament.med_typ_id</code> zusammen, rührt nie an
                        Behandlungspositionen, Zugängen, Stapos oder den Bezeichnungen der
                        Abgabeeinheiten. Kein Undo außer über eine Datenbank-Rücksicherung.
                    </p>

                    <button class="btn btn-outline-secondary btn-sm mb-3" :disabled="praeparatLoading" @click="loadPraeparatVorschlaege">
                        <i class="bi bi-arrow-clockwise"></i> Vorschläge neu laden
                    </button>

                    <div v-if="praeparatLoading" class="text-center py-4"><div class="loading-spinner"></div></div>

                    <template v-else-if="praeparatVorschlaege">
                        <p v-if="!praeparatVorschlaege.length" class="text-muted">
                            Keine Zusammenführungs-Vorschläge gefunden.
                        </p>

                        <div v-for="g in praeparatVorschlaege" :key="groupKey(g)" class="form-card mb-3">
                            <h6>{{ g.praefix }}</h6>
                            <table class="table table-sm align-middle">
                                <thead>
                                    <tr>
                                        <th title="Als Ziel behalten">Ziel</th>
                                        <th>Bezeichnung</th>
                                        <th>Art</th>
                                        <th>Lieferant-ID</th>
                                        <th>Wirkstoffe</th>
                                        <th>Zulassung</th>
                                        <th>Abgabeeinheiten</th>
                                        <th>Referenzen (Beh./Zugang/Stapos)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="m in g.mitglieder" :key="m.id">
                                        <td>
                                            <input type="radio" :name="'ziel_' + groupKey(g)" :value="m.id"
                                                   :checked="praeparatZiel[groupKey(g)] === m.id"
                                                   @change="praeparatZiel[groupKey(g)] = m.id">
                                        </td>
                                        <td>{{ m.bezeichnung }}</td>
                                        <td>{{ m.art }}</td>
                                        <td>{{ m.lieferant_id ?? '-' }}</td>
                                        <td>{{ m.wirkstoffe || '-' }}</td>
                                        <td>{{ m.zulassung || '-' }}</td>
                                        <td>{{ m.abgabeeinheiten.anzahl }}</td>
                                        <td>{{ m.abgabeeinheiten.vs_behposition }} / {{ m.abgabeeinheiten.vs_med_zugang }} / {{ m.abgabeeinheiten.vs_stapos }}</td>
                                    </tr>
                                </tbody>
                            </table>
                            <div class="mb-2" style="max-width: 420px;">
                                <label class="form-label small text-muted mb-1">
                                    Bezeichnung des zusammengeführten Präparats
                                    <span v-if="g.vorschlag_bezeichnung" title="Automatisch vorgeschlagen: Präfix + Wirkstärke, Packungsgröße abgeschnitten">
                                        <i class="bi bi-magic"></i>
                                    </span>
                                </label>
                                <input type="text" class="form-control form-control-sm" v-model="praeparatBezeichnung[groupKey(g)]">
                            </div>
                            <button class="btn btn-primary btn-sm" :disabled="praeparatMerging === groupKey(g)" @click="praeparatZusammenfuehren(g)">
                                <span v-if="praeparatMerging === groupKey(g)"><span class="loading-spinner me-2"></span>Wird zusammengeführt...</span>
                                <span v-else><i class="bi bi-arrows-collapse"></i> Zusammenführen (markiertes Präparat behalten)</span>
                            </button>
                        </div>
                    </template>
                </template>
            </template>
        </div>
    </div>

    <script src="../node_modules/vue/dist/vue.global.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../vs_office_inc/app.js?v=<?php echo $vs_app26_js_version; ?>"></script>
    <script>
        const { createApp } = Vue;
        const PERMS = {
            is_sysadmin: <?php echo json_encode($is_sysadmin === '1'); ?>,
        };

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    perms: PERMS,
                    tab: 'migrationen',
                    database: '',
                    migrations: [],
                    loading: false,
                    applying: null,
                    expanded: null,
                    message: null,
                    configFile: null,
                    target: 'neu',
                    constring: '',
                    checking: false,
                    checkResult: null,
                    praeparatVorschlaege: null,
                    praeparatLoading: false,
                    praeparatZiel: {},
                    praeparatBezeichnung: {},
                    praeparatMerging: null,
                    verfuegbarkeitItems: [],
                    verfuegbarkeitDirty: {},
                    verfuegbarkeitQ: '',
                    verfuegbarkeitPage: 1,
                    verfuegbarkeitPerPage: 20,
                    verfuegbarkeitTotal: 0,
                    verfuegbarkeitLoading: false,
                    verfuegbarkeitSaving: false,
                    verfuegbarkeitOhneBezeichnung: 0,
                    verfuegbarkeitBetroffene: 0,
                    verfuegbarkeitSearchTimer: null,
                };
            },
            computed: {
                verfuegbarkeitPageCount() {
                    return Math.max(1, Math.ceil(this.verfuegbarkeitTotal / this.verfuegbarkeitPerPage));
                },
                verfuegbarkeitDirtyCount() {
                    return Object.keys(this.verfuegbarkeitDirty).length;
                },
                verfuegbarkeitRangeText() {
                    if (this.verfuegbarkeitTotal === 0) return 'Keine Einträge';
                    const start = (this.verfuegbarkeitPage - 1) * this.verfuegbarkeitPerPage + 1;
                    const end = Math.min(this.verfuegbarkeitPage * this.verfuegbarkeitPerPage, this.verfuegbarkeitTotal);
                    return `${start}-${end} von ${this.verfuegbarkeitTotal}`;
                },
            },
            methods: {
                selectTab(name) {
                    this.tab = name;
                    if (name === 'praeparat_bereinigung' && this.praeparatVorschlaege === null) this.loadPraeparatVorschlaege();
                    if (name === 'lager_verfuegbarkeit') {
                        if (this.verfuegbarkeitItems.length === 0) this.loadVerfuegbarkeit();
                    }
                },
                formatTime(unix) {
                    if (!unix) return '';
                    return new Date(unix * 1000).toLocaleString('de-DE');
                },
                toggleSql(filename) {
                    this.expanded = this.expanded === filename ? null : filename;
                },
                onConfigFileChange(e) {
                    this.configFile = e.target.files[0] || null;
                },
                async runConfigCheck() {
                    if (!this.configFile) return;
                    this.checking = true;
                    this.checkResult = null;
                    try {
                        const fd = new FormData();
                        fd.append('config_file', this.configFile);
                        fd.append('target', this.target);
                        if (this.target === 'custom') fd.append('constring', this.constring);
                        const res = await this.apiFetch('./migrationstool-api.php?action=config_check/run', { method: 'POST', body: fd });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Prüfung fehlgeschlagen');
                        this.checkResult = data;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.checking = false;
                    }
                },
                async loadList() {
                    this.loading = true;
                    try {
                        const res = await this.apiFetch('./migrationstool-api.php?action=migration/list');
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.database = data.database;
                        this.migrations = data.migrations;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                async applyMigration(m) {
                    if (!await this.confirmText(`Migration "${m.filename}" jetzt gegen die Datenbank "${this.database}" ausführen?`, 'Ausführen')) return;
                    this.applying = m.filename;
                    try {
                        const res = await this.apiFetch(`./migrationstool-api.php?action=migration/apply/${encodeURIComponent(m.filename)}`, { method: 'POST' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Migration fehlgeschlagen');
                        this.showMessage(`Migration "${m.filename}" angewendet`, 'success');
                        await this.loadList();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.applying = null;
                    }
                },
                async loadVerfuegbarkeit() {
                    this.verfuegbarkeitLoading = true;
                    try {
                        const params = new URLSearchParams({
                            page: String(this.verfuegbarkeitPage),
                            per_page: String(this.verfuegbarkeitPerPage),
                            q: this.verfuegbarkeitQ,
                        });
                        const res = await this.apiFetch(`../tools/medikament-verfuegbarkeit-api.php?action=medikament/list&${params}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.verfuegbarkeitItems = data.items;
                        this.verfuegbarkeitTotal = data.total;
                        this.verfuegbarkeitPage = data.page;
                        this.verfuegbarkeitOhneBezeichnung = data.ohne_bezeichnung_verfuegbar || 0;
                        this.verfuegbarkeitBetroffene = data.betroffene_benannte_verfuegbar || 0;
                        this.verfuegbarkeitDirty = {};
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.verfuegbarkeitLoading = false;
                    }
                },
                onVerfuegbarkeitSearch() {
                    clearTimeout(this.verfuegbarkeitSearchTimer);
                    this.verfuegbarkeitSearchTimer = setTimeout(() => {
                        this.verfuegbarkeitPage = 1;
                        this.loadVerfuegbarkeit();
                    }, 300);
                },
                changeVerfuegbarkeitPerPage() {
                    this.verfuegbarkeitPage = 1;
                    this.loadVerfuegbarkeit();
                },
                toggleVerfuegbarkeit(item, event) {
                    item.verfuegbar = event.target.checked ? '1' : '0';
                    this.verfuegbarkeitDirty = { ...this.verfuegbarkeitDirty, [item.id]: true };
                },
                previousVerfuegbarkeitPage() {
                    if (this.verfuegbarkeitPage <= 1) return;
                    this.verfuegbarkeitPage--;
                    this.loadVerfuegbarkeit();
                },
                nextVerfuegbarkeitPage() {
                    if (this.verfuegbarkeitPage >= this.verfuegbarkeitPageCount) return;
                    this.verfuegbarkeitPage++;
                    this.loadVerfuegbarkeit();
                },
                async saveVerfuegbarkeit() {
                    if (this.verfuegbarkeitDirtyCount === 0) return;
                    const items = this.verfuegbarkeitItems
                        .filter(item => this.verfuegbarkeitDirty[item.id])
                        .map(item => ({ id: item.id, verfuegbar: item.verfuegbar }));
                    this.verfuegbarkeitSaving = true;
                    try {
                        const res = await this.apiFetch('../tools/medikament-verfuegbarkeit-api.php?action=medikament/save', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ items }),
                        });
                        const data = await res.json();
                        if (!res.ok) {
                            if (data.blocked) await this.loadVerfuegbarkeit();
                            throw new Error(data.error || 'Fehler beim Speichern');
                        }
                        this.verfuegbarkeitDirty = {};
                        this.showMessage(`${data.updated} Änderung(en) gespeichert`, 'success');
                        await this.loadVerfuegbarkeit();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.verfuegbarkeitSaving = false;
                    }
                },
                async setOhneBezeichnungUnverfuegbar() {
                    if (!await this.confirmText(`Alle Abgabeeinheiten ohne Bezeichnung werden auf "nein" gesetzt.\n\nBetroffen: ${this.verfuegbarkeitOhneBezeichnung} Eintrag/Einträge.`, 'Ausführen')) return;
                    this.verfuegbarkeitSaving = true;
                    try {
                        const res = await this.apiFetch('../tools/medikament-verfuegbarkeit-api.php?action=medikament/set-ohne-bezeichnung', {
                            method: 'POST',
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Speichern');
                        this.verfuegbarkeitDirty = {};
                        this.showMessage(`${data.updated} Eintrag/Einträge auf "nein" gesetzt`, 'success');
                        await this.loadVerfuegbarkeit();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.verfuegbarkeitSaving = false;
                    }
                },
                groupKey(g) {
                    return g.mitglieder.map(m => m.id).join('-');
                },
                async loadPraeparatVorschlaege() {
                    this.praeparatLoading = true;
                    try {
                        const res = await this.apiFetch('./migrationstool-api.php?action=praeparat_bereinigung/vorschlaege');
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.praeparatVorschlaege = data;
                        for (const g of data) {
                            const key = this.groupKey(g);
                            if (!(key in this.praeparatZiel)) this.praeparatZiel[key] = g.mitglieder[0].id;
                            if (!(key in this.praeparatBezeichnung)) {
                                this.praeparatBezeichnung[key] = g.vorschlag_bezeichnung || g.mitglieder[0].bezeichnung;
                            }
                        }
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.praeparatLoading = false;
                    }
                },
                async praeparatZusammenfuehren(g) {
                    const key = this.groupKey(g);
                    const zielId = this.praeparatZiel[key] ?? g.mitglieder[0].id;
                    const ziel = g.mitglieder.find(m => m.id === zielId);
                    const quellen = g.mitglieder.filter(m => m.id !== zielId);
                    if (!quellen.length) return;
                    const neueBezeichnung = (this.praeparatBezeichnung[key] || '').trim();
                    const anzahlAbgabeeinheiten = quellen.reduce((s, m) => s + m.abgabeeinheiten.anzahl, 0);
                    const hinweis = quellen.map(m =>
                        `- ${m.bezeichnung} (${m.abgabeeinheiten.anzahl} Abgabeeinheit(en), ` +
                        `${m.abgabeeinheiten.vs_behposition} Behandlungspositionen, ${m.abgabeeinheiten.vs_med_zugang} Zugänge)`
                    ).join('\n');
                    const bezeichnungHinweis = neueBezeichnung && neueBezeichnung !== ziel.bezeichnung
                        ? `\n\nDas zusammengeführte Präparat wird dabei in "${neueBezeichnung}" umbenannt ` +
                          `(nur der Präparat-Name - die Bezeichnungen der einzelnen Abgabeeinheiten bleiben unverändert).`
                        : '';
                    if (!await this.confirmText(
                        `"${ziel.bezeichnung}" wird behalten, folgende Präparate werden darin aufgelöst:\n${hinweis}\n\n` +
                        `${anzahlAbgabeeinheiten} Abgabeeinheit(en) werden auf "${ziel.bezeichnung}" umgehängt, die ` +
                        `Quell-Präparate danach gelöscht. Nicht rückgängig zu machen (außer über eine ` +
                        `Datenbank-Rücksicherung).${bezeichnungHinweis}\n\nFortfahren?`, 'Zusammenführen'
                    )) return;

                    this.praeparatMerging = key;
                    try {
                        for (const quelle of quellen) {
                            const res = await this.apiFetch('./migrationstool-api.php?action=praeparat_bereinigung/zusammenfuehren', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify({
                                    source_med_typ_id: quelle.id, target_med_typ_id: ziel.id,
                                    neue_bezeichnung: neueBezeichnung,
                                }),
                            });
                            const data = await res.json();
                            if (!res.ok) throw new Error(data.error || 'Zusammenführen fehlgeschlagen');
                        }
                        this.showMessage(`"${neueBezeichnung || ziel.bezeichnung}" zusammengeführt`, 'success');
                        await this.loadPraeparatVorschlaege();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                        await this.loadPraeparatVorschlaege();
                    } finally {
                        this.praeparatMerging = null;
                    }
                },
            },
            mounted() {
                if (this.perms.is_sysadmin) this.loadList();
                const params = new URLSearchParams(window.location.search);
                if (params.get('tab') === 'lager_verfuegbarkeit') {
                    this.selectTab('lager_verfuegbarkeit');
                }
            }
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
