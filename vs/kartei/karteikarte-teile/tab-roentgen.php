<?php if (!defined('KARTEI26_SEITE')) { http_response_code(404); exit; } /* Reiter Roentgen - Teil des Vue-Templates von ../karteikarte.php */ ?>
                            <!-- Roentgen: voll migriert -->
                            <div v-else-if="activeTab === 'roentgen'">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <span></span>
                                    <button v-if="perms.can_insert" class="btn btn-sm btn-primary" @click="newRoentgen">
                                        <i class="bi bi-plus-circle"></i> Neues Röntgenbild
                                    </button>
                                </div>

                                <div v-if="roentgenForm" class="behdoc-card mb-3">
                                    <form @submit.prevent="saveRoentgen">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label">Bezeichnung *</label>
                                                <input type="text" class="form-control" v-model="roentgenForm.bezeichnung" maxlength="30" required>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Nummer</label>
                                                <input type="text" class="form-control" v-model="roentgenForm.nummer" maxlength="20">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label">kV</label>
                                                <input type="number" class="form-control" v-model.number="roentgenForm.kv">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label">mAs</label>
                                                <input type="number" step="0.1" class="form-control" v-model.number="roentgenForm.mas">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label">Format</label>
                                                <select class="form-select" v-model="roentgenForm.format">
                                                    <option value="">–</option>
                                                    <option v-for="f in lookups.format || []" :key="f" :value="f">{{ f }}</option>
                                                </select>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label">Raster</label>
                                                <select class="form-select" v-model="roentgenForm.raster">
                                                    <option value="">–</option>
                                                    <option v-for="r in lookups.raster || []" :key="r" :value="r">{{ r }}</option>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Qualität</label>
                                                <select class="form-select" v-model="roentgenForm.qualitaet">
                                                    <option value="">–</option>
                                                    <option v-for="q in lookups.qualitaet || []" :key="q.value" :value="q.value">{{ q.label }}</option>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Anwesend</label>
                                                <input type="text" class="form-control" v-model="roentgenForm.personen" maxlength="30">
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label">Memo</label>
                                                <textarea class="form-control" rows="3" v-model="roentgenForm.memo"></textarea>
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label">Datei <span v-if="roentgenForm.id && roentgenForm.has_file">(ersetzt vorhandene Datei)</span></label>
                                                <input type="file" class="form-control" @change="onRoentgenFileChange">
                                            </div>
                                        </div>
                                        <div class="d-flex gap-2 pt-3">
                                            <button type="submit" class="btn btn-primary btn-sm" :disabled="saving">
                                                <span v-if="saving"><span class="loading-spinner me-2"></span>Wird gespeichert...</span>
                                                <span v-else>Speichern</span>
                                            </button>
                                            <button type="button" class="btn btn-secondary btn-sm" @click="roentgenForm = null">Abbrechen</button>
                                        </div>
                                    </form>
                                </div>

                                <div v-if="roentgenBilder.length === 0 && !roentgenForm" class="empty-state">
                                    <i class="bi bi-radioactive"></i>
                                    <p>Noch keine Röntgenbilder</p>
                                </div>
                                <div v-for="r in roentgenBilder" :key="r.id" class="behdoc-card d-flex justify-content-between align-items-start">
                                    <div>
                                        <strong>{{ r.bezeichnung }}</strong>
                                        <div class="text-muted small">{{ r.format }}<span v-if="r.kv"> · {{ r.kv }} kV</span><span v-if="r.mas"> · {{ r.mas }} mAs</span></div>
                                        <div class="text-muted small" style="white-space: pre-wrap;">{{ r.memo }}</div>
                                        <a v-if="r.has_file && r.previewable" :href="roentgenFileUrl(r.id)" target="_blank" class="small">
                                            <i class="bi bi-eye"></i> Ansehen
                                        </a>
                                        <a v-else-if="r.has_file" :href="roentgenFileUrl(r.id)" class="small">
                                            <i class="bi bi-download"></i> Herunterladen (.{{ r.ext }})
                                        </a>
                                        <a v-if="r.dicom_pfad" :href="weasisUrl(r.dicom_pfad)" class="small ms-3" title="Original-DICOM in Weasis öffnen (nur am Server)">
                                            <i class="bi bi-box-arrow-up-right"></i> In Weasis öffnen
                                        </a>
                                    </div>
                                    <div class="d-flex gap-1">
                                        <button v-if="perms.can_insert" class="btn btn-sm btn-outline-secondary" @click="addToWorklist(r)" title="In Röntgen-Worklist aufnehmen (Geräteanbindung)">
                                            <i class="bi bi-clipboard2-pulse"></i>
                                        </button>
                                        <button v-if="perms.can_edit" class="btn btn-sm btn-outline-secondary" @click="editRoentgen(r)"><i class="bi bi-pencil"></i></button>
                                        <button v-if="perms.can_delete" class="btn btn-sm btn-outline-danger" @click="deleteRoentgen(r)"><i class="bi bi-trash"></i></button>
                                    </div>
                                </div>
                            </div>
