<?php if (!defined('KARTEI26_SEITE')) { http_response_code(404); exit; } /* Reiter Labor - Teil des Vue-Templates von ../karteikarte.php */ ?>
                            <!-- Labor: voll migriert (nur manuelle Werteingabe) -->
                            <div v-else-if="activeTab === 'labor'">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <!-- 2026-08-10: labordruck.php/labormail.php bleiben als
                                         eigenstaendige Druck-/Mailversand-Seiten bestehen (TCPDF/
                                         Mailversand, kein Nachbau) - nur die fehlenden Links
                                         ergaenzt. scil-vIP-Geraeteanbindung (Auftrag senden) unten
                                         nachgebaut, Vet-ABC/Reflovet-Eingabedialog siehe 2026-08-13
                                         weiter unten. -->
                                    <div class="d-flex gap-1">
                                        <a class="btn btn-sm btn-outline-secondary"
                                           :href="`labordruck.php?typ=behandlung&behandlung_id=${selectedBehandlung.id}`"
                                           target="_blank" title="Laboruntersuchungen ausdrucken"><i class="bi bi-printer"></i></a>
                                        <a class="btn btn-sm btn-outline-secondary"
                                           :href="`labormail.php?action=browse_beh_labordata&behandlung_id=${selectedBehandlung.id}`"
                                           target="_blank" title="Laboruntersuchungen per E-Mail versenden"><i class="bi bi-envelope"></i></a>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <button v-if="perms.can_insert && module.scilvip" class="btn btn-sm btn-outline-primary" @click="newScilvipOrder" title="Laborauftrag an scil vIP senden">
                                            <i class="bi bi-send"></i> scil vIP
                                        </button>
                                        <button v-if="perms.can_insert && module.labor_geraete" class="btn btn-sm btn-outline-primary" @click="newGeraetForm('vetabc')" title="Laborwerte vom Vet-ABC eingeben">
                                            <i class="bi bi-eyedropper"></i> Vet-ABC
                                        </button>
                                        <button v-if="perms.can_insert && module.labor_geraete" class="btn btn-sm btn-outline-primary" @click="newGeraetForm('reflovet')" title="Laborwerte vom Reflovet eingeben">
                                            <i class="bi bi-eyedropper"></i> Reflovet
                                        </button>
                                        <button v-if="perms.can_insert" class="btn btn-sm btn-success" @click="newLaborus">
                                            <i class="bi bi-plus-circle"></i> Neuer Laborwert
                                        </button>
                                    </div>
                                </div>

                                <!-- 2026-08-13: Port von kartei/vetabc_dialog.php + kartei/reflovet_dialog.php
                                     (Schnelleingabe der Geraetewerte, je Feld optional - leere Felder werden
                                     serverseitig ignoriert, siehe geraet_labor/insert). -->
                                <div v-if="geraetForm" class="behdoc-card mb-3">
                                    <form @submit.prevent="saveGeraetForm">
                                        <h6>{{ geraetForm.geraet === 'vetabc' ? 'Vet-ABC' : 'Reflovet' }}-Ergebnisse eingeben</h6>
                                        <div class="row g-2">
                                            <div class="col-6 col-md-3 col-lg-2" v-for="[key, label] in (geraetForm.geraet === 'vetabc' ? vetabcFelder : reflovetFelder)" :key="key">
                                                <label class="form-label mb-0 small">{{ label }}</label>
                                                <input type="text" inputmode="decimal" class="form-control form-control-sm" v-model="geraetForm.werte[key]">
                                            </div>
                                        </div>
                                        <div class="d-flex gap-2 pt-3">
                                            <button type="submit" class="btn btn-primary btn-sm" :disabled="saving">
                                                <span v-if="saving"><span class="loading-spinner me-2"></span>Wird gespeichert...</span>
                                                <span v-else>Speichern</span>
                                            </button>
                                            <button type="button" class="btn btn-secondary btn-sm" @click="geraetForm = null">Abbrechen</button>
                                        </div>
                                    </form>
                                </div>

                                <div v-if="scilvipForm" class="behdoc-card mb-3">
                                    <form @submit.prevent="sendScilvipOrder">
                                        <h6>scil vIP Laborauftrag</h6>
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label">Gerät *</label>
                                                <select class="form-select" v-model="scilvipForm.device" @change="onScilvipDeviceChange" required>
                                                    <option v-for="d in scilvipForm.devices" :key="d.device" :value="d.device">{{ d.bezeichnung }}</option>
                                                </select>
                                                <div class="form-text">Nur Geräte, die laut scil vIP Schnittstellenbeschreibung einen per Datei gesendeten Auftrag annehmen (z.B. Element HT5 nicht, dort nur manuelle Eingabe am Gerät).</div>
                                            </div>
                                            <div class="col-md-6" v-if="scilvipForm.tierart">
                                                Tierart: {{ scilvipForm.tierart }}
                                                <span v-if="scilvipForm.species_id === null" class="text-danger d-block small">
                                                    Für diese Tierart ist keine scil-Species-ID hinterlegt (Stammdaten → Tierarten) - Auftrag kann nicht gesendet werden.
                                                </span>
                                                <span v-else class="text-muted d-block small">scil Species-ID {{ scilvipForm.species_id }}</span>
                                            </div>
                                        </div>
                                        <div v-if="scilvipForm.device_infos_error" class="alert alert-warning mt-2 mb-0 py-2 small">
                                            Geräteinfos konnten nicht vom scil-vIP-Dienst abgerufen werden ({{ scilvipForm.device_infos_error }}). Profil/Parameter unten ggf. von Hand eingeben.
                                        </div>
                                        <div class="row g-3 mt-1" v-if="scilvipForm.species_id !== null && scilvipDeviceInfo">
                                            <div class="col-md-6" v-if="scilvipDeviceInfo.profil_erlaubt">
                                                <label class="form-label">Profil{{ scilvipDeviceInfo.profil_pflicht ? ' *' : '' }}</label>
                                                <select class="form-select" v-model="scilvipForm.profile_name" :required="scilvipDeviceInfo.profil_pflicht">
                                                    <option value="">{{ scilvipDeviceInfo.profil_pflicht ? '-- bitte wählen --' : '-- kein Profil, einzelne Parameter --' }}</option>
                                                    <option v-for="p in scilvipForm.profiles" :key="p.Name" :value="p.Name">{{ p.Name }}<span v-if="p.Description"> ({{ p.Description }})</span></option>
                                                </select>
                                            </div>
                                            <div class="col-md-6" v-if="scilvipDeviceInfo.parameter_erlaubt">
                                                <label class="form-label">Parameter (falls kein Profil, kommagetrennt)</label>
                                                <input type="text" class="form-control" v-model="scilvipForm.params_text" :disabled="!!scilvipForm.profile_name">
                                            </div>
                                            <div class="col-12 text-danger small" v-if="scilvipDeviceInfo.profil_oder_parameter_pflicht && !scilvipForm.profile_name && !scilvipForm.params_text.trim()">
                                                Für {{ scilvipDeviceInfo.bezeichnung }} muss entweder ein Profil oder mindestens ein Parameter angegeben werden.
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label">Bezeichnung / Notiz</label>
                                                <input type="text" class="form-control" v-model="scilvipForm.description" maxlength="100">
                                            </div>
                                        </div>
                                        <div v-if="scilvipForm.mount_issue" class="alert alert-danger mt-2 mb-0 py-2 small">
                                            {{ scilvipForm.mount_issue }}
                                            <div class="mt-2">
                                                <button type="button" class="btn btn-sm btn-outline-danger" :disabled="scilvipForm.remounting" @click="requestScilvipRemount">
                                                    <span v-if="scilvipForm.remounting"><span class="loading-spinner me-2"></span>Verbindung wird wiederhergestellt...</span>
                                                    <span v-else>Verbindung zur scil-vIP-Freigabe wiederherstellen</span>
                                                </button>
                                                <div v-if="scilvipForm.remount_message" class="mt-2">{{ scilvipForm.remount_message }}</div>
                                            </div>
                                        </div>
                                        <div class="d-flex gap-2 pt-3">
                                            <button type="submit" class="btn btn-primary btn-sm" :disabled="saving || !scilvipCanSubmit">
                                                <span v-if="saving"><span class="loading-spinner me-2"></span>Wird gesendet...</span>
                                                <span v-else>Auftrag senden</span>
                                            </button>
                                            <button type="button" class="btn btn-secondary btn-sm" @click="scilvipForm = null">Abbrechen</button>
                                        </div>
                                    </form>
                                </div>

                                <div v-if="laborusForm" class="behdoc-card mb-3">
                                    <form @submit.prevent="saveLaborus">
                                        <div class="row g-3">
                                            <div class="col-md-3">
                                                <label class="form-label">Datum *</label>
                                                <input type="date" class="form-control" v-model="laborusForm.datum" required>
                                            </div>
                                            <div class="col-md-5">
                                                <label class="form-label">Laborwert *</label>
                                                <select class="form-select" v-model.number="laborusForm.laborwert_id" required>
                                                    <option value="">–</option>
                                                    <option v-for="lw in lookups.laborwert || []" :key="lw.value" :value="lw.value">{{ lw.label }}</option>
                                                </select>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">Labor</label>
                                                <select class="form-select" v-model="laborusForm.labor">
                                                    <option value="">–</option>
                                                    <option v-for="l in lookups.labor || []" :key="l" :value="l">{{ l }}</option>
                                                </select>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">Wert</label>
                                                <input type="number" step="0.01" class="form-control" v-model.number="laborusForm.wert">
                                            </div>
                                            <div class="col-md-8">
                                                <label class="form-label">Text</label>
                                                <input type="text" class="form-control" v-model="laborusForm.ergebnistext" maxlength="70">
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label">Bemerkung</label>
                                                <textarea class="form-control" rows="3" v-model="laborusForm.bemerkung"></textarea>
                                            </div>
                                        </div>
                                        <div class="d-flex gap-2 pt-3">
                                            <button type="submit" class="btn btn-primary btn-sm" :disabled="saving">
                                                <span v-if="saving"><span class="loading-spinner me-2"></span>Wird gespeichert...</span>
                                                <span v-else>Speichern</span>
                                            </button>
                                            <button type="button" class="btn btn-secondary btn-sm" @click="laborusForm = null">Abbrechen</button>
                                        </div>
                                    </form>
                                </div>

                                <div v-if="laborusListe.length === 0 && !laborusForm" class="empty-state">
                                    <i class="bi bi-eyedropper"></i>
                                    <p>Noch keine Laborwerte</p>
                                </div>
                                <table v-else class="table table-sm align-middle">
                                    <thead>
                                        <tr>
                                            <th>Datum</th><th>Bezeichnung</th><th class="text-end">Wert</th><th>Bewertung</th><th>Labor</th><th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="l in laborusListe" :key="l.id">
                                            <td>{{ displayDate(l.datum) }}</td>
                                            <td>{{ l.bezeichnung }}<span v-if="l.ergebnistext"> – {{ l.ergebnistext }}</span></td>
                                            <td class="text-end">{{ l.wert }} {{ l.einheit }}</td>
                                            <td :class="{ 'text-danger fw-bold': l.bewertung && l.bewertung.trim().startsWith('+') || l.bewertung && l.bewertung.trim().startsWith('-') }">{{ l.bewertung }}</td>
                                            <td>{{ l.labor }}</td>
                                            <td class="text-end">
                                                <a class="btn btn-sm btn-outline-secondary" :href="`laborwert_verlauf.php?laborus_id=${l.id}`"
                                                   target="_blank" title="Verlaufskontrolle"><i class="bi bi-graph-up"></i></a>
                                                <button v-if="perms.can_edit" class="btn btn-sm btn-outline-secondary" @click="editLaborus(l)"><i class="bi bi-pencil"></i></button>
                                                <button v-if="perms.can_delete" class="btn btn-sm btn-outline-danger" @click="deleteLaborus(l)"><i class="bi bi-trash"></i></button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
