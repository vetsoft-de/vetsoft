<?php if (!defined('STAMM26_SEITE')) { http_response_code(404); exit; } /* Sidebar mit der Eintragsliste - Teil des Vue-Templates von ../stamm.php */ ?>
                <!-- Sidebar: Liste -->
                <div class="col-lg-3">
                    <div v-if="hasGOT" class="mb-3 p-3 bg-light rounded">
                        <label class="form-check-label d-flex align-items-center gap-2">
                            <input type="checkbox" class="form-check-input m-0" v-model="sortByGOT">
                            Nach GOT sortieren
                        </label>
                    </div>

                    <div v-if="hasGruppe && groups.length > 0" class="mb-3 p-3 bg-light rounded">
                        <label class="form-label mb-2" style="font-size: 0.875rem; font-weight: 600;">Gruppe</label>
                        <select class="form-select form-select-sm" v-model="selectedGruppe">
                            <option value="">Alle</option>
                            <option v-for="g in groups" :key="g" :value="g">{{ g }}</option>
                        </select>
                    </div>

                    <app-loading v-if="loading"></app-loading>

                    <div v-else-if="filtered.length === 0" class="empty-state">
                        <i class="bi bi-inbox"></i>
                        <p>Keine Einträge gefunden</p>
                    </div>

                    <div v-else class="sidebar-list list-group">
                        <div
                            v-for="item in filtered"
                            :key="item.id"
                            class="list-group-item d-flex gap-2 align-items-start"
                            :class="{ active: !batchMode && selected?.id === item.id && !selected?.__nichtZugeordnet, 'bg-warning-subtle': batchMode && selectedIds.includes(item.id) }"
                        >
                            <input v-if="batchMode" type="checkbox" class="form-check-input mt-1" :checked="selectedIds.includes(item.id)" @change="toggleSelected(item.id)">
                            <div @click="selectItem(item)" class="flex-grow-1" style="cursor: pointer;">
                                <div class="fw-500">{{ item.bezeichnung }}</div>
                                <small v-if="item.kurz" class="text-muted d-block">{{ item.kurz }}</small>
                                <small v-if="hasPreis" class="text-success">€ {{ Number(item.preis || 0).toFixed(2) }}</small>
                                <small v-if="hasGOT && item.got" class="text-primary d-block">GOT: {{ item.got }}</small>
                                <small v-if="hasGruppe && item.gruppe" class="text-info d-block">{{ item.gruppe }}</small>
                                <small v-if="isMedikament && kindTreffer(item)" class="text-primary d-block">Treffer: {{ kindTreffer(item) }}</small>
                            </div>
                        </div>
                        <!-- Bewusst ans Ende der Liste (nicht an den Anfang) -
                             ein Aufraeum-Sonderfall fuer Altdaten, keine
                             Alltagsnavigation, soll nicht vor den echten
                             Praeparaten ins Auge fallen. -->
                        <div
                            v-if="isMedikament && nichtZugeordnet.length > 0"
                            class="list-group-item d-flex gap-2 align-items-start"
                            :class="{ active: selected?.__nichtZugeordnet }"
                            style="cursor: pointer;"
                            @click="waehleNichtZugeordnet"
                        >
                            <div class="flex-grow-1">
                                <div class="fw-500"><i class="bi bi-question-diamond"></i> Nicht zugeordnet</div>
                                <small class="text-muted d-block">{{ nichtZugeordnet.length }} Abgabeeinheit(en) ohne Präparat</small>
                            </div>
                        </div>
                    </div>

                    <div v-if="batchMode && filtered.length > 0" class="mt-3">
                        <button class="btn btn-sm btn-outline-primary w-100" @click="selectAll">
                            <i class="bi bi-check2-all"></i> Alle auswählen
                        </button>
                    </div>
                </div>
