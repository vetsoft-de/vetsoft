<?php
/*
 *      standardbehandlung.php
 *      Standardbehandlungen-Verwaltung (Kopf + Positionen)
 *      mit Vue.js & Bootstrap 5. Neben, nicht anstelle von
 *      stamm/standard.php (klassisch bleibt unveraendert). Das Einfuegen
 *      einer Standardbehandlung IN eine Behandlung passiert bereits in der
 *      Karteikarte - diese Seite ist nur die Stammdaten-Pflege.
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";
include_once "standardbehandlung-config.php";

$db = new vs_db();
$db->connect();
office_login($db);
$db->close();

$fields = standard_fields();
$katalog = standard_katalog_tabellen();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Standardbehandlungen - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
</head>
<body>
    <?php
    echo '<div class="container border-1 bg-secondary bg-opacity-50">';
    include "../vs_office_inc/bs_navbar.php";
    echo '</div>';
    ?>
    <div id="app">
        <nav class="navbar navbar-expand-lg navbar-light bg-light border-bottom">
            <div class="container-fluid">
                <h1 class="navbar-brand mb-0">
                    <i class="bi bi-clipboard2-plus"></i> Standardbehandlungen
                    <a href="../hilfe/handbuch.html#standardbehandlungen" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="row g-4">
                <div class="col-lg-3">
                    <div class="search-box mb-2">
                        <i class="bi bi-search"></i>
                        <input type="text" class="form-control" placeholder="Suchen (Bezeichnung, Kürzel)..." v-model="searchQuery">
                    </div>
                    <button v-if="perms.can_insert" class="btn btn-sm btn-primary w-100 mb-2" @click="newItem">
                        <i class="bi bi-plus-circle"></i> Neue Standardbehandlung
                    </button>

                    <app-loading v-if="loading"></app-loading>
                    <div v-else-if="filtered.length === 0" class="empty-state">
                        <i class="bi bi-inbox"></i>
                        <p>Keine Standardbehandlungen gefunden</p>
                    </div>
                    <div v-else class="sidebar-list list-group">
                        <div v-for="s in filtered" :key="s.id" class="list-group-item"
                             :class="{ active: selected && selected.id === s.id }" @click="loadItem(s.id)">
                            <div class="fw-500">{{ s.bezeichnung }}</div>
                            <small class="text-muted d-block">{{ s.kurz }} · {{ s.anzahl }} Position(en)</small>
                        </div>
                    </div>
                </div>

                <div class="col-lg-9">
                    <div v-if="!selected" class="empty-state form-card">
                        <i class="bi bi-clipboard2-plus"></i>
                        <p>Standardbehandlung auswählen, oder eine neue anlegen</p>
                    </div>

                    <div v-else class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3>
                                <span v-if="selected.id">{{ selected.bezeichnung || '(ohne Bezeichnung)' }}</span>
                                <span v-else>Neue Standardbehandlung</span>
                            </h3>
                            <button v-if="selected.id && perms.can_delete" class="btn btn-sm btn-outline-danger" @click="deleteItem">
                                <i class="bi bi-trash2"></i> Löschen
                            </button>
                        </div>

                        <form @submit.prevent="saveItem">
                            <div class="row g-3">
                                <div v-for="(def, name) in fields" :key="name" :class="def.type === 'longtext' ? 'col-12' : 'col-md-4'">
                                    <div v-if="def.type === 'bool'" class="form-check mt-4">
                                        <input type="checkbox" class="form-check-input" :id="'f_' + name" v-model="selected[name]">
                                        <label class="form-check-label" :for="'f_' + name">{{ def.label }}</label>
                                    </div>
                                    <template v-else>
                                        <label class="form-label">{{ def.label }}<span v-if="def.required"> *</span></label>
                                        <textarea v-if="def.type === 'longtext'" class="form-control" rows="3" v-model="selected[name]"></textarea>
                                        <select v-else-if="def.type === 'select'" class="form-select" v-model="selected[name]">
                                            <option v-for="(label, val) in def.options" :key="val" :value="val">{{ label }}</option>
                                        </select>
                                        <input v-else-if="def.type === 'float'" type="number" step="0.01" class="form-control" v-model.number="selected[name]">
                                        <input v-else-if="def.type === 'int'" type="number" step="1" class="form-control" v-model.number="selected[name]">
                                        <input v-else type="text" class="form-control" v-model="selected[name]" :maxlength="def.maxlength" :required="def.required">
                                    </template>
                                </div>
                            </div>

                            <div class="d-flex gap-2 pt-4">
                                <button type="submit" class="btn btn-primary" :disabled="saving">
                                    <span v-if="saving"><span class="loading-spinner me-2"></span>Wird gespeichert...</span>
                                    <span v-else><i class="bi bi-check-lg"></i> {{ selected.id ? 'Änderungen speichern' : 'Erstellen' }}</span>
                                </button>
                                <button type="button" class="btn btn-secondary" @click="cancelEdit">Abbrechen</button>
                            </div>
                        </form>

                        <div v-if="selected.id" class="mt-4">
                            <hr>
                            <h5>Positionen</h5>

                            <table v-if="positionen.length" class="table table-sm table-hover align-middle mb-3">
                                <thead>
                                    <tr>
                                        <th>Typ</th>
                                        <th>Bezeichnung</th>
                                        <th class="text-end">Menge</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="p in positionen" :key="p.id">
                                        <td><span class="badge bg-secondary">{{ p.typ_label }}</span></td>
                                        <td>{{ p.bezeichnung }} <small v-if="p.tp" class="text-muted">(Teilabgabe)</small></td>
                                        <td class="text-end">{{ p.menge }}</td>
                                        <td class="text-end">
                                            <button v-if="perms.can_edit" class="btn btn-sm btn-outline-danger" @click="deletePosition(p.id)">
                                                <i class="bi bi-trash2"></i>
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                            <p v-else class="text-muted">Noch keine Positionen.</p>

                            <div v-if="perms.can_edit" class="row g-3 align-items-end border rounded p-3 bg-light">
                                <div class="col-md-3">
                                    <label class="form-label">Kategorie</label>
                                    <select class="form-select" v-model="posKategorie" @change="onKategorieChange">
                                        <option v-for="(k, key) in katalog" :key="key" :value="key">{{ k.label }}</option>
                                    </select>
                                </div>
                                <div class="col-md-4 position-relative">
                                    <label class="form-label">Artikel suchen</label>
                                    <input type="text" class="form-control" v-model="posSuche" @input="onSucheInput" placeholder="mind. 2 Zeichen...">
                                    <div v-if="posTreffer.length" class="list-group position-absolute w-100" style="z-index: 10; max-height: 220px; overflow-y: auto;">
                                        <button v-for="t in posTreffer" :key="t.id" type="button" class="list-group-item list-group-item-action"
                                                @click="waehleTreffer(t)">
                                            {{ t.bezeichnung }}
                                        </button>
                                    </div>
                                    <small v-if="posGewaehlt" class="text-success"><i class="bi bi-check-circle"></i> {{ posGewaehlt.bezeichnung }}</small>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">Menge</label>
                                    <input type="number" step="0.01" class="form-control" v-model.number="posMenge">
                                </div>
                                <div class="col-md-2" v-if="katalog[posKategorie] && katalog[posKategorie].tp">
                                    <div class="form-check mt-4">
                                        <input type="checkbox" class="form-check-input" id="pos_tp" v-model="posTp">
                                        <label class="form-check-label" for="pos_tp">Teilabgabe</label>
                                    </div>
                                </div>
                                <div class="col-md-1">
                                    <button type="button" class="btn btn-primary w-100" :disabled="!posGewaehlt || posAdding" @click="addPosition">
                                        <i class="bi bi-plus-lg"></i>
                                    </button>
                                </div>
                            </div>

                            <div v-if="perms.can_edit" class="mt-3">
                                <label class="form-label">
                                    Kürzel-Schnelleingabe
                                    <small class="text-muted">(z.B. "M2Amoxi" = 2x Medikament Kürzel "Amoxi" - mit Pfeiltasten wählen, Enter bestätigt)</small>
                                </label>
                                <div class="position-relative" style="max-width: 500px;">
                                    <input type="text" class="form-control" v-model="kurzEingabe" @input="onKurzInput" @keydown="onKurzKeydown" placeholder="z.B. M2Amoxi">
                                    <div v-if="kurzTreffer.length" class="list-group position-absolute w-100" style="z-index: 10; max-height: 240px; overflow-y: auto;">
                                        <button v-for="(t, i) in kurzTreffer" :key="t.item_id + '_' + t.tp" type="button" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center"
                                                :class="{ active: i === kurzHighlight }" @click="pickKurzTreffer(t)" @mouseenter="kurzHighlight = i">
                                            <span>
                                                <span class="badge bg-secondary me-1">{{ kurzMeta.typ_label }}</span>
                                                {{ t.bezeichnung }}
                                                <small v-if="t.tp" :class="i === kurzHighlight ? '' : 'text-muted'">(Teilabgabe)</small>
                                            </span>
                                            <small :class="i === kurzHighlight ? '' : 'text-muted'">{{ kurzMeta.menge }}x · {{ t.kurz }}</small>
                                        </button>
                                    </div>
                                    <small v-else-if="kurzEingabe.trim() && kurzMeta && kurzMeta.typ" class="text-muted">Keine Treffer für "{{ kurzMeta.typ_label }}" mit diesem Kürzel.</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="../node_modules/vue/dist/vue.global.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../vs_office_inc/app.js?v=<?php echo $vs_app26_js_version; ?>"></script>
    <script>
        const { createApp } = Vue;
        const FIELDS = <?php echo json_encode($fields, JSON_UNESCAPED_UNICODE); ?>;
        const KATALOG = <?php echo json_encode($katalog, JSON_UNESCAPED_UNICODE); ?>;
        const PERMS = {
            can_insert: <?php echo json_encode($can_insert === '1'); ?>,
            can_edit: <?php echo json_encode($can_edit === '1'); ?>,
            can_delete: <?php echo json_encode($can_delete === '1'); ?>,
        };

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    fields: FIELDS,
                    katalog: KATALOG,
                    perms: PERMS,
                    list: [],
                    selected: null,
                    positionen: [],
                    searchQuery: '',
                    loading: false,
                    saving: false,
                    message: null,
                    posKategorie: Object.keys(KATALOG)[0],
                    posSuche: '',
                    posTreffer: [],
                    posGewaehlt: null,
                    posMenge: 1,
                    posTp: false,
                    posAdding: false,
                    kurzEingabe: '',
                    kurzTreffer: [],
                    kurzHighlight: -1,
                    kurzMeta: null,
                    kurzSearchTimer: null,
                    sucheTimer: null,
                };
            },
            computed: {
                filtered() {
                    const q = this.searchQuery.trim().toLowerCase();
                    if (!q) return this.list;
                    return this.list.filter(s =>
                        (s.bezeichnung && s.bezeichnung.toLowerCase().includes(q)) ||
                        (s.kurz && s.kurz.toLowerCase().includes(q))
                    );
                }
            },
            methods: {
                async loadList() {
                    this.loading = true;
                    try {
                        const res = await this.apiFetch('./standardbehandlung-api.php?action=standard/list');
                        this.list = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                async loadItem(id) {
                    try {
                        const res = await this.apiFetch(`./standardbehandlung-api.php?action=standard/get/${id}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.selected = data.item;
                        this.positionen = data.positionen;
                        this.resetPositionForm();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                newItem() {
                    const blank = { id: null };
                    for (const [name, def] of Object.entries(this.fields)) {
                        if (def.type === 'bool') blank[name] = false;
                        else if (def.type === 'float' || def.type === 'int') blank[name] = 0;
                        else if (def.type === 'select') blank[name] = def.default ?? '';
                        else blank[name] = '';
                    }
                    this.selected = blank;
                    this.positionen = [];
                    this.resetPositionForm();
                },
                async saveItem() {
                    const missing = Object.entries(this.fields).some(
                        ([name, def]) => def.required && !String(this.selected[name] || '').trim()
                    );
                    if (missing) {
                        this.showMessage('Bitte alle Pflichtfelder ausfüllen', 'warning');
                        return;
                    }
                    this.saving = true;
                    try {
                        const isNew = !this.selected.id;
                        const url = isNew
                            ? './standardbehandlung-api.php?action=standard/create'
                            : `./standardbehandlung-api.php?action=standard/update/${this.selected.id}`;
                        const res = await this.apiFetch(url, {
                            method: isNew ? 'POST' : 'PUT',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(this.selected)
                        });
                        const result = await res.json();
                        if (!res.ok) throw new Error(result.error || 'Fehler beim Speichern');
                        await this.loadList();
                        if (isNew) {
                            this.showMessage('Standardbehandlung angelegt', 'success');
                            await this.loadItem(result.id);
                        } else {
                            this.showMessage('Änderungen gespeichert', 'success');
                            await this.loadItem(this.selected.id);
                        }
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                cancelEdit() {
                    this.selected = null;
                    this.positionen = [];
                },
                async deleteItem() {
                    if (!await this.confirmText(`"${this.selected.bezeichnung}" wirklich löschen?`, 'Löschen')) return;
                    try {
                        const res = await this.apiFetch(`./standardbehandlung-api.php?action=standard/delete/${this.selected.id}`, { method: 'DELETE' });
                        const result = await res.json();
                        if (!res.ok) throw new Error(result.error || 'Fehler beim Löschen');
                        this.showMessage('Standardbehandlung gelöscht', 'success');
                        this.cancelEdit();
                        await this.loadList();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                resetPositionForm() {
                    this.posSuche = '';
                    this.posTreffer = [];
                    this.posGewaehlt = null;
                    this.posMenge = 1;
                    this.posTp = false;
                    this.kurzEingabe = '';
                    this.kurzTreffer = [];
                    this.kurzHighlight = -1;
                    this.kurzMeta = null;
                },
                onKategorieChange() {
                    this.posSuche = '';
                    this.posTreffer = [];
                    this.posGewaehlt = null;
                    this.posTp = false;
                },
                onSucheInput() {
                    this.posGewaehlt = null;
                    clearTimeout(this.sucheTimer);
                    if (this.posSuche.trim().length < 2) {
                        this.posTreffer = [];
                        return;
                    }
                    this.sucheTimer = setTimeout(async () => {
                        try {
                            const res = await this.apiFetch(`./standardbehandlung-api.php?action=katalog/search&kategorie=${this.posKategorie}&q=${encodeURIComponent(this.posSuche.trim())}`);
                            this.posTreffer = await res.json();
                        } catch (error) {
                            this.showMessage(error.message, 'danger');
                        }
                    }, 300);
                },
                waehleTreffer(t) {
                    this.posGewaehlt = t;
                    this.posSuche = t.bezeichnung;
                    this.posTreffer = [];
                },
                async addPosition() {
                    if (!this.posGewaehlt) return;
                    this.posAdding = true;
                    try {
                        const res = await this.apiFetch('./standardbehandlung-api.php?action=stapos/create', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({
                                standard_id: this.selected.id, kategorie: this.posKategorie,
                                item_id: this.posGewaehlt.id, menge: this.posMenge, tp: this.posTp,
                            })
                        });
                        const result = await res.json();
                        if (!res.ok) throw new Error(result.error || 'Fehler beim Hinzufügen');
                        this.positionen.push(result);
                        this.resetPositionForm();
                        await this.loadList();
                        this.showMessage('Position hinzugefügt', 'success');
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.posAdding = false;
                    }
                },
                // Live-Vorschlagsliste zur Kuerzel-Schnelleingabe (debounced
                // AJAX gegen stapos/kurz_search), analog zu doBesitzerSearch()
                // in wartezimmer.php.
                onKurzInput() {
                    clearTimeout(this.kurzSearchTimer);
                    this.kurzSearchTimer = setTimeout(() => this.doKurzSearch(), 250);
                },
                async doKurzSearch() {
                    const q = this.kurzEingabe.trim();
                    if (!q) { this.kurzTreffer = []; this.kurzHighlight = -1; this.kurzMeta = null; return; }
                    try {
                        const res = await this.apiFetch(`./standardbehandlung-api.php?action=stapos/kurz_search&q=${encodeURIComponent(q)}`);
                        const data = await res.json();
                        this.kurzMeta = data.typ ? data : null;
                        this.kurzTreffer = data.treffer || [];
                        this.kurzHighlight = this.kurzTreffer.length > 0 ? 0 : -1;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                // Pfeil hoch/runter blaettert durch die Vorschlagsliste, Enter
                // uebernimmt den markierten Treffer - wie onBesitzerKeydown()
                // in wartezimmer.php (kk_search_edit_key() in
                // kartei_suchen.js).
                onKurzKeydown(e) {
                    if (e.key === 'Escape') {
                        this.kurzTreffer = [];
                        this.kurzHighlight = -1;
                        return;
                    }
                    if (this.kurzTreffer.length === 0) return;
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        this.kurzHighlight = Math.min(this.kurzHighlight + 1, this.kurzTreffer.length - 1);
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        this.kurzHighlight = Math.max(this.kurzHighlight - 1, 0);
                    } else if (e.key === 'Enter') {
                        e.preventDefault();
                        if (this.kurzHighlight >= 0) this.pickKurzTreffer(this.kurzTreffer[this.kurzHighlight]);
                    }
                },
                async pickKurzTreffer(t) {
                    if (!this.kurzMeta) return;
                    this.posAdding = true;
                    try {
                        const res = await this.apiFetch('./standardbehandlung-api.php?action=stapos/create', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({
                                standard_id: this.selected.id, kategorie: this.kurzMeta.kategorie,
                                item_id: t.item_id, menge: this.kurzMeta.menge, tp: t.tp,
                            })
                        });
                        const result = await res.json();
                        if (!res.ok) throw new Error(result.error || 'Fehler beim Hinzufügen');
                        this.positionen.push(result);
                        this.kurzEingabe = '';
                        this.kurzTreffer = [];
                        this.kurzHighlight = -1;
                        this.kurzMeta = null;
                        await this.loadList();
                        this.showMessage('Position hinzugefügt', 'success');
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.posAdding = false;
                    }
                },
                async deletePosition(id) {
                    if (!await this.confirmText('Diese Position wirklich entfernen?', 'Entfernen')) return;
                    try {
                        const res = await this.apiFetch(`./standardbehandlung-api.php?action=stapos/delete/${id}`, { method: 'DELETE' });
                        const result = await res.json();
                        if (!res.ok) throw new Error(result.error || 'Fehler beim Entfernen');
                        this.positionen = this.positionen.filter(p => p.id !== id);
                        await this.loadList();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                }
            },
            mounted() {
                this.loadList();
            }
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
