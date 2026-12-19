<?php
/*
 *      roentgen-import.php
 *      Extras -> Roentgenbilder-Import: Uebersicht ueber den Import der
 *      ImagePilot-Roentgenbilder vom Roentgen-NUC (Status des letzten Laufs,
 *      Zustand der Freigabe, Job sofort starten, Freigabe neu verbinden,
 *      Aufnahmen ohne Zuordnung, zu pruefende Zuordnungen).
 *      Nur is_sysadmin - siehe Kopfkommentar in roentgen-import-api.php.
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
    <title>Röntgenbilder-Import - VS-Office</title>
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
                    <i class="bi bi-radioactive"></i> Röntgenbilder-Import
                </h1>
                <button class="btn btn-sm btn-outline-secondary" @click="ladeAlles" :disabled="loading">
                    <i class="bi bi-arrow-clockwise"></i> Aktualisieren
                </button>
            </div>
        </nav>

        <div class="container-fluid py-4" v-if="!perms.is_sysadmin">
            <div class="alert alert-warning">Dieses Werkzeug ist nur für Systemadministratoren zugänglich.</div>
        </div>

        <div class="container-fluid py-4" v-else>
            <app-alert :message="message" @close="message = null"></app-alert>
            <app-loading v-if="loading && !status"></app-loading>

            <div v-else-if="status && !status.eingerichtet" class="alert alert-warning">
                Der Import ist auf diesem Server noch nicht eingerichtet (Ordner <code>vsdata/roentgen</code> fehlt).
                Einrichtung: <code>sudo bash integrationen/roentgen/einrichten.sh</code> bzw. <code>integrationen/dentvet/einrichten.sh</code> (siehe INSTALL.md)
            </div>

            <div v-else-if="status" class="row g-4">
                <div class="col-lg-5">
                    <div class="form-card mb-3">
                        <h5>Letzter Lauf</h5>
                        <div v-if="!status.lauf" class="text-muted small">Noch kein Lauf protokolliert.</div>
                        <template v-else>
                            <div class="mb-2">
                                <span class="badge" :class="laufBadge.klasse">{{ laufBadge.text }}</span>
                                <span class="small text-muted ms-2">{{ zeit(status.lauf.start) }}<span v-if="status.lauf.ende && status.lauf.status !== 'laeuft'"> – {{ uhrzeit(status.lauf.ende) }}</span></span>
                            </div>
                            <div class="small text-wrap">{{ status.lauf.message }}</div>
                        </template>
                        <div class="mt-3 d-flex gap-2 flex-wrap">
                            <button class="btn btn-primary btn-sm" @click="starte('lauf')" :disabled="laufAktiv">
                                <span v-if="laufAktiv"><span class="loading-spinner me-2"></span>Lauf aktiv …</span>
                                <span v-else><i class="bi bi-play-fill"></i> Lauf jetzt starten</span>
                            </button>
                        </div>
                        <div class="small text-muted mt-2">
                            Läuft sonst automatisch alle 15 Minuten (7–20 Uhr). Ein Lauf holt neue Bilder vom Röntgen-NUC,
                            legt sie als DICOM ab und hängt sie als JPG an die Karteikarte.
                        </div>
                    </div>

                    <div class="form-card mb-3">
                        <h5>Freigabe Röntgen-NUC</h5>
                        <div class="mb-2">
                            <span class="badge" :class="freigabeBadge.klasse">{{ freigabeBadge.text }}</span>
                            <span v-if="status.remount" class="small text-muted ms-2">letzter Verbindungsversuch {{ zeit(status.remount.time) }}</span>
                        </div>
                        <div v-if="status.remount" class="small text-wrap mb-2">{{ status.remount.message }}</div>
                        <button class="btn btn-outline-secondary btn-sm" @click="starte('remount')" :disabled="status.remount_angefordert">
                            <span v-if="status.remount_angefordert"><span class="loading-spinner me-2"></span>Verbinde …</span>
                            <span v-else><i class="bi bi-plug"></i> Freigabe neu verbinden</span>
                        </button>
                        <div class="small text-muted mt-2">
                            Wird vor jedem Lauf automatisch geprüft und bei Bedarf neu verbunden.
                            Bleibt sie getrennt: läuft der Röntgen-NUC mit ImagePilot?
                        </div>
                    </div>

                    <div class="form-card mb-3">
                        <h5>Übersicht</h5>
                        <table class="table table-sm mb-0">
                            <tbody>
                                <tr><td>Röntgenbilder aus ImagePilot in VetSoft</td><td class="text-end">{{ status.importiert }}</td></tr>
                                <tr><td>davon Zuordnung zu prüfen</td><td class="text-end">{{ status.pruefen }}</td></tr>
                                <tr><td>Zahnröntgen aus QuantorDentVet in VetSoft</td><td class="text-end">{{ status.dentvet?.importiert ?? '–' }}</td></tr>
                                <tr><td>davon Zuordnung zu prüfen</td><td class="text-end">{{ status.dentvet?.pruefen ?? '–' }}</td></tr>
                                <tr>
                                    <td>DentVet-Job, letzter Lauf</td>
                                    <td class="text-end small">
                                        <span v-if="!status.dentvet?.lauf" class="text-muted">noch keiner</span>
                                        <span v-else :class="status.dentvet.lauf.status === 'ok' ? 'text-success' : 'text-danger'"
                                              :title="status.dentvet.lauf.message">{{ status.dentvet.lauf.status }} · {{ zeit(status.dentvet.lauf.ende) }}</span>
                                    </td>
                                </tr>
                                <tr><td>Aufnahmen ohne Zuordnung (nicht übernommen)</td><td class="text-end">{{ status.ohne_zuordnung ?? '–' }}</td></tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h5 class="mb-0">Protokoll</h5>
                            <button class="btn btn-sm btn-link p-0" @click="zeigeLog = !zeigeLog">{{ zeigeLog ? 'ausblenden' : 'anzeigen' }}</button>
                        </div>
                        <pre v-if="zeigeLog" class="small bg-light border rounded p-2 mb-0" style="max-height:320px; overflow:auto; white-space:pre-wrap;">{{ status.log || '(leer)' }}</pre>
                    </div>
                </div>

                <div class="col-lg-7">
                    <ul class="nav nav-tabs mb-3">
                        <li class="nav-item">
                            <button class="nav-link" :class="{ active: tab === 'pruefen' }" @click="tab = 'pruefen'">
                                Zuordnung prüfen <span class="badge bg-warning text-dark">{{ pruefen.length }}</span>
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" :class="{ active: tab === 'offen' }" @click="tab = 'offen'">
                                Ohne Zuordnung <span class="badge bg-secondary">{{ offen.aufnahmen.length }}</span>
                            </button>
                        </li>
                    </ul>

                    <div v-if="tab === 'pruefen'">
                        <p class="small text-muted">
                            Diese Bilder wurden automatisch zugeordnet, aber nicht über die exakte Patienten-ID
                            (z. B. Tippfehler in ImagePilot oder alte automatische IDs). Bitte in der Karteikarte ansehen
                            und als geprüft markieren.
                        </p>
                        <div v-if="pruefen.length === 0" class="empty-state form-card">
                            <i class="bi bi-check2-circle"></i><p>Nichts zu prüfen</p>
                        </div>
                        <div v-else class="table-responsive">
                            <table class="table table-sm table-hover align-middle">
                                <thead><tr><th>Datum</th><th>Nr.</th><th>ImagePilot</th><th>VetSoft</th><th>Grund</th><th></th></tr></thead>
                                <tbody>
                                    <tr v-for="p in pruefen" :key="p.roentgen_id">
                                        <td class="text-nowrap">{{ datum(p.datum) }}</td>
                                        <td>{{ p.nummer }}</td>
                                        <td class="small">{{ p.ip_name }}<br><span class="text-muted">{{ p.ip_id }}</span></td>
                                        <td class="small">
                                            <a :href="`../kartei/karteikarte.php?patient_id=${p.patient_id}&behandlung_id=${p.behandlung_id}&tab=roentgen`" target="_blank">
                                                {{ p.name }} [{{ p.patient_id }}]</a><br>
                                            <span class="text-muted">{{ p.besitzer }}</span>
                                        </td>
                                        <td class="small text-muted">{{ p.grund }}</td>
                                        <td class="text-nowrap">
                                            <a class="btn btn-sm btn-outline-secondary" title="Bild ansehen" target="_blank"
                                               :href="`../kartei/karteikarte-api.php?action=roentgen/file/${p.roentgen_id}`"><i class="bi bi-image"></i></a>
                                            <button class="btn btn-sm btn-outline-success ms-1" title="Zuordnung ist richtig" @click="geprueft(p)">
                                                <i class="bi bi-check-lg"></i>
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div v-else>
                        <div v-if="offen.aufnahmen.length === 0" class="empty-state form-card">
                            <i class="bi bi-check2-circle"></i><p>Alle Aufnahmen sind zugeordnet</p>
                        </div>

                        <template v-if="dentvetGruppen.length">
                            <h6 class="mt-1">Zahnröntgen aus QuantorDentVet</h6>
                            <p class="small text-muted">
                                Diese DentVet-Patienten konnten nicht sicher zugeordnet werden (Stand {{ zeit(offen.stand) }}).
                                Hier den richtigen VetSoft-Patienten suchen und zuordnen. Die Bilder kommen beim nächsten
                                DentVet-Lauf (alle 15 Minuten, 7–20 Uhr) in die Karteikarte. Bis dahin lässt sich die
                                Zuordnung zurücknehmen.
                            </p>
                            <div v-for="g in dentvetGruppen" :key="g.key" class="form-card mb-2 py-2">
                                <div class="d-flex justify-content-between flex-wrap gap-2">
                                    <div>
                                        <strong>{{ g.ip_name || '–' }}</strong>
                                        <span class="text-muted small ms-1">{{ g.ip_id }}</span>
                                        <span class="small ms-2">Besitzer laut DentVet: {{ g.dv_besitzer || '–' }}</span>
                                    </div>
                                    <div class="small text-muted text-nowrap">
                                        {{ g.anzahl }} {{ g.anzahl === 1 ? 'Aufnahme' : 'Aufnahmen' }} · {{ g.daten.map(datum).join(', ') }}
                                    </div>
                                </div>
                                <div class="small text-muted mb-2">{{ g.grund }}</div>

                                <div v-if="!g.dv_pat" class="small text-muted">
                                    Zuordnung ist nach dem nächsten DentVet-Lauf möglich.
                                </div>
                                <div v-else-if="g.hand" class="d-flex align-items-center flex-wrap gap-2">
                                    <span v-if="g.hand.patient_id" class="badge bg-success">
                                        <i class="bi bi-arrow-right"></i>
                                        {{ g.hand.patient?.name }} [{{ g.hand.patient_id }}]<span v-if="g.hand.patient?.besitzer">, {{ g.hand.patient.besitzer }}</span>
                                    </span>
                                    <span v-else class="badge bg-secondary">wird nicht übernommen</span>
                                    <span class="small text-muted">{{ g.hand.am }} {{ g.hand.von }} · wartet auf den nächsten Lauf</span>
                                    <button class="btn btn-sm btn-link p-0" @click="zuordnungLoeschen(g)">zurücknehmen</button>
                                </div>
                                <div v-else>
                                    <div class="d-flex gap-2">
                                        <input type="search" class="form-control form-control-sm" style="max-width: 22rem;"
                                               placeholder="Patient suchen: Tiername, Besitzer, Nummer …"
                                               v-model="suche[g.key]" @input="sucheStarten(g)" @focus="vorbelegen(g)">
                                        <button class="btn btn-sm btn-outline-secondary text-nowrap" @click="zuordnen(g, 0)"
                                                title="Diese Aufnahmen nicht nach VetSoft übernehmen">
                                            <i class="bi bi-x-lg"></i> nicht übernehmen
                                        </button>
                                    </div>
                                    <div v-if="treffer[g.key]" class="list-group list-group-flush mt-1 border rounded" style="max-height: 14rem; overflow: auto;">
                                        <div v-if="treffer[g.key].length === 0" class="list-group-item small text-muted">Kein Patient gefunden</div>
                                        <button v-for="t in treffer[g.key]" :key="t.patient_id" type="button"
                                                class="list-group-item list-group-item-action small py-1" @click="zuordnen(g, t)">
                                            <strong>{{ t.name }}</strong> [{{ t.patient_id }}]
                                            <span v-if="t.pat_ident" class="text-muted">{{ t.pat_ident }}</span>
                                            · {{ t.besitzer || '–' }}<span v-if="t.wohnort" class="text-muted">, {{ t.wohnort }}</span>
                                            <span v-if="t.rasse" class="text-muted"> · {{ t.rasse }}</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <template v-if="imagepilotOffen.length">
                            <h6 class="mt-4">Röntgen aus ImagePilot</h6>
                            <p class="small text-muted">
                                Diese Aufnahmen konnten keinem Patienten zugeordnet werden und sind nicht in VetSoft
                                (Stand {{ zeit(offen.stand) }}). Das DICOM liegt auf dem Server unter
                                <code>~/Dokumente/DICOM/</code>. Richtig wäre die Patienten-ID in ImagePilot so,
                                wie sie in VetSoft steht (z. B. <code>BELLO_12345</code>).
                            </p>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle">
                                    <thead><tr><th>Datum</th><th>Nr.</th><th>ImagePilot-ID</th><th>Name</th><th>Grund</th></tr></thead>
                                    <tbody>
                                        <tr v-for="o in imagepilotOffen" :key="o.nr">
                                            <td class="text-nowrap">{{ datum(o.datum) }}</td>
                                            <td>{{ o.nr }}</td>
                                            <td class="small">{{ o.ip_id }}</td>
                                            <td class="small">{{ o.ip_name }}</td>
                                            <td class="small text-muted">{{ o.grund }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </template>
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
            is_sysadmin: <?php echo json_encode($is_sysadmin === '1'); ?>,
        };
        const API = './roentgen-import-api.php?action=';

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    perms: PERMS,
                    loading: false,
                    status: null,
                    pruefen: [],
                    offen: { stand: null, aufnahmen: [], dentvet_zuordnungen: {} },
                    suche: {},
                    treffer: {},
                    sucheTimer: null,
                    tab: 'pruefen',
                    zeigeLog: false,
                    message: null,
                    pollTimer: null,
                };
            },
            computed: {
                imagepilotOffen() {
                    return this.offen.aufnahmen.filter(o => o.quelle !== 'dentvet');
                },
                dentvetGruppen() {
                    // je DentVet-Patient (pat.id) eine Zeile; aeltere Listen ohne dv_pat nach ID gruppieren
                    const gruppen = new Map();
                    for (const o of this.offen.aufnahmen) {
                        if (o.quelle !== 'dentvet') continue;
                        const key = o.dv_pat ? String(o.dv_pat) : 'id:' + o.ip_id;
                        if (!gruppen.has(key)) {
                            gruppen.set(key, {
                                key, dv_pat: o.dv_pat || null, ip_id: o.ip_id, ip_name: o.ip_name,
                                dv_besitzer: o.dv_besitzer || '', grund: o.grund, anzahl: 0, daten: [],
                                hand: o.dv_pat ? (this.offen.dentvet_zuordnungen || {})[o.dv_pat] || null : null,
                            });
                        }
                        const g = gruppen.get(key);
                        g.anzahl++;
                        if (!g.daten.includes(o.datum)) g.daten.push(o.datum);
                    }
                    return [...gruppen.values()];
                },
                laufAktiv() {
                    return !!this.status && (this.status.lauf_angefordert || this.status.lauf?.status === 'laeuft');
                },
                laufBadge() {
                    const s = this.status?.lauf?.status;
                    return {
                        ok: { text: 'erfolgreich', klasse: 'bg-success' },
                        laeuft: { text: 'läuft', klasse: 'bg-info text-dark' },
                        keine_freigabe: { text: 'Freigabe nicht erreichbar', klasse: 'bg-warning text-dark' },
                        fehler: { text: 'Fehler', klasse: 'bg-danger' },
                    }[s] || { text: s || 'unbekannt', klasse: 'bg-secondary' };
                },
                freigabeBadge() {
                    // Der Container sieht die Freigabe nicht selbst - Zustand aus dem letzten
                    // Lauf bzw. Verbindungsversuch, je nachdem, was juenger ist.
                    const lauf = this.status?.lauf, rm = this.status?.remount;
                    if (this.status?.remount_angefordert) return { text: 'wird verbunden …', klasse: 'bg-info text-dark' };
                    const tLauf = lauf && lauf.status !== 'laeuft' ? Date.parse(lauf.ende) : 0;
                    const tRm = rm ? Date.parse(rm.time) : 0;
                    if (!tLauf && !tRm) return { text: 'unbekannt', klasse: 'bg-secondary' };
                    const ok = tRm > tLauf ? rm.status === 'ok' : lauf.status !== 'keine_freigabe';
                    return ok ? { text: 'verbunden', klasse: 'bg-success' } : { text: 'nicht erreichbar', klasse: 'bg-warning text-dark' };
                },
            },
            methods: {
                zeit(iso) {
                    if (!iso) return '–';
                    return new Date(iso).toLocaleString('de-DE', { dateStyle: 'short', timeStyle: 'short' });
                },
                uhrzeit(iso) {
                    return iso ? new Date(iso).toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit', second: '2-digit' }) : '';
                },
                datum(d) {
                    return d ? d.split('-').reverse().join('.') : '';
                },
                async holeJson(aktion, opts) {
                    const res = await this.apiFetch(API + aktion, opts);
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.error || 'Fehler');
                    return data;
                },
                async ladeStatus() {
                    this.status = await this.holeJson('status');
                    const aktiv = this.laufAktiv || this.status.remount_angefordert;
                    clearTimeout(this.pollTimer);
                    if (aktiv) this.pollTimer = setTimeout(() => this.nachPoll(), 3000);
                    return aktiv;
                },
                async nachPoll() {
                    try {
                        const aktiv = await this.ladeStatus();
                        if (!aktiv) await this.ladeListen();
                    } catch (e) { /* naechster Versuch beim Aktualisieren */ }
                },
                async ladeListen() {
                    [this.pruefen, this.offen] = await Promise.all([this.holeJson('pruefen'), this.holeJson('offen')]);
                },
                async ladeAlles() {
                    if (!this.perms.is_sysadmin) return;
                    this.loading = true;
                    try {
                        await this.ladeStatus();
                        if (this.status.eingerichtet) await this.ladeListen();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                async starte(was) {
                    try {
                        const r = await this.holeJson(was, { method: 'POST' });
                        this.showMessage(r.message, r.status === 'error' ? 'danger' : (r.status === 'cooldown' ? 'warning' : 'info'));
                        await this.ladeStatus();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                vorbelegen(g) {
                    if (this.suche[g.key] === undefined) {
                        this.suche[g.key] = g.ip_name || '';
                        this.sucheStarten(g);
                    }
                },
                sucheStarten(g) {
                    clearTimeout(this.sucheTimer);
                    this.sucheTimer = setTimeout(async () => {
                        const q = (this.suche[g.key] || '').trim();
                        if (q.length < 2) { delete this.treffer[g.key]; return; }
                        try {
                            this.treffer[g.key] = await this.holeJson('patient-suche&q=' + encodeURIComponent(q));
                        } catch (error) {
                            this.showMessage(error.message, 'danger');
                        }
                    }, 250);
                },
                async zuordnen(g, t) {
                    const frage = t
                        ? `${g.anzahl} DentVet-Aufnahme(n) von „${g.ip_name}“ (${g.ip_id}, Besitzer ${g.dv_besitzer || '–'}) `
                          + `dem VetSoft-Patienten „${t.name}“ [${t.patient_id}], Besitzer ${t.besitzer || '–'}, zuordnen?`
                        : `${g.anzahl} DentVet-Aufnahme(n) von „${g.ip_name}“ (${g.ip_id}) nicht nach VetSoft übernehmen?`;
                    if (!await this.confirmText(frage, 'Zuordnen', false)) return;
                    try {
                        await this.holeJson('dentvet-zuordnen', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ dv_pat: g.dv_pat, patient_id: t ? t.patient_id : 0 }),
                        });
                        delete this.treffer[g.key];
                        delete this.suche[g.key];
                        this.offen = await this.holeJson('offen');
                        this.showMessage('Gespeichert – die Bilder werden beim nächsten DentVet-Lauf übernommen.', 'success');
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async zuordnungLoeschen(g) {
                    try {
                        await this.holeJson('dentvet-zuordnung-loeschen', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ dv_pat: g.dv_pat }),
                        });
                        this.offen = await this.holeJson('offen');
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async geprueft(p) {
                    try {
                        await this.holeJson('geprueft', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ roentgen_id: p.roentgen_id }),
                        });
                        this.pruefen = this.pruefen.filter(x => x.roentgen_id !== p.roentgen_id);
                        if (this.status) this.status.pruefen = Math.max(0, this.status.pruefen - 1);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
            },
            mounted() {
                this.ladeAlles();
            },
            beforeUnmount() {
                clearTimeout(this.pollTimer);
                clearTimeout(this.sucheTimer);
            },
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
