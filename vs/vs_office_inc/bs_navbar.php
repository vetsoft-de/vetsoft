<?php
// Umschalten zwischen Lernversion (Demo-Daten) und einer echten
// Praxis-Datenbank - nur anzeigen, wenn die Zwei-DB-Funktion
// ueberhaupt verfuegbar ist (siehe vs_lib/vs_db_objects_inc.php).
$vs_db_switch_menu = "";
if (function_exists('vs_active_constring')) {
    if (session_status() === PHP_SESSION_NONE) {
        require_once __DIR__ . '/../vs_lib/session_init.php';
        vs_session_start();
    }
    if (isset($_SESSION['vs_active_db']) && $_SESSION['vs_active_db'] === 'neu') {
        $vs_db_switch_menu = '<li><a class="dropdown-item" href="../home/switch_db.php?db=demo">&#127891; Lernversion aufrufen</a></li>';
    } else {
        $vs_db_switch_menu = '<li><a class="dropdown-item" href="../home/switch_db.php?db=neu">&#127973; Eigene Praxis einrichten/aufrufen</a></li>';
    }
}
// Menuepunkte der Erweiterungsmodule nur zeigen, wenn das Modul aktiv ist
// (Schalter vs_config.modul_<name>, sonst automatische Erkennung - siehe
// vs_lib/module.php). Ohne Einrichtung waeren sie eine Sackgasse.
require_once __DIR__ . '/../vs_lib/module.php';
$vs_menu_modul = function ($modul, $html) {
    return vs_modul_aktiv($modul) ? $html : '';
};
$vs_roentgen_import_menu = $vs_menu_modul('roentgen',
    '<li><a class="dropdown-item" href="../tools/roentgen-import.php" target="_blank">Röntgenbilder-Import</a></li>');
$vs_tablet_aktiv = vs_modul_aktiv('tablet');
$vs_tablet_menu = $vs_tablet_aktiv
    ? '<li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="../kartei/aufnahme-eingang.php" target="_blank">Tablet-Aufnahmen <span class="badge rounded-pill text-bg-danger vs-aufnahme-badge" hidden></span></a></li>'
    : '';
$vs_tablet_badge = $vs_tablet_aktiv
    ? ' <span class="badge rounded-pill text-bg-danger vs-aufnahme-badge" title="Offene Tablet-Anmeldungen" hidden></span>'
    : '';
$vs_dsfinvk_menu = $vs_menu_modul('tse',
    '<li><a class="dropdown-item" href="../tools/dsfinvk.php" target="_blank">DSFinV-K-Export</a></li>');
$vs_worklist_menu = $vs_menu_modul('roentgen_worklist',
    '<li><a class="dropdown-item" href="../kartei/roe_worklist.php" target="_blank">Röntgen-Worklist</a></li>');
$vs_ldt_menu = $vs_menu_modul('ldt',
    '<li><a class="dropdown-item" href="../tools/readldt.php" target="_blank">LDT-Datei einlesen</a></li>');
$vs_scilvip_menu = $vs_menu_modul('scilvip',
    '<li><a class="dropdown-item" href="../tools/scilvip-import.php" target="_blank">scil vIP - Ergebnisse einlesen</a></li>');
$vs_hit_tam_menu = $vs_menu_modul('hit_tam',
    '<li><a class="dropdown-item" href="../kartei/tamg-meldungen.php" target="_blank">Antibiotika-Meldung (HI-Tier)</a></li>');
