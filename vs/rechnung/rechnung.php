<?php
/*
 *      rechnung.php
 *      Rechnung-Kern (Phase 1/1b/2/3, siehe Plan) -
 *      Liste/Angaben/Positionen/Abrechnung(Zahlungen+TSE)/Storno. Neben,
 *      nicht anstelle von rechnung.php (klassisch bleibt unveraendert).
 *      Aufruf optional mit ?besitzer_id=X (dann auf diesen Besitzer
 *      eingegrenzt, wie die Klassik) und/oder ?rechnung_id=X (dann direkt
 *      geoeffnet).
 *
 *      Beide Drucklayouts über die Vorschau öffnen. Erst die endgültige
 *      Ausgabe setzt Ausgabedatum und Buchungsstatus.
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";
include_once "rechnung-config.php";

$db = new vs_db();
$db->connect();
office_login($db);
$db->close();

$fields = rechnung_fields();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rechnung - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <style>
        #app dialog { width: min(94vw, 32rem); color: inherit; border: 0; border-radius: .75rem; padding: 1.25rem; }
        #app dialog::backdrop { background: #102f3c88; }
        #app dialog.preview { width: min(96vw, 62rem); }
        .preview iframe { width: 100%; height: 62dvh; border: 1px solid var(--bs-border-color); }
        #app .sidebar-list { overflow-wrap: anywhere; }
        #app .sidebar-list button { text-align: left; }
        .transfer-list {
            border: 1px solid var(--bs-border-color);
            border-radius: 0.375rem;
            min-height: 200px;
            max-height: 420px;
            overflow-y: auto;
        }
        .transfer-list .list-group-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 0.5rem;
        }
        .transfer-list .list-group-item small {
            display: block;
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
                    <i class="bi bi-receipt"></i> Rechnung
                    <a v-if="hilfeAnker" :href="'../hilfe/handbuch.html#' + hilfeAnker" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
                <a v-if="besitzerId" class="btn btn-sm btn-outline-secondary" :href="'../kartei/besitzerkarte.php?id=' + besitzerId" target="_blank">
                    <i class="bi bi-person-vcard"></i> Zur Besitzerkarte
                </a>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="row g-4">
                <div class="col-lg-3">
                    <div class="toolbar mb-2 flex-column align-items-stretch">
                        <input type="search" class="form-control form-control-sm" placeholder="Rechnungsnummer oder Name" aria-label="Rechnungsnummer oder Name" v-model="suche">
                        <select class="form-select form-select-sm" aria-label="Rechnungsstatus" v-model="filter">
                            <option value="alle">Alle</option>
                            <option value="unbezahlt">Unbezahlt</option>
                            <option value="bezahlt">Bezahlt</option>
                            <option value="ueberfaellig">Überfällig</option>
                            <option value="storno">Storno</option>
                        </select>
                        <fieldset>
                            <legend class="small fw-semibold mb-1">Rechnungsdatum</legend>
                            <div class="d-flex flex-wrap gap-2">
                                <label class="small flex-fill">Von
                                    <input type="date" class="form-control form-control-sm" v-model="von" :max="bis">
                                </label>
                                <label class="small flex-fill">Bis
                                    <input type="date" class="form-control form-control-sm" v-model="bis" :min="von">
                                </label>
                            </div>
                            <div v-if="zeitraumFehler" class="small text-danger" role="alert">Das Enddatum liegt vor dem Startdatum.</div>
                            <button v-if="von || bis" class="btn btn-link btn-sm px-0 pb-0" @click="von = bis = ''">Zeitraum zurücksetzen</button>
                        </fieldset>
                    </div>
                    <button v-if="besitzerId && perms.can_insert" class="btn btn-sm btn-primary w-100 mb-2" @click="newItem">
                        <i class="bi bi-plus-circle"></i> Neue Rechnung
                    </button>

                    <app-loading v-if="loading"></app-loading>
                    <div v-else-if="!zeitraumFehler && list.length === 0" class="empty-state">
                        <i class="bi bi-inbox"></i>
                        <p>Keine Rechnungen gefunden</p>
                    </div>
                    <div v-else-if="!zeitraumFehler">
                        <div class="sidebar-list list-group">
                            <button v-for="r in list" :key="r.id" type="button" class="list-group-item list-group-item-action"
                                    :disabled="detailLoading" :class="{ active: selected && selected.id === r.id }" @click="loadItem(r.id)">
                                <strong>{{ r.rechnungnummer }}</strong>
                                <span v-if="r.storno_aktiv" class="badge bg-secondary ms-1">Storno</span>
                                <small class="text-muted d-block">{{ r.besitzer_name }} – {{ r.rechnungdatum }}</small>
                                <small>Offen: {{ euro(r.offen) }} / {{ euro(r.brutto) }}</small>
                            </button>
                        </div>
                    </div>
                    <div v-if="seite > 1 || weitere" class="d-flex align-items-center justify-content-between mt-2">
                        <button class="btn btn-sm btn-outline-primary" :disabled="loading || seite === 1" @click="seite--; loadList()">Zurück</button>
                        <small>Seite {{ seite }}</small>
                        <button class="btn btn-sm btn-outline-primary" :disabled="loading || !weitere" @click="seite++; loadList()">Weiter</button>
                    </div>
                </div>

                <div class="col-lg-9">
                    <app-loading v-if="detailLoading"></app-loading>
                    <div v-else-if="!selected" class="empty-state form-card">
                        <i class="bi bi-receipt"></i>
                        <p>Rechnung auswählen, oder für einen Besitzer eine neue anlegen</p>
                    </div>

                    <div v-else class="form-card">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                            <h3 class="mb-0">
                                <span v-if="selected.id">{{ selected.rechnungnummer }}</span>
                                <span v-else>Neue Rechnung</span>
                                <span v-if="selected.storno_aktiv" class="badge bg-secondary ms-2">Storno</span>
                            </h3>
                            <div class="d-flex flex-wrap gap-1" v-if="selected.id">
                                <!-- Wie "Zur Karteikarte des Patienten wechseln" in
                                     der Klassik (rechnung.php, mehrfach: Angaben/
                                     Positionen/Abrechnung/Storno-Tab) - fehlte hier
                                     bisher komplett. Direkt zum Patienten, wenn die
                                     Rechnung eindeutig nur ein Tier betrifft (der
                                     Normalfall); bei einer Sammelrechnung ueber
                                     mehrere Tiere Fallback auf die Patientenauswahl
                                     in der Karteikarte selbst. -->
                                <a class="btn btn-sm btn-outline-primary"
                                   :href="'../kartei/karteikarte.php?besitzer_id=' + besitzerId + (selected.einzelner_patient_id ? ('&patient_id=' + selected.einzelner_patient_id) : '')"
                                   target="_blank">
                                    <i class="bi bi-journal-medical"></i> Zur Karteikarte
                                </a>
                                <button class="btn btn-sm btn-primary" @click="vorschau = true; $refs.druck.showModal()">
                                    <i class="bi bi-printer"></i> Druckvorschau
                                </button>
                                <a class="btn btn-sm btn-outline-secondary" :href="'rech_art_waehlen.php?rechnung_id=' + selected.id" target="_blank" title="Rechnungsart wählen (Normal/ZUGFeRD/XRechnung)">
                                    <i class="bi bi-file-earmark-text"></i> Rechnungsart
                                </a>
                                <button v-if="perms.can_edit && selected.kann_stornieren" class="btn btn-sm btn-outline-danger" @click="stornoItem" :disabled="saving"
                                        :title="selected.storno_typ === 'einfach' ? 'Rechnung stornieren (noch keine Zahlung erfasst, kein TSE-Beleg nötig)' : 'Rechnung stornieren (Gegenbuchung inkl. TSE)'">
                                    <i class="bi bi-x-octagon"></i> Stornieren
                                </button>
                                <small v-else-if="perms.can_edit && !selected.storno_aktiv" class="text-muted align-self-center" :title="selected.storno_hinweis">
                                    <i class="bi bi-lock"></i> Stornieren
                                </small>
                                <button v-if="perms.can_edit && selected.kann_ausbuchen" class="btn btn-sm btn-outline-warning" @click="grund = ''; $refs.rest.showModal()" :disabled="saving"
                                        title="Offenen Rest ausbuchen (uneinbringlich, Kulanz, Nachlass) - bisherige Zahlungen bleiben bestehen">
                                    <i class="bi bi-journal-x"></i> Rest ausbuchen
                                </button>
                            </div>
                        </div>

                        <div v-if="selected.id && selected.ausgebucht > 0" class="alert alert-warning py-2">
                            <i class="bi bi-journal-x"></i> Ausgebucht: {{ Number(selected.ausgebucht).toFixed(2) }} €
                            <span v-for="a in selected.ausbuchungen" :key="a.datum + a.grund" class="ms-2 small">({{ a.datum }}: {{ a.grund }})</span>
                        </div>

                        <div v-if="selected.id" class="row g-3 mb-4">
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-value">{{ (selected.brutto ?? 0).toFixed(2) }} €</div>
                                    <div class="stat-label">Brutto</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-value">{{ (selected.netto ?? 0).toFixed(2) }} €</div>
                                    <div class="stat-label">Netto</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-value">{{ (selected.bezahlt ?? 0).toFixed(2) }} €</div>
                                    <div class="stat-label">Bezahlt</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-value">{{ (selected.offen ?? 0).toFixed(2) }} €</div>
                                    <div class="stat-label">Offen</div>
                                </div>
                            </div>
                        </div>

                        <ul class="nav nav-tabs mb-3" v-if="selected.id">
                            <li class="nav-item">
                                <a class="nav-link" :class="{ active: tab === 'angaben' }" href="#" @click.prevent="tab = 'angaben'">Angaben</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" :class="{ active: tab === 'positionen' }" href="#" @click.prevent="openPositionen">Positionen</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" :class="{ active: tab === 'abrechnung' }" href="#" @click.prevent="openAbrechnung">Abrechnung</a>
                            </li>
                        </ul>

                        <form v-if="!selected.id || tab === 'angaben'" @submit.prevent="saveItem">
                            <div class="row g-3">
                                <template v-for="(def, name) in fields" :key="name">
                                    <div :class="def.type === 'longtext' ? 'col-12' : 'col-md-4'">
                                        <label class="form-label">{{ def.label }}<span v-if="def.required"> *</span></label>
                                        <textarea v-if="def.type === 'longtext'" class="form-control" rows="3" v-model="selected[name]"></textarea>
                                        <select v-else-if="def.type === 'select'" class="form-select" v-model="selected[name]">
                                            <option value="">–</option>
                                            <option v-for="opt in selectOptions(def.options)" :key="optValue(opt)" :value="optValue(opt)">{{ optLabel(opt) }}</option>
                                        </select>
                                        <input v-else-if="def.type === 'date'" type="date" class="form-control" v-model="selected[name]">
                                        <input v-else-if="def.type === 'float'" type="number" step="0.01" class="form-control" v-model.number="selected[name]">
                                        <input v-else type="text" class="form-control" v-model="selected[name]" :required="def.required">
                                    </div>
                                </template>
                            </div>

                            <div class="d-flex gap-2 pt-3">
                                <button type="submit" class="btn btn-primary" :disabled="saving || !canSave">
                                    <span v-if="saving"><span class="loading-spinner me-2"></span>Wird gespeichert...</span>
                                    <span v-else><i class="bi bi-check-lg"></i> {{ selected.id ? 'Änderungen speichern' : 'Anlegen' }}</span>
                                </button>
                                <button type="button" class="btn btn-secondary" @click="cancelEdit">Abbrechen</button>
                            </div>
                        </form>

                        <div v-if="selected.id && tab === 'angaben'" class="d-flex flex-wrap gap-2 mt-3">
                            <span class="text-muted small align-self-center">Mahnungen drucken:</span>
                            <a class="btn btn-sm btn-outline-secondary" :href="'m_1_ausdruck.php?rechnung_id=' + selected.id" target="_blank">1. Mahnung</a>
                            <a class="btn btn-sm btn-outline-secondary" :href="'m_2_ausdruck.php?rechnung_id=' + selected.id" target="_blank">2. Mahnung</a>
                            <a class="btn btn-sm btn-outline-secondary" :href="'m_3_ausdruck.php?rechnung_id=' + selected.id" target="_blank">3. Mahnung</a>
                        </div>

                        <div v-if="selected.id && tab === 'positionen'">
                            <div v-if="positionen && positionen.gesperrt" class="alert alert-warning">
                                <i class="bi bi-lock"></i> {{ positionen.hinweis }}
                            </div>
                            <div v-if="positionenLoading" class="text-center py-4"><div class="loading-spinner"></div></div>
                            <div v-else-if="positionen" class="row g-3">
                                <div class="col-md-6">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <h6 class="mb-0">Behandlungen dieser Rechnung</h6>
                                        <button class="btn btn-sm btn-outline-secondary" :disabled="positionen.gesperrt || positionen.zugewiesen.length === 0" @click="removeAll">
                                            Alle entfernen <i class="bi bi-chevron-double-right"></i>
                                        </button>
                                    </div>
                                    <div class="transfer-list list-group list-group-flush">
                                        <div v-for="b in positionen.zugewiesen" :key="b.id" class="list-group-item">
                                            <div>
                                                <div>{{ b.patient_name }} <small class="text-muted">{{ b.datum }}</small></div>
                                                <small class="text-muted">{{ b.diagnose }}</small>
                                            </div>
                                            <div class="text-end">
                                                <div>{{ b.offen.toFixed(2) }} €</div>
                                                <button class="btn btn-sm btn-link p-0" :disabled="positionen.gesperrt" @click="removePosition(b.id)" title="Entfernen">
                                                    <i class="bi bi-chevron-right"></i>
                                                </button>
                                            </div>
                                        </div>
                                        <div v-if="positionen.zugewiesen.length === 0" class="list-group-item text-muted small">Keine Behandlungen zugeordnet</div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <h6 class="mb-0">Offene Behandlungen des Besitzers</h6>
                                        <button class="btn btn-sm btn-outline-secondary" :disabled="positionen.gesperrt || positionen.offen.length === 0" @click="addAll">
                                            <i class="bi bi-chevron-double-left"></i> Alle hinzufügen
                                        </button>
                                    </div>
                                    <div class="transfer-list list-group list-group-flush">
                                        <div v-for="b in positionen.offen" :key="b.id" class="list-group-item">
                                            <button class="btn btn-sm btn-link p-0" :disabled="positionen.gesperrt" @click="addPosition(b.id)" title="Hinzufügen">
                                                <i class="bi bi-chevron-left"></i>
                                            </button>
                                            <div class="flex-grow-1">
                                                <div>{{ b.patient_name }} <small class="text-muted">{{ b.datum }}</small></div>
                                                <small class="text-muted">{{ b.diagnose }}</small>
                                            </div>
                                            <div>{{ b.offen.toFixed(2) }} €</div>
                                        </div>
                                        <div v-if="positionen.offen.length === 0" class="list-group-item text-muted small">Keine offenen Behandlungen</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div v-if="selected.id && tab === 'abrechnung'">
                            <div v-if="abrechnungLoading" class="text-center py-4"><div class="loading-spinner"></div></div>
                            <template v-else>
                                <div v-if="zahlungen.length" class="table-responsive">
                                    <table class="table table-sm mb-4">
                                        <thead>
                                            <tr>
                                                <th>Datum</th><th>Bemerkung</th><th>Zahlweise</th><th>Quit.</th><th>Gebucht</th>
                                                <th class="text-end">Betrag</th><th>TSE-Transaktion</th><th>TSE-Fehler</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr v-for="z in zahlungen" :key="z.id">
                                                <td>{{ z.datum }}</td>
                                                <td>{{ z.bez_bemerkung }}</td>
                                                <td>
                                                    {{ z.typ }}
                                                    <button v-if="perms.can_edit && (z.typ === 'B' || z.typ === 'K')" type="button"
                                                            class="btn btn-sm btn-link p-0 ms-1" :disabled="zahlungSwitchingId === z.id"
                                                            @click="switchZahlungTyp(z)" title="Zahlweise umschalten (Bar ↔ Karte) - falls vertippt">
                                                        <i class="bi bi-arrow-repeat"></i>
                                                    </button>
                                                </td>
                                                <td>{{ z.quittung ? '✓' : '' }}</td>
                                                <td>{{ z.gebucht ? '✓' : '' }}</td>
                                                <td class="text-end">{{ z.betrag.toFixed(2) }} €</td>
                                                <td><small class="text-muted">{{ z.transaction_id }}</small></td>
                                                <td><small class="text-danger">{{ z.tse_error }}</small></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                <div v-else class="text-muted small mb-4">Noch keine Zahlungen erfasst.</div>

                                <form v-if="selected.offen > 0" @submit.prevent="saveZahlung" class="row g-3 align-items-end">
                                    <div class="col-md-2">
                                        <label class="form-label">Datum</label>
                                        <input type="date" class="form-control" v-model="neueZahlung.datum" required>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">Betrag €</label>
                                        <input type="number" step="0.01" class="form-control" v-model.number="neueZahlung.betrag" :max="selected.offen" required>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">Zahlweise</label>
                                        <select class="form-select" v-model="neueZahlung.typ">
                                            <option v-for="opt in lookups.zahlweise || []" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Bemerkung</label>
                                        <input type="text" class="form-control" v-model="neueZahlung.bez_bemerkung">
                                    </div>
                                    <div class="col-md-2 form-check">
                                        <input type="checkbox" class="form-check-input" id="tse_ignorieren" v-model="neueZahlung.tse_ignorieren">
                                        <label class="form-check-label" for="tse_ignorieren" title="Zahlung auch buchen, wenn die TSE-Anbindung gerade nicht erreichbar ist">
                                            Trotz TSE-Fehler buchen
                                        </label>
                                    </div>
                                    <div class="col-md-1">
                                        <button type="submit" class="btn btn-primary" :disabled="zahlungSaving">
                                            <span v-if="zahlungSaving" class="loading-spinner"></span>
                                            <span v-else><i class="bi bi-check-lg"></i></span>
                                        </button>
                                    </div>
                                </form>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <dialog ref="druck" class="preview" aria-labelledby="druckTitel" @close="vorschau = false">
            <template v-if="vorschau && selected">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <h2 id="druckTitel" class="h5 mb-0">Druckvorschau · {{ selected.rechnungnummer }}</h2>
                    <button class="btn-close" aria-label="Schließen" @click="$refs.druck.close()"></button>
                </div>
                <div class="d-flex flex-wrap gap-2 mb-2">
                    <select class="form-select w-auto" aria-label="Drucklayout" v-model="layout">
                        <option value="rech_ausdruck.php">Bisheriges Layout</option>
                        <option value="rech_ausdruck_ai.php">Neues Layout</option>
                    </select>
                    <a class="btn btn-outline-secondary" :href="druckUrl + '&vorschau=1'" target="_blank">Vorschau in neuem Tab</a>
                </div>
                <iframe :src="druckUrl + '&vorschau=1'" title="Rechnungsvorschau"></iframe>
                <p class="small mb-2">Erst „PDF ausgeben“ setzt das Ausgabedatum und markiert Zahlungen als gebucht.</p>
                <div class="d-flex justify-content-end gap-2">
                    <button class="btn btn-outline-secondary" @click="$refs.druck.close()">Schließen</button>
                    <a class="btn btn-primary" :href="druckUrl" target="_blank" @click="$refs.druck.close()">PDF ausgeben</a>
                </div>
            </template>
        </dialog>
        <dialog ref="rest" aria-labelledby="restTitel">
            <form v-if="selected" @submit.prevent="ausbuchenItem">
                <h2 class="h5" id="restTitel">Rest ausbuchen · {{ selected.rechnungnummer }}</h2>
                <p>Offenen Rest von <strong>{{ euro(selected.offen) }}</strong> ausbuchen? Bisherige Zahlungen bleiben bestehen. Der Rest gilt ohne Geldeingang als erledigt.</p>
                <label for="grund">Grund (mindestens 3 Zeichen)</label>
                <input id="grund" class="form-control mb-3" v-model.trim="grund" required autofocus placeholder="z. B. Kulanz">
                <div class="d-flex gap-2 justify-content-end">
                    <button type="button" class="btn btn-outline-secondary" @click="$refs.rest.close()">Abbrechen</button>
                    <button class="btn btn-danger" :disabled="grund.length < 3 || saving">Rest ausbuchen</button>
                </div>
            </form>
        </dialog>
    </div>

    <script src="../node_modules/vue/dist/vue.global.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../vs_office_inc/app.js?v=<?php echo $vs_app26_js_version; ?>"></script>
    <script>
        const { createApp } = Vue;
        const FIELDS = <?php echo json_encode($fields, JSON_UNESCAPED_UNICODE); ?>;
        const PERMS = {
            can_insert: <?php echo json_encode($can_insert === '1'); ?>,
            can_edit: <?php echo json_encode($can_edit === '1'); ?>,
            can_delete: <?php echo json_encode($can_delete === '1'); ?>,
        };
        const INITIAL_BESITZER_ID = <?php echo json_encode($_GET['besitzer_id'] ?? null); ?>;
        const INITIAL_RECHNUNG_ID = <?php echo json_encode($_GET['rechnung_id'] ?? null); ?>;
        const INITIAL_TAB = <?php echo json_encode($_GET['tab'] ?? null); ?>;
        const INITIAL_FILTER = <?php echo json_encode($_GET['filter'] ?? null); ?>;

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    von: '', bis: '', suche: '', seite: 1, weitere: false, listenAnfrage: 0, suchTimer: null,
                    grund: '', vorschau: false, layout: 'rech_ausdruck_ai.php',
                    fields: FIELDS,
                    perms: PERMS,
                    lookups: {},
                    list: [],
                    selected: null,
                    positionen: null,
                    positionenLoading: false,
                    zahlungen: [],
                    abrechnungLoading: false,
                    neueZahlung: { datum: new Date().toISOString().slice(0, 10), betrag: 0, typ: 'B', bez_bemerkung: '', tse_ignorieren: false },
                    zahlungSaving: false,
                    zahlungSwitchingId: null,
                    tab: 'angaben',
                    besitzerId: INITIAL_BESITZER_ID,
                    filter: INITIAL_FILTER || 'alle',
                    loading: false, detailLoading: false,
                    saving: false,
                    message: null,
                };
            },
            computed: {
                zeitraum() { return [this.von, this.bis]; },
                zeitraumFehler() { return this.von && this.bis && this.von > this.bis; },
                druckUrl() { return this.layout + '?rechnung_id=' + this.selected.id; },
                canSave() {
                    if (!this.selected) return false;
                    return this.selected.id ? this.perms.can_edit : this.perms.can_insert;
                },
                // Kontextsensitiver Hilfe-Link (kleines "?"-Icon oben, siehe
                // Template) - liefert den zum gerade aktiven Reiter
                // passenden Anker im Anwenderhandbuch.
                hilfeAnker() {
                    const anker = { angaben: 'storno', positionen: 'sammelrechnung', abrechnung: 'einfaches-bezahlen' };
                    return anker[this.tab] || null;
                }
            },
            watch: {
                zeitraum() { this.seite = 1; this.loadList(); },
                filter() { this.seite = 1; this.loadList(); },
                suche() {
                    clearTimeout(this.suchTimer);
                    this.suchTimer = setTimeout(() => { this.seite = 1; this.loadList(); }, 300);
                }
            },
            methods: {
                selectOptions(key) {
                    return this.lookups[key] || [];
                },
                optValue(opt) { return (opt && typeof opt === 'object') ? opt.value : opt; },
                optLabel(opt) { return (opt && typeof opt === 'object') ? opt.label : opt; },
                async loadLookups() {
                    const res = await this.apiFetch('./rechnung-api.php?action=lookups');
                    this.lookups = await res.json();
                },
                async loadList() {
                    clearTimeout(this.suchTimer);
                    const anfrage = ++this.listenAnfrage;
                    if (this.zeitraumFehler) {
                        this.loading = this.weitere = false;
                        this.list = [];
                        return;
                    }
                    this.loading = true;
                    try {
                        const params = new URLSearchParams({ filter: this.filter, seite: this.seite, suche: this.suche.trim() });
                        if (this.von) params.set('von', this.von);
                        if (this.bis) params.set('bis', this.bis);
                        if (INITIAL_BESITZER_ID) params.set('besitzer_id', INITIAL_BESITZER_ID);
                        const res = await this.apiFetch(`./rechnung-api.php?action=rechnung/list&${params}`);
                        const rows = await res.json();
                        if (anfrage !== this.listenAnfrage) return;
                        if (!res.ok) throw new Error(rows.error || 'Fehler beim Laden');
                        this.weitere = rows.length > 50;
                        this.list = rows.slice(0, 50);
                    } catch (error) {
                        if (anfrage !== this.listenAnfrage) return;
                        this.list = [];
                        this.weitere = false;
                        this.showMessage(error.message, 'danger');
                    } finally {
                        if (anfrage === this.listenAnfrage) this.loading = false;
                    }
                },
                async loadItem(id) {
                    this.detailLoading = true;
                    try {
                        const res = await this.apiFetch(`./rechnung-api.php?action=rechnung/get/${id}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.selected = data;
                        this.besitzerId = data.besitzer_id;
                        this.tab = 'angaben';
                        this.positionen = null;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.detailLoading = false;
                    }
                },
                todayIso() {
                    return new Date().toISOString().slice(0, 10);
                },
                newItem() {
                    const blank = { id: null, besitzer_id: this.besitzerId };
                    for (const [name, def] of Object.entries(this.fields)) {
                        blank[name] = def.type === 'float' ? 0 : (def.type === 'date' ? this.todayIso() : '');
                    }
                    this.selected = blank;
                    this.tab = 'angaben';
                    this.positionen = null;
                },
                async saveItem() {
                    const missing = Object.entries(this.fields).some(
                        ([name, def]) => def.required && String(this.selected[name] ?? '').trim() === ''
                    );
                    if (missing) {
                        this.showMessage('Bitte alle Pflichtfelder ausfüllen', 'warning');
                        return;
                    }
                    this.saving = true;
                    try {
                        const isNew = !this.selected.id;
                        const url = isNew
                            ? './rechnung-api.php?action=rechnung/create'
                            : `./rechnung-api.php?action=rechnung/update/${this.selected.id}`;
                        const res = await this.apiFetch(url, {
                            method: isNew ? 'POST' : 'PUT',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(this.selected)
                        });
                        const result = await res.json();
                        if (!res.ok) throw new Error(result.error || 'Fehler beim Speichern');
                        this.showMessage(isNew ? 'Rechnung angelegt' : 'Änderungen gespeichert', 'success');
                        await this.loadList();
                        await this.loadItem(isNew ? result.id : this.selected.id);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                cancelEdit() {
                    this.selected = null;
                    this.positionen = null;
                },
                async stornoItem() {
                    if (!this.selected || !this.selected.id) return;
                    // "einfach" (siehe ZahlungService::stornoStatus()): noch keine
                    // Zahlung erfasst - ersetzt das fruehere Loeschen, kein
                    // TSE-Beleg/keine Stornorechnung noetig.
                    const einfach = this.selected.storno_typ === 'einfach';
                    let frage = einfach
                        ? 'Diese Rechnung wirklich stornieren? Es liegt noch keine Zahlung vor, daher genügt eine einfache Stornierung (kein TSE-Beleg). Das kann nicht rückgängig gemacht werden.'
                        : 'Diese Rechnung wirklich stornieren? Das erzeugt eine Gegenbuchung (inkl. TSE) und kann nicht rückgängig gemacht werden.';
                    if (!einfach && (this.selected.erstattung || []).length) {
                        const teile = this.selected.erstattung.map(e => `${e.bezeichnung} ${this.euro(e.betrag)}`).join(', ');
                        frage += `\n\nDem Kunden wird erstattet: ${teile}.`;
                        if (this.selected.offen_rest > 0) {
                            frage += `\nDie offene Restforderung von ${this.euro(this.selected.offen_rest)} entfällt.`;
                        }
                    }
                    if (!await this.confirmDialog(this.escapeHtml(frage).replaceAll('\n', '<br>'), {
                        title: 'Rechnung ' + this.escapeHtml(this.selected.rechnungnummer) + ' stornieren',
                        confirmLabel: 'Stornieren', confirmClass: 'btn-danger'
                    })) return;
                    this.saving = true;
                    try {
                        const res = await this.apiFetch(`./rechnung-api.php?action=rechnung/storno/${this.selected.id}`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({}),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Stornieren');
                        this.showMessage(
                            data.einfach
                                ? 'Rechnung storniert'
                                : (data.tse_fehler
                                    ? `Storniert (${data.storno_rechnungnummer}), TSE-Fehler: ` + data.tse_fehler.join(' / ')
                                    : `Storniert - Stornorechnung ${data.storno_rechnungnummer} angelegt`),
                            data.tse_fehler ? 'warning' : 'success'
                        );
                        await this.loadList();
                        await this.loadItem(this.selected.id);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                euro(x) {
                    return Number(x || 0).toFixed(2).replace('.', ',') + ' €';
                },
                async ausbuchenItem() {
                    if (!this.selected || !this.selected.id) return;
                    const grund = this.grund.trim();
                    if (grund.length < 3 || this.saving) return;
                    this.$refs.rest.close();
                    this.saving = true;
                    try {
                        const res = await this.apiFetch(`./rechnung-api.php?action=rechnung/ausbuchen/${this.selected.id}`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ grund: grund.trim() }),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Ausbuchen');
                        this.showMessage(`${this.euro(data.ausgebucht)} ausgebucht`
                            + (data.tse_fehler ? ', TSE-Fehler: ' + data.tse_fehler.join(' / ') : ''),
                            data.tse_fehler ? 'warning' : 'success');
                        await this.loadList();
                        await this.loadItem(this.selected.id);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                async openPositionen() {
                    this.tab = 'positionen';
                    if (!this.selected || !this.selected.id) return;
                    this.positionenLoading = true;
                    try {
                        const res = await this.apiFetch(`./rechnung-api.php?action=position/list&rechnung_id=${this.selected.id}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.positionen = data;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.positionenLoading = false;
                    }
                },
                async addPosition(behandlungId) {
                    await this.positionAction('add', behandlungId);
                },
                async removePosition(behandlungId) {
                    await this.positionAction('remove', behandlungId);
                },
                async addAll() {
                    await this.positionAction('add_all');
                },
                async removeAll() {
                    await this.positionAction('remove_all');
                },
                async positionAction(action, behandlungId) {
                    try {
                        const path = behandlungId ? `${action}/${behandlungId}` : action;
                        const res = await this.apiFetch(`./rechnung-api.php?action=position/${path}&rechnung_id=${this.selected.id}`, { method: 'POST' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler');
                        // loadItem() setzt this.positionen und this.tab zurueck (fuer den
                        // Fall "andere Rechnung ausgewaehlt") - deshalb zuerst die Rechnung
                        // neu laden (Brutto/Netto/Offen aktualisieren) und erst danach die
                        // Positionslisten, sonst werden die frisch geladenen Positionen
                        // sofort wieder verworfen und der Tab bleibt leer.
                        await this.loadItem(this.selected.id);
                        await this.openPositionen();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async openAbrechnung() {
                    this.tab = 'abrechnung';
                    if (!this.selected || !this.selected.id) return;
                    this.neueZahlung = { datum: new Date().toISOString().slice(0, 10), betrag: this.selected.offen, typ: 'B', bez_bemerkung: '', tse_ignorieren: false };
                    this.abrechnungLoading = true;
                    try {
                        const res = await this.apiFetch(`./rechnung-api.php?action=bezahlung/list&rechnung_id=${this.selected.id}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.zahlungen = data;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.abrechnungLoading = false;
                    }
                },
                async saveZahlung() {
                    this.zahlungSaving = true;
                    try {
                        const res = await this.apiFetch(`./rechnung-api.php?action=bezahlung/create&rechnung_id=${this.selected.id}`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(this.neueZahlung)
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Buchen');
                        this.showMessage(
                            data.tse_fehler ? 'Zahlung gebucht, TSE-Fehler: ' + data.tse_fehler.join(' / ') : 'Zahlung gebucht',
                            data.tse_fehler ? 'warning' : 'success'
                        );
                        await this.loadItem(this.selected.id);
                        await this.openAbrechnung();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.zahlungSaving = false;
                    }
                },
                async switchZahlungTyp(z) {
                    const ziel = z.typ === 'B' ? 'Karte' : 'Bar';
                    const frage = `Zahlung vom ${z.datum} über ${this.euro(z.betrag)} auf „${ziel}“ umstellen?`;
                    if (!await this.confirmDialog(this.escapeHtml(frage), {
                        title: 'Zahlweise ändern', confirmLabel: 'Auf ' + ziel + ' umstellen'
                    })) return;
                    this.zahlungSwitchingId = z.id;
                    try {
                        const res = await this.apiFetch(`./rechnung-api.php?action=bezahlung/switch_typ/${z.id}`, { method: 'POST' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Umschalten');
                        this.showMessage('Zahlweise umgeschaltet', 'success');
                        await this.openAbrechnung();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.zahlungSwitchingId = null;
                    }
                },
            },
            async mounted() {
                this.loadLookups();
                this.loadList();
                if (INITIAL_RECHNUNG_ID) {
                    await this.loadItem(INITIAL_RECHNUNG_ID);
                    if (INITIAL_TAB === 'positionen') await this.openPositionen();
                    else if (INITIAL_TAB === 'abrechnung') await this.openAbrechnung();
                }
            }
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
