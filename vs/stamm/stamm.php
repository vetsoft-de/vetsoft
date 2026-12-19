<?php
/*
 *      stamm.php
 *      Zentrale Stammdaten-Verwaltung mit Vue.js & Bootstrap 5.
 *      Urspruenglich 7 Module (Leistungen, Medikamente, Waren, Verbrauchs-
 *      material, Impfungen, Futter, Fremdleistungen), inzwischen um weitere
 *      einfache Lookup-Tabellen ergaenzt (siehe stamm-config.php).
 *
 *      Formular und Sidebar-Filter werden dynamisch aus der Modul-/Feld-
 *      konfiguration in stamm-config.php gerendert - dieselbe Konfiguration,
 *      die zentral-api.php als Whitelist fuer Tabellen-/Spaltennamen nutzt.
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";
include_once "stamm-config.php";
include_once "patientenkarte-config.php"; // wg. 'tierart' (siehe unten)

$db = new vs_db();
$db->connect();
office_login($db);
define('STAMM26_SEITE', true); // Template-Teile unter stamm-teile/ brechen ohne ab
$db->close();

$modules = stamm_modules();

// 'lieferant' ist nur ein schlankes select_ref-Ziel (siehe stamm-config.php)
// fuer Praeparat/Waren/Verbrauchsmaterial/Futter/Fremdleistungen/
// Impfungen - die eigentliche Lieferantenverwaltung (voller Feldsatz,
// "verwendet in"-Anzeige) bleibt bei lieferant.php, daher hier
// bewusst kein eigener Tab.
unset($modules['lieferant']);

// 'med_typ' (Praeparat) bekommt bewusst KEINEN eigenen Tab in der
// generischen MODULES-Konstante (siehe test_lieferant_und_med_typ_sind_
// nicht_ueber_stamm_26_php_als_tab_erreichbar in test_stamm_module.py -
// diese Invariante darf nicht brechen). Die "Medikamente"-Ansicht zeigt
// Praeparate trotzdem als Sidebar-Master mit den Abgabeeinheiten
// (vs_medikament) als 1:n-Kindliste darunter (Master-Detail, siehe
// isMedikament/currentFields() im Script weiter unten) - dafuer wird die
// Feldkonfiguration von 'med_typ' hier VOR dem unset() separat
// abgegriffen und unten als eigene JS-Konstante MED_TYP_MODULE exportiert
// (nicht Teil von MODULES, damit obige Test-Invariante unangetastet
// bleibt).
$medTypModule = $modules['med_typ'];
unset($modules['med_typ']);

// 'tierart' lebt eigentlich in patientenkarte-config.php (geteilt mit
// stamm/patientenkarte.php) - hier direkt vor 'rasse' (Tierrassen)
// eingefuegt, dessen 'tierart_id'-Dropdown per select_ref auf dieses Modul
// verweist, statt einfach angehaengt, damit die Tab-Reihenfolge stimmt.
$tierart = patientenkarte_modules()['tierart'];
$tierart['group'] = 'gruppen';
$reordered = [];
foreach ($modules as $key => $mod) {
    if ($key === 'rasse') {
        $reordered['tierart'] = $tierart;
    }
    $reordered[$key] = $mod;
}
$modules = $reordered;

// Label/Icon je Kategorie ('group'-Wert, siehe Kopfkommentar in
// stamm-config.php) - dieselbe Einteilung wird im Stammdaten-Untermenue
// des Navbars verwendet (bs_navbar.php), damit Nutzer denselben
// Kategorienamen an beiden Stellen wiederfinden. Reihenfolge hier
// bestimmt die Anzeigereihenfolge der Kategorie-Liste.
$categoryLabels = [
    'preise'   => ['label' => 'Preise & Leistungen', 'icon' => 'cash-coin'],
    'gruppen'  => ['label' => 'Gruppen',              'icon' => 'tags'],
    'kataloge' => ['label' => 'Kataloge',             'icon' => 'journal-bookmark'],
    'texte'    => ['label' => 'Texte',                'icon' => 'file-text'],
    'system'   => ['label' => 'System',               'icon' => 'gear'],
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stammdaten - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
    <link rel="stylesheet" href="stamm.css?v=<?php echo @filemtime(__DIR__ . '/stamm.css') ?: time(); ?>">
</head>
<body>
    <?php
    echo '<div class="container border-1 bg-secondary bg-opacity-50">';
    include "../vs_office_inc/bs_navbar.php";
    echo '</div>';
    ?>
    <div id="app">
        <!-- Header -->
        <nav class="navbar navbar-expand-lg navbar-light bg-light border-bottom">
            <div class="container-fluid">
                <h1 class="navbar-brand mb-0">
                    <i class="bi bi-gear"></i> Stammdaten
                    <a v-if="hilfeAnker" :href="'../hilfe/handbuch.html#' + hilfeAnker" target="_blank" class="text-muted ms-2" style="font-size: 0.85rem;" title="Hilfe zum Thema"><i class="bi bi-question-circle"></i></a>
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <div class="row g-4">
                <!-- Kategorien - ersetzt seit 2026-08-17 die vorherige, 26
                     Tabs lange flache Tab-Leiste (siehe Kopfkommentar bei
                     $categoryLabels oben). Klick waehlt zusaetzlich das
                     erste Modul der Kategorie (siehe switchCategory()). -->
                <div class="col-lg-3">
                    <div class="list-group category-list">
                        <a v-for="cat in categories" :key="cat.key" href="#"
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center"
                           :class="{ active: activeCategory === cat.key }"
                           @click.prevent="switchCategory(cat.key)">
                            <span><i :class="'bi bi-' + cat.icon"></i> {{ cat.label }}</span>
                            <span class="badge rounded-pill" :class="activeCategory === cat.key ? 'text-bg-light' : 'text-bg-secondary'">{{ cat.count }}</span>
                        </a>
                    </div>
                </div>

                <div class="col-lg-9">
                    <!-- Module Tabs der gewaehlten Kategorie -->
                    <ul class="nav nav-tabs mb-4">
                        <li v-for="entry in moduleEntries" :key="entry.key" class="nav-item">
                            <a class="nav-link" :class="{ active: activeModule === entry.key }"
                               href="#" @click.prevent="switchModule(entry.key)">
                                <i :class="'bi bi-' + entry.mod.icon"></i> {{ entry.mod.label }}
                            </a>
                        </li>
                    </ul>

                    <!-- Alert Messages -->
                    <app-alert :message="message" @close="message = null"></app-alert>

                    <!-- Toolbar -->
                    <div class="toolbar">
                        <div class="row g-2 align-items-center">
                            <div class="col-md-6">
                                <div class="search-box">
                                    <i class="bi bi-search"></i>
                                    <input type="text" class="form-control" placeholder="Suchen..." v-model="searchQuery">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="d-flex gap-2 justify-content-md-end flex-wrap">
                                    <button class="btn btn-sm btn-outline-secondary" @click="exportData" :disabled="items.length === 0">
                                        <i class="bi bi-download"></i> CSV
                                    </button>
                                    <button v-if="perms.can_delete && !currentModule.readonly && items.length > 1" class="btn btn-sm" :class="batchMode ? 'btn-warning' : 'btn-outline-warning'" @click="toggleBatchMode">
                                        <i class="bi bi-checkbox2"></i> Batch
                                    </button>
                                    <button v-if="batchMode && selectedCount > 0" class="btn btn-sm btn-danger" @click="batchDelete">
                                        <i class="bi bi-trash"></i> {{ selectedCount }} löschen
                                    </button>
                                    <button v-if="perms.can_insert && !currentModule.readonly" class="btn btn-sm btn-primary" @click="newItem">
                                        <i class="bi bi-plus-circle"></i> Neu
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row g-4">
<?php include __DIR__ . '/stamm-teile/liste.php'; ?>

                <!-- Main Content: Formular -->
                <div class="col-lg-9">
                    <div v-if="!selected" class="empty-state form-card">
                        <i class="bi bi-cursor-text"></i>
                        <p>Wählen Sie einen Eintrag aus oder erstellen Sie einen neuen</p>
                    </div>

                    <div v-else class="form-card">
                        <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
                            <h3 class="text-break">
                                <span v-if="selected.__nichtZugeordnet">Nicht zugeordnet</span>
                                <span v-else-if="selected.id">{{ selected.bezeichnung }}</span>
                                <span v-else>Neuer Eintrag ({{ kopfLabel }})</span>
                            </h3>
                            <button v-if="!selected.__nichtZugeordnet && selected.id && perms.can_delete && !currentModule.readonly" class="btn btn-danger btn-sm" @click="deleteItem" :disabled="saving">
                                <i class="bi bi-trash"></i> Löschen
                            </button>
                        </div>

                        <p v-if="selected.__nichtZugeordnet" class="text-muted">
                            Diese Abgabeeinheiten haben (noch) kein Präparat zugeordnet. Über
                            "Bearbeiten" kann einer Zeile unten ein bestehendes oder neues
                            Präparat zugewiesen werden.
                        </p>

<?php include __DIR__ . '/stamm-teile/formular.php'; ?>

<?php include __DIR__ . '/stamm-teile/abgabeeinheiten.php'; ?>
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
    <!-- Nur fuer das 'richtext'-Feld (Mustertexte) - siehe initRichtext()/
         teardownRichtext() weiter unten. Gleiche Bibliothek wie bs_tmce_memo
         (bs_form_objects.php), hier aber gezielt auf ein Element statt
         global per selector:"textarea" initialisiert (Vue re-rendert das
         DOM bei jedem Modul-/Item-Wechsel). -->
    <script src="../vs_lib/tinymce/js/tinymce/tinymce.min.js"></script>
    <script>
        const { createApp } = Vue;
        const MODULES = <?php echo json_encode($modules, JSON_UNESCAPED_UNICODE); ?>;
        // Praeparat-Feldkonfiguration fuer die Medikamente-Master-Detail-
        // Ansicht (siehe Kommentar bei $medTypModule oben) - bewusst NICHT
        // Teil von MODULES.
        const MED_TYP_MODULE = <?php echo json_encode($medTypModule, JSON_UNESCAPED_UNICODE); ?>;
        const PERMS = {
            can_insert: <?php echo json_encode($can_insert === '1'); ?>,
            can_edit: <?php echo json_encode($can_edit === '1'); ?>,
            can_delete: <?php echo json_encode($can_delete === '1'); ?>
        };
        // Deep-Link von aussen (z.B. lieferant.php's "verwendet"-
        // Anzeige: "stamm.php?module=waren") - nur uebernehmen, wenn
        // das Modul tatsaechlich existiert, sonst Standard-Tab.
        const REQUESTED_MODULE = new URLSearchParams(window.location.search).get('module');
        const INITIAL_MODULE = (REQUESTED_MODULE && MODULES[REQUESTED_MODULE]) ? REQUESTED_MODULE : 'leistung';
        const CATEGORY_LABELS = <?php echo json_encode($categoryLabels, JSON_UNESCAPED_UNICODE); ?>;
        const INITIAL_CATEGORY = MODULES[INITIAL_MODULE].group;

    </script>
    <script src="stamm.js?v=<?php echo @filemtime(__DIR__ . '/stamm.js') ?: time(); ?>"></script>
</body>
</html>
