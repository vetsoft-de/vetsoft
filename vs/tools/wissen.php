<?php
/*
 *      wissen.php
 *      Wissensdatenbank mit Vue.js & Bootstrap 5. Neben,
 *      nicht anstelle von tools/wissen.php (klassisch bleibt unveraendert).
 *
 *      Anders als das Original (zwei getrennte Modi "Verwaltung"/"Suchen")
 *      ist die Liste hier immer schon die Suche - siehe Kopfkommentar in
 *      wissen-api.php.
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";

$db = new vs_db();
$db->connect();
office_login($db, $can_insert, $can_edit, $can_delete);
$db->close();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wissensdatenbank - VS-Office</title>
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
                    <i class="bi bi-journal-text"></i> Wissensdatenbank
                    <a href="../hilfe/handbuch.html#wissen" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="search-box mb-2">
                        <i class="bi bi-search"></i>
                        <input type="text" class="form-control" placeholder="Suchen..." v-model="q" @input="onSearchInput">
                    </div>
                    <div class="d-flex flex-wrap gap-3 mb-2 small">
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="f_titel" v-model="felderTitel" @change="loadList">
                            <label class="form-check-label" for="f_titel">im Titel</label>
                        </div>
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="f_keywords" v-model="felderKeywords" @change="loadList">
                            <label class="form-check-label" for="f_keywords">in den Keywords</label>
                        </div>
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="f_inhalt" v-model="felderInhalt" @change="loadList">
                            <label class="form-check-label" for="f_inhalt">im Inhalt</label>
                        </div>
                    </div>
                    <input type="text" class="form-control mb-2" placeholder="Tierart (optional)" v-model="spezies" @input="onSearchInput">

                    <button v-if="perms.can_insert" class="btn btn-sm btn-primary w-100 mb-2" @click="newItem">
                        <i class="bi bi-plus-circle"></i> Neues Thema
                    </button>

                    <app-loading v-if="loading"></app-loading>
                    <div v-else-if="list.length === 0" class="empty-state">
                        <i class="bi bi-inbox"></i>
                        <p>Keine Themen gefunden</p>
                    </div>
                    <div v-else class="sidebar-list list-group">
                        <div v-for="w in list" :key="w.id" class="list-group-item" style="cursor:pointer"
                             :class="{ active: selected && selected.id === w.id }" @click="loadItem(w.id)">
                            <div class="fw-500">{{ w.caption }}</div>
                            <small class="text-muted d-block" v-if="w.quelle || w.ausgabe">{{ w.quelle }}<span v-if="w.quelle && w.ausgabe"> · </span>{{ w.ausgabe }}</small>
                            <small class="text-info d-block" v-if="w.spezies">{{ w.spezies }}</small>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div v-if="!selected" class="empty-state form-card">
                        <i class="bi bi-journal-text"></i>
                        <p>Thema links auswählen oder ein neues anlegen</p>
                    </div>

                    <div v-else class="form-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3>{{ selected.id ? selected.caption : 'Neues Thema' }}</h3>
                            <div class="d-flex gap-2">
                                <div v-if="selected.id" class="btn-group btn-group-sm">
                                    <button type="button" class="btn" :class="mode === 'ansehen' ? 'btn-primary' : 'btn-outline-primary'" @click="mode = 'ansehen'">Ansehen</button>
                                    <button v-if="perms.can_edit" type="button" class="btn" :class="mode === 'bearbeiten' ? 'btn-primary' : 'btn-outline-primary'" @click="mode = 'bearbeiten'">Bearbeiten</button>
                                </div>
                                <button v-if="selected.id && perms.can_delete" class="btn btn-sm btn-outline-danger" @click="deleteItem">
                                    <i class="bi bi-trash"></i> Löschen
                                </button>
                            </div>
                        </div>

                        <div v-if="selected.id && mode === 'ansehen'">
                            <div class="mb-2 text-muted small">
                                <span v-if="selected.quelle">{{ selected.quelle }}</span>
                                <span v-if="selected.ausgabe"> · {{ selected.ausgabe }}</span>
                                <span v-if="selected.spezies"> · {{ selected.spezies }}</span>
                            </div>
                            <div v-html="selected.resolved_inhalt"></div>
                        </div>

                        <form v-else @submit.prevent="saveItem">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Thema *</label>
                                    <input type="text" class="form-control" v-model="selected.caption" maxlength="80" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Quelle</label>
                                    <input type="text" class="form-control" v-model="selected.quelle" maxlength="80">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Ausgabe</label>
                                    <input type="text" class="form-control" v-model="selected.ausgabe" maxlength="50">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Tierart</label>
                                    <input type="text" class="form-control" v-model="selected.spezies" maxlength="80">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Keywords</label>
                                    <input type="text" class="form-control" v-model="selected.keywords" maxlength="255">
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Inhalt</label>
                                    <textarea id="richtext-editor" class="form-control" rows="10" v-model="selected.inhalt"></textarea>
                                </div>
                            </div>
                            <div class="d-flex gap-2 pt-3">
                                <button type="submit" class="btn btn-primary" :disabled="saving">
                                    <span v-if="saving"><span class="loading-spinner me-2"></span>Wird gespeichert...</span>
                                    <span v-else><i class="bi bi-check-lg"></i> {{ selected.id ? 'Änderungen speichern' : 'Erstellen' }}</span>
                                </button>
                                <button type="button" class="btn btn-secondary" @click="selected = null">Abbrechen</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="../node_modules/vue/dist/vue.global.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../vs_lib/tinymce/js/tinymce/tinymce.min.js"></script>
    <script src="../vs_office_inc/app.js?v=<?php echo $vs_app26_js_version; ?>"></script>
    <script>
        const { createApp } = Vue;
        const PERMS = {
            can_insert: <?php echo json_encode($can_insert === '1'); ?>,
            can_edit: <?php echo json_encode($can_edit === '1'); ?>,
            can_delete: <?php echo json_encode($can_delete === '1'); ?>,
        };

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    perms: PERMS,
                    list: [],
                    selected: null,
                    mode: 'ansehen',
                    q: '',
                    spezies: '',
                    felderTitel: true,
                    felderKeywords: true,
                    felderInhalt: false,
                    searchTimer: null,
                    loading: false,
                    saving: false,
                    message: null,
                };
            },
            methods: {
                onSearchInput() {
                    clearTimeout(this.searchTimer);
                    this.searchTimer = setTimeout(() => this.loadList(), 300);
                },
                async loadList() {
                    this.loading = true;
                    try {
                        const felder = [];
                        if (this.felderTitel) felder.push('titel');
                        if (this.felderKeywords) felder.push('keywords');
                        if (this.felderInhalt) felder.push('inhalt');
                        const params = new URLSearchParams({ q: this.q, spezies: this.spezies, felder: felder.join(',') });
                        const res = await this.apiFetch(`./wissen-api.php?action=wissen/list&${params}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.list = data;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                async loadItem(id) {
                    try {
                        const res = await this.apiFetch(`./wissen-api.php?action=wissen/get/${id}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.selected = data;
                        this.mode = 'ansehen';
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                newItem() {
                    this.selected = { id: null, caption: '', quelle: '', ausgabe: '', spezies: '', keywords: '', inhalt: '', resolved_inhalt: '' };
                    this.mode = 'bearbeiten';
                },
                async saveItem() {
                    this.saving = true;
                    try {
                        const isNew = !this.selected.id;
                        const url = isNew ? './wissen-api.php?action=wissen/create' : `./wissen-api.php?action=wissen/update/${this.selected.id}`;
                        const res = await this.apiFetch(url, {
                            method: isNew ? 'POST' : 'PUT',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(this.selected),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Speichern');
                        this.showMessage(isNew ? 'Thema angelegt' : 'Änderungen gespeichert', 'success');
                        await this.loadList();
                        await this.loadItem(data.id);
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                async deleteItem() {
                    if (!await this.confirmText(`"${this.selected.caption}" wirklich löschen?`, 'Löschen')) return;
                    try {
                        const res = await this.apiFetch(`./wissen-api.php?action=wissen/delete/${this.selected.id}`, { method: 'DELETE' });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Löschen');
                        this.showMessage('Thema gelöscht', 'success');
                        this.selected = null;
                        await this.loadList();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                initRichtext() {
                    if (typeof tinymce === 'undefined') return;
                    tinymce.init({
                        selector: '#richtext-editor',
                        plugins: ['advlist autolink lists link image charmap preview anchor', 'searchreplace visualblocks code fullscreen', 'insertdatetime media table paste'],
                        language: 'de',
                        height: 320,
                        toolbar: 'undo redo | styleselect | bold italic | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | link image',
                        setup: (editor) => {
                            editor.on('change keyup', () => { this.selected.inhalt = editor.getContent(); });
                        }
                    });
                },
                teardownRichtext() {
                    if (typeof tinymce === 'undefined') return;
                    const inst = tinymce.get('richtext-editor');
                    if (inst) inst.remove();
                }
            },
            watch: {
                mode(newVal) {
                    this.teardownRichtext();
                    if (newVal === 'bearbeiten') {
                        this.$nextTick(() => this.initRichtext());
                    }
                },
                selected(newVal, oldVal) {
                    if (!newVal) this.teardownRichtext();
                    // Neuanlage startet direkt im Bearbeiten-Modus (siehe newItem()) -
                    // der Editor muss dafuer auch beim allerersten Setzen von
                    // "selected" aufgebaut werden, nicht nur beim mode-Wechsel.
                    if (newVal && this.mode === 'bearbeiten' && (!oldVal || !oldVal.id)) {
                        this.$nextTick(() => this.initRichtext());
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
