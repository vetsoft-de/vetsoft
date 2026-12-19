<?php if (!defined('KARTEI26_SEITE')) { http_response_code(404); exit; } /* Reiter Leistungen - Teil des Vue-Templates von ../karteikarte.php */ ?>
                            <!-- Leistungen: voll migriert (nur manueller Eintragspfad) -->
                            <div v-else-if="activeTab === 'leistungen'">
                                <div class="row g-3 mb-3">
                                    <div class="col-md-4">
                                        <div class="stat-card">
                                            <div class="stat-value">{{ (behpositionSumme.netto || 0).toFixed(2) }} €</div>
                                            <div class="stat-label">Netto</div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="stat-card">
                                            <div class="stat-value">{{ (behpositionSumme.brutto || 0).toFixed(2) }} €</div>
                                            <div class="stat-label">Brutto</div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="stat-card">
                                            <div class="stat-value">{{ (behpositionSumme.offen || 0).toFixed(2) }} €</div>
                                            <div class="stat-label">Offen</div>
                                        </div>
                                    </div>
                                </div>

                                <div v-if="selectedBehandlung.positionen_gesperrt" class="alert alert-warning">
                                    {{ selectedBehandlung.positionen_hinweis }}
                                </div>

                                <div v-if="perms.can_insert && !selectedBehandlung.positionen_gesperrt" class="toolbar mb-3" style="position:relative;">
                                    <div class="d-flex gap-2 align-items-center">
                                        <div class="flex-grow-1 search-box">
                                            <i class="bi bi-search"></i>
                                            <input type="text" class="form-control" v-model="allText" :disabled="allConfirming || !!humanUmwidmungForm"
                                                   placeholder="Schnellerfassung: Typ-Buchstabe + Bezeichnungs-Teiltext, z.B. lUntersuchung, Mamox oder simpf (Groß-/Kleinschreibung beachten) - bei vielen Treffern mit Leerzeichen eingrenzen, z.B. lInjektion Rind (Ergebnisse erscheinen beim Tippen)"
                                                   @keydown="onAllKeydown">
                                        </div>
                                        <div style="width:90px">
                                            <input type="number" step="0.1" min="1" max="3" class="form-control" v-model.number="allFaktor" title="GOT-Faktor (nur bei Leistungen)">
                                        </div>
                                    </div>
                                    <div class="form-text">
