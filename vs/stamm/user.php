<?php
/*
 *      user.php
 *      Benutzerverwaltung (Vue3 + Bootstrap5, kein Build-Step).
 *      Neben, nicht anstelle von stamm/user.php (klassisch bleibt
 *      unveraendert). Zwei Ansichten je nach Rolle - siehe
 *      user-api.php fuer die serverseitige Durchsetzung dieser
 *      Trennung (nicht nur im Frontend versteckt):
 *      - Sysadmin: volle Benutzerliste + Rechteverwaltung.
 *      - Alle anderen: nur das eigene Profil (Entsprechung zu
 *        zeige_mich() in der Klassik).
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";
include_once "user-config.php";

$db = new vs_db();
$db->connect();
office_login($db);
$db->close();

$fields = user_fields();
$colors = user_chat_colors();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benutzerverwaltung - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <style>
        .perm-group { background: #f8f9fa; border-radius: 0.375rem; padding: 0.75rem 1rem; margin-bottom: 1rem; }
        .perm-group h6 { color: #495057; margin-bottom: 0.5rem; }
    </style>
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
                    <i class="bi bi-people"></i> Benutzerverwaltung
                    <a href="../hilfe/handbuch.html#benutzerverwaltung" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <!-- Self-Service: kein Sysadmin, nur das eigene Profil -->
            <template v-if="!perms.is_sysadmin">
                <div class="row justify-content-center">
                    <div class="col-lg-8">
                        <app-loading v-if="loading"></app-loading>
                        <div v-else-if="selected" class="form-card">
                            <h3 class="mb-3">Mein Profil</h3>
                            <form @submit.prevent="saveItem">
                                <div class="row g-3">
                                    <div class="col-md-3">
                                        <label class="form-label">Anrede</label>
                                        <select class="form-select" v-model="selected.anrede">
                                            <option value="">(keine Angabe)</option>
                                            <option value="Frau">Frau</option>
                                            <option value="Herr">Herr</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Name</label>
                                        <input type="text" class="form-control" v-model="selected.name" maxlength="30">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Vorname</label>
                                        <input type="text" class="form-control" v-model="selected.vorname" maxlength="30">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Chat-Farbe</label>
                                        <select class="form-select" v-model="selected.user_chat_color">
                                            <option v-for="(label, val) in colors" :key="val" :value="val">{{ label }}</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Adresse</label>
                                        <input type="text" class="form-control" v-model="selected.adresse" maxlength="30">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">PLZ</label>
                                        <input type="text" class="form-control" v-model="selected.plz" maxlength="5">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Wohnort</label>
                                        <input type="text" class="form-control" v-model="selected.ort" maxlength="30">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Krankenkasse</label>
                                        <input type="text" class="form-control" v-model="selected.krankenkasse" maxlength="30">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Vers.-Nr.</label>
                                        <input type="text" class="form-control" v-model="selected.versnummer" maxlength="30">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">Steuerklasse</label>
                                        <input type="text" class="form-control" v-model="selected.steuerklasse" maxlength="1">
                                    </div>
                                </div>

                                <div class="perm-group mt-4">
                                    <h6>Passwort ändern (optional - leer lassen für unverändert)</h6>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label">Neues Passwort</label>
                                            <input type="password" class="form-control" v-model="pw1" autocomplete="new-password">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Wiederholung</label>
                                            <input type="password" class="form-control" v-model="pw2" autocomplete="new-password">
                                        </div>
                                    </div>
                                </div>

                                <div class="d-flex gap-2 pt-2">
                                    <button type="submit" class="btn btn-primary" :disabled="saving">
                                        <span v-if="saving"><span class="loading-spinner me-2"></span>Wird gespeichert...</span>
                                        <span v-else><i class="bi bi-check-lg"></i> Änderungen speichern</span>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </template>

            <!-- Sysadmin: volle Liste + Rechteverwaltung -->
            <div v-else class="row g-4">
                <div class="col-lg-3">
                    <div class="search-box mb-2">
                        <i class="bi bi-search"></i>
                        <input type="text" class="form-control" placeholder="Suchen (Kürzel, Name)..." v-model="searchQuery">
                    </div>
                    <button class="btn btn-sm btn-primary w-100 mb-2" @click="newItem">
                        <i class="bi bi-plus-circle"></i> Neuer Benutzer
                    </button>

                    <app-loading v-if="loading"></app-loading>
                    <div v-else-if="filtered.length === 0" class="empty-state">
                        <i class="bi bi-inbox"></i>
                        <p>Keine Benutzer gefunden</p>
                    </div>
                    <div v-else class="sidebar-list list-group">
                        <div v-for="u in filtered" :key="u.id" class="list-group-item"
                             :class="{ active: selected && selected.id === u.id }" @click="loadItem(u.id)">
                            <div class="fw-500">
                                {{ u.kurz }} - {{ u.name }}, {{ u.vorname }}
                                <span v-if="u.is_sysadmin" class="badge bg-danger ms-1">Sysadmin</span>
                                <span v-if="!u.aktiv" class="badge bg-secondary ms-1">inaktiv</span>
                            </div>
                            <small class="text-muted d-block">{{ u.db_user }}</small>
                        </div>
                    </div>
                </div>

                <div class="col-lg-9">
                    <div v-if="!selected" class="empty-state form-card">
                        <i class="bi bi-person-badge"></i>
                        <p>Benutzer auswählen, oder einen neuen anlegen</p>
                    </div>

                    <div v-else class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3>
                                <span v-if="selected.id">{{ selected.kurz }} - {{ selected.name }}, {{ selected.vorname }}</span>
                                <span v-else>Neuer Benutzer</span>
                            </h3>
                            <button v-if="selected.id && selected.id !== perms.user_id" class="btn btn-sm btn-outline-danger" @click="deleteItem">
                                <i class="bi bi-trash2"></i> Löschen
                            </button>
                        </div>

                        <form @submit.prevent="saveItem">
                            <div class="row g-3">
                                <div class="col-md-2">
                                    <label class="form-label">Benutzername *</label>
                                    <input type="text" class="form-control" v-model="selected.db_user" maxlength="30" required>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">Kürzel *</label>
                                    <input type="text" class="form-control" v-model="selected.kurz" maxlength="2" required>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">Anrede</label>
                                    <select class="form-select" v-model="selected.anrede">
                                        <option value="">(keine Angabe)</option>
                                        <option value="Frau">Frau</option>
                                        <option value="Herr">Herr</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Name</label>
                                    <input type="text" class="form-control" v-model="selected.name" maxlength="30">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Vorname</label>
                                    <input type="text" class="form-control" v-model="selected.vorname" maxlength="30">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Adresse</label>
                                    <input type="text" class="form-control" v-model="selected.adresse" maxlength="30">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">PLZ</label>
                                    <input type="text" class="form-control" v-model="selected.plz" maxlength="5">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Wohnort</label>
                                    <input type="text" class="form-control" v-model="selected.ort" maxlength="30">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Krankenkasse</label>
                                    <input type="text" class="form-control" v-model="selected.krankenkasse" maxlength="30">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Vers.-Nr.</label>
                                    <input type="text" class="form-control" v-model="selected.versnummer" maxlength="30">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">Steuerklasse</label>
                                    <input type="text" class="form-control" v-model="selected.steuerklasse" maxlength="1">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Eintritt</label>
                                    <input type="date" class="form-control" v-model="selected.eintritt">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Austritt</label>
                                    <input type="date" class="form-control" v-model="selected.austritt">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Chat-Farbe</label>
                                    <select class="form-select" v-model="selected.user_chat_color">
                                        <option v-for="(label, val) in colors" :key="val" :value="val">{{ label }}</option>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Bemerkung</label>
                                    <textarea class="form-control" rows="2" v-model="selected.bemerkung"></textarea>
                                </div>
                            </div>

                            <div class="perm-group mt-4">
                                <h6>Passwort <span v-if="selected.id">(leer lassen für unverändert)</span></h6>
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <input type="password" class="form-control" v-model="pw1" autocomplete="new-password" placeholder="Neues Passwort">
                                    </div>
                                </div>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="perm-group h-100">
                                        <h6>Kasse</h6>
                                        <div class="row row-cols-2 g-2">
                                            <div class="form-check col" v-for="k in ['kk_beh_ins','kk_beh_del','kk_beh_edit','kk_pos_ins','kk_pos_del','kk_pos_edit','kk_bez_ins','kk_bez_del','kk_bez_edit','can_view_umsatz','can_view_abrechnung']" :key="k">
                                                <input class="form-check-input" type="checkbox" v-model="selected[k]" :id="'f_'+k">
                                                <label class="form-check-label" :for="'f_'+k">{{ fields[k].label }}</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="perm-group h-100">
                                        <h6>Stammdaten &amp; Sonstiges</h6>
                                        <div class="row row-cols-2 g-2">
                                            <div class="form-check col" v-for="k in ['can_insert','can_delete','can_edit','is_tierarzt','aktiv','is_sysadmin']" :key="k">
                                                <input class="form-check-input" type="checkbox" v-model="selected[k]" :id="'f_'+k"
                                                       :disabled="k === 'is_sysadmin' && selected.id === perms.user_id">
                                                <label class="form-check-label" :for="'f_'+k">{{ fields[k].label }}</label>
                                            </div>
                                        </div>
                                        <small v-if="selected.id === perms.user_id" class="text-muted d-block mt-2">
                                            Der eigene Sysadmin-Status kann hier nicht entzogen werden.
                                        </small>
                                    </div>
                                </div>
                            </div>

                            <div class="d-flex gap-2 pt-2">
                                <button type="submit" class="btn btn-primary" :disabled="saving">
                                    <span v-if="saving"><span class="loading-spinner me-2"></span>Wird gespeichert...</span>
                                    <span v-else><i class="bi bi-check-lg"></i> {{ selected.id ? 'Änderungen speichern' : 'Erstellen' }}</span>
                                </button>
                                <button type="button" class="btn btn-secondary" @click="cancelEdit">Abbrechen</button>
                            </div>
                        </form>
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
        const COLORS = <?php echo json_encode($colors, JSON_UNESCAPED_UNICODE); ?>;
        const PERMS = {
            is_sysadmin: <?php echo json_encode($is_sysadmin === '1'); ?>,
            user_id: <?php echo json_encode((int)$user_id); ?>,
        };

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    fields: FIELDS,
                    colors: COLORS,
                    perms: PERMS,
                    list: [],
                    selected: null,
                    pw1: '',
                    pw2: '',
                    searchQuery: '',
                    loading: false,
                    saving: false,
                    message: null,
                };
            },
            computed: {
                filtered() {
                    const q = this.searchQuery.trim().toLowerCase();
                    if (!q) return this.list;
                    return this.list.filter(u =>
                        (u.kurz && u.kurz.toLowerCase().includes(q)) ||
                        (u.name && u.name.toLowerCase().includes(q)) ||
                        (u.vorname && u.vorname.toLowerCase().includes(q)) ||
                        (u.db_user && u.db_user.toLowerCase().includes(q))
                    );
                }
            },
            methods: {
                async loadList() {
                    this.loading = true;
                    try {
                        const res = await this.apiFetch('./user-api.php?action=user/list');
                        this.list = await res.json();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                async loadItem(id) {
                    this.loading = true;
                    try {
                        const res = await this.apiFetch(`./user-api.php?action=user/get/${id}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.selected = data.item;
                        this.pw1 = '';
                        this.pw2 = '';
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                newItem() {
                    const blank = { id: null };
                    for (const [name, def] of Object.entries(this.fields)) {
                        blank[name] = def.type === 'bool' ? false : '';
                    }
                    blank.user_chat_color = 'black';
                    blank.aktiv = true;
                    this.selected = blank;
                    this.pw1 = '';
                    this.pw2 = '';
                },
                async saveItem() {
                    if (!this.perms.is_sysadmin) {
                        if (this.pw1 || this.pw2) {
                            if (this.pw1 !== this.pw2) {
                                this.showMessage('Die Passwörter stimmen nicht überein.', 'warning');
                                return;
                            }
                        }
                    } else {
                        if (!this.selected.db_user || !this.selected.kurz) {
                            this.showMessage('Bitte Benutzername und Kürzel ausfüllen', 'warning');
                            return;
                        }
                        if (!this.selected.id && !this.pw1) {
                            this.showMessage('Bitte ein Passwort für den neuen Benutzer vergeben', 'warning');
                            return;
                        }
                    }
                    this.saving = true;
                    try {
                        const isNew = !this.selected.id;
                        const payload = { ...this.selected };
                        if (this.pw1) payload.pw = this.pw1;
                        const url = isNew
                            ? './user-api.php?action=user/create'
                            : `./user-api.php?action=user/update/${this.selected.id}`;
                        const res = await this.apiFetch(url, {
                            method: isNew ? 'POST' : 'PUT',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(payload)
                        });
                        const result = await res.json();
                        if (!res.ok) throw new Error(result.error || 'Fehler beim Speichern');
                        this.pw1 = '';
                        this.pw2 = '';
                        if (this.perms.is_sysadmin) {
                            await this.loadList();
                            this.showMessage(isNew ? 'Benutzer angelegt' : 'Änderungen gespeichert', 'success');
                            await this.loadItem(result.id);
                        } else {
                            await this.loadItem(this.perms.user_id);
                            this.showMessage('Änderungen gespeichert', 'success');
                        }
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                cancelEdit() {
                    this.selected = null;
                },
                async deleteItem() {
                    if (!await this.confirmText(`Benutzer "${this.selected.kurz} - ${this.selected.name}" wirklich löschen?`, 'Löschen')) return;
                    try {
                        const res = await this.apiFetch(`./user-api.php?action=user/delete/${this.selected.id}`, { method: 'DELETE' });
                        const result = await res.json();
                        if (!res.ok) throw new Error(result.error || 'Fehler beim Löschen');
                        this.showMessage('Benutzer gelöscht', 'success');
                        this.cancelEdit();
                        await this.loadList();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                }
            },
            mounted() {
                if (this.perms.is_sysadmin) {
                    this.loadList();
                } else {
                    this.loadItem(this.perms.user_id);
                }
            }
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
