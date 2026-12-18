<?php
/*
 *      tamg-meldungen.php
 *      Antibiotika-Meldung an HI-Tier (TAMG): Arbeitsliste der meldefaehigen
 *      Behandlungspositionen je Kalenderhalbjahr, Versand an HI-Tier und die
 *      Zuordnung der eigenen Abgabeeinheiten zu den amtlichen Packungen.
 *      Logik und Hintergrund siehe tamg-meldungen-api.php.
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
    <title>Antibiotika-Meldung (HI-Tier) - VS-Office</title>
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
                    <i class="bi bi-capsule"></i> Antibiotika-Meldung (HI-Tier)
                    <a href="../hilfe/handbuch.html#antibiotika-meldung" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
                <span v-if="system" class="badge" :class="system === 'prod' ? 'bg-danger' : 'bg-secondary'">
                    {{ system === 'prod' ? 'Produktion' : 'Testsystem' }}
                </span>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div v-if="geladen && !zugang" class="alert alert-warning">
                <i class="bi bi-exclamation-triangle"></i>
                Betriebsnummer und PIN für HI-Tier fehlen noch (Einstellungen → System:Sonstiges). Die Vorschau geht, Senden nicht.
            </div>
            <div v-if="geladen && katalogAnzahl === 0" class="alert alert-info">
                <i class="bi bi-info-circle"></i>
                Die amtliche Arzneimittelliste ist noch nicht eingelesen – im Reiter „Arzneimittel-Zuordnung“ nachholen.
            </div>

            <ul class="nav nav-tabs mb-3">
                <li class="nav-item"><a class="nav-link" :class="{active: tab === 'meldungen'}" href="#" @click.prevent="tab = 'meldungen'">Meldungen</a></li>
                <li class="nav-item"><a class="nav-link" :class="{active: tab === 'zuordnung'}" href="#" @click.prevent="openZuordnung()">Arzneimittel-Zuordnung</a></li>
            </ul>

            <!-- ============ Meldungen ============ -->
            <div v-show="tab === 'meldungen'" class="form-card">
                <div class="d-flex flex-wrap gap-3 align-items-end mb-3">
                    <div>
                        <label class="form-label mb-1">Halbjahr</label>
                        <select class="form-select form-select-sm" v-model="halbjahr" @change="loadList()">
                            <option v-for="h in halbjahre" :key="h.key" :value="h.key">{{ h.label }}</option>
                        </select>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="nurPflicht" v-model="nurPflicht">
                        <label class="form-check-label" for="nurPflicht">nur meldepflichtige</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="nurOffen" v-model="nurOffen">
                        <label class="form-check-label" for="nurOffen">nur offene</label>
                    </div>
                    <div class="ms-auto d-flex gap-2">
                        <button class="btn btn-sm btn-outline-secondary" :disabled="!auswahl.length || busy" @click="vorschau()" title="Zeigt die Meldesätze, ohne etwas zu senden">
                            <i class="bi bi-eye"></i> Vorschau
                        </button>
                        <button class="btn btn-sm btn-primary" :disabled="!auswahl.length || busy || !zugang || !canEdit" @click="senden()">
                            <i class="bi bi-send"></i> {{ auswahl.length }} melden
                        </button>
                    </div>
                </div>

                <div v-if="busy" class="mb-3">
                    <div class="progress" style="height: 6px;"><div class="progress-bar" :style="{width: fortschritt + '%'}"></div></div>
                </div>

                <app-loading v-if="loading"></app-loading>
                <div v-else-if="sichtbar.length === 0" class="empty-state">
                    <i class="bi bi-check-circle"></i>
                    <p>Keine Positionen für diese Auswahl</p>
                </div>
                <div v-else class="table-responsive">
                    <table class="table table-sm table-hover align-middle">
                        <thead>
                            <tr>
                                <th style="width: 2rem;"><input type="checkbox" class="form-check-input" :checked="alleGewaehlt" @change="alleWaehlen($event.target.checked)"></th>
                                <th>Datum</th>
                                <th>Besitzer / Patient</th>
                                <th>Tierart</th>
                                <th>Arzneimittel</th>
                                <th class="text-end">Menge</th>
                                <th>Art</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="i in sichtbar" :key="i.id" :class="{'table-light text-muted': i.status === 'ignoriert'}">
                                <td><input type="checkbox" class="form-check-input" :disabled="!waehlbar(i)" :value="i.id" v-model="auswahl"></td>
                                <td class="text-nowrap">{{ datumDe(i.datum) }}</td>
                                <td>
                                    <a :href="`karteikarte.php?besitzer_id=${i.besitzer_id}`" target="_blank" class="text-decoration-none">{{ i.besitzer }}</a>
                                    <div class="small text-muted">{{ i.patient }}</div>
                                </td>
                                <td>
                                    {{ i.tierart }}
                                    <div class="small text-muted" v-if="i.form">{{ formen[i.form] || i.form }}<span v-if="!i.pflicht"> · nicht meldepflichtig</span></div>
                                </td>
                                <td>
                                    {{ i.bezeichnung }}
                                    <div class="small text-muted" v-if="i.znr">{{ i.arznei_name || 'ZNR ' + i.znr }} · Packung {{ i.pid }}</div>
                                    <div class="small text-danger" v-for="p in i.probleme" :key="p"><i class="bi bi-exclamation-circle"></i> {{ p }}</div>
                                </td>
                                <td class="text-end text-nowrap">
                                    <span v-if="i.awmen !== null">{{ zahl(i.awmen) }} {{ einheiten[i.einheit] }}</span>
                                    <div v-if="i.stufe === 3 && waehlbar(i)" class="small">
                                        <input type="number" min="1" class="form-control form-control-sm d-inline-block text-end" style="width: 4.5rem;" v-model.number="behat[i.id]" title="Behandlungstage"> Tage
                                    </div>
                                </td>
                                <td>{{ i.typ === 'A' ? 'Abgabe' : 'Anwendung' }}</td>
                                <td>
                                    <span class="badge" :class="statusKlasse(i.status)">{{ statusText(i.status) }}</span>
                                    <div class="small text-muted" v-if="i.gemeldet_am && i.status !== 'offen'">{{ i.gemeldet_am }}</div>
                                    <div class="small" :class="i.status === 'fehler' ? 'text-danger' : 'text-muted'" v-if="i.antwort" style="white-space: pre-line; max-width: 28rem;">{{ i.antwort }}</div>
                                </td>
                                <td class="text-end text-nowrap">
                                    <button v-if="canEdit && (i.status === 'offen' || i.status === 'fehler')" class="btn btn-sm btn-outline-secondary" @click="ignorieren(i, true)" title="Nicht melden (z.B. kein Antibiotikum im Sinne des TAMG)">
                                        <i class="bi bi-eye-slash"></i>
                                    </button>
                                    <button v-if="canEdit && i.status === 'ignoriert'" class="btn btn-sm btn-outline-secondary" @click="ignorieren(i, false)" title="Wieder zur Meldung vormerken">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                    <button v-if="canEdit && i.status === 'gemeldet'" class="btn btn-sm btn-outline-danger" :disabled="busy" @click="storno(i)" title="Meldung bei HI-Tier stornieren">
                                        <i class="bi bi-x-circle"></i>
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ============ Zuordnung ============ -->
            <div v-show="tab === 'zuordnung'" class="form-card">
                <div class="d-flex flex-wrap gap-2 align-items-end mb-3">
                    <div style="min-width: 18rem;">
                        <label class="form-label mb-1">Medikament suchen</label>
                        <input type="search" class="form-control form-control-sm" v-model="zSuche" @keyup.enter="loadZuordnung()" placeholder="leer = Antibiotika und bereits zugeordnete">
                    </div>
                    <button class="btn btn-sm btn-outline-secondary" @click="loadZuordnung()"><i class="bi bi-search"></i> Suchen</button>
                    <div class="ms-auto d-flex gap-2 align-items-center">
                        <span class="small text-muted">{{ katalogAnzahl }} amtliche Packungen eingelesen</span>
                        <button class="btn btn-sm btn-primary" :disabled="busy || !canEdit || !katalogAnzahl" @click="openVorschlaege()" title="Sucht zu jedem noch nicht zugeordneten Antibiotikum die passende amtliche Packung">
                            <i class="bi bi-magic"></i> Vorschläge
                        </button>
                        <button class="btn btn-sm btn-outline-primary" :disabled="busy || !canEdit" @click="katalogImport()">
                            <i class="bi bi-cloud-download"></i> Arzneimittelliste von HI-Tier einlesen
                        </button>
                    </div>
                </div>

                <app-loading v-if="zLoading"></app-loading>
                <div v-else-if="zItems.length === 0" class="empty-state">
                    <i class="bi bi-capsule"></i>
                    <p>Keine Medikamente gefunden</p>
                </div>
                <div v-else class="table-responsive">
                    <table class="table table-sm table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Abgabeeinheit</th>
                                <th>Teilpackung</th>
                                <th>Amtliche Packung</th>
                                <th class="text-end">Meldemenge je Teilpackungs-Einheit</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="m in zItems" :key="m.id">
                                <td>{{ m.bezeichnung }}<div class="small text-muted">{{ m.gruppe }}</div></td>
                                <td class="small">{{ m.op_menge_tp }} × {{ m.tp_einheit || 'Einheit' }}</td>
                                <td>
                                    <template v-if="m.znr">
                                        {{ m.arznei || 'ZNR ' + m.znr }}
                                        <div class="small text-muted">ZNR {{ m.znr }} · Packung {{ m.pid }}</div>
                                    </template>
                                    <span v-else class="text-danger small"><i class="bi bi-exclamation-circle"></i> nicht zugeordnet</span>
                                </td>
                                <td class="text-end">
                                    <span v-if="m.znr">{{ zahl(m.menge_je_tp) }} {{ einheiten[m.einheit] }}</span>
                                </td>
                                <td class="text-end text-nowrap">
                                    <button class="btn btn-sm btn-outline-primary" :disabled="!canEdit" @click="zuordnen(m)"><i class="bi bi-link-45deg"></i> Zuordnen</button>
                                    <button v-if="m.znr" class="btn btn-sm btn-outline-danger" :disabled="!canEdit" @click="zuordnungLoeschen(m)" title="Zuordnung entfernen"><i class="bi bi-trash"></i></button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ============ Dialog: Vorschlaege ============ -->
        <div class="modal fade" id="vorschlagModal" aria-labelledby="vorschlagTitel" tabindex="-1">
            <div class="modal-dialog modal-xl modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="vorschlagTitel">Vorschläge für die Zuordnung</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Schließen"></button>
                    </div>
                    <div class="modal-body">
                        <app-loading v-if="vLoading"></app-loading>
                        <template v-else>
                            <p class="small text-muted">
                                Verglichen werden Name, Wirkstärke, Darreichungsform und Packungsgröße – eine Kennung, über die sich sicher abgleichen ließe, gibt es nicht.
                                Angekreuzt sind nur die {{ vItems.filter(v => v.sicher).length }} eindeutigen Treffer; bitte auch diese kurz ansehen.
                            </p>
                            <p v-if="!vItems.length" class="text-muted">Alle Antibiotika sind bereits zugeordnet.</p>
                            <div v-else class="table-responsive">
                                <table class="table table-sm align-middle">
                                    <thead>
                                        <tr><th style="width: 2rem;"></th><th>Abgabeeinheit</th><th>Amtliche Packung</th><th class="text-nowrap">Meldemenge</th></tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="v in vItems" :key="v.id" :class="{'table-light': !v.kandidaten.length}">
                                            <td><input type="checkbox" class="form-check-input" v-model="v.an" :disabled="!v.kandidaten.length"></td>
                                            <td>
                                                {{ v.bezeichnung }}
                                                <div class="small text-muted">{{ v.op_menge_tp }} × {{ v.tp_einheit || 'Einheit' }} je Packung</div>
                                            </td>
                                            <td>
                                                <select v-if="v.kandidaten.length" class="form-select form-select-sm" v-model.number="v.wahl">
                                                    <option v-for="(k, n) in v.kandidaten" :key="n" :value="n">{{ k.name }} · {{ kurzPackung(k) }}</option>
                                                </select>
                                                <div class="small text-muted" v-if="v.kandidaten.length">
                                                    {{ v.kandidaten[v.wahl].hersteller }} · ZNR {{ v.kandidaten[v.wahl].znr }} · Packung {{ v.kandidaten[v.wahl].pid }}<span v-if="v.kandidaten[v.wahl].tierarten"> · {{ v.kandidaten[v.wahl].tierarten }}</span>
                                                </div>
                                                <div class="small" :class="v.kandidaten.length ? 'text-warning-emphasis' : 'text-muted'" v-for="h in hinweiseFuer(v)" :key="h"><i class="bi bi-exclamation-triangle"></i> {{ h }}</div>
                                            </td>
                                            <td class="text-nowrap small">
                                                <span v-if="v.kandidaten.length">1 {{ v.tp_einheit || 'Einheit' }} = {{ zahl(v.kandidaten[v.wahl].menge_je_tp) }} {{ einheiten[v.kandidaten[v.wahl].einheit] }}</span>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </template>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Schließen</button>
                        <button type="button" class="btn btn-primary" :disabled="busy || !vItems.some(v => v.an)" @click="vorschlaegeUebernehmen()">
                            {{ vItems.filter(v => v.an).length }} übernehmen
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============ Dialog: Packung waehlen ============ -->
        <div class="modal fade" id="zuordnungModal" aria-labelledby="zuordnungTitel" tabindex="-1">
            <div class="modal-dialog modal-xl modal-dialog-scrollable">
                <div class="modal-content" v-if="zEdit">
                    <div class="modal-header">
                        <h5 class="modal-title" id="zuordnungTitel">Amtliche Packung für „{{ zEdit.med.bezeichnung }}“</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Schließen"></button>
                    </div>
                    <div class="modal-body">
                        <div class="input-group input-group-sm mb-3">
                            <input type="search" class="form-control" v-model="zEdit.q" @keyup.enter="katalogSuche()" placeholder="Name oder Zulassungsnummer">
                            <button class="btn btn-outline-secondary" @click="katalogSuche()"><i class="bi bi-search"></i> Suchen</button>
                        </div>
                        <div class="table-responsive mb-3" style="max-height: 40vh;" v-if="zEdit.treffer.length">
                            <table class="table table-sm table-hover align-middle">
                                <tbody>
                                    <tr v-for="t in zEdit.treffer" :key="t.id" :class="{'table-primary': zEdit.wahl && zEdit.wahl.id === t.id, 'text-muted': !t.aktuell}" style="cursor: pointer;" @click="packungWaehlen(t)">
                                        <td>{{ t.name }}<div class="small text-muted">{{ t.hersteller }}<span v-if="!t.aktuell"> · Zulassung abgelaufen</span></div></td>
                                        <td class="small">{{ t.packung }}</td>
                                        <td class="small text-nowrap">{{ t.tierarten }}</td>
                                        <td class="small text-nowrap">ZNR {{ t.znr }}<br>Packung {{ t.pid }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p v-else-if="zEdit.gesucht" class="text-muted">Keine Packung gefunden.</p>

                        <div class="row g-2 align-items-end">
                            <div class="col-md-3">
                                <label class="form-label mb-1">Zulassungsnummer</label>
                                <input class="form-control form-control-sm" v-model.trim="zEdit.znr" maxlength="20">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label mb-1">Packungs-ID</label>
                                <input type="number" min="1" class="form-control form-control-sm" v-model.number="zEdit.pid">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label mb-1">1 {{ zEdit.med.tp_einheit || 'Teilpackungs-Einheit' }} entspricht</label>
                                <div class="input-group input-group-sm">
                                    <input type="number" min="0" step="any" class="form-control text-end" v-model.number="zEdit.menge_je_tp">
                                    <select class="form-select" v-model.number="zEdit.einheit">
                                        <option v-for="(name, code) in einheiten" :key="code" :value="Number(code)">{{ name }}</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3 small text-muted">
                                Eine ganze Packung zählt als {{ zEdit.med.op_menge_tp }} × diese Menge.
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Abbrechen</button>
                        <button type="button" class="btn btn-primary" :disabled="!zEdit.znr || !zEdit.pid || !(zEdit.menge_je_tp > 0)" @click="zuordnungSpeichern()">Speichern</button>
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
        const API = './tamg-meldungen-api.php?action=';
        // Muss zu TAM_SENDEN_MAX in tamg-meldungen-api.php passen.
        const PAKET = 25;

        function halbjahrListe() {
            const heute = new Date();
            let jahr = heute.getFullYear();
            let hj = heute.getMonth() < 6 ? 1 : 2;
            const liste = [];
            for (let n = 0; n < 6; n++) {
                liste.push({
                    key: `${jahr}-${hj}`,
                    label: `${hj}. Halbjahr ${jahr}`,
                    von: hj === 1 ? `${jahr}-01-01` : `${jahr}-07-01`,
                    bis: hj === 1 ? `${jahr}-06-30` : `${jahr}-12-31`,
                });
                if (hj === 1) { hj = 2; jahr--; } else { hj = 1; }
            }
            return liste;
        }

        createApp({
            mixins: [app26Mixin],
            data() {
                const halbjahre = halbjahrListe();
                return {
                    tab: 'meldungen',
                    halbjahre,
                    halbjahr: halbjahre[0].key,
                    nurPflicht: true,
                    nurOffen: true,
                    items: [],
                    auswahl: [],
                    behat: {},
                    einheiten: {},
                    formen: {},
                    system: '',
                    zugang: true,
                    canEdit: false,
                    katalogAnzahl: null,
                    geladen: false,
                    loading: false,
                    busy: false,
                    fortschritt: 0,
                    message: null,
                    zSuche: '',
                    zItems: [],
                    zLoading: false,
                    zGeladen: false,
                    zEdit: null,
                    vItems: [],
                    vLoading: false,
                };
            },
            computed: {
                sichtbar() {
                    return this.items.filter(i =>
                        (!this.nurPflicht || i.pflicht) &&
                        (!this.nurOffen || i.status === 'offen' || i.status === 'fehler' || i.status === 'storniert'));
                },
                alleGewaehlt() {
                    const w = this.sichtbar.filter(i => this.waehlbar(i));
                    return w.length > 0 && w.every(i => this.auswahl.includes(i.id));
                },
            },
            watch: {
                // Was nicht mehr zu sehen ist, soll auch nicht versehentlich
                // mitgesendet werden.
                sichtbar(liste) {
                    const ids = new Set(liste.map(i => i.id));
                    this.auswahl = this.auswahl.filter(id => ids.has(id));
                },
            },
            methods: {
                async api(pfad, opts) {
                    const res = await this.apiFetch(API + pfad, opts);
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.error || 'Fehler');
                    return data;
                },
                post(pfad, body, method = 'POST') {
                    return this.api(pfad, { method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
                },
                waehlbar(i) {
                    return i.probleme.length === 0 && ['offen', 'fehler', 'storniert'].includes(i.status);
                },
                alleWaehlen(an) {
                    this.auswahl = an ? this.sichtbar.filter(i => this.waehlbar(i)).map(i => i.id) : [];
                },
                datumDe(iso) {
                    return iso.split('-').reverse().join('.');
                },
                zahl(n) {
                    return Number(n).toLocaleString('de-DE', { maximumFractionDigits: 3 });
                },
                statusText(s) {
                    return { offen: 'offen', gemeldet: 'gemeldet', fehler: 'Fehler', ignoriert: 'ignoriert', storniert: 'storniert' }[s] || s;
                },
                statusKlasse(s) {
                    return { offen: 'bg-warning text-dark', gemeldet: 'bg-success', fehler: 'bg-danger', ignoriert: 'bg-secondary', storniert: 'bg-secondary' }[s] || 'bg-secondary';
                },
                async loadList() {
                    this.loading = true;
                    const h = this.halbjahre.find(x => x.key === this.halbjahr);
                    try {
                        const data = await this.api(`meldung/list&von=${h.von}&bis=${h.bis}`);
                        this.items = data.items;
                        this.system = data.system;
                        this.zugang = data.zugang;
                        this.canEdit = data.can_edit;
                        this.katalogAnzahl = data.katalog_anzahl;
                        this.einheiten = data.einheiten;
                        this.formen = data.formen;
                        this.geladen = true;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                behatFuer(ids) {
                    const behat = {};
                    ids.forEach(id => { if (this.behat[id]) behat[id] = this.behat[id]; });
                    return behat;
                },
                async vorschau() {
                    const ids = this.auswahl.slice(0, PAKET);
                    try {
                        const data = await this.post('meldung/vorschau', { ids, behat: this.behatFuer(ids) });
                        const text = data.ergebnisse.map(e => JSON.stringify(e.payload || e.texte)).join('\n');
                        const mehr = this.auswahl.length > ids.length ? `<p class="small text-muted">Erste ${ids.length} von ${this.auswahl.length}.</p>` : '';
                        await this.confirmDialog(`<pre class="small mb-0" style="white-space: pre-wrap;">${this.escapeHtml(text)}</pre>${mehr}`,
                            { title: 'Meldesätze (TAM_XABAW)', confirmLabel: 'Schließen' });
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async senden(bestaetigen = false, idsVorgabe = null) {
                    const ids = idsVorgabe || [...this.auswahl];
                    if (!bestaetigen) {
                        const ziel = this.system === 'prod' ? 'an HI-Tier (Produktion)' : 'an das HI-Tier-<strong>Testsystem</strong>';
                        const ok = await this.confirmDialog(`${ids.length} Position(en) ${ziel} melden?`, { confirmLabel: 'Melden' });
                        if (!ok) return;
                    }
                    this.busy = true;
                    this.fortschritt = 0;
                    const ergebnisse = [];
                    try {
                        for (let n = 0; n < ids.length; n += PAKET) {
                            const paket = ids.slice(n, n + PAKET);
                            const data = await this.post('meldung/senden', { ids: paket, bestaetigen, behat: this.behatFuer(paket) });
                            ergebnisse.push(...data.ergebnisse);
                            this.fortschritt = Math.round(Math.min(ids.length, n + PAKET) / ids.length * 100);
                        }
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.busy = false;
                    }
                    if (!ergebnisse.length) return;

                    const ok = ergebnisse.filter(e => e.ok).length;
                    const fehler = ergebnisse.filter(e => !e.ok);
                    const nachfragen = fehler.filter(e => e.nachfrage);
                    this.auswahl = [];
                    await this.loadList();
                    const zeilen = fehler.slice(0, 8).map(e => {
                        const i = this.items.find(x => x.id === e.id);
                        return `• ${i ? this.datumDe(i.datum) + ' ' + i.bezeichnung : e.id}: ${e.texte.join(' / ')}`;
                    });
                    this.showMessage([`${ok} gemeldet, ${fehler.length} nicht gemeldet.`, ...zeilen].join('\n'), fehler.length ? 'warning' : 'success');

                    // HI-Tier hat bei einer Nachfrage nichts gespeichert -
                    // erst nach ausdruecklicher Bestaetigung nochmal senden.
                    if (!bestaetigen && nachfragen.length) {
                        const texte = nachfragen.slice(0, 5).map(e => '<li>' + this.escapeHtml(e.texte.join(' / ')) + '</li>').join('');
                        const trotzdem = await this.confirmDialog(
                            `HI-Tier fragt bei ${nachfragen.length} Position(en) nach:<ul>${texte}</ul>Trotzdem melden?`,
                            { title: 'Nachfrage von HI-Tier', confirmLabel: 'Trotzdem melden' });
                        if (trotzdem) await this.senden(true, nachfragen.map(e => e.id));
                    }
                },
                async ignorieren(i, an) {
                    try {
                        await this.post('meldung/ignorieren', { ids: [i.id], ignorieren: an });
                        await this.loadList();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async storno(i) {
                    const ok = await this.confirmDialog(
                        `Meldung vom ${this.datumDe(i.datum)} (${this.escapeHtml(i.bezeichnung)}) bei HI-Tier stornieren?`,
                        { confirmLabel: 'Stornieren', confirmClass: 'btn-danger' });
                    if (!ok) return;
                    this.busy = true;
                    try {
                        const data = await this.post(`meldung/storno/${i.id}`, {});
                        this.showMessage(data.ok ? 'Meldung storniert' : 'Storno abgelehnt:\n' + data.texte.join('\n'), data.ok ? 'success' : 'danger');
                        await this.loadList();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.busy = false;
                    }
                },
                openZuordnung() {
                    this.tab = 'zuordnung';
                    if (!this.zGeladen) this.loadZuordnung();
                },
                async loadZuordnung() {
                    this.zLoading = true;
                    try {
                        const data = await this.api('zuordnung/list&q=' + encodeURIComponent(this.zSuche.trim()));
                        this.zItems = data.items;
                        this.zGeladen = true;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.zLoading = false;
                    }
                },
                zuordnen(m) {
                    // Suchvorschlag: der Name bis zur ersten Zahl (Wirkstaerke/
                    // Packungsgroesse stehen in der amtlichen Liste anders).
                    const vorschlag = (m.bezeichnung.match(/^[^\d]+/) || [m.bezeichnung])[0].trim();
                    this.zEdit = {
                        med: m, q: vorschlag, treffer: [], gesucht: false, wahl: null,
                        znr: m.znr || '', enr: m.enr, pid: m.pid, einheit: m.einheit || 31, menge_je_tp: m.menge_je_tp || 1,
                    };
                    this.$nextTick(() => {
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('zuordnungModal')).show();
                        if (this.katalogAnzahl > 0 && vorschlag.length >= 2) this.katalogSuche();
                    });
                },
                async katalogSuche() {
                    const q = this.zEdit.q.trim();
                    if (q.length < 2) return;
                    try {
                        const data = await this.api('katalog/search&q=' + encodeURIComponent(q));
                        this.zEdit.treffer = data.items;
                        this.zEdit.gesucht = true;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                packungWaehlen(t) {
                    this.zEdit.wahl = t;
                    this.zEdit.znr = t.znr;
                    this.zEdit.enr = t.enr;
                    this.zEdit.pid = t.pid;
                    if (this.einheiten[t.packungseinheit]) this.zEdit.einheit = t.packungseinheit;
                },
                async zuordnungSpeichern() {
                    const e = this.zEdit;
                    // Von Hand geaenderte ZNR/Packung passt nicht mehr zur
                    // Eingangsnummer der zuvor angeklickten Packung.
                    const enr = e.wahl && e.wahl.znr === e.znr && e.wahl.pid === e.pid ? e.wahl.enr
                        : (e.med.znr === e.znr && e.med.pid === e.pid ? e.med.enr : null);
                    try {
                        await this.post(`zuordnung/set/${e.med.id}`, { znr: e.znr, enr, pid: e.pid, einheit: e.einheit, menge_je_tp: e.menge_je_tp }, 'PUT');
                        bootstrap.Modal.getInstance(document.getElementById('zuordnungModal')).hide();
                        this.showMessage('Zuordnung gespeichert', 'success');
                        await Promise.all([this.loadZuordnung(), this.loadList()]);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async zuordnungLoeschen(m) {
                    const ok = await this.confirmDialog(`Zuordnung für „${this.escapeHtml(m.bezeichnung)}“ entfernen?`, { confirmLabel: 'Entfernen', confirmClass: 'btn-danger' });
                    if (!ok) return;
                    try {
                        await this.api(`zuordnung/delete/${m.id}`, { method: 'DELETE' });
                        await Promise.all([this.loadZuordnung(), this.loadList()]);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async openVorschlaege() {
                    this.vItems = [];
                    this.vLoading = true;
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('vorschlagModal')).show();
                    try {
                        const data = await this.api('zuordnung/vorschlaege');
                        // Treffer zuerst, eindeutige ganz oben.
                        const rang = v => v.sicher ? 0 : (v.kandidaten.length ? 1 : 2);
                        this.vItems = data.items.map(v => ({ ...v, an: v.sicher, wahl: 0 })).sort((a, b) => rang(a) - rang(b));
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.vLoading = false;
                    }
                },
                kurzPackung(k) {
                    // "(ID2) 100 Tablette: Faltschachtel ..." -> "100 Tablette"
                    const m = (k.packung || '').match(/^\(ID\d+\)\s*([^:]+)/);
                    return (m ? m[1] : 'Packung ' + k.pid) + (k.aktuell ? '' : ' (abgelaufen)');
                },
                hinweiseFuer(v) {
                    const k = v.kandidaten[v.wahl];
                    const eigene = k && k.pruefen && !v.hinweise.includes(k.pruefen) ? [k.pruefen] : [];
                    return [...v.hinweise, ...eigene];
                },
                async vorschlaegeUebernehmen() {
                    const gewaehlt = this.vItems.filter(v => v.an);
                    this.busy = true;
                    let ok = 0;
                    try {
                        for (const v of gewaehlt) {
                            const k = v.kandidaten[v.wahl];
                            await this.post(`zuordnung/set/${v.id}`, { znr: k.znr, enr: k.enr, pid: k.pid, einheit: k.einheit, menge_je_tp: k.menge_je_tp }, 'PUT');
                            ok++;
                        }
                        bootstrap.Modal.getInstance(document.getElementById('vorschlagModal')).hide();
                        this.showMessage(`${ok} Zuordnung(en) übernommen`, 'success');
                    } catch (error) {
                        this.showMessage(`${ok} übernommen, dann Fehler: ${error.message}`, 'danger');
                    } finally {
                        this.busy = false;
                        await Promise.all([this.loadZuordnung(), this.loadList()]);
                    }
                },
                async katalogImport() {
                    this.busy = true;
                    try {
                        const data = await this.api('katalog/import', { method: 'POST' });
                        let text = `${data.anzahl} Packungen eingelesen.`;
                        if (data.zuordnungen_uebernommen) text += ` ${data.zuordnungen_uebernommen} Zuordnung(en) aus Barcode/Delta übernommen.`;
                        this.showMessage(text, 'success');
                        await Promise.all([this.loadZuordnung(), this.loadList()]);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.busy = false;
                    }
                },
            },
            mounted() {
                this.loadList();
            }
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
