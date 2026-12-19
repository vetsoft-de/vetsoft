<?php
/*
 *      aufnahme-eingang.php
 *      Eingangskorb der Notdienst-Tablet-Aufnahme: Neukund:innen haben auf dem
 *      Tablet (aufnahme/index.html) ihre Besitzer- und Tierdaten erfasst; hier
 *      werden sie geprueft (Dublettensuche gegen den Bestand) und per Klick
 *      als neue Karteikarte - oder als weiteres Tier eines bestehenden
 *      Besitzers - uebernommen, auf Wunsch direkt mit Wartezimmer-Eintrag.
 *
 *      Reiter "Tablets" (nur Sysadmin): Geraete freischalten/sperren, Token
 *      und Einrichtungs-QR-Code erzeugen.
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
    <title>Tablet-Aufnahmen - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <style>
        .aufnahme-item { cursor: pointer; }
        .aufnahme-item.gewaehlt { background: var(--bs-primary-bg-subtle); box-shadow: inset 4px 0 0 var(--bs-primary); }
        .aufnahme-item .grund { color: var(--bs-secondary-color); font-size: .85rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .daten dt { font-weight: 500; color: var(--bs-secondary-color); }
        .daten dd { white-space: pre-wrap; word-break: break-word; }
        .dublette { border-left: 4px solid var(--bs-warning); }
        .qr-box img { width: 220px; height: 220px; image-rendering: pixelated; }
        .token-text { font-family: var(--bs-font-monospace); font-size: .8rem; word-break: break-all; }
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
                    <i class="bi bi-tablet"></i> Tablet-Aufnahmen
                    <a href="../hilfe/handbuch.html#tablet-aufnahme" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
                <ul class="nav nav-pills" v-if="perms.is_sysadmin">
                    <li class="nav-item"><a class="nav-link" :class="{active: tab === 'eingang'}" href="#" @click.prevent="tab = 'eingang'">Eingang <span v-if="items.length" class="badge text-bg-danger">{{ items.length }}</span></a></li>
                    <li class="nav-item"><a class="nav-link" :class="{active: tab === 'geraete'}" href="#" @click.prevent="tab = 'geraete'; loadGeraete()">Tablets</a></li>
                </ul>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <!-- ===================== Eingang ===================== -->
            <div v-if="tab === 'eingang'">
                <div v-if="uebernommen" class="alert alert-success d-flex align-items-center gap-3 flex-wrap">
                    <span><i class="bi bi-check-circle"></i> <strong>{{ uebernommen.text }}</strong></span>
                    <a class="btn btn-sm btn-primary" :href="`./karteikarte.php?patient_id=${uebernommen.patient_id}`" target="_blank">
                        <i class="bi bi-clipboard2-pulse"></i> Karteikarte öffnen
                    </a>
                    <button type="button" class="btn-close ms-auto" @click="uebernommen = null" aria-label="Schließen"></button>
                </div>

                <app-loading v-if="loading && !items.length"></app-loading>
                <div v-else-if="items.length === 0" class="empty-state">
                    <i class="bi bi-inbox"></i>
                    <p>Keine offenen Tablet-Anmeldungen</p>
                    <p class="text-muted small">Die Liste aktualisiert sich automatisch.</p>
                </div>
                <div v-else class="row g-4">
                    <div class="col-lg-4">
                        <div class="form-card p-0">
                            <div class="list-group list-group-flush">
                                <div v-for="i in items" :key="i.id" class="list-group-item aufnahme-item" :class="{gewaehlt: selected && selected.id === i.id}" @click="select(i)">
                                    <div class="d-flex justify-content-between">
                                        <strong>{{ i.tier_name }} <span class="text-muted fw-normal">({{ i.tierart }})</span></strong>
                                        <span class="text-muted small">{{ zeit(i.eingegangen_am) }}</span>
                                    </div>
                                    <div>{{ i.name }}<span v-if="i.vorname">, {{ i.vorname }}</span></div>
                                    <div class="grund">{{ i.vorstellungsgrund }}</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-8" v-if="selected">
                        <div class="form-card">
                            <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
                                <div>
                                    <h5 class="mb-0">{{ selected.anrede }} {{ selected.vorname }} {{ selected.name }} mit {{ selected.tier_name }}</h5>
                                    <div class="text-muted small">Eingegangen {{ selected.eingegangen_am }} · {{ selected.geraet }}</div>
                                </div>
                                <button v-if="perms.can_delete" class="btn btn-sm btn-outline-danger" @click="verwerfen" :disabled="busy">
                                    <i class="bi bi-trash"></i> Verwerfen
                                </button>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <h6 class="text-primary"><i class="bi bi-person"></i> Besitzer</h6>
                                    <dl class="row daten small mb-3">
                                        <dt class="col-4">Telefon</dt><dd class="col-8">{{ selected.telefon_mobil || '–' }}</dd>
                                        <dt class="col-4">E-Mail</dt><dd class="col-8">{{ selected.mail || '–' }}</dd>
                                        <dt class="col-4">Adresse</dt><dd class="col-8">{{ adresse(selected) || '–' }}</dd>
                                    </dl>
                                </div>
                                <div class="col-md-6">
                                    <h6 class="text-primary"><i class="bi bi-heart-pulse"></i> Tier</h6>
                                    <dl class="row daten small mb-3">
                                        <dt class="col-4">Tierart</dt><dd class="col-8">{{ selected.tierart || '–' }}<span v-if="selected.rasse"> · {{ selected.rasse }}</span></dd>
                                        <dt class="col-4">Geschlecht</dt><dd class="col-8">{{ selected.geschlecht || '–' }}</dd>
                                        <dt class="col-4">Geboren</dt><dd class="col-8">{{ selected.geburtstag || '–' }}</dd>
                                        <dt class="col-4">Farbe</dt><dd class="col-8">{{ selected.farbe || '–' }}</dd>
                                        <dt class="col-4">Chip</dt><dd class="col-8">{{ selected.chip || '–' }}</dd>
                                    </dl>
                                </div>
                                <div class="col-12">
                                    <dl class="row daten small mb-0">
                                        <dt class="col-md-2">Grund</dt><dd class="col-md-10">{{ selected.vorstellungsgrund }}</dd>
                                        <template v-if="selected.vorerkrankungen">
                                            <dt class="col-md-2">Vorerkrankungen</dt><dd class="col-md-10">{{ selected.vorerkrankungen }}</dd>
                                        </template>
                                    </dl>
                                </div>
                            </div>

                            <hr>

                            <div class="d-flex align-items-center gap-3 flex-wrap mb-3">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" id="wz" v-model="wartezimmer">
                                    <label class="form-check-label" for="wz">Direkt ins Wartezimmer</label>
                                </div>
                                <select v-if="wartezimmer" class="form-select form-select-sm w-auto" v-model="ta" title="Tierarzt">
                                    <option v-for="t in taOptions" :key="t" :value="t">{{ t }}</option>
                                </select>
                            </div>

                            <div v-if="dublettenLoading" class="text-muted small mb-3"><span class="spinner-border spinner-border-sm"></span> Suche nach Bestandskunden …</div>
                            <div v-else-if="dubletten.length" class="mb-3">
                                <div class="alert alert-warning py-2 mb-2">
                                    <i class="bi bi-exclamation-triangle"></i>
                                    <strong>Möglicherweise schon Kunde:</strong> Bitte prüfen, bevor eine neue Karteikarte angelegt wird.
                                </div>
                                <div v-for="d in dubletten" :key="d.id" class="card dublette mb-2">
                                    <div class="card-body py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
                                        <div>
                                            <strong>{{ d.anrede }} {{ d.vorname }} {{ d.name }}</strong>
                                            <span v-for="g in d.gruende" :key="g" class="badge text-bg-warning ms-1">{{ g }}</span>
                                            <div class="small text-muted">{{ adresse(d) }}<span v-if="d.telefon"> · {{ d.telefon }}</span><span v-if="d.letzterbesuch"> · zuletzt {{ d.letzterbesuch }}</span></div>
                                            <div class="small" v-if="d.patienten.length">
                                                Tiere: <span v-for="(p, idx) in d.patienten" :key="idx" :class="{'text-decoration-line-through text-muted': p.tot}">{{ p.name }} ({{ p.tierart }}){{ idx < d.patienten.length - 1 ? ', ' : '' }}</span>
                                            </div>
                                        </div>
                                        <div class="d-flex gap-2">
                                            <a class="btn btn-sm btn-outline-secondary" :href="`./karteikarte.php?besitzer_id=${d.id}`" target="_blank" title="Karteikarte ansehen"><i class="bi bi-box-arrow-up-right"></i></a>
                                            <button v-if="perms.can_insert" class="btn btn-sm btn-warning" @click="uebernehmen(d)" :disabled="busy">
                                                <i class="bi bi-plus-lg"></i> {{ selected.tier_name }} diesem Besitzer zuordnen
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div v-else class="text-muted small mb-3"><i class="bi bi-check2"></i> Kein ähnlicher Besitzer im Bestand gefunden.</div>

                            <button v-if="perms.can_insert" class="btn btn-primary" @click="uebernehmen(null)" :disabled="busy">
                                <span v-if="busy" class="spinner-border spinner-border-sm"></span>
                                <i v-else class="bi bi-person-plus"></i>
                                Als neuen Kunden anlegen
                            </button>
                            <div v-else class="alert alert-secondary mb-0">Sie haben keine Berechtigung zum Anlegen von Karteikarten.</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ===================== Tablets (Sysadmin) ===================== -->
            <div v-if="tab === 'geraete' && perms.is_sysadmin">
                <div class="row g-4">
                    <div class="col-lg-7">
                        <div class="form-card">
                            <h5>Freigeschaltete Tablets</h5>
                            <div v-if="!geraete.length" class="text-muted">Noch kein Tablet eingerichtet.</div>
                            <div v-else class="table-responsive">
                                <table class="table table-sm align-middle">
                                    <thead><tr><th>Bezeichnung</th><th>Angelegt</th><th>Zuletzt genutzt</th><th class="text-end">Offen</th><th></th></tr></thead>
                                    <tbody>
                                        <tr v-for="g in geraete" :key="g.id" :class="{'text-muted': !g.aktiv}">
                                            <td>{{ g.bezeichnung }} <span v-if="!g.aktiv" class="badge text-bg-secondary">gesperrt</span></td>
                                            <td class="small">{{ g.angelegt_am }}<div class="text-muted">{{ g.angelegt_von }}</div></td>
                                            <td class="small">{{ g.zuletzt_genutzt || '–' }}</td>
                                            <td class="text-end">{{ g.offen }}</td>
                                            <td class="text-end text-nowrap">
                                                <button v-if="g.aktiv" class="btn btn-sm btn-outline-warning" @click="geraetAktion(g, 'sperren')"><i class="bi bi-lock"></i> Sperren</button>
                                                <button v-else class="btn btn-sm btn-outline-success" @click="geraetAktion(g, 'entsperren')"><i class="bi bi-unlock"></i> Entsperren</button>
                                                <button class="btn btn-sm btn-outline-danger ms-1" @click="geraetLoeschen(g)" title="Löschen"><i class="bi bi-trash"></i></button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <p class="small text-muted mb-0">
                                Geht ein Tablet verloren, hier sofort <strong>sperren</strong> - der Token darauf ist dann wertlos.
                                Ein neuer Token für dasselbe Gerät: neues Tablet anlegen und das alte löschen.
                            </p>
                        </div>
                    </div>
                    <div class="col-lg-5">
                        <div class="form-card">
                            <h5>Neues Tablet einrichten</h5>
                            <div v-if="!neu">
                                <label class="form-label">Bezeichnung</label>
                                <div class="input-group">
                                    <input class="form-control" v-model.trim="neuBezeichnung" maxlength="60" placeholder="z. B. Tablet Empfang" @keyup.enter="geraetAnlegen">
                                    <button class="btn btn-primary" @click="geraetAnlegen" :disabled="!neuBezeichnung">Anlegen</button>
                                </div>
                                <div class="form-text">Das Tablet schreibt in die Datenbank, in der Sie gerade angemeldet sind.</div>
                            </div>
                            <div v-else>
                                <div class="alert alert-warning small">
                                    <i class="bi bi-exclamation-triangle"></i>
                                    Diese Adresse enthält den geheimen Zugangsschlüssel und wird <strong>nur jetzt</strong> angezeigt.
                                </div>
                                <label class="form-label small">Adresse des Servers aus Sicht des Tablets</label>
                                <input class="form-control form-control-sm mb-2" :class="{'is-invalid': adresseUnbrauchbar}" v-model.trim="basisUrl" placeholder="z. B. http://192.168.1.10:8082/aufnahme/">
                                <div v-if="adresseUnbrauchbar" class="alert alert-danger small">
                                    <i class="bi bi-exclamation-octagon me-1"></i>
                                    <template v-if="basisUrl">Mit dieser Adresse findet das Tablet den Server nicht: <strong>localhost</strong> bzw. <strong>127.0.0.1</strong> meint auf dem Tablet das Tablet selbst.</template>
                                    <template v-else>VS ist hier über <strong>localhost</strong> geöffnet, daraus lässt sich keine Adresse für das Tablet ableiten.</template>
                                    Bitte die Adresse eintragen, unter der das Tablet den Server erreicht, z. B. die IP-Adresse des Servers im Praxis-WLAN oder seine Tailscale-Adresse, jeweils mit <code>:8082/aufnahme/</code>. Danach erscheint der QR-Code.
                                </div>
                                <template v-else>
                                    <label class="form-label small">Start-URL für den Kiosk-Browser</label>
                                    <div class="token-text p-2 bg-light border rounded mb-2">{{ startUrl }}</div>
                                    <div class="qr-box text-center mb-2" v-if="qr"><img :src="qr" alt="QR-Code der Start-URL"></div>
                                </template>
                                <ol class="small ps-3">
                                    <li>QR-Code mit der Kamera des Tablets scannen und den Link kopieren.</li>
                                    <li>App <strong>FreeKiosk</strong> installieren (kostenlos), den Link als URL einfügen und eine PIN setzen.</li>
                                    <li>Android-Einstellungen: <em>Bildschirm anheften</em> (Suche „anheften“) einschalten, dazu „Vor dem Lösen nach PIN fragen“. Das Tablet braucht dafür eine Bildschirmsperre mit PIN.</li>
                                    <li>FreeKiosk öffnen, App-Übersicht → FreeKiosk-Symbol bzw. lange drücken → <em>Anheften</em>.</li>
                                    <li>Test: Lösen (Zurück + Übersicht halten) muss auf den Sperrbildschirm führen.</li>
                                </ol>
                                <p class="small text-muted">Ausführliche Anleitung mit Fehlerbehebung: Handbuch, Abschnitt „Tablet-Aufnahme“.</p>
                                <button class="btn btn-outline-secondary btn-sm" @click="neu = null; qr = null; loadGeraete()">Fertig</button>
                            </div>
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
        const API = './aufnahme-eingang-api.php';

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    perms: {
                        can_insert: <?php echo json_encode($can_insert === '1'); ?>,
                        can_delete: <?php echo json_encode($can_delete === '1'); ?>,
                        is_sysadmin: <?php echo json_encode(($is_sysadmin ?? '') === '1'); ?>,
                    },
                    tab: 'eingang',
                    items: [],
                    selected: null,
                    dubletten: [],
                    dublettenLoading: false,
                    wartezimmer: true,
                    ta: 'EGAL',
                    taOptions: ['EGAL', 'NOTFALL'],
                    busy: false,
                    loading: false,
                    uebernommen: null,
                    message: null,
                    geraete: [],
                    neuBezeichnung: '',
                    neu: null,
                    basisUrl: '',
                    qr: null,
                    qrTimer: null,
                    pollTimer: null,
                };
            },
            computed: {
                startUrl() {
                    return this.neu ? this.basisUrl + '#t=' + this.neu.token : '';
                },
                // Leer, kein gueltiges http(s)-URL oder Loopback-Adresse:
                // damit kaeme das Tablet nie beim Server an.
                adresseUnbrauchbar() {
                    return !this.istTabletAdresse(this.basisUrl);
                },
            },
            methods: {
                zeit(ts) { return (ts || '').slice(11, 16); },
                adresse(x) {
                    return [x.strasse, [x.plz, x.wohnort].filter(Boolean).join(' ')].filter(Boolean).join(', ');
                },
                async json(res) {
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error(data.error || 'Fehler bei der Anfrage');
                    return data;
                },
                async loadList(silent = false) {
                    if (!silent) this.loading = true;
                    try {
                        const data = await this.json(await this.apiFetch(`${API}?action=aufnahme/list`));
                        this.items = data.items;
                        // Auswahl beibehalten, solange der Eintrag noch offen ist.
                        if (this.selected && !this.items.some(i => i.id === this.selected.id)) this.selected = null;
                        if (!this.selected && this.items.length) this.select(this.items[0]);
                    } catch (e) {
                        if (!silent) this.showMessage(e.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                async select(item) {
                    if (this.selected && this.selected.id === item.id) return;
                    this.selected = item;
                    this.dubletten = [];
                    this.dublettenLoading = true;
                    try {
                        const data = await this.json(await this.apiFetch(`${API}?action=aufnahme/dubletten/${item.id}`));
                        if (this.selected && this.selected.id === item.id) this.dubletten = data.items;
                    } catch (e) {
                        this.showMessage(e.message, 'danger');
                    } finally {
                        this.dublettenLoading = false;
                    }
                },
                async uebernehmen(besitzer) {
                    const a = this.selected;
                    if (besitzer) {
                        const ok = await this.confirmDialog(
                            `<strong>${this.escapeHtml(a.tier_name)}</strong> als neues Tier bei <strong>${this.escapeHtml([besitzer.vorname, besitzer.name].filter(Boolean).join(' '))}</strong> anlegen?<br>` +
                            `<span class="small text-muted">Die Besitzerdaten aus dem Tablet (Adresse, Telefon) werden dabei nicht übernommen - ggf. in der Karteikarte nachtragen.</span>`,
                            { title: 'Bestehendem Besitzer zuordnen', confirmLabel: 'Zuordnen', confirmClass: 'btn-warning' }
                        );
                        if (!ok) return;
                    }
                    this.busy = true;
                    try {
                        const data = await this.json(await this.apiFetch(`${API}?action=aufnahme/uebernehmen/${a.id}`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ besitzer_id: besitzer ? besitzer.id : null, wartezimmer: this.wartezimmer, ta: this.ta }),
                        }));
                        this.uebernommen = {
                            patient_id: data.patient_id,
                            text: `${a.tier_name} (${[a.vorname, a.name].filter(Boolean).join(' ')}) wurde angelegt` + (data.wartezimmer_id ? ' und ins Wartezimmer gesetzt.' : '.'),
                        };
                        this.selected = null;
                        await this.loadList(true);
                    } catch (e) {
                        this.showMessage(e.message, 'danger');
                    } finally {
                        this.busy = false;
                    }
                },
                async verwerfen() {
                    const a = this.selected;
                    const ok = await this.confirmDialog(
                        `Die Tablet-Anmeldung von <strong>${this.escapeHtml(a.name)}</strong> (${this.escapeHtml(a.tier_name)}) endgültig verwerfen?`,
                        { title: 'Verwerfen', confirmLabel: 'Verwerfen', confirmClass: 'btn-danger' }
                    );
                    if (!ok) return;
                    this.busy = true;
                    try {
                        await this.json(await this.apiFetch(`${API}?action=aufnahme/verwerfen/${a.id}`, { method: 'DELETE' }));
                        this.selected = null;
                        await this.loadList(true);
                    } catch (e) {
                        this.showMessage(e.message, 'danger');
                    } finally {
                        this.busy = false;
                    }
                },
                async loadTaOptions() {
                    try {
                        const data = await this.json(await this.apiFetch('../tools/wartezimmer-api.php?action=wartezimmer/meta'));
                        if (data.ta_options && data.ta_options.length) this.taOptions = data.ta_options;
                    } catch (e) { /* Fallback EGAL/NOTFALL reicht */ }
                },
                async loadGeraete() {
                    try {
                        const data = await this.json(await this.apiFetch(`${API}?action=geraet/list`));
                        this.geraete = data.items;
                        // Vorschlag stammt aus der Adresszeile dieses Browsers -
                        // "localhost" am Server selbst taugt fuer das Tablet nicht,
                        // dann lieber leer lassen und den Hinweis zeigen.
                        if (!this.basisUrl && this.istTabletAdresse(data.url_vorschlag)) this.basisUrl = data.url_vorschlag;
                    } catch (e) {
                        this.showMessage(e.message, 'danger');
                    }
                },
                async geraetAnlegen() {
                    try {
                        this.neu = await this.json(await this.apiFetch(`${API}?action=geraet/create`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ bezeichnung: this.neuBezeichnung }),
                        }));
                        this.neuBezeichnung = '';
                        await this.qrErzeugen();
                        this.loadGeraete();
                    } catch (e) {
                        this.showMessage(e.message, 'danger');
                    }
                },
                istTabletAdresse(url) {
                    let host;
                    try {
                        const u = new URL(url);
                        if (u.protocol !== 'http:' && u.protocol !== 'https:') return false;
                        host = u.hostname.toLowerCase();
                    } catch (e) {
                        return false;
                    }
                    return !(host === 'localhost' || host.endsWith('.localhost') || host.startsWith('127.')
                        || host === '[::1]' || host === '0.0.0.0');
                },
                async qrErzeugen() {
                    if (!this.neu) return;
                    if (this.adresseUnbrauchbar) { this.qr = null; return; }
                    try {
                        const data = await this.json(await this.apiFetch(`${API}?action=geraet/qr`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ text: this.startUrl }),
                        }));
                        this.qr = data.data_uri;
                    } catch (e) {
                        this.showMessage(e.message, 'danger');
                    }
                },
                async geraetAktion(g, aktion) {
                    try {
                        await this.json(await this.apiFetch(`${API}?action=geraet/${aktion}/${g.id}`, { method: 'POST' }));
                        this.loadGeraete();
                    } catch (e) {
                        this.showMessage(e.message, 'danger');
                    }
                },
                async geraetLoeschen(g) {
                    const ok = await this.confirmDialog(
                        `Tablet <strong>${this.escapeHtml(g.bezeichnung)}</strong> löschen? Es kann danach keine Anmeldungen mehr senden.`,
                        { title: 'Tablet löschen', confirmLabel: 'Löschen', confirmClass: 'btn-danger' }
                    );
                    if (!ok) return;
                    try {
                        await this.json(await this.apiFetch(`${API}?action=geraet/delete/${g.id}`, { method: 'DELETE' }));
                        this.loadGeraete();
                    } catch (e) {
                        this.showMessage(e.message, 'danger');
                    }
                },
            },
            watch: {
                // QR-Code beim Tippen nachziehen (kurz entprellt).
                basisUrl() {
                    clearTimeout(this.qrTimer);
                    this.qrTimer = setTimeout(() => this.qrErzeugen(), 400);
                },
            },
            mounted() {
                this.loadList();
                this.loadTaOptions();
                // Neue Tablet-Anmeldungen ohne Neuladen anzeigen.
                this.pollTimer = setInterval(() => { if (this.tab === 'eingang' && !this.busy) this.loadList(true); }, 15000);
            },
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
