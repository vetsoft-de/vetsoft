<?php
/*
 *      rueckruf.php
 *      Rückrufbrett „Heute dran“ mit Vue.js und Bootstrap 5.
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";

$db = new vs_db();
$db->connect();
office_login($db);
$db->close();
$heute = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rückrufe – Heute dran – VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <style>
        .rueckruf-page { max-width: 1180px; }
        .rueckruf-summary { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .75rem; margin-bottom: 1rem; }
        .rueckruf-stat { background: white; border: 1px solid var(--bs-border-color); border-radius: .75rem; padding: .85rem 1rem; box-shadow: var(--vs-shadow); }
        .rueckruf-stat .wert { font-family: "Newsreader Variable", Georgia, serif; font-size: 2rem; line-height: 1; font-weight: 600; color: var(--bs-primary); font-variant-numeric: tabular-nums; }
        .rueckruf-stat .label { color: var(--bs-secondary-color); font-size: .82rem; margin-top: .2rem; }
        .rueckruf-stat.is-overdue { border-left: 4px solid var(--bs-danger); }
        .rueckruf-stat.is-overdue .wert { color: var(--bs-danger); }
        .rueckruf-stat.is-today { border-left: 4px solid var(--bs-primary); }
        .rueckruf-section { margin-top: 1.5rem; }
        .rueckruf-section-title { display: flex; align-items: center; gap: .45rem; margin: 0 0 .65rem; font-size: .82rem; font-weight: 700; letter-spacing: .055em; text-transform: uppercase; color: var(--bs-secondary-color); }
        .rueckruf-section-title .count { display: inline-flex; align-items: center; justify-content: center; min-width: 1.65rem; padding: .08rem .45rem; border-radius: 999px; background: #dce9eb; color: #36545c; font-size: .72rem; letter-spacing: 0; }
        .rueckruf-row { position: relative; display: grid; grid-template-columns: 5.25rem minmax(0, 1fr) auto; gap: 1rem; align-items: start; background: white; border: 1px solid var(--bs-border-color); border-left: 4px solid #b8cdd1; border-radius: .7rem; padding: 1rem 1rem 1rem .9rem; margin-bottom: .65rem; box-shadow: var(--vs-shadow); scroll-margin-top: 1rem; }
        .rueckruf-row.is-overdue { border-left-color: var(--bs-danger); }
        .rueckruf-row.is-today { border-left-color: var(--bs-primary); }
        .rueckruf-row.is-target { box-shadow: 0 0 0 .2rem #086b6938, var(--vs-shadow); }
        .rueckruf-date { text-align: center; border-right: 1px solid var(--bs-border-color); padding-right: .85rem; font-variant-numeric: tabular-nums; }
        .rueckruf-date .day { display: block; font-family: "Newsreader Variable", Georgia, serif; font-size: 1.8rem; line-height: 1; font-weight: 650; color: #173b43; }
        .rueckruf-date .month { display: block; font-size: .75rem; color: var(--bs-secondary-color); margin-top: .1rem; }
        .rueckruf-row.is-overdue .rueckruf-date .day { color: var(--bs-danger); }
        .rueckruf-main { min-width: 0; }
        .rueckruf-patient { font-size: 1.02rem; font-weight: 650; color: #173b43; overflow-wrap: anywhere; }
        .rueckruf-contact { color: var(--bs-secondary-color); font-size: .83rem; overflow-wrap: anywhere; }
        .rueckruf-reason { margin: .42rem 0 .38rem; white-space: pre-wrap; overflow-wrap: anywhere; }
        .rueckruf-meta { color: var(--bs-secondary-color); font-size: .77rem; }
        .rueckruf-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: .35rem; max-width: 18rem; }
        .rueckruf-due-text { display: inline-block; font-size: .76rem; color: var(--bs-secondary-color); margin-bottom: .25rem; }
        .rueckruf-row.is-overdue .rueckruf-due-text { color: var(--bs-danger); font-weight: 650; }
        .rueckruf-row.is-today .rueckruf-due-text { color: var(--bs-primary); font-weight: 650; }
        .rueckruf-result { margin-top: .45rem; padding: .55rem .65rem; background: #f5f8f9; border-radius: .45rem; white-space: pre-wrap; overflow-wrap: anywhere; }
        .rueckruf-archive { margin-top: 1.75rem; }
        .rueckruf-archive > summary { cursor: pointer; font-weight: 600; color: #36545c; padding: .65rem .25rem; }
        .rueckruf-archive .rueckruf-row { background: #fbfcfc; box-shadow: none; border-left-color: #aebfc2; }
        .rueckruf-dialog { width: min(34rem, calc(100% - 2rem)); border: 1px solid var(--bs-border-color); border-radius: .85rem; padding: 0; color: var(--bs-body-color); box-shadow: 0 1rem 3rem #123e452b; }
        .rueckruf-dialog::backdrop { background: rgba(17, 36, 42, .48); }
        .rueckruf-dialog form { padding: 1.15rem; }
        .rueckruf-dialog h2 { color: #123e45; font-size: 1.15rem; font-weight: 650; }
        @media (max-width: 767.98px) {
            .rueckruf-summary { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .rueckruf-row { grid-template-columns: 4.15rem minmax(0, 1fr); gap: .75rem; padding: .85rem; }
            .rueckruf-date { padding-right: .65rem; }
            .rueckruf-actions { grid-column: 1 / -1; justify-content: flex-start; max-width: none; padding-top: .2rem; border-top: 1px solid #edf1f2; }
            .rueckruf-actions .btn { flex: 1 1 auto; }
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
                    <i class="bi bi-alarm"></i> Heute dran
                    <small class="text-muted fw-normal ms-2" style="font-size: .75em;">Rückrufe und Nachkontrollen</small>
                    <a href="../hilfe/handbuch.html#rueckrufe" target="_blank" class="text-muted ms-2" style="font-size: .85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <main class="container-fluid rueckruf-page py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="rueckruf-summary" aria-label="Übersicht der offenen Rückrufe">
                <div class="rueckruf-stat is-overdue"><div class="wert">{{ ueberfaellig.length }}</div><div class="label">Überfällig</div></div>
                <div class="rueckruf-stat is-today"><div class="wert">{{ heute.length }}</div><div class="label">Heute</div></div>
                <div class="rueckruf-stat"><div class="wert">{{ bald.length }}</div><div class="label">In den nächsten 7 Tagen</div></div>
                <div class="rueckruf-stat"><div class="wert">{{ spaeter.length }}</div><div class="label">Später geplant</div></div>
            </div>

            <app-loading v-if="loading"></app-loading>

            <template v-else>
                <div v-if="offen.length === 0" class="empty-state form-card">
                    <i class="bi bi-check-circle text-primary"></i>
                    <p class="mb-1">Keine offenen Rückrufe.</p>
                    <small class="text-muted">Neue Rückrufe entstehen in der Karteikarte direkt aus einer Behandlung.</small>
                </div>

                <section v-for="gruppe in gruppen" :key="gruppe.key" v-show="gruppe.items.length" class="rueckruf-section">
                    <h2 class="rueckruf-section-title"><i class="bi" :class="gruppe.icon"></i> {{ gruppe.title }} <span class="count">{{ gruppe.items.length }}</span></h2>
                    <article v-for="r in gruppe.items" :key="r.id" class="rueckruf-row" :class="[gruppe.rowClass, { 'is-target': targetId === r.id }]" :data-rueckruf-id="r.id">
                        <div class="rueckruf-date">
                            <span class="day">{{ dayOf(r.faellig_am) }}</span>
                            <span class="month">{{ monthOf(r.faellig_am) }}</span>
                        </div>
                        <div class="rueckruf-main">
                            <span class="rueckruf-due-text">{{ faelligText(r.faellig_am) }}</span>
                            <div class="rueckruf-patient">
                                {{ r.patient_name }}
                                <span v-if="r.tierart || r.rasse" class="fw-normal text-muted">· {{ [r.tierart, r.rasse].filter(Boolean).join(', ') }}</span>
                                <span v-if="r.patient_tot" class="badge text-bg-secondary ms-1">verstorben</span>
                            </div>
                            <div class="rueckruf-contact">
                                {{ r.besitzer_name }}, {{ r.besitzer_vorname }}
                                <template v-if="r.telefon"> · <a :href="telefonUrl(r.telefon)">{{ r.telefon }}</a></template>
                            </div>
                            <p class="rueckruf-reason">{{ r.grund }}</p>
                            <div class="rueckruf-meta">
                                Angelegt {{ r.angelegt_am }}<template v-if="r.angelegt_von"> von {{ r.angelegt_von }}</template>
                                <template v-if="r.behandlungsdatum"> · Behandlung vom {{ formatDate(r.behandlungsdatum) }}</template>
                                <template v-if="r.behandlung_id === null"> · ursprüngliche Behandlung nicht mehr vorhanden</template>
                            </div>
                        </div>
                        <div class="rueckruf-actions">
                            <a class="btn btn-sm btn-outline-secondary" :href="karteiUrl(r)" target="_blank" rel="noopener" title="Karteikarte öffnen">
                                <i class="bi bi-journal-medical"></i><span class="visually-hidden">Karteikarte öffnen</span>
                            </a>
                            <template v-if="perms.can_edit">
                                <button type="button" class="btn btn-sm btn-outline-success" @click="oeffneErgebnis(r, 'erledigt')"><i class="bi bi-check2"></i> Erledigt</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" @click="oeffneErgebnis(r, 'nicht_erreicht')"><i class="bi bi-telephone-x"></i> Nicht erreicht</button>
                                <button type="button" class="btn btn-sm btn-outline-primary" @click="oeffneVerschieben(r)"><i class="bi bi-calendar-event"></i> Vertagen</button>
                            </template>
                            <button v-if="perms.can_delete" type="button" class="btn btn-sm btn-outline-danger" @click="entfernen(r)" title="Rückruf löschen" aria-label="Rückruf löschen"><i class="bi bi-trash2"></i></button>
                        </div>
                    </article>
                </section>

                <details v-if="abgeschlossen.length" class="rueckruf-archive">
                    <summary><i class="bi bi-archive me-1"></i> Zuletzt abgeschlossen ({{ abgeschlossen.length }})</summary>
                    <article v-for="r in abgeschlossen" :key="r.id" class="rueckruf-row">
                        <div class="rueckruf-date">
                            <span class="day">{{ dayOf(r.faellig_am) }}</span>
                            <span class="month">{{ monthOf(r.faellig_am) }}</span>
                        </div>
                        <div class="rueckruf-main">
                            <div class="d-flex flex-wrap gap-2 align-items-center mb-1">
                                <span class="badge" :class="r.status === 'erledigt' ? 'text-bg-success' : 'text-bg-secondary'">{{ r.status_label }}</span>
                                <span class="fw-semibold">{{ r.patient_name }}</span>
                                <span class="text-muted small">{{ r.besitzer_name }}, {{ r.besitzer_vorname }}</span>
                            </div>
                            <div class="rueckruf-meta">Fällig {{ formatDate(r.faellig_am) }} · ursprünglich: {{ r.grund }}</div>
                            <div v-if="r.ergebnis" class="rueckruf-result">{{ r.ergebnis }}</div>
                            <div class="rueckruf-meta mt-1">Abgeschlossen {{ r.abgeschlossen_am }}<template v-if="r.abgeschlossen_von"> von {{ r.abgeschlossen_von }}</template></div>
                        </div>
                        <div class="rueckruf-actions">
                            <a class="btn btn-sm btn-outline-secondary" :href="karteiUrl(r)" target="_blank" rel="noopener" title="Karteikarte öffnen"><i class="bi bi-journal-medical"></i></a>
                            <button v-if="perms.can_edit" type="button" class="btn btn-sm btn-outline-primary" @click="wiederOeffnen(r)"><i class="bi bi-arrow-counterclockwise"></i> Wieder öffnen</button>
                            <button v-if="perms.can_delete" type="button" class="btn btn-sm btn-outline-danger" @click="entfernen(r)" title="Rückruf löschen" aria-label="Rückruf löschen"><i class="bi bi-trash2"></i></button>
                        </div>
                    </article>
                </details>
            </template>
        </main>

        <dialog ref="aktionDialog" class="rueckruf-dialog" aria-labelledby="rueckruf-aktion-titel" @close="aktion = null">
            <form v-if="aktion" @submit.prevent="aktionSpeichern">
                <h2 id="rueckruf-aktion-titel" class="mb-1">
                    {{ aktion.typ === 'verschieben' ? 'Rückruf vertagen' : (aktion.status === 'erledigt' ? 'Rückruf erledigen' : 'Als nicht erreicht markieren') }}
                </h2>
                <p class="text-muted small mb-3">{{ aktion.item.patient_name }} · {{ aktion.item.grund }}</p>

                <template v-if="aktion.typ === 'ergebnis'">
                    <label for="rueckruf-ergebnis" class="form-label">Ergebnis <span class="text-muted fw-normal">(optional)</span></label>
                    <textarea id="rueckruf-ergebnis" v-model="aktion.ergebnis" class="form-control" rows="4" maxlength="1000" :placeholder="aktion.status === 'nicht_erreicht' ? 'z. B. zweimal angerufen, kein Rückruf erhalten' : 'z. B. Besitzer informiert, neuer Termin vereinbart'"></textarea>
                </template>
                <template v-else>
                    <label for="rueckruf-neues-datum" class="form-label">Neues Fälligkeitsdatum</label>
                    <input id="rueckruf-neues-datum" type="date" class="form-control" v-model="aktion.faellig_am" required>
                    <label for="rueckruf-notiz" class="form-label mt-3">Notiz <span class="text-muted fw-normal">(optional)</span></label>
                    <textarea id="rueckruf-notiz" v-model="aktion.notiz" class="form-control" rows="3" maxlength="500" placeholder="z. B. Besitzer ist erst nächste Woche erreichbar"></textarea>
                </template>

                <div v-if="aktion.fehler" class="alert alert-danger py-2 mt-3 mb-0">{{ aktion.fehler }}</div>
                <div class="d-flex flex-wrap justify-content-end gap-2 mt-4">
                    <button type="button" class="btn btn-outline-secondary" @click="$refs.aktionDialog.close()">Abbrechen</button>
                    <button type="submit" class="btn btn-primary" :disabled="aktion.speichert">
                        <span v-if="aktion.speichert" class="loading-spinner me-2"></span>{{ aktion.typ === 'verschieben' ? 'Vertagen' : 'Abschließen' }}
                    </button>
                </div>
            </form>
        </dialog>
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
        const TODAY = <?php echo json_encode($heute); ?>;
        const INITIAL_RUECKRUF_ID = <?php echo json_encode(isset($_GET['rueckruf_id']) && ctype_digit((string)$_GET['rueckruf_id']) ? (int)$_GET['rueckruf_id'] : null); ?>;

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    perms: PERMS,
                    offen: [],
                    abgeschlossen: [],
                    loading: true,
                    message: null,
                    targetId: INITIAL_RUECKRUF_ID,
                    aktion: null,
                };
            },
            computed: {
                ueberfaellig() { return this.offen.filter(r => this.tageBis(r.faellig_am) < 0); },
                heute() { return this.offen.filter(r => this.tageBis(r.faellig_am) === 0); },
                bald() { return this.offen.filter(r => { const tage = this.tageBis(r.faellig_am); return tage > 0 && tage <= 7; }); },
                spaeter() { return this.offen.filter(r => this.tageBis(r.faellig_am) > 7); },
                gruppen() {
                    return [
                        { key: 'ueberfaellig', title: 'Überfällig', icon: 'bi-exclamation-circle', rowClass: 'is-overdue', items: this.ueberfaellig },
                        { key: 'heute', title: 'Heute', icon: 'bi-sun', rowClass: 'is-today', items: this.heute },
                        { key: 'bald', title: 'In den nächsten 7 Tagen', icon: 'bi-calendar-week', rowClass: '', items: this.bald },
                        { key: 'spaeter', title: 'Später geplant', icon: 'bi-calendar3', rowClass: '', items: this.spaeter },
                    ];
                },
            },
            methods: {
                async loadLists(silent = false) {
                    if (!silent) this.loading = true;
                    try {
                        const [offenRes, abgeschlossenRes] = await Promise.all([
                            this.apiFetch('./rueckruf-api.php?action=rueckruf/list&status=offen'),
                            this.apiFetch('./rueckruf-api.php?action=rueckruf/list&status=abgeschlossen'),
                        ]);
                        const [offen, abgeschlossen] = await Promise.all([offenRes.json(), abgeschlossenRes.json()]);
                        if (!offenRes.ok) throw new Error(offen.error || 'Offene Rückrufe konnten nicht geladen werden');
                        if (!abgeschlossenRes.ok) throw new Error(abgeschlossen.error || 'Abgeschlossene Rückrufe konnten nicht geladen werden');
                        this.offen = offen;
                        this.abgeschlossen = abgeschlossen;
                        this.$nextTick(() => document.querySelector('.rueckruf-row.is-target')?.scrollIntoView({ block: 'center' }));
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                tageBis(iso) {
                    return Math.round((Date.parse(iso + 'T00:00:00Z') - Date.parse(TODAY + 'T00:00:00Z')) / 86400000);
                },
                faelligText(iso) {
                    const tage = this.tageBis(iso);
                    if (tage < 0) {
                        const n = Math.abs(tage);
                        return n === 1 ? 'Seit gestern überfällig' : `Seit ${n} Tagen überfällig`;
                    }
                    if (tage === 0) return 'Heute fällig';
                    if (tage === 1) return 'Morgen fällig';
                    return `In ${tage} Tagen fällig`;
                },
                formatDate(iso) {
                    if (!iso) return '';
                    const [jahr, monat, tag] = iso.split('-');
                    return `${tag}.${monat}.${jahr}`;
                },
                dayOf(iso) { return iso ? iso.slice(8, 10) : ''; },
                monthOf(iso) {
                    const monate = ['Jan.', 'Feb.', 'März', 'Apr.', 'Mai', 'Juni', 'Juli', 'Aug.', 'Sept.', 'Okt.', 'Nov.', 'Dez.'];
                    return iso ? monate[Number(iso.slice(5, 7)) - 1] : '';
                },
                telefonUrl(nummer) { return 'tel:' + String(nummer || '').replace(/[^\d+]/g, ''); },
                karteiUrl(r) {
                    let url = `../kartei/karteikarte.php?besitzer_id=${r.besitzer_id}&patient_id=${r.patient_id}`;
                    if (r.behandlung_id) url += `&behandlung_id=${r.behandlung_id}`;
                    return url;
                },
                morgenIso() {
                    const datum = new Date(TODAY + 'T12:00:00');
                    datum.setDate(datum.getDate() + 1);
                    return datum.toISOString().slice(0, 10);
                },
                oeffneErgebnis(item, status) {
                    this.aktion = { typ: 'ergebnis', item, status, ergebnis: '', fehler: '', speichert: false };
                    this.$nextTick(() => this.$refs.aktionDialog.showModal());
                },
                oeffneVerschieben(item) {
                    this.aktion = { typ: 'verschieben', item, faellig_am: this.morgenIso(), notiz: '', fehler: '', speichert: false };
                    this.$nextTick(() => this.$refs.aktionDialog.showModal());
                },
                async aktionSpeichern() {
                    if (!this.aktion) return;
                    const aktion = this.aktion;
                    aktion.speichert = true;
                    aktion.fehler = '';
                    try {
                        const istErgebnis = aktion.typ === 'ergebnis';
                        const res = await this.apiFetch(`./rueckruf-api.php?action=rueckruf/${istErgebnis ? 'status' : 'verschieben'}/${aktion.item.id}`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(istErgebnis
                                ? { status: aktion.status, ergebnis: aktion.ergebnis, _version: aktion.item._version }
                                : { faellig_am: aktion.faellig_am, notiz: aktion.notiz, _version: aktion.item._version }),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Rückruf konnte nicht geändert werden');
                        this.$refs.aktionDialog.close();
                        this.showMessage(istErgebnis ? 'Rückruf abgeschlossen' : 'Rückruf vertagt', 'success');
                        await this.loadLists(true);
                    } catch (error) {
                        aktion.fehler = error.message;
                        if (/zwischenzeitlich/.test(error.message)) await this.loadLists(true);
                    } finally {
                        if (this.aktion) this.aktion.speichert = false;
                    }
                },
                async wiederOeffnen(item) {
                    try {
                        const res = await this.apiFetch(`./rueckruf-api.php?action=rueckruf/status/${item.id}`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ status: 'offen', _version: item._version }),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Rückruf konnte nicht wieder geöffnet werden');
                        this.showMessage('Rückruf wieder geöffnet', 'success');
                        await this.loadLists(true);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async entfernen(item) {
                    if (!await this.confirmText(`Rückruf für ${item.patient_name} wirklich löschen?`, 'Rückruf löschen')) return;
                    try {
                        const res = await this.apiFetch(`./rueckruf-api.php?action=rueckruf/delete/${item.id}`, { method: 'DELETE' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Rückruf konnte nicht gelöscht werden');
                        this.showMessage('Rückruf gelöscht', 'success');
                        await this.loadLists(true);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
            },
            mounted() {
                this.loadLists();
            },
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
