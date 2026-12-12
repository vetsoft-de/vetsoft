<?php if (!defined('KARTEI26_SEITE')) { http_response_code(404); exit; } /* Reiter Dokumente - Teil des Vue-Templates von ../karteikarte.php */ ?>
                            <!-- Dokumente: voll migriert -->
                            <div v-else-if="activeTab === 'dokumente'">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <span></span>
                                    <button v-if="perms.can_insert" class="btn btn-sm btn-success" @click="newBehdoc">
                                        <i class="bi bi-plus-circle"></i> Neues Dokument
                                    </button>
                                </div>

                                <div v-if="behdocForm" class="behdoc-card mb-3">
                                    <form @submit.prevent="saveBehdoc">
                                        <div class="mb-2">
                                            <label class="form-label">Bezeichnung *</label>
                                            <input type="text" class="form-control" v-model="behdocForm.bezeichnung" maxlength="30" required>
                                        </div>
                                        <div class="mb-2">
                                            <label class="form-label d-flex justify-content-between align-items-center">
                                                <span>Text</span>
                                                <span class="d-flex gap-2 align-items-center">
                                                    <select class="form-select form-select-sm" style="width:auto" v-model="mustertextId">
                                                        <option value="">Mustertext wählen…</option>
                                                        <option v-for="m in lookups.mustertext || []" :key="m.value" :value="m.value">{{ m.label }}</option>
                                                    </select>
                                                    <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="!mustertextId" @click="insertMustertext" title="Mustertext an der Cursorposition einfügen">
                                                        <i class="bi bi-text-cursor"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="!mustertextId" @click="replaceMustertext" title="Text durch Mustertext ersetzen">
                                                        <i class="bi bi-arrow-repeat"></i>
                                                    </button>
                                                </span>
                                            </label>
                                            <!-- HTML-Dokumente (Altbestand, Mustertexte, Neuanlagen) im
                                                 TinyMCE-Editor; reine Textnotizen (z.B. DICOM-Pfade)
                                                 bleiben ein schlichtes Textfeld. -->
                                            <textarea id="behdoc-memo-editor" ref="behdocMemoArea" class="form-control" :rows="behdocRichtext ? 16 : 4" v-model="behdocForm.memo"></textarea>
                                        </div>
                                        <div class="mb-2">
                                            <label class="form-label">Datei <span v-if="behdocForm.id && behdocForm.has_file">(ersetzt vorhandene Datei)</span></label>
                                            <input type="file" class="form-control" @change="onFileChange">
                                        </div>
                                        <div class="d-flex gap-2">
                                            <button type="submit" class="btn btn-primary btn-sm" :disabled="saving">
                                                <span v-if="saving"><span class="loading-spinner me-2"></span>Wird gespeichert...</span>
                                                <span v-else>Speichern</span>
                                            </button>
                                            <button type="button" class="btn btn-secondary btn-sm" @click="behdocForm = null">Abbrechen</button>
                                        </div>
                                    </form>
                                </div>

                                <div v-if="behdocs.length === 0 && !behdocForm" class="empty-state">
                                    <i class="bi bi-file-earmark"></i>
                                    <p>Noch keine Dokumente</p>
                                </div>
                                <div v-for="d in behdocs" :key="d.id" class="behdoc-card d-flex justify-content-between align-items-start">
                                    <div>
                                        <strong>{{ d.bezeichnung }}</strong>
                                        <!-- HTML-Text in einem Sandbox-iframe ohne Skriptrechte
                                             darstellen (kein v-html: der Inhalt kommt aus der DB) -->
                                        <iframe v-if="isHtmlMemo(d.memo)" class="behdoc-html" sandbox="allow-same-origin"
                                                :srcdoc="behdocSrcdoc(d.memo)" @load="fitBehdocFrame" title="Dokumenttext"></iframe>
                                        <div v-else class="text-muted small" style="white-space: pre-wrap;">{{ d.memo }}</div>
                                        <a v-if="d.has_file && d.previewable" :href="fileUrl(d.id)" target="_blank" class="small">
                                            <i class="bi bi-eye"></i> Ansehen
                                        </a>
                                        <a v-else-if="d.has_file" :href="fileUrl(d.id)" class="small">
                                            <i class="bi bi-download"></i> Herunterladen (.{{ d.ext }})
                                        </a>
                                    </div>
                                    <div class="d-flex gap-1">
                                        <!-- 2026-08-10: behdoc_ausdruck.php (TCPDF-Briefdruck des Dokumenttexts)
                                             bleibt als eigenstaendige Druck-Seite bestehen, wie rech_ausdruck.php -
                                             kein Chart-/PDF-Nachbau, nur der fehlende Link ergaenzt. -->
                                        <a class="btn btn-sm btn-outline-secondary"
                                           :href="`behdoc_ausdruck.php?besitzer_id=${besitzerId}&patient_id=${patientId}&behandlung_id=${selectedBehandlung.id}&behdoc_id=${d.id}`"
                                           target="_blank" title="Dokument drucken"><i class="bi bi-printer"></i></a>
                                        <button v-if="perms.can_edit" class="btn btn-sm btn-outline-secondary" @click="editBehdoc(d)"><i class="bi bi-pencil"></i></button>
                                        <button v-if="perms.can_delete" class="btn btn-sm btn-outline-danger" @click="deleteBehdoc(d)"><i class="bi bi-trash"></i></button>
                                    </div>
                                </div>
                            </div>
