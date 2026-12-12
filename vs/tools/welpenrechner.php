<?php
/*
 *      welpenrechner.php
 *      Welpen-Wachstumskurve mit Vue.js & Bootstrap 5.
 *      Neben, nicht anstelle von tools/f_puppy.php (klassisch bleibt
 *      unveraendert).
 *
 *      Das Original erzeugt die Kurve serverseitig als PNG (GD-Bibliothek,
 *      siehe tools/puppy.php) - hier stattdessen eine clientseitig
 *      gerenderte SVG-Grafik. Die Berechnung (Gewichtsklassen-Tabelle mit
 *      4 Referenzpunkten bei Woche 8/10/14/16/26/52, je nach erwartetem
 *      Endgewicht) ist 1:1 aus tools/puppy.php::puppy::berechnung() nach
 *      JavaScript uebertragen (siehe calc() weiter unten). Der
 *      "a_kartei"-Aufrufpfad des Originals (Vorbelegung per patient_id) hat
 *      im aktuellen Code keine aufrufende Stelle mehr (siehe Recherche vor
 *      dem Bau) - deshalb hier bewusst nicht uebernommen, nur die
 *      eigenstaendige Eingabemaske.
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
    <title>Welpen-Wachstumskurve - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <style>
        @media print {
            nav, .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <?php
    echo '<div class="container border-1 bg-secondary bg-opacity-50 no-print">';
    include "../vs_office_inc/bs_navbar.php";
    echo '</div>';
    ?>
    <div id="app">
        <nav class="navbar navbar-expand-lg navbar-light bg-light border-bottom no-print">
            <div class="container-fluid">
                <h1 class="navbar-brand mb-0">
                    <i class="bi bi-graph-up"></i> Welpen-Wachstumskurve
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <div class="row g-4">
                <div class="col-lg-4 no-print">
                    <div class="form-card">
                        <form @submit.prevent="berechnen">
                            <div class="mb-2">
                                <label class="form-label">Besitzer</label>
                                <input type="text" class="form-control" v-model="besname">
                            </div>
                            <div class="mb-2">
                                <label class="form-label">Name</label>
                                <input type="text" class="form-control" v-model="name">
                            </div>
                            <div class="mb-2">
                                <label class="form-label">Rasse</label>
                                <input type="text" class="form-control" v-model="rasse">
                            </div>
                            <div class="mb-2">
                                <label class="form-label">Geburtstag</label>
                                <input type="date" class="form-control" v-model="geburtstag">
                            </div>
                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="form-label">Gewicht (kg)</label>
                                    <input type="number" step="0.01" class="form-control" v-model.number="gewicht">
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Endgewicht (kg)</label>
                                    <input type="number" step="0.01" class="form-control" v-model.number="endgewicht">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm" :disabled="!endgewicht">
                                <i class="bi bi-graph-up"></i> Berechnen
                            </button>
                            <button v-if="chart" type="button" class="btn btn-outline-secondary btn-sm" @click="doPrint">
                                <i class="bi bi-printer"></i> Drucken
                            </button>
                        </form>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div v-if="!chart" class="empty-state form-card">
                        <i class="bi bi-graph-up"></i>
                        <p>Angaben links ausfüllen und "Berechnen" klicken</p>
                    </div>
                    <div v-else class="form-card">
                        <h5>{{ rasse }} {{ name }}, * {{ geburtstagDisplay }}, erwartetes Endgewicht {{ endgewicht }} kg</h5>
                        <p class="text-muted small">Das aktuelle Gewicht sollte <strong>unterhalb</strong> der Kurve liegen.</p>
                        <svg :viewBox="`0 0 ${W} ${H}`" :style="`width:100%; max-width:700px; aspect-ratio:${W}/${H}; border:1px solid #dee2e6;`">
                            <!-- Gitter: senkrecht je Woche -->
                            <line v-for="w in chart.weeks" :key="'v'+w" :x1="x(w)" :y1="pad" :x2="x(w)" :y2="H-pad" stroke="#e0e0e0" />
                            <!-- Gitter: waagrecht je Gewichtsintervall -->
                            <line v-for="i in chart.linien" :key="'h'+i" :x1="pad" :y1="y(chart.intervall*i)" :x2="W-pad" :y2="y(chart.intervall*i)" stroke="#e0e0e0" />
                            <!-- Achsenbeschriftung -->
                            <text v-for="w in chart.weekLabels" :key="'wl'+w" :x="x(w)" :y="H-pad+15" font-size="10" text-anchor="middle">{{ w }}</text>
                            <text v-for="i in chart.linien" :key="'gl'+i" :x="pad-5" :y="y(chart.intervall*i)+3" font-size="10" text-anchor="end">{{ (chart.intervall*i).toFixed(1) }}</text>
                            <text :x="pad" :y="H-5" font-size="10">Woche</text>
                            <text :x="5" :y="pad-5" font-size="10">Gewicht (kg)</text>
                            <!-- Wachstumskurve -->
                            <polyline :points="chart.points.map(p => x(p.a) + ',' + y(p.g)).join(' ')" fill="none" stroke="#000" stroke-width="2" />
                            <!-- aktuelles Gewicht -->
                            <circle :cx="x(chart.heute_a)" :cy="y(chart.heute_g)" r="5" fill="#dc3545" />
                            <text :x="x(chart.heute_a)+8" :y="y(chart.heute_g)+4" font-size="11" fill="#dc3545">{{ name }} am {{ heuteDisplay }}</text>
                        </svg>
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

        createApp({
            mixins: [app26Mixin],
            data() {
                const today = new Date().toISOString().slice(0, 10);
                return {
                    besname: '',
                    name: '',
                    rasse: '',
                    geburtstag: today,
                    gewicht: 0,
                    endgewicht: 0,
                    chart: null,
                    W: 640, H: 460, pad: 40,
                };
            },
            computed: {
                geburtstagDisplay() {
                    return this.geburtstag ? this.geburtstag.split('-').reverse().join('.') : '';
                },
                heuteDisplay() {
                    const d = new Date();
                    return String(d.getDate()).padStart(2, '0') + '.' + String(d.getMonth() + 1).padStart(2, '0') + '.' + d.getFullYear();
                }
            },
            methods: {
                doPrint() {
                    window.print();
                },
                x(week) {
                    return this.pad + week * ((this.W - 2 * this.pad) / 55);
                },
                y(gewicht) {
                    return (this.H - this.pad) - (gewicht / this.chart.max) * (this.H - 2 * this.pad);
                },
                // 1:1 aus tools/puppy.php (Klasse "puppy", Methode berechnung()) -
                // Gewichtsklassen-Tabelle mit 4 Referenzpunkten je nach
                // erwartetem Endgewicht.
                berechnen() {
                    const eg = this.endgewicht;
                    let max, linien, faktoren, alter_p = [8, 10, 14, 16, 26, 52];
                    let p = {};
                    if (eg <= 5) {
                        if (eg <= 1) { max = 1; linien = 5; }
                        else if (eg <= 2) { max = 2; linien = 4; }
                        else if (eg <= 3) { max = 3; linien = 6; }
                        else if (eg <= 4) { max = 4; linien = 4; }
                        else { max = 5; linien = 5; }
                        p = { p1: [10, eg * 0.39], p2: [14, eg * 0.51], p3: [26, eg * 0.80], p4: [52, eg] };
                    } else if (eg <= 14) {
                        const e = eg * 0.96;
                        if (e <= 5) { max = 5; linien = 5; }
                        else if (e <= 6) { max = 6; linien = 6; }
                        else if (e <= 7) { max = 7; linien = 7; }
                        // Original hat hier "max = 4" (Tippfehler, faellt aus
                        // dem Muster der Nachbar-Buckets, die max stets auf die
                        // Bucket-Obergrenze setzen) - wuerde die Kurve oben
                        // abschneiden, da p4_g in diesem Bucket bereits >7 ist.
                        // Hier bewusst korrigiert (max = 8), keine
                        // Verhaltensuebernahme eines offensichtlichen Bugs.
                        else if (e <= 8) { max = 8; linien = 8; }
                        else if (e <= 10) { max = 10; linien = 5; }
                        else { max = 15; linien = 5; }
                        p = { p1: [10, eg * 0.32], p2: [14, eg * 0.47], p3: [26, eg * 0.76], p4: [52, e] };
                    } else if (eg <= 27) {
                        const e = eg * 0.94;
                        if (e <= 15) { max = 15; linien = 5; }
                        else if (e <= 20) { max = 20; linien = 4; }
                        else if (e <= 25) { max = 25; linien = 5; }
                        else { max = 30; linien = 6; }
                        p = { p1: [8, eg * 0.22], p2: [16, eg * 0.52], p3: [26, eg * 0.70], p4: [52, e] };
                    } else if (eg <= 45) {
                        const e = eg * 0.83;
                        if (e <= 25) { max = 25; linien = 5; }
                        else if (e <= 30) { max = 30; linien = 6; }
                        else if (e <= 35) { max = 35; linien = 7; }
                        else if (e <= 40) { max = 40; linien = 8; }
                        else { max = 45; linien = 9; }
                        // p4 nutzt bewusst einen anderen Faktor (0.84) als die
                        // Bucketing-Schwelle oben (0.83) - 1:1 aus dem Original
                        // (tools/puppy.php), keine Vereinheitlichung.
                        p = { p1: [8, eg * 0.2], p2: [16, eg * 0.47], p3: [26, eg * 0.64], p4: [52, eg * 0.84] };
                    } else {
                        const e = eg * 0.80;
                        if (e <= 40) { max = 40; linien = 4; }
                        else if (e <= 50) { max = 50; linien = 5; }
                        else if (e <= 60) { max = 60; linien = 6; }
                        else if (e <= 70) { max = 70; linien = 7; }
                        else if (e <= 80) { max = 80; linien = 8; }
                        else { max = Math.round(eg); linien = 10; }
                        p = { p1: [8, eg * 0.14], p2: [16, eg * 0.38], p3: [26, eg * 0.59], p4: [52, e] };
                    }

                    const alterWochen = this.geburtstag
                        ? Math.round((Date.now() - new Date(this.geburtstag).getTime()) / (86400000 * 7))
                        : 0;

                    this.chart = {
                        max, linien,
                        intervall: max / linien,
                        points: [
                            { a: p.p1[0], g: p.p1[1] }, { a: p.p2[0], g: p.p2[1] },
                            { a: p.p3[0], g: p.p3[1] }, { a: p.p4[0], g: p.p4[1] },
                        ],
                        weeks: Array.from({ length: 56 }, (_, i) => i),
                        weekLabels: [p.p1[0], p.p2[0], p.p3[0], p.p4[0]],
                        heute_a: alterWochen,
                        heute_g: this.gewicht,
                    };
                }
            }
        }).mount('#app');
    </script>
</body>
</html>
