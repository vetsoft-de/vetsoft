<?php if (!defined('STAMM26_SEITE')) { http_response_code(404); exit; } /* Formular des gewaehlten Eintrags - Teil des Vue-Templates von ../stamm.php */ ?>
                        <form v-if="!selected.__nichtZugeordnet" @submit.prevent="saveItem">
                            <div class="row g-3">
                                <div v-for="(def, name) in currentFields" :key="name" :class="def.type === 'divider' ? 'col-12' : (def.type === 'longtext' ? 'col-12' : 'col-md-6')">
                                    <hr v-if="def.type === 'divider'" class="mt-1">
                                    <h6 v-if="def.type === 'divider'" class="text-muted">{{ def.label }}</h6>

                                    <template v-if="def.type !== 'divider'">
                                    <label class="form-label">
                                        {{ def.label }}<span v-if="def.required"> *</span><span
                                            v-if="def.ampreisv" title="Wert 0 wird beim Speichern automatisch nach AMPreisV berechnet"> &dagger;</span>
                                    </label>

                                    <textarea v-if="def.type === 'longtext'" class="form-control" rows="3" v-model="selected[name]"></textarea>

                                    <textarea v-else-if="def.type === 'richtext'" id="richtext-editor" class="form-control" rows="10" v-model="selected[name]"></textarea>

                                    <select v-else-if="def.type === 'select'" class="form-select" v-model="selected[name]">
                                        <option v-for="(label, val) in def.options" :key="val" :value="val">{{ label }}</option>
                                    </select>

                                    <div v-else-if="def.type === 'select_ref'" class="d-flex gap-2">
                                        <select class="form-select" v-model="selected[name]">
                                            <option :value="null">-</option>
                                            <option v-for="opt in (refOptions[def.refModule] || [])" :key="opt.id" :value="def.store === 'id' ? opt.id : opt[def.refField]">
                                                {{ opt[def.refField] }}
                                            </option>
                                        </select>
                                    </div>

                                    <input v-else-if="def.type === 'group'" type="text" class="form-control"
                                           v-model="selected[name]" :maxlength="def.maxlength" list="gruppe-vorschlaege">

                                    <input v-else-if="def.type === 'float'" type="number" step="0.01" class="form-control" v-model.number="selected[name]">

                                    <input v-else-if="def.type === 'int'" type="number" step="1" class="form-control" v-model.number="selected[name]">

                                    <input v-else type="text" class="form-control"
                                           v-model="selected[name]" :maxlength="def.maxlength" :required="def.required">
                                    </template>
                                </div>
                            </div>

                            <datalist id="gruppe-vorschlaege">
                                <option v-for="g in groups" :key="g" :value="g"></option>
                            </datalist>

                            <p v-if="hatAmpreisvFelder" class="text-primary small mt-3 mb-0">
                                <u>Hinweis:</u> Haben die mit <b>&dagger;</b> bezeichneten Felder den Wert 0,
                                werden sie laut AMPreisV berechnet.
                            </p>

                            <div class="d-flex gap-2 pt-4">
                                <button type="submit" class="btn btn-primary" :disabled="saving || !canSave">
                                    <span v-if="saving">
                                        <span class="loading-spinner me-2"></span>
                                        Wird gespeichert...
                                    </span>
                                    <span v-else>
                                        <i class="bi bi-check-lg"></i>
                                        {{ selected.id ? 'Änderungen speichern' : 'Erstellen' }}
                                    </span>
                                </button>
                                <button type="button" class="btn btn-secondary" @click="cancelEdit">
                                    Abbrechen
                                </button>
                            </div>
                        </form>
