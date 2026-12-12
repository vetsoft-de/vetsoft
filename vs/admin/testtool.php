<?php
/*
 *      testtool.php
 *      Frontend fuer das Test-Werkzeug (siehe testtool-api.php fuer
 *      den Hintergrund). Zeigt deutlich, wenn die Session gerade auf
 *      Produktiv (vetsoft_neu) geschaltet ist - das Tool verweigert sich
 *      dann serverseitig komplett (siehe API).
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
    <title>Testtool - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <style>
        pre.test-output { max-height: 480px; overflow: auto; font-size: 0.8rem; background: #212529; color: #e9ecef; padding: 0.75rem; border-radius: 4px; white-space: pre-wrap; }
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
                    <i class="bi bi-clipboard2-check"></i> Testtool
                    <a href="../hilfe/handbuch.html#testtool" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <div v-if="!perms.is_sysadmin" class="alert alert-warning">
                Dieses Werkzeug ist nur für Systemadministratoren zugänglich.
            </div>

            <template v-else>
                <app-alert :message="message" @close="message = null"></app-alert>

                <div class="alert alert-info">
                    <i class="bi bi-info-circle"></i>
                    Läuft ausschließlich gegen die Test-/Demo-Datenbank - auf Produktiv (vetsoft_neu)
                    verweigert sich dieses Werkzeug komplett.
                </div>

                <div class="mb-3 d-flex gap-2">
                    <button class="btn btn-primary" :disabled="running" @click="runAll">
                        <i class="bi bi-play-fill"></i> Ganze Suite laufen lassen
                    </button>
                    <button class="btn btn-outline-primary" :disabled="running || selected.length === 0" @click="runSelected">
                        <i class="bi bi-play"></i> Ausgewählte laufen lassen ({{ selected.length }})
                    </button>
                </div>

                <div v-if="running" class="text-muted mb-3"><span class="loading-spinner me-2"></span>Testlauf läuft, das kann bei der ganzen Suite einige Minuten dauern...</div>

                <div class="row">
                    <div class="col-md-4">
                        <div class="list-group" style="max-height:480px; overflow-y:auto;">
                            <label v-for="f in files" :key="f" class="list-group-item">
                                <input type="checkbox" class="form-check-input me-2" :value="f" v-model="selected">
                                {{ f }}
                            </label>
                        </div>
                    </div>
                    <div class="col-md-8">
                        <div v-if="result">
                            <div class="mb-2">
                                <span class="badge" :class="result.success ? 'bg-success' : 'bg-danger'">
                                    Exit-Code {{ result.exit_code }}
                                </span>
                                <span class="text-muted ms-2">{{ result.files.join(', ') }}</span>
                            </div>
                            <pre class="test-output">{{ result.output }}</pre>
                        </div>
                        <div v-else class="text-muted">Noch kein Testlauf in dieser Sitzung.</div>
                    </div>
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
            is_sysadmin: <?php echo json_encode($is_sysadmin === '1'); ?>,
        };

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    perms: PERMS,
                    files: [],
                    selected: [],
                    running: false,
                    result: null,
                    message: null,
                };
            },
            methods: {
                async loadList() {
                    try {
                        const res = await this.apiFetch('./testtool-api.php?action=test/list');
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                        this.files = data.files;
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    }
                },
                async runAll() {
                    await this.run({ all: true });
                },
                async runSelected() {
                    await this.run({ files: this.selected });
                },
                async run(body) {
                    this.running = true;
                    this.result = null;
                    try {
                        const res = await this.apiFetch('./testtool-api.php?action=test/run', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(body),
                        });
                        const data = await res.json();
                        if (!res.ok) throw new Error(data.error || 'Testlauf fehlgeschlagen');
                        this.result = data;
                        this.showMessage(data.success ? 'Testlauf erfolgreich' : 'Testlauf mit Fehlern beendet', data.success ? 'success' : 'danger');
                    } catch (error) {
                        this.showMessage(error.message, 'danger');
                    } finally {
                        this.running = false;
                    }
                },
            },
            mounted() {
                if (this.perms.is_sysadmin) this.loadList();
            }
        }).component('app-alert', App26Alert).mount('#app');
    </script>
</body>
</html>
