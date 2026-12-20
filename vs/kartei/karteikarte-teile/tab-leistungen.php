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
                                            <input type="text" class="form-control" v-model="allText"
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
                                        <div class="col-md-7">
                                            <div class="list-group" style="max-height:280px; overflow-y:auto;">
                                                <button v-for="(r, i) in allResults" :key="r.id" type="button"
                                                        class="list-group-item list-group-item-action"
                                                        :class="{ active: i === allSelectedIndex }"
                                                        :disabled="allConfirming"
                                                        @mouseenter="allSelectedIndex = i"
                                                        @click="chooseAllResult(r)">
                                                    {{ r.bezeichnung }}
                                                </button>
                                            </div>
                                        </div>
                                        <div class="col-md-5">
                                            <div v-if="allPreview" class="behdoc-card p-2 small">
                                                <div class="fw-bold">{{ allPreview.bezeichnung }}</div>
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
                                    <button v-if="perms.can_insert && !selectedBehandlung.positionen_gesperrt" class="btn btn-sm btn-success" @click="newBehposition">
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
                                <table v-else class="table table-sm align-middle">
                                    <thead>
                                        <tr>
                                            <th>Bezeichnung</th><th>Menge</th><th class="text-end">Einzelpreis</th>
                                            <th class="text-end">Netto</th><th class="text-end">Brutto</th><th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="p in behpositionen" :key="p.id">
                                            <td>
                                                <span class="text-muted me-1">{{ p.typ }}</span>{{ p.bezeichnung }}
                                                <span v-if="p.typ === 'L'" class="badge ms-1"
                                                      :class="p.faktor && p.faktor != 1 ? 'text-bg-warning' : 'text-bg-light text-muted border'"
                                                      :title="'GOT-Faktor: ' + (p.faktor || 1) + '-fach'">
                                                    {{ p.faktor || 1 }}-fach
                                                </span>
                                            </td>
                                            <td>{{ p.menge }}</td>
                                            <td class="text-end">{{ Number(p.einzelpreis).toFixed(2) }} €</td>
                                            <td class="text-end">{{ Number(p.netto).toFixed(2) }} €</td>
                                            <td class="text-end">{{ Number(p.brutto).toFixed(2) }} €</td>
                                            <td class="text-end">
                                                <button v-if="perms.can_edit && !selectedBehandlung.positionen_gesperrt" class="btn btn-sm btn-outline-secondary" @click="editBehposition(p)"><i class="bi bi-pencil"></i></button>
                                                <button v-if="perms.can_delete && !selectedBehandlung.positionen_gesperrt" class="btn btn-sm btn-outline-danger" @click="deleteBehposition(p)"><i class="bi bi-trash"></i></button>
                                                <small v-if="(perms.can_edit || perms.can_delete) && selectedBehandlung.positionen_gesperrt" class="text-muted ms-1" :title="selectedBehandlung.positionen_hinweis">
                                                    <i class="bi bi-lock"></i>
                                                </small>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
