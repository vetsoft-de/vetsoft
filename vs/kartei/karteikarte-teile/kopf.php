<?php if (!defined('KARTEI26_SEITE')) { http_response_code(404); exit; } /* Kopf: Besitzer, Patient, Wartezimmer, weitere Patienten-Infos - Teil des Vue-Templates von ../karteikarte.php */ ?>
                <!-- Kopf: Besitzer + Patient + Wartezimmer -->
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <div class="head-card">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <i class="bi bi-person-vcard"></i>
                                    <strong>{{ besitzer?.name }}, {{ besitzer?.vorname }}</strong>
                                    <span class="text-muted small"> · Kunden-Nr. {{ besitzerId }}</span>
                                    <div class="text-muted small">
                                        {{ besitzer?.strasse }}, {{ besitzer?.plz }} {{ besitzer?.wohnort }}<span v-if="besitzer?.telefon_1"> · Tel. {{ besitzer.telefon_1 }}</span><span v-if="besitzer?.telefon_2"> · Tel. {{ besitzer.telefon_2 }}</span><span v-if="besitzer?.telefon_mobil"> · Mobil {{ besitzer.telefon_mobil }}</span><span v-if="besitzer?.mail"> · <a :href="'mailto:' + besitzer.mail" class="text-decoration-none">{{ besitzer.mail }}</a></span>
                                    </div>
                                    <!-- Wie die beiden Karten rechts oben in der klassischen Karteikarte
                                         (bes_area() in besitzer_functions.php): offene Sammelrechnungen
                                         bzw. noch keiner Rechnung zugeordnete offene Behandlungen. -->
                                    <div v-if="besitzerRechnungsstatus" class="mt-1">
                                        <a v-if="besitzerRechnungsstatus.unbezahlte_rechnungen > 0" class="small text-danger text-decoration-none d-block"
                                           :href="'../rechnung/rechnung.php?besitzer_id=' + besitzerId + '&filter=unbezahlt'" target="_blank"
                                           title="Alle unbezahlten Rechnungen anzeigen">
                                            <i class="bi bi-exclamation-circle"></i> Unbezahlte Rechnungen: {{ besitzerRechnungsstatus.unbezahlte_rechnungen.toFixed(2) }} €
                                        </a>
                                        <a v-if="besitzerRechnungsstatus.offene_behandlungen > 0" class="small text-danger text-decoration-none d-block"
                                           :href="'../rechnung/rechnung.php?besitzer_id=' + besitzerId" target="_blank"
                                           title="Neue Rechnung erstellen">
                                            <i class="bi bi-file-earmark-plus"></i> Offene Behandlungen: {{ besitzerRechnungsstatus.offene_behandlungen.toFixed(2) }} €
                                        </a>
                                    </div>
                                </div>
                                <div class="d-flex flex-column gap-1">
                                    <a class="btn btn-sm btn-outline-primary" :href="'besitzerkarte.php?id=' + besitzerId" target="_blank">
                                        <i class="bi bi-box-arrow-up-right"></i> Besitzerkarte
                                    </a>
                                    <a class="btn btn-sm btn-outline-primary" :href="'../rechnung/rechnung.php?besitzer_id=' + besitzerId" target="_blank">
                                        <i class="bi bi-receipt"></i> Rechnungen
                                    </a>
                                    <button v-if="perms.can_edit" type="button" class="btn btn-sm btn-outline-secondary" @click="toggleBesitzerwechsel" title="Diesen Patienten einem anderen Besitzer zuordnen">
                                        <i class="bi bi-arrow-left-right"></i> Besitzerwechsel
                                    </button>
                                </div>
                            </div>
                            <div v-if="besitzerwechselOpen" class="mt-2 pt-2 border-top">
                                <input type="text" class="form-control form-control-sm mb-2" v-model="wechselQuery" placeholder="Neuen Besitzer suchen (Name, Vorname oder Wohnort)...">
                                <div v-if="wechselResults.length" class="list-group" style="max-height:180px; overflow-y:auto;">
                                    <button v-for="o in wechselResults" :key="o.id" type="button" class="list-group-item list-group-item-action" @click="chooseNeuerBesitzer(o)">
                                        {{ o.name }}, {{ o.vorname }} <small class="text-muted">– {{ o.plz }} {{ o.wohnort }}</small>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="head-card">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <i class="bi bi-clipboard2-pulse"></i>
                                    <strong class="patient-name">{{ patient?.name }}</strong>
                                    <span v-if="patient?.tot" class="badge text-bg-danger ms-1">TOT</span>
                                    <span v-if="patient?.vorsicht" class="badge text-bg-danger ms-1"><i class="bi bi-exclamation-triangle"></i> Vorsicht, Cave Canem</span>
                                    <span v-if="patient?.auslauf" class="badge text-bg-warning ms-1">Freigänger</span>
                                    <div class="text-muted small">
                                        {{ patient?.tierart }}<span v-if="patient?.rasse">, {{ patient.rasse }}</span><span v-if="patient?.geschlecht"> · {{ geschlechtSymbol(patient.geschlecht) }} {{ patient.geschlecht }}</span><span v-if="patient?.farbe"> · {{ patient.farbe }}</span><span v-if="patient?.geburtstag"> · geb. {{ patient.geburtstag }}</span><span v-if="patient?.chip"> · Chip/Transponder {{ patient.chip }}</span>
                                    </div>
                                    <a v-if="Number(patient?.gewicht) > 0" class="small d-block"
                                       :href="'patientenkarte.php?id=' + patient.id + '#gewichtskurve'"
                                       target="_blank" rel="noopener">
                                        <i class="bi bi-graph-up" aria-hidden="true"></i>
                                        <strong>{{ Number(patient.gewicht).toLocaleString('de-DE') }} kg</strong>
                                        · {{ gewichtsverlauf }}
                                    </a>
                                    <div v-if="patient?.anzeigetext" class="small text-bg-warning px-1 rounded d-inline-block mt-1">{{ patient.anzeigetext }}</div>
                                </div>
                                <div class="d-flex flex-column gap-1">
                                    <a class="btn btn-sm btn-outline-primary" :href="'patientenkarte.php?id=' + patientId" target="_blank">
                                        <i class="bi bi-box-arrow-up-right"></i> Patientenkarte
                                    </a>
                                    <div class="d-flex gap-1">
                                        <button v-if="perms.can_insert" type="button" class="btn btn-sm btn-outline-secondary flex-fill" @click="toggleNeuerPatient" title="Neuen Patienten für diesen Besitzer anlegen">
                                            <i class="bi bi-person-plus"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary flex-fill" @click="togglePatientInfo" title="Weitere Infos: Memo, Krankengeschichte, Impfungen, Umsatz">
                                            <i class="bi bi-info-circle"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <form v-if="neuerPatientOpen" @submit.prevent="saveNeuerPatient" class="mt-2 pt-2 border-top d-flex flex-column gap-2">
                                <input type="text" class="form-control form-control-sm" v-model="neuerPatientForm.name" placeholder="Name *" required>
                                <select class="form-select form-select-sm" v-model="neuerPatientForm.tierart">
                                    <option value="">Tierart –</option>
                                    <option v-for="ta in tierartOptions" :key="ta" :value="ta">{{ ta }}</option>
                                </select>
                                <button type="submit" class="btn btn-sm btn-primary" :disabled="saving">Anlegen</button>
                            </form>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="head-card">
                            <div class="mb-1"><i class="bi bi-hourglass-split"></i> <strong>Wartezimmer</strong></div>
                            <div v-if="!wartezimmer" class="text-muted small">Lädt...</div>
                            <div v-else-if="!wartezimmer.in_liste" class="text-muted small">Besitzer heute nicht in der Wartezimmerliste.</div>
                            <form v-else @submit.prevent="saveWartezimmer" class="d-flex flex-column gap-2">
                                <textarea v-if="wartezimmer.memo" class="form-control form-control-sm" rows="2" readonly>{{ wartezimmer.memo }}</textarea>
                                <select class="form-select form-select-sm" v-model="wartezimmer.status">
                                    <option v-for="s in lookups.status || []" :key="s" :value="s">{{ s }}</option>
                                </select>
                                <div class="input-group input-group-sm">
                                    <input type="text" class="form-control" v-model="wartezimmer.zusatz" placeholder="Notiz hinzufügen (optional)">
                                    <button type="submit" class="btn btn-outline-primary" :disabled="saving">Senden</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Weitere Patienten-Infos: wie patient_info.php (Memo, Krankengeschichte,
                     Impfungen, Umsatz letztes Jahr) - eingeklappt per Toggle-Button oben. -->
                <div v-if="patientInfoOpen" class="head-card mb-3">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <h6>Memo</h6>
                            <p class="text-muted small" style="white-space: pre-wrap;">{{ patient?.memo || '–' }}</p>
                        </div>
                        <div class="col-md-4">
                            <h6>Krankengeschichte</h6>
                            <p class="text-muted small" style="white-space: pre-wrap;">{{ patient?.geschichte || '–' }}</p>
                        </div>
                        <div class="col-md-4">
                            <h6>Umsatz letztes Jahr</h6>
                            <p class="text-muted small">{{ (patientStats?.umsatz_letztes_jahr || 0).toFixed(2) }} €</p>
                            <h6>Impfungen</h6>
                            <div v-if="impfungen.length === 0" class="text-muted small">Keine Impfungen erfasst.</div>
                            <table v-else class="table table-sm">
                                <thead><tr><th>Datum</th><th>Text</th><th>Charge</th></tr></thead>
                                <tbody>
                                    <tr v-for="i in impfungen" :key="i.id">
                                        <td>{{ i.datum }}</td><td>{{ i.text }}</td><td>{{ i.charge }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="row g-4">