// Cache-Busting fuer navbar.css: die Datei wird von nginx ohne
// Cache-Control/Expires ausgeliefert, Browser duerfen sie deshalb
// heuristisch (RFC 7234) auch ohne Server-Ruecksprache lange
// zwischenspeichern - ein normaler Reload zeigt Aenderungen daran dann
// nicht zuverlaessig (erst nach mehrfachem Hard-Refresh beobachtet, urspruenglich
// beim inzwischen entfernten Standard/26-Menue-Umschalter). Ein Versions-Query-Parameter nach
// Datei-Zeitstempel erzwingt bei jeder inhaltlichen Aenderung automatisch
// eine neue URL, unabhaengig vom Browser-Cache-Verhalten.
$vs_navbar_css_version = @filemtime(__DIR__ . '/navbar.css') ?: time();
// Dasselbe Cache-Busting fuer app.js (gemeinsames Vue-Mixin aller Vue-
// Seiten) - gleiches Problem, gleiche Ursache (siehe Kommentar oben).
// bs_navbar.php wird von jeder Vue-Seite VOR ihrem eigenen
// <script src="app.js">-Tag included, die Variable ist dort also im
// globalen Scope verfuegbar (kein Funktionswrapper hier).
$vs_app26_js_version = @filemtime(__DIR__ . '/app.js') ?: time();

