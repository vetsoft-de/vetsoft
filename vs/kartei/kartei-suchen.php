<?php
/*
 *      kartei-suchen.php
 *      "Karteikarte suchen" - Ersatz-Nebeneinander zu
 *      kartei_suchen.php (die Klassik bleibt vollstaendig unangetastet und
 *      erreichbar). Nutzt ausschliesslich schon vorhandene, parametrisierte
 *      Endpunkte statt neuer Duplikat-Suchlogik:
 *      kartei-api.php::besitzer/list und ::patient/list (beide um
 *      einen feld-Parameter erweitert), das neue Modul
 *      kartei-api.php::behandlung_suche/list (patientenuebergreifend,
 *      existierte bisher in keiner REST-API), sowie
 *      wartezimmer-api.php::meta/create fuer das Ziel "Wartezimmer".
 *
 *      Kriterien/Ziel-Konzept 1:1 aus der Klassik uebernommen
 *      (kartei_suchen.php/handle_kk_search.php): Besitzer (Name/Adresse/
 *      Telefon), Patient (Name-ID/Rasse/Chip/EU-Pass), Behandlung (Datum/
 *      Diagnose) als Suchkriterium; als Ziel nur noch "Karteikarte"
 *      und "Wartezimmer" (das klassische Ziel "Karteikarte" entfaellt hier -
 *      diese Seite IST schon die neue Alternative, wer die Klassik
 *      braucht nutzt weiterhin kartei_suchen.php unveraendert).
 *
 *      Aufruf optional mit ?krit=...&wert=... (vorbelegt/loest sofort eine
 *      Suche aus) - genutzt vom Navbar-Suchfeld (bs_navbar.php).
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";

$db = new vs_db();
$db->connect();
office_login($db);
$db->close();

$initKrit = $_GET['krit'] ?? 'besitzer_name';
$initWert = $_GET['wert'] ?? '';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Karteikarte suchen - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <style>
        .such-ergebnis-liste { max-height: 480px; overflow-y: auto; }
        .such-ergebnis-liste .list-group-item { cursor: pointer; }
        .such-ergebnis-liste .list-group-item.active-keyboard { background-color: var(--vs-selected); border-color: #6ea6a1; }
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
                    <i class="bi bi-search"></i> Karteikarte suchen
                    <a href="../hilfe/handbuch.html#karteikarte_suchen" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="row g-3 mb-3">
                <div class="col-md-3">
                    <label class="form-label">Suchkriterium</label>
                    <select class="form-select" v-model="krit" @change="onKritChange">
                        <optgroup label="Besitzer">
                            <option value="besitzer_name">Besitzername</option>
                            <option value="besitzer_adresse">Adresse</option>
                            <option value="besitzer_telefon">Telefon</option>
                        </optgroup>
                        <optgroup label="Patient">
                            <option value="patient_name">Patientenname / -ID</option>
                            <option value="patient_rasse">Rasse</option>
                            <option value="patient_chip">Chip/Täto-ID</option>
                            <option value="patient_eupass">EU-Pass</option>
                        </optgroup>
                        <optgroup label="Behandlung">
                            <option value="behandlung_datum">Behandlungsdatum</option>
                            <option value="behandlung_diagnose">Diagnose</option>
                        </optgroup>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Suchtext</label>
                    <input v-if="critInputType === 'date'" type="date" class="form-control"
                           v-model="wert" @change="doSearch" ref="wertInput">
                    <input v-else type="text" class="form-control" v-model="wert"
                           @input="doSearch" @keydown="onKeydown" ref="wertInput"
                           @focus="wertFocused = true" @blur="onWertBlur"
                           placeholder="Suchbegriff eingeben (mind. 2 Zeichen, Enter = alle anzeigen)...">
                    <app-recent v-if="recentWert.length > 0" :items="recentWert" @pick="pickRecentWert" class="mt-1"></app-recent>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Ziel</label>
                    <select class="form-select" v-model="ziel" @change="onZielChange">
                        <option value="karteikarte">Karteikarte</option>
                        <option value="wartezimmer">Wartezimmer</option>
                    </select>
                </div>
                <div class="col-md-2" v-if="ziel === 'wartezimmer'">
                    <label class="form-label">Tierarzt</label>
                    <select class="form-select" v-model="wartezimmerTa">
                        <option v-for="ta in meta.ta_options" :key="ta" :value="ta">{{ ta }}</option>
                    </select>
                </div>
            </div>

            <div v-if="searching" class="text-muted mb-2"><span class="loading-spinner me-2"></span>Suche läuft...</div>

            <div v-if="!searching && searched && results.length === 0" class="text-muted">
                Keine Treffer.
            </div>

            <div v-if="!searching && searched && totalCount > results.length" class="alert alert-warning py-1 px-2 small mb-2">
                Zeige {{ results.length }} von {{ totalCount }} Treffern &ndash; bitte Suche eingrenzen, um den Rest zu sehen.
            </div>

            <div class="list-group such-ergebnis-liste">
                <div v-for="(r, i) in results" :key="r.key" role="button" tabindex="0"
                        class="list-group-item list-group-item-action"
                        :class="{ 'active-keyboard': i === selectedIndex }"
                        @mouseenter="selectedIndex = i"
                        @click="goToResult(r)">
                    <div>
                        <strong>{{ r.primaryLabel }}</strong>
                        <span v-if="r.tot" class="badge text-bg-danger ms-1">TOT</span>
                    </div>
                    <div class="text-muted small">{{ r.secondaryLabel }}</div>
                </div>
            </div>
        </div>
    </div>

    <script src="../node_modules/vue/dist/vue.global.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../vs_office_inc/app.js?v=<?php echo $vs_app26_js_version; ?>"></script>
    <script>
        const { createApp } = Vue;

        // Kriterien-Konfiguration: bildet jedes Kriterium auf einen
        // bestehenden Endpunkt + Parameter ab (siehe Datei-Kommentar oben -
        // keine eigene Such-SQL, nur Wiederverwendung/Erweiterung
        // vorhandener list-Aktionen).
        const CRITERIA = {
            besitzer_name:        { modul: 'besitzer',   feld: 'name',     input: 'text' },
            besitzer_adresse:     { modul: 'besitzer',   feld: 'adresse',  input: 'text' },
            besitzer_telefon:     { modul: 'besitzer',   feld: 'telefon',  input: 'text' },
            patient_name:         { modul: 'patient',    feld: 'name',     input: 'text' },
            patient_rasse:        { modul: 'patient',    feld: 'rasse',    input: 'text' },
            patient_chip:         { modul: 'patient',    feld: 'chip',     input: 'text' },
            patient_eupass:       { modul: 'patient',    feld: 'eupass',   input: 'text' },
            behandlung_datum:     { modul: 'behandlung', param: 'datum',   input: 'date' },
            behandlung_diagnose:  { modul: 'behandlung', param: 'diagnose', input: 'text' },
        };

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    krit: <?php echo json_encode($initKrit); ?>,
                    wert: <?php echo json_encode($initWert); ?>,
                    wertFocused: false,
                    ziel: 'karteikarte',
                    wartezimmerTa: 'EGAL',
                    wartezimmerStatus: '',
                    meta: { ta_options: [], status_options: [] },
                    metaLoaded: false,
                    results: [],
                    totalCount: null,
                    selectedIndex: -1,
                    searching: false,
                    searched: false,
                    message: null,
                };
            },
            computed: {
                critInputType() {
                    return CRITERIA[this.krit]?.input ?? 'text';
                },
                // Verlauf ist pro Kriterium getrennt (Besitzername vs.
                // Chip-Nr. haben nichts miteinander zu tun) und erscheint nur,
                // solange das Feld leer und fokussiert ist - sobald getippt
                // wird, uebernehmen die echten Suchergebnisse darunter.
                recentWert() {
                    return this.critInputType === 'text' && this.wertFocused && !this.wert.trim()
                        ? this.recentSearchGet('kartei_suchen_' + this.krit)
                        : [];
                },
            },
            methods: {
                onKritChange() {
                    this.wert = '';
                    this.results = [];
                    this.searched = false;
                    this.$nextTick(() => this.$refs.wertInput?.focus());
                },
                onWertBlur() {
                    this.recentSearchSave('kartei_suchen_' + this.krit, this.wert);
                    this.wertFocused = false;
                },
                pickRecentWert(v) {
                    this.wert = v;
                    this.wertFocused = false;
                    this.doSearch();
                },
                async onZielChange() {
                    if (this.ziel === 'wartezimmer' && !this.metaLoaded) {
                        try {
                            const res = await this.apiFetch('../tools/wartezimmer-api.php?action=wartezimmer/meta');
                            this.meta = await res.json();
                            this.metaLoaded = true;
                            this.wartezimmerStatus = this.meta.status_options[0] || '';
                        } catch (error) {
                            this.showMessage(error.message, 'danger');
                        }
                    }
                },
                // Pfeiltasten navigieren durch die Ergebnisliste, Enter loest
                // "Los" auf dem markierten Eintrag aus - wie in der Klassik
                // (kartei_suchen.js::kk_search_edit_key()), damit schnelles
                // Tippen+Pfeiltaste+Enter ohne Maus weiterhin funktioniert.
                // Ist noch nichts markiert (z.B. weil das Feld leer ist oder
                // noch keine 2 Zeichen hat), entspricht Enter dem alten
                // "Ok"-Button (kartei_suchen.php): die Suche wird ohne
                // Mindestlaenge ausgeloest, ein leeres Feld liefert dann -
                // wie in der Klassik - einfach alle Treffer.
                onKeydown(e) {
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        if (this.selectedIndex < this.results.length - 1) this.selectedIndex++;
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        if (this.selectedIndex > 0) this.selectedIndex--;
                    } else if (e.key === 'Enter') {
                        e.preventDefault();
                        this.recentSearchSave('kartei_suchen_' + this.krit, this.wert);
                        if (this.selectedIndex >= 0) {
                            this.goToResult(this.results[this.selectedIndex]);
                        } else if (!this.searching) {
                            this.doSearch(true);
                        }
                    }
                },
                normalizeBesitzer(row) {
                    return {
                        key: 'b' + row.id,
                        besitzer_id: row.id, patient_id: null, tot: false,
                        primaryLabel: [row.name, row.vorname].filter(Boolean).join(', '),
                        secondaryLabel: [row.plz, row.wohnort].filter(Boolean).join(' ') + (row.telefon_1 ? ' · ' + row.telefon_1 : ''),
                    };
                },
                normalizePatient(row) {
                    return {
                        key: 'p' + row.id,
                        besitzer_id: row.besitzer_id, patient_id: row.id, tot: row.tot,
                        primaryLabel: row.name + ' (' + row.tierart + (row.rasse ? ', ' + row.rasse : '') + ')',
                        secondaryLabel: [row.besitzer_name, row.besitzer_vorname].filter(Boolean).join(', '),
                    };
                },
                normalizeBehandlung(row) {
                    return {
                        key: 'beh' + row.id,
                        besitzer_id: row.besitzer_id, patient_id: row.patient_id, tot: false,
                        primaryLabel: row.patient_name + ' — ' + row.datum,
                        secondaryLabel: row.diagnose + ' · ' + [row.besitzer_name, row.besitzer_vorname].filter(Boolean).join(', '),
                    };
                },
                async doSearch(force = false) {
                    const crit = CRITERIA[this.krit];
                    const wert = (this.wert || '').trim();
                    if (!force) {
                        if (crit.input === 'text' && wert.length < 2) {
                            this.results = [];
                            this.searched = false;
                            return;
                        }
                        if (crit.input === 'date' && !wert) {
                            this.results = [];
                            this.searched = false;
                            return;
                        }
                    }
                    this.searching = true;
                    try {
                        let url;
                        const forceParam = force ? '&force=1' : '';
                        if (crit.modul === 'besitzer') {
                            url = `./kartei-api.php?action=besitzer/list&feld=${crit.feld}&q=${encodeURIComponent(wert)}${forceParam}`;
                        } else if (crit.modul === 'patient') {
                            url = `./kartei-api.php?action=patient/list&feld=${crit.feld}&q=${encodeURIComponent(wert)}${forceParam}`;
                        } else {
                            url = `./kartei-api.php?action=behandlung_suche/list&${crit.param}=${encodeURIComponent(wert)}${forceParam}`;
                        }
                        const res = await this.apiFetch(url);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler bei der Suche');
                        const normalize = crit.modul === 'besitzer' ? this.normalizeBesitzer
                            : crit.modul === 'patient' ? this.normalizePatient
                            : this.normalizeBehandlung;
                        this.results = data.map(normalize);
                        this.selectedIndex = this.results.length ? 0 : -1;
                        this.searched = true;
                        // X-Total-Count: Gesamttreffer VOR dem serverseitigen
                        // LIMIT 50 - fehlt der Header (z.B. beim numerischen
                        // patient_id-Kurzschluss ohne LIMIT), entspricht die
                        // Trefferzahl einfach der Ergebnislaenge.
                        const totalHeader = res.headers.get('X-Total-Count');
                        this.totalCount = totalHeader !== null ? parseInt(totalHeader, 10) : this.results.length;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.searching = false;
                    }
                },
                async goToResult(row) {
                    if (this.ziel === 'wartezimmer') {
                        try {
                            const res = await this.apiFetch('../tools/wartezimmer-api.php?action=wartezimmer/create', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify({
                                    besitzer_id: row.besitzer_id,
                                    ta: this.wartezimmerTa,
                                    status: this.wartezimmerStatus,
                                }),
                            });
                            const data = await res.json();
                            if (!res.ok) throw new Error(data.error || 'Fehler beim Eintragen ins Wartezimmer');
                            this.showMessage('Ins Wartezimmer eingetragen', 'success');
                        } catch (error) {
                            this.showMessage(error.message, 'danger');
                        }
                    } else {
                        const url = row.patient_id
                            ? `karteikarte.php?patient_id=${row.patient_id}`
                            : `karteikarte.php?besitzer_id=${row.besitzer_id}`;
                        window.open(url, '_blank');
                    }
                },
            },
            mounted() {
                if (this.wert) this.doSearch();
                this.$nextTick(() => this.$refs.wertInput?.focus());
            },
        }).component('app-alert', App26Alert).component('app-recent', App26RecentSearches).mount('#app');
    </script>
</body>
</html>
