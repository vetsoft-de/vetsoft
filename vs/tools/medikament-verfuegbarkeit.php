<?php
/*
 *      medikament-verfuegbarkeit.php
 *      Seitenweise Verwaltung des Verfuegbarkeitswertes aller
 *      Medikamenten-Abgabeeinheiten.
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";

$db = new vs_db();
$db->connect();
office_login($db);
$db->close();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verfügbarkeit Abgabeeinheiten - VS-Office</title>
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
                    <i class="bi bi-capsule"></i> Verfügbarkeit der Abgabeeinheiten
                    <a href="../hilfe/handbuch.html#medikament-verfuegbarkeit" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <app-alert :message="message" @close="message = null"></app-alert>

            <div class="form-card mb-3">
                <div class="row g-3 align-items-end">
                    <div class="col-md-6">
                        <label class="form-label">Abgabeeinheit oder Präparat suchen</label>
                        <input type="search" class="form-control" v-model="q" @input="onSearchInput"
                               placeholder="Bezeichnung eingeben">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Einträge je Seite</label>
                        <select class="form-select" v-model.number="perPage" @change="changePerPage">
                            <option :value="20">20</option>
                            <option :value="50">50</option>
                        </select>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <span class="text-muted small">{{ total }} Abgabeeinheiten insgesamt</span>
                    </div>
                </div>
                <div v-if="perms.can_edit" class="d-flex justify-content-end gap-2 mt-3">
                    <a v-if="betroffeneBenannteCount > 0"
                       class="btn btn-outline-secondary btn-sm"
                       href="./medikament-verfuegbarkeit-api.php?action=medikament/export">
                        <i class="bi bi-download"></i> CSV betroffener benannter Medikamente
                        <span class="badge bg-secondary ms-1">{{ betroffeneBenannteCount }}</span>
                    </a>
                    <button class="btn btn-outline-danger btn-sm" :disabled="saving || ohneBezeichnungCount === 0"
                            @click="setOhneBezeichnungUnverfuegbar">
                        Alle ohne Bezeichnung auf „nein“ setzen
                        <span v-if="ohneBezeichnungCount > 0" class="badge bg-danger ms-1">{{ ohneBezeichnungCount }}</span>
                    </button>
                </div>
            </div>

            <app-loading v-if="loading"></app-loading>
            <template v-else>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Präparat</th>
                                <th>Abgabeeinheit</th>
                                <th style="width: 180px;">Verfügbar</th>
                                <th style="width: 100px;">Bestand</th>
                                <th>Ausbuchung</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in items" :key="item.id">
                                <td>{{ item.praeparat || '-' }}</td>
                                <td>{{ item.bezeichnung || '(ohne Bezeichnung)' }}</td>
                                <td>
                                    <input type="checkbox" class="form-check-input"
                                           :disabled="!perms.can_edit"
                                           :checked="item.verfuegbar === '1'"
                                           @change="toggleVerfuegbar(item, $event)">
                                </td>
                                <td>
                                    <span v-if="item.verfuegbar === '1'">{{ item.bestand }}</span>
                                    <span v-else class="text-muted">–</span>
                                </td>
                                <td v-if="item.ausbuchung_sperre">
                                    <span class="text-danger small d-block">
                                        Bestand vorhanden; zuerst ausbuchen.
                                    </span>
                                    <a v-if="item.ausbuchung_url" :href="item.ausbuchung_url" class="small">
                                        Lagerbestand öffnen
                                    </a>
                                </td>
                                <td v-else class="text-muted small">–</td>
                            </tr>
                            <tr v-if="items.length === 0">
                                <td colspan="5" class="text-center text-muted py-4">Keine Abgabeeinheiten gefunden</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-3">
                    <div class="small text-muted">{{ rangeText }}</div>
                    <div class="d-flex align-items-center gap-2">
                        <button class="btn btn-outline-secondary btn-sm" :disabled="page <= 1" @click="previousPage">
                            <i class="bi bi-chevron-left"></i> Zurück
                        </button>
                        <span class="small">Seite {{ page }} von {{ pageCount }}</span>
                        <button class="btn btn-outline-secondary btn-sm" :disabled="page >= pageCount" @click="nextPage">
                            Weiter <i class="bi bi-chevron-right"></i>
                        </button>
                    </div>
                    <button v-if="perms.can_edit" class="btn btn-primary" :disabled="saving || dirtyCount === 0" @click="save">
                        <span v-if="saving" class="loading-spinner me-2"></span>
                        <i v-else class="bi bi-check-lg"></i> Speichern
                    </button>
                </div>
            </template>
        </div>
    </div>

    <script src="../node_modules/vue/dist/vue.global.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../vs_office_inc/app.js?v=<?php echo $vs_app26_js_version; ?>"></script>
    <script>
        const { createApp } = Vue;
        const PERMS = {
            can_edit: <?php echo json_encode($can_edit === '1'); ?>,
        };

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    perms: PERMS,
                    items: [],
                    dirty: {},
                    q: '',
                    page: 1,
                    perPage: 20,
                    total: 0,
                    loading: false,
                    saving: false,
                    ohneBezeichnungCount: 0,
                    betroffeneBenannteCount: 0,
                    searchTimer: null,
                    message: null,
                };
            },
            computed: {
                pageCount() {
                    return Math.max(1, Math.ceil(this.total / this.perPage));
                },
                dirtyCount() {
                    return Object.keys(this.dirty).length;
                },
                rangeText() {
                    if (this.total === 0) return 'Keine Einträge';
                    const start = (this.page - 1) * this.perPage + 1;
                    const end = Math.min(this.page * this.perPage, this.total);
                    return `${start}-${end} von ${this.total}`;
                },
            },
            methods: {
                async load() {
                    this.loading = true;
                    try {
                        const params = new URLSearchParams({
                            page: String(this.page),
                            per_page: String(this.perPage),
                            q: this.q,
                        });
                        const res = await this.apiFetch(`./medikament-verfuegbarkeit-api.php?action=medikament/list&${params}`);
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.items = data.items;
                        this.total = data.total;
                        this.page = data.page;
                        this.ohneBezeichnungCount = data.ohne_bezeichnung_verfuegbar || 0;
                        this.betroffeneBenannteCount = data.betroffene_benannte_verfuegbar || 0;
                        this.dirty = {};
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.loading = false;
                    }
                },
                onSearchInput() {
                    clearTimeout(this.searchTimer);
                    this.searchTimer = setTimeout(() => {
                        this.page = 1;
                        this.load();
                    }, 300);
                },
                changePerPage() {
                    this.page = 1;
                    this.load();
                },
                markDirty(id) {
                    this.dirty = { ...this.dirty, [id]: true };
                },
                toggleVerfuegbar(item, event) {
                    item.verfuegbar = event.target.checked ? '1' : '0';
                    this.markDirty(item.id);
                },
                async setOhneBezeichnungUnverfuegbar() {
                    if (!await this.confirmDialog(
                        `Alle Abgabeeinheiten ohne Bezeichnung werden auf "nein" gesetzt.\n\nBetroffen: ${this.ohneBezeichnungCount} Eintrag/Einträge.`
                    )) return;
                    this.saving = true;
                    try {
                        const res = await this.apiFetch('./medikament-verfuegbarkeit-api.php?action=medikament/set-ohne-bezeichnung', {
                            method: 'POST',
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Speichern');
                        this.dirty = {};
                        this.showMessage(`${data.updated} Eintrag/Einträge auf "nein" gesetzt`, 'success');
                        await this.load();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
                previousPage() {
                    if (this.page <= 1) return;
                    this.page--;
                    this.load();
                },
                nextPage() {
                    if (this.page >= this.pageCount) return;
                    this.page++;
                    this.load();
                },
                async save() {
                    if (this.dirtyCount === 0) return;
                    const items = this.items
                        .filter(item => this.dirty[item.id])
                        .map(item => ({ id: item.id, verfuegbar: item.verfuegbar }));
                    this.saving = true;
                    try {
                        const res = await this.apiFetch('./medikament-verfuegbarkeit-api.php?action=medikament/save', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ items }),
                        });
                        const data = await res.json();
                        if (!res.ok) {
                            if (data.blocked && data.blocked.length) {
                                await this.load();
                            }
                            throw new Error(data.error || 'Fehler beim Speichern');
                        }
                        this.dirty = {};
                        this.showMessage(`${data.updated} Änderung(en) gespeichert`, 'success');
                        await this.load();
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.saving = false;
                    }
                },
            },
            mounted() {
                this.load();
            },
        }).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
    </script>
</body>
</html>
