<?php if (!defined('KARTEI26_SEITE')) { http_response_code(404); exit; } /* Sammelzahlung (Kasse) - Teil des Vue-Templates von ../karteikarte.php */ ?>
                            <div v-if="sammelzahlungForm" class="behdoc-card mb-3">
                                <form @submit.prevent="submitSammelzahlung">
                                    <h6>Sammelzahlung (Kasse)</h6>
                                    <div class="row g-3">
                                        <div class="col-12">
                                            <select class="form-select" v-model="sammelzahlungForm.auswahl" @change="onSammelzahlungAuswahlChange">
                                                <option value="bes">alle unbezahlten Behandlungen aller Tiere des Besitzers ({{ sammelzahlungSumme.toFixed(2) }} €)</option>
                                                <option value="pat" :disabled="!patientId">alle unbezahlten Behandlungen des aktuellen Patienten ({{ sammelzahlungForm.summen.pat_sum.toFixed(2) }} €)</option>
                                                <option value="beh" :disabled="!selectedBehandlung">die aktuelle Behandlung ({{ sammelzahlungForm.summen.beh_sum.toFixed(2) }} €)</option>
                                            </select>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Datum</label>
                                            <input type="date" class="form-control" v-model="sammelzahlungForm.datum">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Zahlweise</label>
                                            <select class="form-select" v-model="sammelzahlungForm.typ">
                                                <option v-for="z in zahlweiseListe" :key="z.kurz" :value="z.kurz">{{ z.bezeichnung }}</option>
                                            </select>
                                        </div>
                                        <div class="col-md-4 d-flex flex-column justify-content-end">
                                            <div class="form-check">
                                                <input type="checkbox" class="form-check-input" id="sammelzahlungQuittung" v-model="sammelzahlungForm.quittung">
                                                <label class="form-check-label" for="sammelzahlungQuittung">Quittung drucken</label>
                                            </div>
                                            <div class="form-check">
                                                <input type="checkbox" class="form-check-input" id="sammelzahlungTseIgnorieren" v-model="sammelzahlungForm.tse_ignorieren">
                                                <label class="form-check-label" for="sammelzahlungTseIgnorieren" title="Zahlung auch buchen, wenn die TSE-Anbindung gerade nicht erreichbar ist">Trotz TSE-Fehler buchen</label>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Summe</label>
                                            <input type="text" class="form-control" readonly :value="sammelzahlungSumme.toFixed(2) + ' €'">
                                        </div>
                                        <template v-if="sammelzahlungForm.typ === 'B'">
                                            <div class="col-md-3">
                                                <label class="form-label">Gegeben</label>
                                                <input type="number" step="0.01" class="form-control" v-model.number="sammelzahlungForm.gegeben">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label">Zurück</label>
                                                <input type="text" class="form-control" readonly :value="sammelzahlungZurueck.toFixed(2) + ' €'">
                                            </div>
                                        </template>
                                        <div class="col-md-3" v-else>
                                            <label class="form-label">Transaktion-ID</label>
                                            <input type="text" class="form-control" v-model="sammelzahlungForm.trans">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">Bemerkung</label>
                                            <input type="text" class="form-control" v-model="sammelzahlungForm.bemerkung">
                                        </div>
                                    </div>
                                    <div v-if="sammelzahlungForm.error" class="alert alert-danger mt-3 mb-0 py-2 small">{{ sammelzahlungForm.error }}</div>
                                    <div class="d-flex gap-2 pt-3">
                                        <button type="submit" class="btn btn-primary btn-sm" :disabled="saving">
                                            <span v-if="saving"><span class="loading-spinner me-2"></span>Wird gebucht...</span>
                                            <span v-else>Bezahlen</span>
                                        </button>
                                        <button type="button" class="btn btn-secondary btn-sm" @click="sammelzahlungForm = null">Abbrechen</button>
                                    </div>
                                </form>
                            </div>
