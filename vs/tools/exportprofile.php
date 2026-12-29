<?php
/*
 * Verwaltung frei konfigurierbarer CSV-Exportprofile.
 * Die Profile sind reine Datentransfer-Profile; DATEV-/Lexware-Formate
 * bleiben separate geprüfte Exporte.
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";
include_once "../vs_lib/Buchhaltung/Exportprofil.php";

$db = new vs_db();
$db->connect();
office_login($db);
$db->close();

$darf_export = isset($can_view_umsatz) && $can_view_umsatz === '1';
$metadaten = \Vetsoft\Buchhaltung\Exportprofil::metadaten();
$perms = [
    'can_insert' => ($can_insert ?? '0') === '1',
    'can_edit' => ($can_edit ?? '0') === '1',
    'can_delete' => ($can_delete ?? '0') === '1',
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CSV-Exportprofile - VS-Office</title>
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

    <nav class="navbar navbar-expand-lg navbar-light bg-light border-bottom">
        <div class="container-fluid">
            <h1 class="navbar-brand mb-0">
                <i class="bi bi-sliders"></i> CSV-Exportprofile
                <small class="text-muted" style="font-size: 0.6em;">frei konfigurierbarer Datentransfer</small>
            </h1>
        </div>
    </nav>

    <main class="container-fluid py-4">
        <?php if (!$darf_export): ?>
        <div class="alert alert-warning" role="alert">
            Für Exportprofile fehlt die Berechtigung <strong>Umsatz einsehen</strong>.
        </div>
        <?php else: ?>
        <div id="app">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="alert alert-secondary small" role="note">
                Eigene Exportprofile erzeugen einen freien CSV-Datentransfer. Sie ersetzen
                keinen ausgeglichenen DATEV-/Lexware-Buchungsstapel und keine steuerliche Beratung.
                Die festen Exporte unter <em>Buchhaltungsjournal (ADDISON)</em> und
                <em>Buchhaltungsexport (Zahlungseingänge)</em> bleiben unverändert.
            </div>

            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h2 class="h5 mb-0">Gespeicherte Profile</h2>
                            <button v-if="perms.can_insert" type="button" class="btn btn-sm btn-primary" @click="neuesProfil">
                                <i class="bi bi-plus-circle"></i> Neu
                            </button>
                        </div>
                        <app-loading v-if="loadingListe"></app-loading>
                        <div v-else-if="profile.length === 0" class="empty-state">
                            <i class="bi bi-sliders"></i>
                            <p class="mb-2">Noch keine Exportprofile angelegt.</p>
                            <button v-if="perms.can_insert" type="button" class="btn btn-primary btn-sm" @click="neuesProfil">
                                Erstes Profil anlegen
                            </button>
                        </div>
                        <div v-else class="list-group">
                            <button v-for="p in profile" :key="p.id" type="button"
                                    class="list-group-item list-group-item-action"
                                    :class="{active: form && form.id === p.id}"
                                    @click="ladeProfil(p.id)">
                                <strong>{{ p.bezeichnung }}</strong>
                                <small class="d-block" :class="form && form.id === p.id ? 'text-white-50' : 'text-muted'">
                                    {{ p.konfiguration.spalten.length }} Spalten · {{ p.konfiguration.gruppen.length }} Datenbausteine
                                </small>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div v-if="!form" class="empty-state form-card">
                        <i class="bi bi-sliders"></i>
                        <p>Profil links auswählen oder ein neues Exportprofil anlegen.</p>
                    </div>

                    <div v-else class="form-card">
                        <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                            <div>
                                <h2 class="h5 mb-1">{{ form.id ? 'Exportprofil bearbeiten' : 'Neues Exportprofil' }}</h2>
                                <span v-if="form.id && dirty" class="badge text-bg-warning">ungespeicherte Änderungen</span>
                            </div>
                            <button v-if="form.id && perms.can_delete" type="button" class="btn btn-sm btn-outline-danger" @click="loescheProfil">
                                <i class="bi bi-trash"></i> Löschen
                            </button>
                        </div>

                        <div class="mb-3">
                            <label for="exportprofil-name" class="form-label">Bezeichnung *</label>
                            <input id="exportprofil-name" type="text" class="form-control" maxlength="80"
                                   v-model="form.bezeichnung" :disabled="!bearbeitbar">
                        </div>

                        <fieldset class="mb-4" :disabled="!bearbeitbar">
                            <legend class="h6">Datenbausteine</legend>
                            <div class="form-check mb-2" v-for="(gruppe, key) in meta.gruppen" :key="key">
                                <input class="form-check-input" type="checkbox" :id="'gruppe-' + key"
                                       :value="key" v-model="form.konfiguration.gruppen" @change="gruppenGeaendert">
                                <label class="form-check-label" :for="'gruppe-' + key">
                                    <strong>{{ gruppe.label }}</strong>
                                    <small class="d-block text-muted">{{ gruppe.hinweis }}</small>
                                </label>
                            </div>
                        </fieldset>

                        <fieldset class="mb-4" :disabled="!bearbeitbar">
                            <legend class="h6">Ausgabeformat</legend>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="fmt-trennzeichen" class="form-label">Trennzeichen</label>
                                    <select id="fmt-trennzeichen" class="form-select" v-model="form.konfiguration.format.trennzeichen">
                                        <option v-for="o in meta.formatOptionen.trennzeichen" :key="o.wert" :value="o.wert">{{ o.label }}</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label for="fmt-kodierung" class="form-label">Zeichenkodierung</label>
                                    <select id="fmt-kodierung" class="form-select" v-model="form.konfiguration.format.kodierung">
                                        <option v-for="o in meta.formatOptionen.kodierung" :key="o.wert" :value="o.wert">{{ o.label }}</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label for="fmt-datum" class="form-label">Datumsformat</label>
                                    <select id="fmt-datum" class="form-select" v-model="form.konfiguration.format.datum">
                                        <option v-for="o in meta.formatOptionen.datum" :key="o.wert" :value="o.wert">{{ o.label }}</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label for="fmt-zeilenende" class="form-label">Zeilenende</label>
                                    <select id="fmt-zeilenende" class="form-select" v-model="form.konfiguration.format.zeilenende">
                                        <option v-for="o in meta.formatOptionen.zeilenende" :key="o.wert" :value="o.wert">{{ o.label }}</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label for="fmt-dezimal" class="form-label">Dezimalzeichen</label>
                                    <select id="fmt-dezimal" class="form-select" v-model="form.konfiguration.format.dezimaltrennzeichen">
                                        <option v-for="o in meta.formatOptionen.dezimaltrennzeichen" :key="o.wert" :value="o.wert">{{ o.label }}</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label for="fmt-tausender" class="form-label">Tausenderzeichen</label>
                                    <select id="fmt-tausender" class="form-select" v-model="form.konfiguration.format.tausendertrennzeichen">
                                        <option v-for="o in meta.formatOptionen.tausendertrennzeichen" :key="o.wert" :value="o.wert">{{ o.label }}</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label for="fmt-vorzeichen" class="form-label">Beträge</label>
                                    <select id="fmt-vorzeichen" class="form-select" v-model="form.konfiguration.format.betrag_vorzeichen">
                                        <option v-for="o in meta.formatOptionen.betrag_vorzeichen" :key="o.wert" :value="o.wert">{{ o.label }}</option>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <div class="form-check">
                                        <input class="form-check-input" id="fmt-kopfzeile" type="checkbox" v-model="form.konfiguration.format.kopfzeile">
                                        <label class="form-check-label" for="fmt-kopfzeile">Spaltenüberschriften als erste Zeile ausgeben</label>
                                    </div>
                                </div>
                            </div>
                        </fieldset>

                        <fieldset class="mb-4" :disabled="!bearbeitbar">
                            <legend class="h6">Spalten</legend>
                            <p class="small text-muted mb-2">
                                Reihenfolge und Titel frei wählbar. Nicht belegte Felder anderer Datenbausteine bleiben leer.
                            </p>
                            <div v-if="form.konfiguration.spalten.length === 0" class="alert alert-warning small">
                                Bitte mindestens eine Spalte hinzufügen.
                            </div>
                            <div v-for="(spalte, index) in form.konfiguration.spalten" :key="spalte.feld" class="input-group input-group-sm mb-2">
                                <span class="input-group-text" style="min-width: 170px;">{{ feldLabel(spalte.feld) }}</span>
                                <input type="text" class="form-control" maxlength="80" v-model="spalte.titel" :aria-label="'Titel für ' + feldLabel(spalte.feld)">
                                <button type="button" class="btn btn-outline-secondary" :disabled="index === 0" @click="verschiebeSpalte(index, -1)" title="Nach oben">
                                    <i class="bi bi-arrow-up"></i>
                                </button>
                                <button type="button" class="btn btn-outline-secondary" :disabled="index === form.konfiguration.spalten.length - 1" @click="verschiebeSpalte(index, 1)" title="Nach unten">
                                    <i class="bi bi-arrow-down"></i>
                                </button>
                                <button type="button" class="btn btn-outline-danger" @click="entferneSpalte(index)" title="Entfernen">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                            <div class="input-group input-group-sm mt-3">
                                <select class="form-select" v-model="feldZumHinzufuegen" aria-label="Ausgabefeld auswählen">
                                    <option value="">Weiteres Feld hinzufügen …</option>
                                    <option v-for="f in verfuegbareFelder" :key="f.id" :value="f.id">{{ f.label }}</option>
                                </select>
                                <button type="button" class="btn btn-outline-primary" :disabled="!feldZumHinzufuegen" @click="fuegeSpalteHinzu">
                                    <i class="bi bi-plus-lg"></i> Hinzufügen
                                </button>
                            </div>
                        </fieldset>

                        <div class="alert alert-warning small" v-show="form.konfiguration.gruppen.includes('behandlungserloese') && form.konfiguration.gruppen.includes('zahlungen')">
                            Behandlungserlöse und Zahlungen sind zwei Perspektiven auf dieselben Vorgänge. Werden beide Bausteine gewählt,
                            können Beträge in einer Summe doppelt erscheinen. Das Profil erzeugt daraus keinen automatisch ausgeglichenen Buchungsstapel.
                        </div>

                        <div class="d-flex flex-wrap gap-2 border-top pt-3">
                            <button v-if="bearbeitbar" type="button" class="btn btn-primary" :disabled="saving" @click="speichereProfil">
                                <span v-if="saving"><span class="loading-spinner me-2"></span>Speichert …</span>
                                <span v-else><i class="bi bi-check-lg"></i> Profil speichern</span>
                            </button>
                            <button type="button" class="btn btn-outline-secondary" @click="form = null">Schließen</button>
                        </div>

                        <hr class="my-4">

                        <section aria-labelledby="exportprofil-vorschau">
                            <h3 id="exportprofil-vorschau" class="h6">Vorschau und Download</h3>
                            <div class="row g-2 align-items-end mb-3">
                                <div class="col-auto">
                                    <label for="exportprofil-von" class="form-label small">Von</label>
                                    <input id="exportprofil-von" type="date" class="form-control form-control-sm" v-model="exportVon" :max="exportBis">
                                </div>
                                <div class="col-auto">
                                    <label for="exportprofil-bis" class="form-label small">Bis</label>
                                    <input id="exportprofil-bis" type="date" class="form-control form-control-sm" v-model="exportBis" :min="exportVon">
                                </div>
                                <div class="col-auto">
                                    <button type="button" class="btn btn-sm btn-outline-primary" :disabled="vorschauLaden || zeitraumFehler" @click="ladeVorschau">
                                        <i class="bi bi-eye"></i> Vorschau
                                    </button>
                                </div>
                                <div class="col-auto">
                                    <a class="btn btn-sm btn-primary" :class="{disabled: !downloadBereit}"
                                       :href="downloadBereit ? downloadUrl : '#'" :aria-disabled="!downloadBereit"
                                       @click="!downloadBereit && $event.preventDefault()" target="_blank">
                                        <i class="bi bi-download"></i> CSV herunterladen
                                    </a>
                                </div>
                            </div>
                            <p v-if="zeitraumFehler" class="text-danger small">Das Enddatum liegt vor dem Startdatum.</p>
                            <p v-if="!form.id || dirty" class="small text-muted">
                                Für den Download muss das Profil gespeichert sein; Änderungen werden erst nach dem Speichern übernommen.
                            </p>
                            <p v-if="!form.konfiguration.gruppen.length" class="small text-muted">Bitte zuerst einen Datenbaustein wählen.</p>

                            <app-loading v-if="vorschauLaden"></app-loading>
                            <template v-else-if="vorschau">
                                <div v-if="vorschau.warnungen && vorschau.warnungen.length" class="alert alert-warning small">
                                    <div v-for="(w, i) in vorschau.warnungen" :key="i">{{ w }}</div>
                                </div>
                                <p class="small text-muted">
                                    {{ vorschau.zeilen.length }} von {{ vorschau.gesamt }} Zeile(n), maximal 100 angezeigt.
                                </p>
                                <div class="table-responsive border rounded" style="max-height: 420px;">
                                    <table class="table table-sm table-striped mb-0">
                                        <thead class="sticky-top bg-body">
                                            <tr>
                                                <th v-for="(s, i) in vorschau.spalten" :key="i">{{ s }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr v-if="vorschau.zeilen.length === 0">
                                                <td :colspan="vorschau.spalten.length" class="text-muted">Keine Zeilen im Zeitraum.</td>
                                            </tr>
                                            <tr v-for="(row, r) in vorschau.zeilen" :key="r">
                                                <td v-for="(wert, c) in row" :key="c" class="small">{{ wert }}</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </template>
                        </section>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </main>

    <?php if ($darf_export): ?>
    <script src="../node_modules/vue/dist/vue.global.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../vs_office_inc/app.js?v=<?php echo $vs_app26_js_version; ?>"></script>
    <script>
        const { createApp } = Vue;
        const EXPORT_META = <?php echo json_encode($metadaten, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const EXPORT_PERMS = <?php echo json_encode($perms); ?>;

        function exportHeute() {
            return new Date().toISOString().slice(0, 10);
        }
        function exportMonatsanfang() {
            const d = new Date();
            return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-01`;
        }

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    meta: EXPORT_META,
                    perms: EXPORT_PERMS,
                    profile: [],
                    form: null,
                    loadingListe: false,
                    saving: false,
                    vorschauLaden: false,
                    vorschau: null,
                    feldZumHinzufuegen: '',
                    exportVon: exportMonatsanfang(),
                    exportBis: exportHeute(),
                    dirty: false,
                    ignoreWatch: false,
                    message: null,
                };
            },
            computed: {
                bearbeitbar() {
                    if (!this.form) return false;
                    return this.form.id ? this.perms.can_edit : this.perms.can_insert;
                },
                zeitraumFehler() {
                    return Boolean(this.exportVon && this.exportBis && this.exportVon > this.exportBis);
                },
                verfuegbareFelder() {
                    if (!this.form) return [];
                    const gruppen = new Set(this.form.konfiguration.gruppen || []);
                    const gewaehlt = new Set((this.form.konfiguration.spalten || []).map(s => s.feld));
                    return Object.entries(this.meta.felder)
                        .filter(([id, def]) => !gewaehlt.has(id) && def.gruppen.some(g => gruppen.has(g)))
                        .map(([id, def]) => ({id, label: def.label}));
                },
                downloadBereit() {
                    return Boolean(this.form && this.form.id && !this.dirty && !this.zeitraumFehler);
                },
                downloadUrl() {
                    if (!this.form || !this.form.id || this.dirty || this.zeitraumFehler) return '#';
                    const params = new URLSearchParams({von: this.exportVon, bis: this.exportBis});
                    return `./exportprofile-api.php?action=profil/export/${this.form.id}&${params.toString()}`;
                },
            },
            watch: {
                form: {
                    handler() {
                        if (!this.ignoreWatch) this.dirty = true;
                    },
                    deep: true,
                },
            },
            methods: {
                feldLabel(id) {
                    return this.meta.felder[id] ? this.meta.felder[id].label : id;
                },
                async ladeListe() {
                    this.loadingListe = true;
                    try {
                        const res = await this.apiFetch('./exportprofile-api.php?action=profil/list');
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Exportprofile konnten nicht geladen werden');
                        this.profile = data.items;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loadingListe = false;
                    }
                },
                async setzeFormular(form, dirty = false) {
                    this.ignoreWatch = true;
                    this.form = form;
                    this.vorschau = null;
                    this.feldZumHinzufuegen = '';
                    await this.$nextTick();
                    this.dirty = dirty;
                    this.ignoreWatch = false;
                },
                async neuesProfil() {
                    const konfiguration = JSON.parse(JSON.stringify(this.meta.standard));
                    await this.setzeFormular({id: null, bezeichnung: '', konfiguration, _version: null});
                },
                async ladeProfil(id) {
                    try {
                        const res = await this.apiFetch(`./exportprofile-api.php?action=profil/get/${id}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Exportprofil konnte nicht geladen werden');
                        await this.setzeFormular(data);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                gruppenGeaendert() {
                    const gruppen = new Set(this.form.konfiguration.gruppen || []);
                    const erlaubt = new Set(
                        Object.entries(this.meta.felder)
                            .filter(([, def]) => def.gruppen.some(g => gruppen.has(g)))
                            .map(([id]) => id)
                    );
                    this.form.konfiguration.spalten = this.form.konfiguration.spalten.filter(s => erlaubt.has(s.feld));
                    this.vorschau = null;
                },
                fuegeSpalteHinzu() {
                    if (!this.feldZumHinzufuegen) return;
                    const id = this.feldZumHinzufuegen;
                    this.form.konfiguration.spalten.push({feld: id, titel: this.feldLabel(id)});
                    this.feldZumHinzufuegen = '';
                    this.vorschau = null;
                },
                entferneSpalte(index) {
                    this.form.konfiguration.spalten.splice(index, 1);
                    this.vorschau = null;
                },
                verschiebeSpalte(index, delta) {
                    const ziel = index + delta;
                    const spalten = this.form.konfiguration.spalten;
                    if (ziel < 0 || ziel >= spalten.length) return;
                    const [spalte] = spalten.splice(index, 1);
                    spalten.splice(ziel, 0, spalte);
                    this.vorschau = null;
                },
                async speichereProfil() {
                    this.saving = true;
                    try {
                        const payload = {
                            bezeichnung: this.form.bezeichnung,
                            konfiguration: this.form.konfiguration,
                        };
                        if (this.form.id) payload._version = this.form._version;
                        const url = this.form.id
                            ? `./exportprofile-api.php?action=profil/update/${this.form.id}`
                            : './exportprofile-api.php?action=profil/create';
                        const res = await this.apiFetch(url, {
                            method: this.form.id ? 'PUT' : 'POST',
                            headers: {'Content-Type': 'application/json'},
                            body: JSON.stringify(payload),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Speichern fehlgeschlagen');
                        this.showMessage('Exportprofil gespeichert', 'success');
                        await this.ladeListe();
                        await this.ladeProfil(data.id);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                async loescheProfil() {
                    if (!this.form || !this.form.id) return;
                    if (!await this.confirmText(`Exportprofil „${this.form.bezeichnung}“ wirklich löschen?`, 'Löschen')) return;
                    try {
                        const res = await this.apiFetch(`./exportprofile-api.php?action=profil/delete/${this.form.id}`, {method: 'DELETE'});
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Löschen fehlgeschlagen');
                        this.showMessage('Exportprofil gelöscht', 'success');
                        this.form = null;
                        await this.ladeListe();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async ladeVorschau() {
                    if (this.zeitraumFehler) return;
                    this.vorschauLaden = true;
                    try {
                        const res = await this.apiFetch('./exportprofile-api.php?action=profil/preview', {
                            method: 'POST',
                            headers: {'Content-Type': 'application/json'},
                            body: JSON.stringify({
                                konfiguration: this.form.konfiguration,
                                von: this.exportVon,
                                bis: this.exportBis,
                                limit: 100,
                            }),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Vorschau fehlgeschlagen');
                        this.vorschau = data;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.vorschauLaden = false;
                    }
                },
            },
            mounted() {
                this.ladeListe();
            },
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
    <?php endif; ?>
</body>
</html>