// Lernversions-Banner. Steht bewusst HIER und nicht mehr in body.inc:
// body.inc wird nur von den klassischen Seiten eingebunden (91x), von den
// Vue-Seiten dagegen gar nicht (0x) - dort fehlte der Hinweis deshalb
// komplett. bs_navbar.php binden beide Oberflaechen ein, damit erscheint
// das Banner ueberall, ohne 68 Dateien anzufassen.
// Das Banner richtet sich nach der Datenbank selbst (vs_config-Flag
// "ist_lernversion", von config.inc.php automatisch als Konstante
// geladen) statt nach dem gewaehlten Datenbank-Namen/der Session - so
// zeigt es sich korrekt auch dann nicht, wenn eine Praxis ihre echten
// Daten in die Datenbank importiert hat, die sonst als "Demo" dient
// (siehe reset-demo-data.sql / import2-create-vetsoft-neu.sh).
$vs_lernversion_banner = "";
if (defined('ist_lernversion') && ist_lernversion === '1') {
    $vs_banner_switch_link = "";
    if (function_exists('vs_active_constring')) {
        $vs_banner_switch_link = ' &ndash; <a href="../home/switch_db.php?db=neu">eigene Praxis einrichten/aufrufen &rarr;</a>';
    }
    $vs_lernversion_banner = '<div class="vs_lernversion_banner">&#127891; Lernversion &ndash; Beispieldaten, keine echten Patientendaten' . $vs_banner_switch_link . '</div>';
}
//<nav class="navbar navbar-expand-lg bg-light navbar-dark bg-dark">
echo
'
<link rel="stylesheet" type="text/css" href="../vs_office_inc/navbar.css?v=' . $vs_navbar_css_version . '">
' . $vs_lernversion_banner . '
<nav class="row navbar navbar-expand-xl vs-main-nav">
<div class="container-fluid">
  <a class="vs-wordmark" href="../home/start.php">Vetsoft</a>
  <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarSupportedContent" aria-controls="navbarSupportedContent" aria-expanded="false" aria-label="Navigation umschalten">
    <span class="navbar-toggler-icon"></span>
  </button>
  <div class="collapse navbar-collapse" id="navbarSupportedContent">
    <ul class="navbar-nav me-auto mb-2 mb-xl-0">
      <li class="nav-item">
        <a class="nav-link" href="../home/start.php">Start</a>
      </li>
      <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
          Karteikarte' . $vs_tablet_badge . '
              </a>
              <ul class="dropdown-menu">
                <li><a class="dropdown-item" href="../kartei/kartei-suchen.php" target="_blank">Karteikarte suchen</a></li>
                <li><hr class="dropdown-divider"></li>
                <!-- 2026-08-10: kartei.php?action=a_ins_besitzer (Klassik) durch
                     besitzerkarte.php ersetzt - hat "Neuer Besitzer"-Button
                     bereits eingebaut (kartei-api.php::besitzer/create). -->
                <li><a class="dropdown-item" href="../kartei/besitzerkarte.php" target="_blank">Neue Karteikarte</a></li>
                <li><a class="dropdown-item" href="../kartei/patientenkarte.php" target="_blank">Patientenkarte</a></li>
                ' . $vs_tablet_menu . '
              </ul>
        </li>
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
          Abrechnung
              </a>
              <ul class="dropdown-menu">
                <li><a class="dropdown-item" href="../kartei/offene-behandlungen.php" target="_blank">Offene Behandlungen</a></li>
                <li><hr class="dropdown-divider"></li>
                <!--Untermenue -->
                <!-- 2026-08-10: rechnung.php (Klassik) geloescht. "ohne_TSE"
                     entfaellt ersatzlos - der Klassik-Filter war ohnehin nur
                     innerhalb eines Besitzers sinnvoll (besitzer_id-Scope in
                     make_rech_sql()), von hier (ohne besitzer_id) verlinkt
                     lieferte er keine sinnvollen Ergebnisse. -->
                <li><a class="dropdown-item">
                Rechnungen
                      </a>
                      <ul class="dropdown-menu dropdown-submenu">
                        <li><a class="dropdown-item" href="../rechnung/rechnung.php">Alle</a></li>
                        <li><a class="dropdown-item" href="../rechnung/rechnung.php?filter=bezahlt" target="_blank">Bezahlte</a></li>
                        <li><a class="dropdown-item" href="../rechnung/rechnung.php?filter=unbezahlt" target="_blank">Unbezahlte</a></li>
                        <li><a class="dropdown-item" href="../rechnung/rechnung.php?filter=ueberfaellig" target="_blank">&Uuml;berf&auml;llige</a></li>
                        <li><a class="dropdown-item" href="../rechnung/rechnung.php?filter=storno" target="_blank">Stornierte</a></li>
                      </ul>
                  </li>
                <!--Untermenue Ende-->
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="../tools/zahlung-abgabe.php" target="_blank">Zahlungseing&auml;nge</a></li>
                <li><a class="dropdown-item" href="../tools/kassenbewegung.php" target="_blank">Kassenbewegungen</a></li>
                <li><a class="dropdown-item" href="../tools/kasse.php" target="_blank">Kassenabrechnungen</a></li>
                ' . $vs_dsfinvk_menu . '
                <li><a class="dropdown-item" href="../tools/umsatzbilanz.php" target="_blank">Ums&auml;tze - Bilanzierung - ab 2026</a></li>
              </ul>
        </li>
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
          Extras
              </a>
              <ul class="dropdown-menu">
                <li><a class="dropdown-item" href="../tools/todo.php" target="_blank">Aufgaben</a></li>
                <li><a class="dropdown-item" href="../tools/bestellung.php" target="_blank">Bestellungen</a></li>
                <li><a class="dropdown-item" href="../tools/wartezimmer.php" target="_blank">Wartezimmer</a></li>
                <li><a class="dropdown-item" href="../tools/termin.php" target="_blank">Terminkalender</a></li>
                ' . $vs_worklist_menu . '
                <li><a class="dropdown-item" href="../tools/impferinnerung.php" target="_blank">Impferinnerungen</a></li>
                <li><a class="dropdown-item" href="../tools/welpenrechner.php" target="_blank">Welpen-Wachstumskurve</a></li>
                <li><a class="dropdown-item" href="../tools/wissen.php" target="_blank">Wissensdatenbank</a></li>
                <li><a class="dropdown-item" href="../tools/serienbrief.php" target="_blank">Serienbriefe</a></li>
                ' . $vs_ldt_menu . '
                ' . $vs_scilvip_menu . '
                ' . $vs_roentgen_import_menu . '
                ' . $vs_hit_tam_menu . '
                <li><a class="dropdown-item" href="../tools/weblinks.php" target="_blank">Weblinks</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="../tools/preislisten.php" target="_blank">Preislisten drucken</a></li>
                <li><hr class="dropdown-divider"></li>
                <!--Untermenue -->
                <li><a class="dropdown-item">
                Bilanzierung
                      </a>
                      <ul class="dropdown-menu dropdown-submenu">
                        <li><a class="dropdown-item" href="../tools/lagerbestand.php" target="_blank">Lagerbestand</a></li>
                      </ul>
                  </li>
                <!--Untermenue Ende-->
                <li><hr class="dropdown-divider"></li>
              </ul>
        </li>
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
          Stammdaten
              </a>
              <ul class="dropdown-menu">
              <!-- 2026-08-17: die 5 Untermenues (Preise & Leistungen/Gruppen/
                   Kataloge/Texte/System) folgen jetzt derselben Einteilung
                   wie die Kategorie-Liste in stamm.php selbst (siehe
                   $categoryLabels dort und group in stamm-config.php) -
                   vorher war "Kataloge" vs. "Datenbank-Tabellen" eine
                   willkuerliche, an keiner Stelle dokumentierte Aufteilung
                   (Laborwerte/Tierrassen/Weblinks hier, aber die eng
                   verwandten Labor-Einheiten/Etikettenformate dort). Das
                   vorherige "Leistungen"-Untermenue verlinkte zusaetzlich zur
                   "Zentrale Verwaltung" (stamm.php) noch 7 Einzelmodule
                   redundant - seit die Zentrale Verwaltung selbst nach
                   Kategorien sortiert ist, bringt "Zentrale Verwaltung"
                   allein direkt zur ganzen Kategorie. -->
              <!--Untermenue -->
              <li><a class="dropdown-item">
              Preise &amp; Leistungen
                    </a>
                    <ul class="dropdown-menu dropdown-submenu">
                    <li><a class="dropdown-item" href="../stamm/stamm.php?module=leistung" target="_blank">Zentrale Verwaltung</a></li>
                    <li><a class="dropdown-item" href="../stamm/standardbehandlung.php" target="_blank">Standardbehandlungen</a></li>
                    </ul>
              </li>
                <!--Untermenue Ende-->
                <li><hr class="dropdown-divider"></li>
                <!-- 2026-08-14: Besitzerkarte/Karteikarte waren Untermenues mit
                     nur einem einzigen Eintrag (neue Ansicht) - Relikt aus der Zeit mit
                     Paar alt/neu je Untermenue. Klassik ist weg, deshalb
                     jetzt direkte Links statt sinnloser Ein-Punkt-Verschachtelung. -->
                <li><a class="dropdown-item" href="../stamm/besitzerkarte.php" target="_blank">Besitzerkarte</a></li>
                <!--Untermenue -->
                <li><a class="dropdown-item">
                  Patientenkarte
                      </a>
                      <ul class="dropdown-menu dropdown-submenu">
                      <li><a class="dropdown-item" href="../stamm/patientenkarte.php" target="_blank">Patientenkarte</a></li>
                      <li><hr class="dropdown-divider"></li>
                      <li><a class="dropdown-item" href="../stamm/stamm.php?module=tierart" target="_blank">Tierarten</a></li>
                      </ul>
                </li>
                <!--Untermenue Ende-->
                <li><a class="dropdown-item" href="../stamm/karteikarte.php" target="_blank">Karteikarte</a></li>
                <li><hr class="dropdown-divider"></li>
                <!--Untermenue -->
                <li><a class="dropdown-item">
                  Gruppen
                      </a>
                      <ul class="dropdown-menu dropdown-submenu">
                      <!-- 2026-08-14: Verlinkte vorher faelschlich auf
                           patientenkarte.php (Patientenkarten-Ansicht,
                           keine Tierarten-Verwaltung) - Bug gefunden beim
                           Entfernen des Menue-Umschalters. -->
                      <li><a class="dropdown-item" href="../stamm/stamm.php?module=tierart" target="_blank">Tierarten</a></li>
                      <li><a class="dropdown-item" href="../stamm/stamm.php?module=futter_gruppe" target="_blank">Futtergruppen</a></li>
                      <li><a class="dropdown-item" href="../stamm/stamm.php?module=med_gruppe" target="_blank">Medikamentengruppen</a></li>
                      <li><a class="dropdown-item" href="../stamm/stamm.php?module=verbrauchsmaterial_gruppe" target="_blank">Verbrauchsmaterialgruppen</a></li>
                      <li><a class="dropdown-item" href="../stamm/stamm.php?module=waren_gruppe" target="_blank">Warengruppen</a></li>
                      </ul>
                </li>
                <!--Untermenue Ende-->
                <li><hr class="dropdown-divider"></li>
                <!--Untermenue -->
                <li><a class="dropdown-item">
                  Kataloge
                      </a>
                      <ul class="dropdown-menu dropdown-submenu">
                      <li><a class="dropdown-item" href="../stamm/lieferant.php" target="_blank">Lieferanten</a></li>
                      <li><a class="dropdown-item" href="../stamm/stamm.php?module=laborwert" target="_blank">Laborwerte</a></li>
                      <li><a class="dropdown-item" href="../stamm/stamm.php?module=rasse" target="_blank">Tierrassen</a></li>
                      <li><a class="dropdown-item" href="../stamm/stamm.php?module=wwwlink" target="_blank">Weblinks</a></li>
                      <li><a class="dropdown-item" href="../stamm/stamm.php?module=labor_einheit" target="_blank">Labor-Einheiten</a></li>
                      <li><a class="dropdown-item" href="../stamm/stamm.php?module=etikette" target="_blank">Etikettenformate</a></li>
                      </ul>
                </li>
                <!--Untermenue Ende-->
                <li><hr class="dropdown-divider"></li>
                <!--Untermenue -->
                <li><a class="dropdown-item">
                  Texte
                      </a>
                      <ul class="dropdown-menu dropdown-submenu">
                      <li><a class="dropdown-item" href="../stamm/stamm.php?module=mustertext" target="_blank">Mustertexte</a></li>
                      <li><a class="dropdown-item" href="../stamm/stamm.php?module=textbaustein" target="_blank">Textbausteine</a></li>
                      <li><a class="dropdown-item" href="../tools/wissen.php" target="_blank">Wissensdatenbank</a></li>
                      <li><hr class="dropdown-divider"></li>
                      <li><a class="dropdown-item" href="../stamm/stamm.php?module=anrede" target="_blank">Anreden</a></li>
                      <li><a class="dropdown-item" href="../stamm/stamm.php?module=titel" target="_blank">Titel</a></li>
                      <li><a class="dropdown-item" href="../stamm/stamm.php?module=briefanrede" target="_blank">Briefanreden</a></li>
                      </ul>
                </li>
                <!--Untermenue Ende-->
                <li><hr class="dropdown-divider"></li>
                <!--Untermenue -->
                <li><a class="dropdown-item">
                  System
                      </a>
                      <ul class="dropdown-menu dropdown-submenu">
                      <li><a class="dropdown-item" href="../stamm/stamm.php?module=bes_event_typ" target="_blank">Event-Typen</a></li>
                      <li><a class="dropdown-item" href="../stamm/stamm.php?module=status" target="_blank">Status</a></li>
                      <!-- 2026-08-17: bisher nirgends im Navbar verlinkt - nur
                           per Hand-URL erreichbar (nur der Terminkalender
                           selbst nutzt terminart_options rein lesend). -->
                      <li><a class="dropdown-item" href="../stamm/stamm.php?module=terminart" target="_blank">Terminarten</a></li>
                      <li><a class="dropdown-item" href="../stamm/stamm.php?module=db_version" target="_blank">Datenbank-Versionen</a></li>
                      </ul>
                </li>
                <!--Untermenue Ende-->
                <li><hr class="dropdown-divider"></li>
                <!--Untermenue -->
                <li><a class="dropdown-item">
                  Verwaltung
                      </a>
                      <ul class="dropdown-menu dropdown-submenu">
                      <li><a class="dropdown-item" href="../stamm/user.php" target="_blank">Benutzerverwaltung</a></li>
                      <li><a class="dropdown-item" href="../admin/admin.php" target="_blank">Einstellungen (nur Sysadmin)</a></li>
                      <li><a class="dropdown-item" href="../admin/migrationstool.php" target="_blank">Migrationstool</a></li>
                      <li><a class="dropdown-item" href="../admin/testtool.php" target="_blank">Testtool</a></li>
                      </ul>
                </li>
                <!--Untermenue Ende-->
              </ul>
        </li>
        <!-- 2026-08-10: Sammelstelle fuer Seiten ohne neue Entsprechung, die nur
             noch wegen alter/seltener Daten bzw. reiner Dropdown-Kataloge
             bestehen bleiben (kein aktiver Ausbau geplant) - vorher an
             verschiedenen Stellen im Menue verstreut. -->
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
          Archiv
              </a>
              <ul class="dropdown-menu">
                <li><a class="dropdown-item" href="../tools/umsatz_bilanz.php?action=a_browse" target="_blank">Ums&auml;tze - Bilanzierung (alt, vor 2026)</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="../kartei/einzelrechnungen_bez.php" target="_blank">Einzelrechnung (alt) - Bezahlte</a></li>
                <li><a class="dropdown-item" href="../kartei/einzelrechnungen_offen.php" target="_blank">Einzelrechnung (alt) - Unbezahlte</a></li>
              </ul>
        </li>
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
          Information
              </a>
              <ul class="dropdown-menu">
                <li><a class="dropdown-item" href="../info/database.php" target="_blank">Ein bisschen Statistik</a></li>
                <li><a class="dropdown-item" href="../info/info.php" target="_blank">&Uuml;ber Vetsoft Office</a></li>
                <li><a class="dropdown-item" href="../info/phpinfo.php" target="_blank">PHP Info</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="../hilfe/handbuch.html" target="_blank">Hilfe (Anwenderhandbuch)</a></li>
                <li><a class="dropdown-item" href="../hilfe/neuigkeiten.html" target="_blank">Neuigkeiten</a></li>
              </ul>
        </li>
        <li class="nav-item dropdown">
        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
        Logout
            </a>
            <ul class="dropdown-menu">
            <li><a class="dropdown-item" href="../home/logout.php">LOGOUT</a></li>
              <li><hr class="dropdown-divider"></li>
              ' . $vs_db_switch_menu . '
            </ul>
      </li>
    </ul>
    <form class="d-flex" role="search" action="../kartei/kartei-suchen.php" method="get" target="_blank"
        onsubmit="this.krit.value = /^[0-9]+$/.test(this.wert.value.trim()) ? \'patient_name\' : \'besitzer_name\';">
      <input type="hidden" name="krit" value="besitzer_name">
      <input class="form-control me-2" type="search" name="wert" placeholder="Karteikarte suchen" aria-label="Karteikarte suchen">
      <button class="btn btn-outline-light" type="submit">Suche</button>
    </form>
  </div>
