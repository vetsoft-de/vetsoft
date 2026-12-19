<?php if (!defined('STAMM26_SEITE')) { http_response_code(404); exit; } /* Abgabeeinheiten im Medikamente-Tab - Teil des Vue-Templates von ../stamm.php */ ?>
                        <!-- Abgabeeinheiten: 1:n-Kindliste, nur im Medikamente-Tab.
                             Zeigt entweder die Abgabeeinheiten des gewaehlten
                             Praeparats, oder (Pseudo-Eintrag "Nicht zugeordnet")
                             die ~343 Abgabeeinheiten ohne Praeparat-Zuordnung -
                             siehe kinder()/nichtZugeordnet(). -->
                        <div v-if="isMedikament" class="mt-4">
                            <hr v-if="!selected.__nichtZugeordnet">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h5 class="mb-0">Abgabeeinheiten</h5>
                                <button v-if="!medForm && perms.can_insert" class="btn btn-sm btn-primary" @click="newMedikament">
                                    <i class="bi bi-plus-circle"></i> Neue Abgabeeinheit
                                </button>
                            </div>

                            <div v-if="medForm" class="form-card mb-3" style="background:#f8f9fa;">
                                <form @submit.prevent="saveMedikament">
                                    <!-- Praeparat-Zuordnung: nur im "Nicht zugeordnet"-Fall
                                         noetig (sonst ist med_typ_id implizit das
                                         gewaehlte Praeparat) - wiederverwendet den
                                         Typeahead, der vor dem Umbau im generischen
                                         Kopf-Formular sass. -->
                                    <div v-if="selected.__nichtZugeordnet" class="mb-3">
                                        <label class="form-label">Präparat *</label>
                                        <div class="d-flex gap-2">
                                            <div class="flex-grow-1 position-relative">
                                                <input type="text" class="form-control" v-model="praeparatSuche"
                                                       @input="praeparatSucheGeaendert" @focus="praeparatSucheGeaendert"
                                                       @keydown="praeparatSucheKeydown"
                                                       placeholder="Präparat suchen...">
                                                <div v-if="praeparatTreffer.length" class="list-group position-absolute w-100 shadow-sm"
                                                     style="z-index: 1000; max-height: 220px; overflow-y: auto;">
                                                    <button v-for="(opt, i) in praeparatTreffer" :key="opt.id" type="button"
                                                            class="list-group-item list-group-item-action py-1 small"
                                                            :class="{ active: i === praeparatSelectedIndex }"
                                                            @click="praeparatWaehlen(opt)">
                                                        {{ opt.bezeichnung }}
                                                    </button>
                                                </div>
                                            </div>
                                            <button type="button" class="btn btn-outline-secondary flex-shrink-0" title="Neues Präparat anlegen" @click="createMedTyp">
                                                <i class="bi bi-plus-lg"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="row g-3">
                                        <div v-for="(def, name) in abgabeFields" :key="name" :class="def.type === 'divider' ? 'col-12' : (def.type === 'longtext' ? 'col-12' : 'col-md-6')">
                                            <hr v-if="def.type === 'divider'" class="mt-1">
                                            <h6 v-if="def.type === 'divider'" class="text-muted">{{ def.label }}</h6>

                                            <template v-if="def.type !== 'divider'">
                                            <label class="form-label">
                                                {{ def.label }}<span v-if="def.required && !(!medForm.id && (name === 'bezeichnung' || name === 't_bezeichnung'))"> *</span><span
                                                    v-if="def.ampreisv" title="Wert 0 wird beim Speichern automatisch nach AMPreisV berechnet"> &dagger;</span>
                                            </label>

                                            <textarea v-if="def.type === 'longtext'" class="form-control" rows="3" v-model="medForm[name]"></textarea>

                                            <select v-else-if="def.type === 'select'" class="form-select" v-model="medForm[name]">
                                                <option v-for="(label, val) in def.options" :key="val" :value="val">{{ label }}</option>
                                            </select>

                                            <div v-else-if="def.type === 'select_ref'" class="d-flex gap-2">
                                                <select class="form-select" v-model="medForm[name]">
                                                    <option :value="null">-</option>
                                                    <option v-for="opt in (refOptions[def.refModule] || [])" :key="opt.id" :value="def.store === 'id' ? opt.id : opt[def.refField]">
                                                        {{ opt[def.refField] }}
                                                    </option>
                                                </select>
                                            </div>

                                            <input v-else-if="def.type === 'date'" type="date" class="form-control" v-model="medForm[name]">

                                            <input v-else-if="def.type === 'float'" type="number" step="0.01" class="form-control" v-model.number="medForm[name]">

                                            <input v-else-if="def.type === 'int'" type="number" step="1" class="form-control" v-model.number="medForm[name]">

                                            <input v-else type="text" class="form-control"
                                                   v-model="medForm[name]" :maxlength="def.maxlength"
                                                   :required="def.required && !(!medForm.id && (name === 'bezeichnung' || name === 't_bezeichnung'))"
                                                   :placeholder="!medForm.id && (name === 'bezeichnung' || name === 't_bezeichnung') ? 'leer lassen für automatische Bezeichnung' : ''">
                                            </template>
                                        </div>
                                    </div>

                                    <p v-if="abgabeHatAmpreisvFelder" class="text-primary small mt-3 mb-0">
                                        <u>Hinweis:</u> Haben die mit <b>&dagger;</b> bezeichneten Felder den Wert 0,
                                        werden sie laut AMPreisV berechnet.
                                    </p>

                                    <div class="d-flex gap-2 pt-3">
                                        <button type="submit" class="btn btn-primary btn-sm" :disabled="saving">
                                            <i class="bi bi-check-lg"></i> {{ medForm.id ? 'Änderungen speichern' : 'Erstellen' }}
                                        </button>
                                        <button type="button" class="btn btn-secondary btn-sm" @click="medForm = null">
                                            Abbrechen
                                        </button>
                                    </div>
                                </form>
                            </div>

                            <p v-if="!kinder.length" class="text-muted">
                                {{ selected.__nichtZugeordnet ? 'Keine nicht zugeordneten Abgabeeinheiten.' : 'Noch keine Abgabeeinheiten.' }}
                            </p>
                            <table v-else class="table table-sm align-middle">
                                <thead>
                                    <tr>
                                        <th>Bezeichnung</th>
                                        <th>Preis netto (€)</th>
                                        <th>EK (€)</th>
                                        <th>Verfügbar</th>
                                        <th title="Behandlungspositionen / Wareneingänge / Standardbehandlungen">Referenzen</th>
                                        <th>Zuletzt verwendet</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="k in kinder" :key="k.id">
                                        <td>{{ k.bezeichnung || ('(ohne Bezeichnung, ID ' + k.id + ')') }}</td>
                                        <td>{{ Number(k.preis || 0).toFixed(2) }}</td>
                                        <td>{{ Number(k.epreis || 0).toFixed(2) }}</td>
                                        <td>{{ k.verfuegbar === '1' ? 'ja' : 'nein' }}</td>
                                        <td>
                                            <span v-if="!medikamentReferenzen[k.id]" class="text-muted">…</span>
                                            <span v-else-if="referenzSumme(k.id) === 0" class="text-muted">keine</span>
                                            <template v-else>
                                                <span class="text-warning-emphasis" :title="'Behandlungspositionen: ' + medikamentReferenzen[k.id].vs_behposition + ', Wareneingänge: ' + medikamentReferenzen[k.id].vs_med_zugang + ', Standardbehandlungen: ' + medikamentReferenzen[k.id].vs_stapos">
                                                    <i class="bi bi-exclamation-triangle"></i>
                                                    {{ medikamentReferenzen[k.id].vs_behposition }} / {{ medikamentReferenzen[k.id].vs_med_zugang }} / {{ medikamentReferenzen[k.id].vs_stapos }}
                                                </span>
                                                <div v-if="medikamentReferenzen[k.id].beispiele.length" class="small mt-1">
                                                    <span class="text-muted">Beispiele:</span>
                                                    <a v-for="b in medikamentReferenzen[k.id].beispiele" :key="b.behandlung_id"
                                                       :href="'../kartei/karteikarte.php?patient_id=' + b.patient_id + '&behandlung_id=' + b.behandlung_id"
                                                       target="_blank" class="d-block"
                                                       :title="'Zur Behandlung springen'">
                                                        {{ b.datum }} – {{ b.patient_name || ('Patient ' + b.patient_id) }}
                                                    </a>
                                                </div>
                                            </template>
                                        </td>
                                        <td>
                                            <span v-if="!medikamentReferenzen[k.id]" class="text-muted">…</span>
                                            <span v-else-if="!medikamentReferenzen[k.id].letzte_verwendung" class="text-muted">nie</span>
                                            <span v-else :title="medikamentReferenzen[k.id].letzte_verwendung">
                                                {{ medikamentReferenzen[k.id].letzte_verwendung.split('.')[2] }}
                                            </span>
                                        </td>
                                        <td class="text-end">
                                            <button class="btn btn-sm btn-outline-secondary me-1" @click="editMedikament(k)" title="Bearbeiten">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <button v-if="perms.can_delete" class="btn btn-sm btn-outline-danger" @click="deleteMedikament(k)" title="Löschen">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
