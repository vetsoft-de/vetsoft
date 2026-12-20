<?php
/*
 *      lagerbestand.php
 *      Lagerbestandsfuehrung mit Vue.js & Bootstrap 5.
 *
 *      Bildet tools/med_bilanz.php und tools/impfung_bilanz.php nach (siehe
 *      ausfuehrlichen Kommentar in lagerbestand-api.php): Zugang
 *      (manuell erfasste Lieferungen) minus Abgang (aus Leistungen) ergibt
 *      einen laufenden Bestand innerhalb eines gewaehlten Zeitraums, sowohl
 *      fuer Medikamente als auch Impfungen. Futter/Verbrauchsmaterial/Waren
 *      haben im Original keine solche Zugangs-/Bilanz-Funktion und bleiben
 *      deshalb aussen vor.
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
    <title>Lagerbestand - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <style>
        .stat-card {
            background: #f8f9fa;
            border-radius: 0.375rem;
            padding: 1rem;
            text-align: center;
        }

        .stat-card .stat-value {
            font-size: 1.4rem;
            font-weight: 600;
            color: var(--bs-primary);
        }

        .stat-card .stat-label {
            font-size: 0.8rem;
            color: #6c757d;
        }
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
                    <i class="bi bi-box-seam"></i> Lagerbestand
                    <a href="../hilfe/handbuch.html#lagerbestand" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                    <a href="../hilfe/handbuch.html#lagerbestand" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="form-card mb-4">
                <div class="row g-3 align-items-end">
                    <div class="col-md-2">
                        <label class="form-label">Typ</label>
                        <select class="form-select" v-model="typ" @change="onTypChange">
                            <option value="medikament">Medikament</option>
                            <option value="impfung">Impfung</option>
                        </select>
                    </div>
                    <!-- Typeahead statt natives <select> - bei ~2100 Medikamenten/
                         Impfungen in einer alphabetischen Liste unbenutzbar. Die
                         Optionsliste ist ueber lookups[typ] ohnehin schon komplett
                         clientseitig geladen (loadLookups()), hier nur clientseitig
                         gefiltert, kein zusaetzlicher Server-Request noetig. -->
                    <div class="col-md-4 position-relative">
                        <label class="form-label">{{ typ === 'medikament' ? 'Medikament' : 'Impfung' }}</label>
                        <input type="text" class="form-control" v-model="itemSuche"
                               @input="resetArtikel(); itemSucheGeaendert()" @focus="itemSucheGeaendert"
                               @keydown="itemSucheKeydown"
                               placeholder="suchen...">
                        <div v-if="itemTreffer.length" class="list-group position-absolute w-100 shadow-sm"
                             style="z-index: 1000; max-height: 220px; overflow-y: auto;">
                            <button v-for="(opt, i) in itemTreffer" :key="opt.value" type="button"
                                    class="list-group-item list-group-item-action py-1 small"
                                    :class="{ active: i === itemSelectedIndex }"
                                    @click="itemWaehlen(opt)">
                                {{ artikelLabel(opt) }}
                            </button>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Beginn</label>
                        <input type="date" class="form-control" v-model="beginn">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Ende</label>
                        <input type="date" class="form-control" v-model="ende">
                    </div>
                    <div class="col-md-2">
                        <button class="btn btn-primary w-100" :disabled="!itemId || loading" @click="loadBilanz">
                            <span v-if="loading"><span class="loading-spinner me-2"></span>Lädt...</span>
                            <span v-else>Berechnen</span>
                        </button>
                    </div>
                </div>
            </div>

            <div v-if="!itemId" class="empty-state form-card">
                <i class="bi bi-box-seam"></i>
                <p>Typ, Artikel und Zeitraum wählen, dann "Berechnen"</p>
            </div>

            <template v-else-if="bilanz">
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <div class="stat-card">
                            <div class="stat-value">{{ bilanz.zugang_summe }}</div>
                            <div class="stat-label">Zugang (Zeitraum)</div>
                            <small v-if="bilanz.bestandskorrektur_summe" class="text-muted">
                                Bestandskorrekturen: {{ bilanz.bestandskorrektur_summe > 0 ? '+' : '' }}{{ bilanz.bestandskorrektur_summe }}
                            </small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="stat-card">
                            <div class="stat-value">{{ bilanz.abgang_summe }}</div>
                            <div class="stat-label">Abgang (Zeitraum)</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="stat-card">
                            <div class="stat-value" :class="bilanz.bestand >= 0 ? 'text-success' : 'text-danger'">{{ bilanz.bestand }}</div>
                            <div class="stat-label">Bestand am Ende des Zeitraums</div>
                        </div>
                    </div>
                </div>

                <div class="form-card mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h5 class="mb-0">{{ zugangForm && zugangForm.id ? 'Lieferung bearbeiten' : 'Neue Lieferung erfassen' }}</h5>
                        <button v-if="perms.can_insert" class="btn btn-sm btn-primary" @click="newZugang">
                            <i class="bi bi-plus-circle"></i> Neu
                        </button>
                    </div>
                    <form v-if="zugangForm" @submit.prevent="saveZugang" class="row g-3 align-items-end">
                        <div class="col-md-2">
                            <label class="form-label">Datum *</label>
                            <input type="date" class="form-control" v-model="zugangForm.datum" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Menge *</label>
                            <input type="number" step="0.01" class="form-control" v-model.number="zugangForm.menge" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Lieferant</label>
                            <select class="form-select" v-model="zugangForm.lieferant">
                                <option value="">–</option>
                                <option v-for="l in lookups.lieferant || []" :key="l" :value="l">{{ l }}</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Memo</label>
                            <input type="text" class="form-control" v-model="zugangForm.memo">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Einkaufspreis (€)</label>
                            <input type="number" step="0.01" class="form-control" v-model.number="zugangForm.preis">
                        </div>
                        <div class="col-md-2">
                            <label for="zugang-charge" class="form-label">Charge</label>
                            <input id="zugang-charge" class="form-control" v-model="zugangForm.charge"
                                   :maxlength="typ === 'medikament' ? 100 : 20">
                        </div>
                        <div class="col-md-2">
                            <label for="zugang-verfall" class="form-label">Verfalldatum</label>
                            <input id="zugang-verfall" type="date" class="form-control" v-model="zugangForm.verfalldatum">
                        </div>
                        <div class="col-12">
                            <div v-if="typ === 'medikament'" class="d-flex gap-3 small">
                                <span class="text-muted">Einkaufspreis am Medikament:</span>
                                <div class="form-check form-check-inline">
                                    <input type="radio" class="form-check-input" id="pa1" value="1" v-model="zugangForm.preis_aendern">
                                    <label class="form-check-label" for="pa1">immer anpassen</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input type="radio" class="form-check-input" id="pa2" value="2" v-model="zugangForm.preis_aendern">
                                    <label class="form-check-label" for="pa2">nur bei Preissteigerung</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input type="radio" class="form-check-input" id="pa0" value="0" v-model="zugangForm.preis_aendern">
                                    <label class="form-check-label" for="pa0">nicht anpassen</label>
                                </div>
                            </div>
                            <div v-else-if="typ === 'impfung'" class="d-flex gap-3 small">
                                <span class="text-muted">Charge/Verfalldatum/Preis am Impfstoff:</span>
                                <div class="form-check form-check-inline">
                                    <input type="radio" class="form-check-input" id="ca1" value="1" v-model="zugangForm.charge_aendern">
                                    <label class="form-check-label" for="ca1">aktualisieren</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input type="radio" class="form-check-input" id="ca0" value="0" v-model="zugangForm.charge_aendern">
                                    <label class="form-check-label" for="ca0">nicht aktualisieren</label>
                                </div>
                            </div>
                        </div>
                        <div v-if="!zugangForm.id" class="col-12">
                            <div class="form-check">
                                <input id="zugang-minusbestand" type="checkbox" class="form-check-input"
                                       v-model="zugangForm.minusbestand_nullsetzen" aria-describedby="zugang-minusbestand-hilfe">
                                <label for="zugang-minusbestand" class="form-check-label">Minusbestand vor der Lieferung auf 0 setzen</label>
                                <div id="zugang-minusbestand-hilfe" class="form-text">
                                    Ankreuzen, wenn vor der Lieferung tatsächlich kein Bestand mehr da war.
                                    Vetsoft gleicht einen Minusbestand am Lieferdatum separat aus.
                                </div>
                            </div>
                        </div>
                        <div class="col-md-2 d-flex gap-2">
                            <button type="submit" class="btn btn-primary btn-sm" :disabled="saving">Speichern</button>
                            <button type="button" class="btn btn-secondary btn-sm" @click="zugangForm = null">Abbrechen</button>
                        </div>
                    </form>

                    <div v-if="zugaenge.length" class="table-responsive">
                        <table class="table table-sm mt-3">
                            <thead>
                                <tr>
                                    <th>Datum</th><th>Menge</th><th>Lieferant</th><th>Memo</th>
                                    <th>EK</th><th>Charge</th><th>Verfalldatum</th><th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="z in zugaenge" :key="z.id">
                                    <td>{{ z.datum }}</td><td>{{ z.menge }}</td><td>{{ z.lieferant }}</td><td>{{ z.memo }}</td>
                                    <td>{{ (z.preis || 0).toFixed(2) }} €</td>
                                    <td>{{ z.charge }}</td>
                                    <td>{{ z.verfalldatum }}</td>
                                    <td class="text-end">
                                        <button v-if="perms.can_edit" class="btn btn-sm btn-outline-secondary" @click="editZugang(z)"><i class="bi bi-pencil"></i></button>
                                        <button v-if="perms.can_delete" class="btn btn-sm btn-outline-danger" @click="deleteZugang(z)"><i class="bi bi-trash2"></i></button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="form-card mb-4" ref="ausbuchungBereich">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h5 class="mb-0">Manuelle Ausbuchung</h5>
                        <button v-if="perms.can_insert" type="button" class="btn btn-sm btn-warning"
                                @click="newAusbuchung()">
                            <i class="bi bi-box-arrow-down"></i> Ausbuchen
                        </button>
                    </div>
                    <form v-if="ausbuchungForm" @submit.prevent="saveAusbuchung" class="row g-3 align-items-end">
                        <div class="col-md-2">
                            <label for="ausbuchung-datum" class="form-label">Datum</label>
                            <input id="ausbuchung-datum" type="date" class="form-control" v-model="ausbuchungForm.datum">
                        </div>
                        <div class="col-md-2">
                            <label for="ausbuchung-menge" class="form-label">Menge *</label>
                            <input id="ausbuchung-menge" ref="ausbuchungMenge" type="number" step="0.001" min="0.001"
                                   class="form-control" v-model.number="ausbuchungForm.menge" required>
                        </div>
                        <div class="col-md-3">
                            <label for="ausbuchung-grund" class="form-label">Grund *</label>
                            <select id="ausbuchung-grund" class="form-select" v-model="ausbuchungForm.grund" required>
                                <option value="">Grund wählen</option>
                                <option>Nichtverkauf</option>
                                <option>verfallen</option>
                                <option>beschädigt</option>
                                <option>entsorgt</option>
                                <option>zurückgerufen</option>
                                <option>historische Altlast</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="ausbuchung-charge" class="form-label">Charge</label>
                            <input id="ausbuchung-charge" class="form-control" v-model="ausbuchungForm.charge" maxlength="100">
                        </div>
                        <div class="col-md-2">
                            <label for="ausbuchung-verfall" class="form-label">Verfalldatum</label>
                            <input id="ausbuchung-verfall" type="date" class="form-control" v-model="ausbuchungForm.verfalldatum">
                        </div>
                        <div class="col-md-8">
                            <label for="ausbuchung-memo" class="form-label">Memo</label>
                            <input id="ausbuchung-memo" class="form-control" v-model="ausbuchungForm.memo" maxlength="500">
                        </div>
                        <div class="col-md-4 d-flex gap-2">
                            <button type="submit" class="btn btn-warning btn-sm" :disabled="savingAusbuchung">Ausbuchen</button>
                            <button type="button" class="btn btn-secondary btn-sm" @click="ausbuchungForm = null">Abbrechen</button>
                        </div>
                    </form>

                    <div v-if="letzteAusbuchung" class="alert alert-warning mt-3 mb-0 py-2">
                        <strong>Abgangsbuchung {{ letzteAusbuchung.id }}:</strong>
                        {{ letzteAusbuchung.datum }}, {{ letzteAusbuchung.menge }} –
                        {{ letzteAusbuchung.grund }}
                        <span v-if="letzteAusbuchung.verfuegbarkeit_nein">; Verfügbarkeit wurde auf „nein“ gesetzt.</span>
                    </div>

                    <div v-if="ausbuchungen.length" class="table-responsive">
                        <table class="table table-sm mt-3 mb-0">
                            <thead><tr><th>Datum</th><th>Menge</th><th>Grund</th><th>Charge / Verfall</th><th>Memo</th><th>Erfasst von / am</th><th></th></tr></thead>
                            <tbody>
                                <tr v-for="a in ausbuchungen" :key="a.id">
                                    <td>{{ a.datum }}</td>
                                    <td>{{ a.menge < 0 ? '+' : '−' }}{{ Math.abs(a.menge) }}</td>
                                    <td>
                                        {{ a.grund }}
                                        <small class="d-block text-muted">#{{ a.id }}</small>
                                    </td>
                                    <td>{{ [a.charge, a.verfalldatum].filter(Boolean).join(' / ') }}</td>
                                    <td>{{ a.memo }}</td>
                                    <td>{{ a.user_kurz }}<small class="d-block text-muted">{{ a.angelegt_am }}</small></td>
                                    <td class="text-end">
                                        <span v-if="a.gegenbuchung_id" class="small text-muted">Korrigiert durch #{{ a.gegenbuchung_id }}</span>
                                        <button v-else-if="perms.can_delete && !a.gegenbuchung_fuer" type="button"
                                                class="btn btn-sm btn-outline-secondary" :disabled="savingAusbuchung"
                                                @click="undoAusbuchung(a)">
                                            Rückgängig
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="form-card">
                    <h5>Bewegungen im Zeitraum</h5>
                    <div v-if="bilanz.bewegungen.length === 0" class="text-muted small">Keine Bewegungen in diesem Zeitraum.</div>
                    <div v-else class="table-responsive">
                        <table class="table table-sm">
                            <thead><tr><th>Datum</th><th>Menge</th><th>Bestand</th><th>Bemerkung</th></tr></thead>
                            <tbody>
                                <tr v-for="(b, i) in bilanz.bewegungen" :key="i">
                                    <td>{{ b.datum }}</td>
                                    <td :class="b.menge >= 0 ? 'text-success' : 'text-danger'">{{ b.menge }}</td>
                                    <td>{{ b.bestand }}</td>
                                    <td>{{ b.bemerkung }}</td>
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
            can_insert: <?php echo json_encode($can_insert === '1'); ?>,
            can_edit: <?php echo json_encode($can_edit === '1'); ?>,
            can_delete: <?php echo json_encode($can_delete === '1'); ?>,
        };

        function isoDaysAgo(days) {
            const d = new Date();
            d.setDate(d.getDate() - days);
            return d.toISOString().slice(0, 10);
        }

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    perms: PERMS,
                    lookups: {},
                    typ: 'medikament',
                    itemId: '',
                    itemSuche: '',
                    itemTreffer: [],
                    itemSelectedIndex: 0,
                    beginn: isoDaysAgo(90),
                    ende: isoDaysAgo(0),
                    bilanz: null,
                    zugaenge: [],
                    zugangForm: null,
                    ausbuchungen: [],
                    ausbuchungForm: null,
                    letzteAusbuchung: null,
                    artikelVersion: 0,
                    loading: false,
                    saving: false,
                    savingAusbuchung: false,
                    message: null,
                };
            },
            methods: {
                async loadLookups() {
                    const res = await this.apiFetch('./lagerbestand-api.php?action=lookups');
                    this.lookups = await res.json();
                },
                onTypChange() {
                    this.itemId = '';
                    this.itemSuche = '';
                    this.itemTreffer = [];
                    this.resetArtikel();
                },
                artikelLabel(opt) {
                    return opt.verfuegbar === false ? opt.label + ' (nicht verfügbar)' : opt.label;
                },
                resetArtikel() {
                    this.artikelVersion++;
                    this.itemId = '';
                    this.loading = false;
                    this.bilanz = null;
                    this.zugaenge = [];
                    this.zugangForm = null;
                    this.ausbuchungen = [];
                    this.ausbuchungForm = null;
                    this.letzteAusbuchung = null;
                },
                itemSucheGeaendert() {
                    this.itemSelectedIndex = 0;
                    const q = this.itemSuche.trim().toLowerCase();
                    if (!q) {
                        this.itemTreffer = [];
                        return;
                    }
                    this.itemTreffer = (this.lookups[this.typ] || [])
                        .filter(opt => (opt.label || '').toLowerCase().includes(q))
                        .slice(0, 30);
                },
                // Gleiches Tastatur-Muster wie die Schnellerfassung in
                // karteikarte.php (onAllKeydown): Pfeiltasten bewegen
                // die Markierung, Enter uebernimmt den markierten Treffer.
                itemSucheKeydown(e) {
                    if (!this.itemTreffer.length) return;
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        this.itemSelectedIndex = Math.min(this.itemSelectedIndex + 1, this.itemTreffer.length - 1);
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        this.itemSelectedIndex = Math.max(this.itemSelectedIndex - 1, 0);
                    } else if (e.key === 'Enter') {
                        e.preventDefault();
                        const opt = this.itemTreffer[this.itemSelectedIndex];
                        if (opt) this.itemWaehlen(opt);
                    }
                },
                itemWaehlen(opt) {
                    if (String(opt.value) !== String(this.itemId)) {
                        this.resetArtikel();
                    }
                    this.itemId = opt.value;
                    this.itemSuche = this.artikelLabel(opt);
                    this.itemTreffer = [];
                },
                async loadBilanz() {
                    if (!this.itemId) return;
                    const version = this.artikelVersion;
                    this.loading = true;
                    try {
                        const artikel = new URLSearchParams({ typ: this.typ, item_id: this.itemId });
                        const zeitraum = new URLSearchParams({ beginn: this.beginn, ende: this.ende });
                        const laden = async (aktion) => {
                            const res = await this.apiFetch(`./lagerbestand-api.php?action=${aktion}&${artikel}&${zeitraum}`);
                            const data = await res.json();
                            if (!res.ok) throw new Error(data.error || 'Fehler beim Laden der Lagerdaten');
                            return data;
                        };
                        const [bilanz, zugaenge, ausbuchungen] = await Promise.all([
                            laden('bilanz'), laden('zugang/list'), laden('ausbuchung/list'),
                        ]);
                        if (this.artikelVersion !== version) return;
                        this.bilanz = bilanz;
                        this.zugaenge = zugaenge;
                        this.ausbuchungen = ausbuchungen;
                    } catch (error) {
                        if (this.artikelVersion === version) this.showMessage(error.message, 'danger');
                    } finally {
                        if (this.artikelVersion === version) this.loading = false;
                    }
                },
                newAusbuchung(verfall = null) {
                    this.ausbuchungForm = {
                        datum: isoDaysAgo(0),
                        menge: '',
                        grund: verfall ? 'verfallen' : '',
                        memo: '',
                        charge: verfall?.charge || '',
                        verfalldatum: verfall?.verfalldatum || '',
                    };
                    this.$nextTick(() => {
                        this.$refs.ausbuchungBereich?.scrollIntoView({ block: 'center' });
                        this.$refs.ausbuchungMenge?.focus({ preventScroll: true });
                    });
                },
                async saveAusbuchung() {
                    const version = this.artikelVersion;
                    this.savingAusbuchung = true;
                    try {
                        const payload = { ...this.ausbuchungForm, typ: this.typ, item_id: this.itemId };
                        const res = await this.apiFetch('./lagerbestand-api.php?action=ausbuchung/create', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(payload),
                        });
                        const data = await res.json();
                        if (version !== this.artikelVersion) return;
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Ausbuchen');
                        this.letzteAusbuchung = data;
                        this.showMessage(
                            `Abgangsbuchung ${data.id} erstellt: ${data.menge} ausgebucht` +
                            (data.verfuegbarkeit_nein ? ' – Verfügbarkeit auf „nein“ gesetzt' : ''),
                            'success'
                        );
                        this.ausbuchungForm = null;
                        await this.loadBilanz();
                    } catch (error) {
                        if (version === this.artikelVersion) this.showMessage(error.message, 'danger');
                    } finally {
                        this.savingAusbuchung = false;
                    }
                },
                async undoAusbuchung(a) {
                    const version = this.artikelVersion;
                    this.savingAusbuchung = true;
                    try {
                        const res = await this.apiFetch(`./lagerbestand-api.php?action=ausbuchung/rueckgaengig/${a.id}`, {
                            method: 'POST',
                        });
                        const data = await res.json();
                        if (version !== this.artikelVersion) return;
                        if (!res.ok) throw new Error(data.error || 'Fehler bei der Gegenbuchung');
                        this.letzteAusbuchung = null;
                        this.showMessage(`Gegenbuchung #${data.id} erstellt`, 'success');
                        await this.loadBilanz();
                    } catch (error) {
                        if (version === this.artikelVersion) this.showMessage(error.message, 'danger');
                    } finally {
                        this.savingAusbuchung = false;
                    }
                },
                newZugang() {
                    this.zugangForm = {
                        datum: this.ende, menge: 1, lieferant: '', memo: '', preis: 0,
                        preis_aendern: '2', charge: '', verfalldatum: '', charge_aendern: '1', minusbestand_nullsetzen: false,
                    };
                },
                editZugang(z) {
                    this.zugangForm = {
                        id: z.id, datum: z.datum, menge: z.menge, lieferant: z.lieferant, memo: z.memo,
                        preis: z.preis || 0, preis_aendern: '2',
                        charge: z.charge || '', verfalldatum: z.verfalldatum || '', charge_aendern: '1',
                    };
                },
                async saveZugang() {
                    const version = this.artikelVersion;
                    this.saving = true;
                    try {
                        const isEdit = !!this.zugangForm.id;
                        const payload = { ...this.zugangForm, typ: this.typ, item_id: this.itemId };
                        const url = isEdit
                            ? `./lagerbestand-api.php?action=zugang/update/${this.zugangForm.id}`
                            : './lagerbestand-api.php?action=zugang/create';
                        const res = await this.apiFetch(url, {
                            method: isEdit ? 'PUT' : 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(payload),
                        });
                        const data = await res.json();
                        if (version !== this.artikelVersion) return;
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Speichern');
                        const hinweise = [isEdit ? 'Lieferung geändert' : 'Lieferung erfasst', data.kaskade_hinweis];
                        if (data.bestandskorrektur_id) {
                            const menge = data.bestandskorrektur_menge.toLocaleString('de-DE', { maximumFractionDigits: 6 });
                            hinweise.push(`Bestandskorrektur #${data.bestandskorrektur_id}: +${menge}`);
                        }
                        this.showMessage(hinweise.filter(Boolean).join(' – '), 'success');
                        this.zugangForm = null;
                        await this.loadBilanz();
                    } catch (error) {
                        if (version === this.artikelVersion) this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                async deleteZugang(z) {
                    const version = this.artikelVersion;
                    try {
                        const params = new URLSearchParams({ typ: this.typ });
                        const res = await this.apiFetch(`./lagerbestand-api.php?action=zugang/delete/${z.id}&${params}`, { method: 'DELETE' });
                        const data = await res.json();
                        if (version !== this.artikelVersion) return;
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Löschen');
                        this.showMessage('Lieferung gelöscht', 'success');
                        await this.loadBilanz();
                    } catch (error) {
                        if (version === this.artikelVersion) this.showMessage(error.message, 'danger');
                    }
                },
            },
            mounted() {
                this.loadLookups().then(async () => {
                    const params = new URLSearchParams(window.location.search);
                    const typ = params.get('typ');
                    const itemId = params.get('item_id');
                    if (typ !== 'medikament' && typ !== 'impfung') return;
                    this.typ = typ;
                    if (!itemId) return;
                    const opt = (this.lookups[this.typ] || []).find(entry => String(entry.value) === String(itemId));
                    if (!opt) return;
                    this.itemWaehlen(opt);
                    await this.loadBilanz();
                    if (this.typ === typ && String(this.itemId) === itemId && params.get('ausbuchung') === 'verfall' && this.bilanz && this.perms.can_insert) {
                        this.newAusbuchung({
                            charge: params.get('charge'),
                            verfalldatum: params.get('verfalldatum'),
                        });
                    }
                });
            }
        }).component('app-alert', App26Alert).mount('#app');
    </script>
</body>
</html>