</div>
</nav>
<script>
// Den Menüpunkt der geöffneten Seite markieren, auch in Untermenüs.
(() => {
    const nav = document.querySelector(".vs-main-nav");
    const path = location.pathname.replace("/kartei/karteikarte.php", "/kartei/kartei-suchen.php");
    const current = Array.from(nav.querySelectorAll(".navbar-nav a[href]"))
        .find(link => !link.hash && link.getAttribute("href") !== "#" && link.pathname === path);
    current?.closest(".nav-item")?.querySelector(".nav-link")?.classList.add("active");
})();

// Zaehler offener Notdienst-Tablet-Anmeldungen (kartei/aufnahme-eingang.php)
// am Menuepunkt "Karteikarte" - damit neue Anmeldungen auch auffallen, wenn
// die Eingangsseite gerade nicht offen ist.
(function () {
    if (!document.querySelector(".vs-aufnahme-badge")) return; // Modul Tablet nicht aktiv
    function aktualisieren() {
        fetch("../kartei/aufnahme-eingang-api.php?action=aufnahme/count", { cache: "no-store" })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                if (!d) return;
                document.querySelectorAll(".vs-aufnahme-badge").forEach(function (el) {
                    el.textContent = d.count;
                    el.hidden = !(d.count > 0);
                });
            })
            .catch(function () {});
    }
    aktualisieren();
    setInterval(aktualisieren, 60000);
})();
</script>'
?>