L=Leistung, I=Impfung, R=Fremdleistung, V=Verbrauchsmaterial, W=Waren, S=Standardbehandlung (auch nach Kürzel durchsuchbar). Bei Medikamenten/Futter ist Groß-/Kleinschreibung wichtig: M/A/F=OP-Packung, m/a/f=Teilpackung
                                    </div>

                                    <div v-if="allSearching" class="mt-2 text-muted small"><span class="loading-spinner me-2"></span>Suche läuft...</div>
                                    <div v-else-if="allError" class="mt-2 text-danger small">{{ allError }}</div>
                                    <div v-else-if="allResults.length" class="row g-2 mt-2">
                                        <div v-if="!humanUmwidmungForm" class="col-md-7">
                                            <div class="list-group" style="max-height:280px; overflow-y:auto;">
                                                <button v-for="(r, i) in allResults" :key="r.id" type="button"
                                                        class="list-group-item list-group-item-action"
                                                        :class="{ active: i === allSelectedIndex }"
                                                        :disabled="allConfirming"
                                                        @mouseenter="!allConfirming && (allSelectedIndex = i)"
                                                        @click="chooseAllResult(r)">
                                                    {{ r.bezeichnung }}
                                                    <span v-if="r.humanarzneimittel" class="badge text-bg-warning ms-1"
                                                          title="Humanarzneimittel - tierärztliche Umwidmung/Kaskade fallbezogen prüfen">
                                                        <i class="bi bi-exclamation-triangle-fill"></i> Human
                                                    </span>
                                                </button>
                                            </div>
                                        </div>
                                        <div :class="humanUmwidmungForm ? 'col-12' : 'col-md-5'">
                                            <div v-if="allPreview" class="behdoc-card p-2 small">
                                                <div class="fw-bold">{{ allPreview.bezeichnung }}</div>
                                                <div v-if="allPreview.humanarzneimittel" class="alert alert-warning py-1 px-2 mt-2 mb-2">
                                                    <i class="bi bi-exclamation-triangle-fill"></i>
                                                    <strong>Humanarzneimittel:</strong>
                                                    Umwidmung/Kaskade für den konkreten Behandlungsfall prüfen.
                                                    <a href="../hilfe/handbuch.html#humanarzneimittel-kaskade"
                                                       target="_blank" class="alert-link">Dokumentation öffnen</a>
                                                </div>
                                                <form v-if="humanUmwidmungForm" @submit.prevent="confirmHumanUmwidmung" @keydown.enter.window="onHumanUmwidmungEnter" class="border rounded-3 p-3 mt-2 bg-body">
                                                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                                        <h5 class="text-primary mb-0">Umwidmung dokumentieren</h5>
                                                        <div class="d-flex gap-2 flex-shrink-0">
                                                            <button type="button" class="btn btn-sm btn-outline-secondary"
                                                                    @click="cancelHumanUmwidmung">Abbrechen</button>
                                                            <button type="submit" class="btn btn-sm btn-primary" :disabled="allConfirming">Okay</button>
                                                        </div>
                                                    </div>
                                                    <p class="text-muted small mb-2">Die Angaben sind vorausgefüllt und können angepasst oder leer gelassen werden.</p>
                                                    <div class="mb-2">
                                                        <label for="umw-indikation" class="form-label mb-1">Indikation *</label>
                                                        <input type="text" class="form-control form-control-sm"
                                                               id="umw-indikation" v-model="humanUmwidmungForm.indikation" maxlength="500">
                                                    </div>
                                                    <div class="mb-2">
                                                        <label for="umw-begruendung" class="form-label mb-1">Tierärztliche Begründung *</label>
                                                        <textarea class="form-control form-control-sm" rows="3"
                                                                  id="umw-begruendung" v-model="humanUmwidmungForm.begruendung" maxlength="2000"></textarea>
                                                    </div>
                                                    <div class="row g-2 mb-2">
                                                        <div class="col-md-6">
                                                            <label for="umw-grundlage" class="form-label mb-1">Grundlage *</label>
                                                            <textarea class="form-control form-control-sm" rows="2"
                                                                      id="umw-grundlage" v-model="humanUmwidmungForm.grundlage" maxlength="1000"></textarea>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label for="umw-pruefdatum" class="form-label mb-1">Prüfdatum *</label>
                                                            <input type="date" class="form-control form-control-sm"
                                                                   id="umw-pruefdatum" v-model="humanUmwidmungForm.pruefdatum">
                                                        </div>
                                                    </div>
                                                    <div class="row g-2 mb-2">
                                                        <div class="col-md-6">
                                                            <label for="umw-tierart" class="form-label mb-1">Tierart</label>
                                                            <input type="text" class="form-control form-control-sm"
                                                                   id="umw-tierart" v-model="humanUmwidmungForm.tierart" maxlength="100">
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label for="umw-gewicht" class="form-label mb-1">Gewicht (kg)</label>
                                                            <input type="number" step="0.001" min="0.001" max="99999.999" class="form-control form-control-sm"
                                                                   id="umw-gewicht" v-model.number="humanUmwidmungForm.gewicht">
                                                        </div>
                                                    </div>
                                                    <div class="mb-2">
                                                        <label for="umw-wartezeit" class="form-label mb-1">Wartezeit bei lebensmittelliefernden Tieren</label>
                                                        <input type="text" class="form-control form-control-sm"
                                                               id="umw-wartezeit" v-model="humanUmwidmungForm.wartezeit" maxlength="500">
                                                    </div>
                                                    <div class="mb-2">
                                                        <label for="umw-apothekenliste_text" class="form-label mb-1">Interner Text der Apothekenliste</label>
                                                        <textarea class="form-control form-control-sm" rows="3"
                                                                  maxlength="10000" id="umw-apothekenliste_text" v-model="humanUmwidmungForm.apothekenliste_text"></textarea>
                                                    </div>
                                                    <h6 class="mt-3">Ausgabe für Tierhalter</h6>
                                                    <p class="text-muted">Nur die folgenden Texte werden ausgegeben. Benötigte Wartezeit hier ergänzen.</p>
                                                    <div class="mb-2">
                                                        <label for="umw-rechnung_text" class="form-label mb-1">Hinweis auf der Rechnung</label>
                                                        <textarea class="form-control form-control-sm" rows="2"
                                                                  maxlength="1000" id="umw-rechnung_text" v-model="humanUmwidmungForm.rechnung_text"
                                                                  placeholder="Leer lassen, wenn kein Hinweis auf der Rechnung stehen soll"></textarea>
                                                    </div>
                                                    <div class="mb-2">
                                                        <label for="umw-beleg_text" class="form-label mb-1">Hinweis auf Rezept / Beleg</label>
                                                        <textarea class="form-control form-control-sm" rows="2"
                                                                  maxlength="1000" id="umw-beleg_text" v-model="humanUmwidmungForm.beleg_text"
                                                                  placeholder="Leer lassen, wenn kein Hinweis auf dem Beleg stehen soll"></textarea>
                                                    </div>
                                                </form>
                                                <div v-if="allPreview.preis_brutto !== null">
                                                    {{ allPreview.preis_brutto.toFixed(2) }} € (inkl. {{ allPreview.mwst_pct }}% MwSt)
                                                </div>
                                                <div v-if="allPreview.faktor" class="text-muted">
                                                    Grundlage: GOT mit Faktor {{ allPreview.faktor }}
                                                </div>
                                                <div v-if="allPreview.faktor_hinweis" class="fw-bold">{{ allPreview.faktor_hinweis }}</div>
                                                <div v-if="allPreview.warnhinweis" class="text-danger fw-bold mt-1">
                                                    <i class="bi bi-exclamation-triangle-fill"></i> {{ allPreview.warnhinweis }}
                                                </div>
                                                <div v-if="allPreview.dosierung" class="text-muted mt-1">
                                                    <i class="bi bi-capsule"></i> {{ allPreview.dosierung }}
                                                </div>
                                                <div v-if="allPreview.memo" class="text-primary mt-1">
                                                    <i class="bi bi-info-circle"></i> {{ allPreview.memo }}
                                                </div>
                                                <div v-if="allPreview.positionen && allPreview.positionen.length" class="mt-1">
                                                    <div class="fw-bold">Positionen:</div>
                                                    <div v-for="(p, pi) in allPreview.positionen" :key="pi">{{ p.typ }} {{ p.menge }} {{ p.bezeichnung }}</div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <span></span>
                                    <button v-if="perms.can_insert && !selectedBehandlung.positionen_gesperrt" class="btn btn-sm btn-primary" @click="newBehposition">
                                        <i class="bi bi-plus-circle"></i> Neue Position
                                    </button>
                                </div>

                                <div v-if="behpositionForm" class="behdoc-card mb-3">
                                    <form @submit.prevent="saveBehposition">
                                        <div class="row g-3">
                                            <div class="col-md-4">
                                                <label class="form-label">Art *</label>
                                                <!-- Bei bestehenden Positionen (id gesetzt) ist die Art im Original
                                                     nie nachtraeglich aenderbar ("wegen Bilanz", siehe Kommentar in
                                                     position_functions.php::zeige_behposition()) - deshalb hier
                                                     deaktiviert, zeigt aber (anders als vorher) auch Medikament/
                                                     Medikament (Abgabe)/Impfung korrekt an, statt bei diesen Typen
                                                     leer zu erscheinen. Beim Neuanlegen bleibt die Auswahl auf die im
                                                     Original manuell waehlbaren Typen beschraenkt (M/A/I entstehen
                                                     nur ueber den Katalog-Dialog). -->
                                                <select class="form-select" v-model="behpositionForm.typ" required :disabled="!!behpositionForm.id">
                                                    <option v-for="t in (behpositionForm.id ? (lookups.typ || []) : (lookups.typ_neu || []))" :key="t.value" :value="t.value">{{ t.label }}</option>
                                                </select>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">Menge *</label>
                                                <input type="number" step="0.01" class="form-control" v-model.number="behpositionForm.menge" required>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">MwSt</label>
                                                <select class="form-select" v-model="behpositionForm.mwst">
                                                    <option v-for="m in lookups.mwst || []" :key="m.value" :value="m.value">{{ m.label }}</option>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Bezeichnung *</label>
                                                <input type="text" class="form-control" v-model="behpositionForm.bezeichnung" maxlength="180" required>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Rechnungstext (optional)</label>
                                                <input type="text" class="form-control" v-model="behpositionForm.rechbezeichnung" maxlength="180">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">Einzelpreis €</label>
                                                <input type="number" step="0.01" class="form-control" v-model.number="behpositionForm.einzelpreis">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">Einkaufspreis € (gesamt)</label>
                                                <input type="number" step="0.01" class="form-control" v-model.number="behpositionForm.epreis">
                                            </div>
                                            <!-- GOT-Faktor: kann von Position zu Position innerhalb derselben
                                                 Behandlung variieren (z.B. Notdienst-Zuschlag nur auf eine
                                                 Leistung) - deshalb bewusst hervorgehoben, nicht nur eine
                                                 unauffaellige Zahl unter vielen. Nur bei Leistungen relevant,
                                                 siehe berechne_position() in position_functions.php. -->
                                            <div v-if="behpositionForm.typ === 'L'" class="col-md-4">
                                                <label class="form-label fw-bold text-warning-emphasis">
                                                    <i class="bi bi-exclamation-diamond"></i> GOT-Faktor
                                                </label>
                                                <input type="number" step="0.1" min="1" max="3" class="form-control border-warning" v-model.number="behpositionForm.faktor">
                                            </div>
                                            <!-- Endpreis (Brutto): wie im Original (zeige_behposition() in
                                                 position_functions.php) direkt editierbar statt nur aus
                                                 Menge*Einzelpreis zu entstehen - z.B. beim Verkauf eines
                                                 angebrochenen Medikamenten-Rests, wo der ausgehandelte Endpreis
                                                 nicht mehr menge*Packungspreis entspricht. Folgt per Watcher
                                                 automatisch der Menge/Einzelpreis/MwSt/Faktor-Vorschau (wie
                                                 kartei.js: einzelpreis_onkeyup() etc.), bis der Anwender selbst
                                                 hineintippt - beim Speichern nimmt berechne_position() diesen
                                                 Wert dann als vorgegebenes Brutto und rechnet Netto/Einzelpreis
                                                 rueckwaerts (siehe behposition/create|update-Kommentar in
                                                 karteikarte-api.php), damit der exakt eingegebene Endpreis
                                                 unabhaengig von Rundung auf den Einzelpreis erhalten bleibt. -->
                                            <div class="col-md-4">
                                                <label class="form-label">Endpreis (Brutto) €</label>
                                                <input type="number" step="0.01" class="form-control" v-model.number="behpositionForm.brutto">
                                            </div>
                                            <div class="col-md-4 d-flex align-items-end">
                                                <div class="text-muted small">Netto: {{ behposVorschau.netto.toFixed(2) }} €</div>
                                            </div>
                                        </div>
                                        <div class="d-flex gap-2 pt-3">
                                            <button type="submit" class="btn btn-primary btn-sm" :disabled="saving">
                                                <span v-if="saving"><span class="loading-spinner me-2"></span>Wird gespeichert...</span>
                                                <span v-else>Speichern</span>
                                            </button>
                                            <button type="button" class="btn btn-secondary btn-sm" @click="behpositionForm = null">Abbrechen</button>
                                        </div>
                                    </form>
                                </div>

                                <div v-if="behpositionen.length === 0 && !behpositionForm" class="empty-state">
                                    <i class="bi bi-receipt"></i>
                                    <p>Noch keine Positionen</p>
                                </div>
                                <div v-else class="table-responsive">
                                <table class="table table-sm align-middle">
                                    <thead>
                                        <tr>
                                            <th>Bezeichnung</th><th>Menge</th><th class="text-end">Einzelpreis</th>
                                            <th class="text-end">Netto</th><th class="text-end">Brutto</th><th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <template v-for="p in behpositionen" :key="p.id">
                                        <tr>
                                            <td>
                                                <span class="text-muted me-1">{{ p.typ }}</span>{{ p.bezeichnung }}
                                                <span v-if="p.typ === 'L'" class="badge ms-1"
                                                      :class="p.faktor && p.faktor != 1 ? 'text-bg-warning' : 'text-bg-light text-muted border'"
                                                      :title="'GOT-Faktor: ' + (p.faktor || 1) + '-fach'">
                                                    {{ p.faktor || 1 }}-fach
                                                </span>
                                                <span v-if="p.umwidmung" class="badge text-bg-warning ms-1"
                                                      :title="'Umwidmung dokumentiert am ' + p.umwidmung.pruefdatum">
                                                    <i class="bi bi-file-earmark-medical"></i> Umwidmung
                                                </span>
                                            </td>
                                            <td>{{ p.menge }}</td>
                                            <td class="text-end">{{ Number(p.einzelpreis).toFixed(2) }} €</td>
                                            <td class="text-end">{{ Number(p.netto).toFixed(2) }} €</td>
                                            <td class="text-end">{{ Number(p.brutto).toFixed(2) }} €</td>
                                            <td class="text-end">
                                                <button v-if="p.umwidmung"
                                                        type="button"
                                                        class="btn btn-sm btn-outline-danger me-1"
                                                        @click="umwidmungExpandedId = umwidmungExpandedId === p.id ? null : p.id"
                                                        title="Umwidmungsdokumentation anzeigen">
                                                    <i class="bi bi-file-earmark-medical"></i>
                                                </button>
                                                <button v-if="perms.can_edit && !selectedBehandlung.positionen_gesperrt" class="btn btn-sm btn-outline-secondary" @click="editBehposition(p)"><i class="bi bi-pencil"></i></button>
                                                <button v-if="perms.can_delete && !selectedBehandlung.positionen_gesperrt" class="btn btn-sm btn-outline-danger" @click="deleteBehposition(p)"><i class="bi bi-trash"></i></button>
                                                <small v-if="(perms.can_edit || perms.can_delete) && selectedBehandlung.positionen_gesperrt" class="text-muted ms-1" :title="selectedBehandlung.positionen_hinweis">
                                                    <i class="bi bi-lock"></i>
                                                </small>
                                            </td>
                                        </tr>
                                        <tr v-if="p.umwidmung && umwidmungExpandedId === p.id">
                                            <td colspan="6" class="bg-body-tertiary text-break">
                                                <div class="row g-2 py-1 small">
                                                    <div class="col-md-6"><strong>Medikament:</strong> {{ p.bezeichnung }}</div>
                                                    <div class="col-md-6"><strong>Indikation:</strong> {{ p.umwidmung.indikation }}</div>
                                                    <div class="col-md-12"><strong>Tierärztliche Begründung:</strong> {{ p.umwidmung.begruendung }}</div>
                                                    <div class="col-md-3"><strong>Tierart:</strong> {{ p.umwidmung.tierart || '-' }}</div>
                                                    <div class="col-md-3"><strong>Gewicht:</strong> {{ p.umwidmung.gewicht ? Number(p.umwidmung.gewicht).toLocaleString('de-DE') + ' kg' : '-' }}</div>
                                                    <div class="col-md-3"><strong>Prüfdatum:</strong> {{ p.umwidmung.pruefdatum }}</div>
                                                    <div class="col-md-3"><strong>Wartezeit:</strong> {{ p.umwidmung.wartezeit || '-' }}</div>
                                                    <div class="col-md-12"><strong>Grundlage:</strong> {{ p.umwidmung.grundlage }}</div>
                                                    <div v-if="p.umwidmung.apothekenliste_text" class="col-md-12">
                                                        <strong>Text der Apothekenliste:</strong>
                                                        <span class="text-pre-wrap">{{ p.umwidmung.apothekenliste_text }}</span>
                                                    </div>
                                                    <div v-if="p.umwidmung.rechnung_text" class="col-md-12">
                                                        <strong>Hinweis auf der Rechnung:</strong>
                                                        {{ p.umwidmung.rechnung_text }}
                                                    </div>
                                                    <div v-if="p.umwidmung.beleg_text" class="col-md-12">
                                                        <strong>Hinweis auf Rezept/Beleg:</strong>
                                                        <div class="text-pre-wrap">{{ p.umwidmung.beleg_text }}</div>
                                                        <a class="btn btn-sm btn-outline-primary mt-2" target="_blank" rel="noopener"
                                                           :href="`./karteikarte-api.php?action=behposition/rezeptzusatz/${p.id}`">
                                                            <i class="bi bi-printer"></i> Rezeptzusatz drucken
                                                        </a>
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                        </template>
                                    </tbody>
                                </table>
                                </div>
                            </div>
