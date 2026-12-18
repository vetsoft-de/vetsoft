<?php if (!defined('KARTEI26_SEITE')) { http_response_code(404); exit; } /* Reiter Behandlungen - Teil des Vue-Templates von ../karteikarte.php */ ?>
                            <!-- Behandlungen: voll migriert -->
                            <div v-if="activeTab === 'behandlungen'">
                                <div v-if="behandlungForm">
                                    <form @submit.prevent="saveBehandlung">
                                        <div class="row g-3">
                                            <div class="col-md-4">
                                                <label class="form-label">Datum *</label>
                                                <input type="date" class="form-control" v-model="behandlungForm.datum" required>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">Kontrolltermin</label>
                                                <input type="date" class="form-control" v-model="behandlungForm.wiederbestellt">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">Gewicht (kg)</label>
                                                <input type="number" step="0.01" class="form-control" v-model.number="behandlungForm.pat_gewicht">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">Tierarzt</label>
                                                <select class="form-select" v-model="behandlungForm.tierarzt">
                                                    <option value="">–</option>
                                                    <option v-for="ta in lookups.tierarzt || []" :key="ta" :value="ta">{{ ta }}</option>
                                                </select>
                                            </div>
                                            <div class="col-md-8">
                                                <label class="form-label">Diagnose</label>
                                                <input type="text" class="form-control" v-model="behandlungForm.diagnose" maxlength="80"
                                                       @focus="diagnoseFocused = true" @blur="diagnoseFocused = false">
                                                <app-recent v-if="diagnoseSuggestions.length > 0" :items="diagnoseSuggestions"
                                                            @pick="pickDiagnoseSuggestion" label="Zuletzt verwendet" class="mt-1"></app-recent>
                                            </div>
                                            <div class="col-12">
                                                <div class="form-check">
                                                    <input type="checkbox" class="form-check-input" id="f_abgeschlossen" v-model="behandlungForm.abgeschlossen">
                                                    <label class="form-check-label" for="f_abgeschlossen">Abgeschlossen</label>
                                                </div>
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label d-flex justify-content-between align-items-center">
                                                    <span>Text</span>
                                                    <span class="d-flex gap-2 align-items-center">
                                                        <select class="form-select form-select-sm" style="width:auto" v-model="textbausteinId">
                                                            <option value="">Textbaustein wählen…</option>
                                                            <option v-for="t in lookups.textbaustein || []" :key="t.value" :value="t.value">{{ t.label }}</option>
                                                        </select>
                                                        <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="!textbausteinId" @click="insertTextbaustein" title="Textbaustein an der Cursorposition einfügen">
                                                            <i class="bi bi-text-cursor"></i>
                                                        </button>
                                                    </span>
                                                </label>
                                                <textarea ref="behtextArea" class="form-control" rows="6" v-model="behandlungForm.text"></textarea>
                                            </div>
                                        </div>
                                        <div class="d-flex gap-2 pt-3">
                                            <button type="submit" class="btn btn-primary btn-sm" :disabled="saving">
                                                <span v-if="saving"><span class="loading-spinner me-2"></span>Wird gespeichert...</span>
                                                <span v-else>Speichern</span>
                                            </button>
                                            <button type="button" class="btn btn-secondary btn-sm" @click="behandlungForm = null">Abbrechen</button>
                                        </div>
                                    </form>
                                </div>
                                <div v-else-if="selectedBehandlung">
                                    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start mb-3">
                                        <div>
                                            <h5 class="mb-1">{{ displayDate(selectedBehandlung.datum) }} <span v-if="!selectedBehandlung.abgeschlossen" class="badge bg-warning text-dark">offen</span></h5>
                                            <div class="text-muted">{{ selectedBehandlung.diagnose || '(ohne Diagnose)' }} · TA: {{ selectedBehandlung.tierarzt || '–' }}</div>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <button v-if="perms.can_edit" class="btn btn-sm btn-outline-secondary" @click="editBehandlung" :disabled="!selectedBehandlung._version">
                                                <i class="bi bi-pencil"></i> Bearbeiten
                                            </button>
                                            <button v-if="perms.can_insert" class="btn btn-sm btn-outline-secondary" @click="copyBehandlung" title="Diese Behandlung kopieren">
                                                <i class="bi bi-files"></i> Kopieren
                                            </button>
                                            <button v-if="perms.can_delete && selectedBehandlung.kann_loeschen" class="btn btn-sm btn-outline-danger" @click="deleteBehandlung" title="Diese Behandlung löschen">
                                                <i class="bi bi-trash2"></i>
                                            </button>
                                            <small v-else-if="perms.can_delete && selectedBehandlung.loesch_hinweis" class="text-muted" :title="'Kann nicht gelöscht werden: ' + selectedBehandlung.loesch_hinweis">
                                                <i class="bi bi-lock"></i>
                                            </small>
                                        </div>
                                    </div>
                                    <p style="white-space: pre-wrap;">{{ selectedBehandlung.text }}</p>
                                </div>
                            </div>
