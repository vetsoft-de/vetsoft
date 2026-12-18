<?php
/*
 *      stamm-config.php
 *
 *      Zentrale Modul-/Feldkonfiguration fuer die Stammdaten-
 *      Verwaltung. Wird sowohl von zentral-api.php (Whitelist fuer Tabellen-
 *      /Spaltennamen, Rechte, Validierung) als auch von stamm.php
 *      (dynamisches Formular pro Modul) genutzt, damit beide Seiten nie
 *      auseinanderlaufen.
 *
 *      Feldtypen: text (einzeilig), longtext (Textarea/memo), float, int,
 *      select (feste Optionen), group (Freitext mit Vorschlagsliste aus
 *      vorhandenen Werten), select_ref (Dropdown, dessen Optionen aus einem
 *      ANDEREN Modul geladen werden - 'refModule' nennt das Zielmodul,
 *      'refField' die dortige Anzeigespalte, 'store' ob der numerische
 *      Fremdschluessel ('id', z.B. vs_rasse.tierart_id) oder der Anzeigetext
 *      selbst ('text', z.B. vs_laborwert.einheit - dort kein echter DB-FK)
 *      gespeichert wird), richtext (TinyMCE statt Plain-Textarea, siehe
 *      vs_mustertext.text - einziger aktueller Anwendungsfall).
 *
 *      'group' ordnet jedes Modul einer von 5 Kategorien zu (siehe
 *      $categoryLabels in stamm.php, dieselbe Einteilung auch im
 *      Stammdaten-Navbar-Untermenue in bs_navbar.php): 'preise' = die
 *      urspruenglichen 7 "Leistungen"-Module, 'gruppen' = die
 *      Gruppentabellen (inkl. 'tierart', das eigentlich aus
 *      patientenkarte-config.php kommt - siehe stamm.php, wo es direkt
 *      vor 'rasse' eingefuegt wird), 'kataloge' = Lieferanten/Laborwerte/
 *      Tierrassen/Weblinks/Labor-Einheiten/Etiketten, 'texte' = Mustertexte/
 *      Textbausteine/Anreden/Titel/Briefanreden, 'system' = Event-Typen/
 *      Status/Terminarten/DB-Versionshistorie. stamm.php zeigt links
 *      eine Kategorie-Liste, rechts nur die Tabs der gewaehlten Kategorie
 *      (2026-08-17: vorher eine einzige, 26 Tabs lange Zeile mit nur duennen
 *      Trennern zwischen den Gruppen - fuer Anfaenger unuebersichtlich).
 */

function stamm_modules()
{
    return [
        'leistung' => [
            'table' => 'vs_leistung',
            'id' => 'leistung_id',
            'label' => 'Leistungen',
            'icon' => 'cash-coin',
            'group' => 'preise',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung'     => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 180, 'required' => true],
                'kurz'            => ['type' => 'text', 'label' => 'Kurz', 'maxlength' => 12],
                'barcode'         => ['type' => 'text', 'label' => 'Barcode', 'maxlength' => 20],
                'got'             => ['type' => 'text', 'label' => 'GOT', 'maxlength' => 20],
                'preis'           => ['type' => 'float', 'label' => 'Preis netto (€)'],
                'epreis'          => ['type' => 'float', 'label' => 'Kosten (€)'],
                'faktor'          => ['type' => 'float', 'label' => 'Faktor'],
                'faktor_typ'      => ['type' => 'select', 'label' => 'Faktor-Typ', 'options' => ['o' => 'Obergrenze', 'u' => 'Untergrenze', 'i' => 'Immer'], 'default' => 'o'],
                'rechbezeichnung' => ['type' => 'text', 'label' => 'Rechnungstext', 'maxlength' => 120],
                'kommentar'       => ['type' => 'longtext', 'label' => 'Kommentar'],
                'memo'            => ['type' => 'longtext', 'label' => 'Memo (Notiz)'],
            ],
        ],
        // Nur als select_ref-Ziel fuer Waren/Verbrauchsmaterial/Futter/
        // Fremdleistungen/Impfungen/Medikamenten-Art gedacht (Original hat
        // ueberall lieferant_id als FK auf vs_lieferant) - deshalb absichtlich
        // NICHT als eigener Tab im Modul-Switcher (siehe stamm.php,
        // wo dieser Key aus der Tab-Liste gefiltert wird). Die eigentliche
        // Lieferantenverwaltung (voller Feldsatz, "verwendet in"-Anzeige)
        // bleibt bei lieferant.php/-api.php.
        'lieferant' => [
            'table' => 'vs_lieferant',
            'id' => 'lieferant_id',
            'label' => 'Lieferant',
            'icon' => 'truck',
            'group' => 'kataloge',
            'order' => 'name',
            'fields' => [
                'name' => ['type' => 'text', 'label' => 'Name', 'maxlength' => 30, 'required' => true],
            ],
        ],
        // "Medikamenten-Art" (vs_med_typ): im Original die uebergeordnete
        // Ebene ueber der eigentlichen Abgabeeinheit (vs_medikament, siehe
        // 'medikament' weiter unten) - eine Art wie "Metacam" kann mehrere
        // Abgabeeinheiten haben (z.B. verschiedene Packungsgroessen).
        // Bezeichnung/Gruppe/Art/Lieferant/Wirkstoffe/Zulassung sitzen hier,
        // nicht bei der einzelnen Abgabeeinheit (1:1 aus stamm/medikament.php,
        // zeige_med_typ()/neuer_med_typ()). 'bild' bewusst nicht uebernommen -
        // im Original selektiert, aber in keinem der beiden Formulare
        // tatsaechlich angezeigt (totes Feld).
        //
        // KEIN eigener Eintrag in der generischen MODULES-Konstante/
        // Tab-Leiste (siehe stamm.php, unset($modules['med_typ']) -
        // Filter wie bei 'lieferant', per Test abgesichert:
        // test_lieferant_und_med_typ_sind_nicht_ueber_stamm_26_php_als_
        // tab_erreichbar). Die Feldliste wird stattdessen als eigene JS-
        // Konstante MED_TYP_MODULE exportiert und bildet dort das
        // Kopf-Formular der "Medikamente"-Master-Detail-Ansicht (Sidebar
        // zeigt Praeparate, darunter eine 1:n-Liste der Abgabeeinheiten -
        // siehe isMedikament()/currentFields() in stamm.php). Bleibt
        // zusaetzlich als eigenstaendiges Modul in stamm_modules() bestehen,
        // u.a. damit 'medikament.med_typ_id' weiterhin per select_ref darauf
        // verweisen kann.
        'med_typ' => [
            'table' => 'vs_med_typ',
            'id' => 'med_typ_id',
            'label' => 'Präparat',
            'icon' => 'tags',
            'group' => 'preise',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung'  => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 80, 'required' => true],
                'art'          => ['type' => 'select', 'label' => 'Art', 'options' => ['F' => 'freiverkäuflich', 'A' => 'apothekenpflichtig', 'V' => 'verschreibungspflichtig', 'B' => 'BTM'], 'default' => 'A'],
                'gruppe'       => ['type' => 'select_ref', 'label' => 'Gruppe', 'refModule' => 'med_gruppe', 'refField' => 'bezeichnung', 'store' => 'text'],
                'lieferant_id' => ['type' => 'select_ref', 'label' => 'Lieferant', 'refModule' => 'lieferant', 'refField' => 'name', 'store' => 'id'],
                'barsoiindex'  => ['type' => 'text', 'label' => 'Barsoiindex', 'maxlength' => 30],
                'zulassung'    => ['type' => 'text', 'label' => 'Tierarten', 'maxlength' => 250],
                'humanarzneimittel' => ['type' => 'select', 'label' => 'Humanarzneimittel', 'options' => ['0' => 'nein', '1' => 'ja'], 'default' => '0'],
                'wirkstoffe'   => ['type' => 'text', 'label' => 'Wirkstoff', 'maxlength' => 200],
                'apothekenliste_text' => ['type' => 'longtext', 'label' => 'Standardtext Apothekenliste / Umwidmung'],
                'waschzettel'  => ['type' => 'longtext', 'label' => 'Fachinfo'],
            ],
        ],
        'medikament' => [
            'table' => 'vs_medikament',
            'id' => 'medikament_id',
            'label' => 'Medikamente',
            'icon' => 'capsule',
            'group' => 'preise',
            'order' => 'bezeichnung',
            // Abgabeeinheiten (Teilabgabe) 1:1 aus dem Original (stamm/
            // medikament.php, zeige_medikament()/neues_medikament() -
            // Original nennt diesen ganzen Datensatz "Abgabeeinheit" und
            // zeigt Haupt- + Teilabgabe-Felder zusammen in einem Formular,
            // hier per 'divider'-Pseudofeld (siehe stamm_data_fields() in
            // zentral-api.php - keine echte Spalte, wird bei SQL-Aufbau
            // herausgefiltert) optisch als eigene Sektion abgesetzt.
            //
            // Bewusst NICHT uebernommen:
            // - t_anteil/soll/haben/umsatz/rang/btm/user_id: im Original nie
            //   direkt editierbar (nur per bs_hidden durchgereicht bzw. beim
            //   Neuanlegen fest auf 0/1 gesetzt) - hier einfach den
            //   DB-Defaults ueberlassen statt das generische Feld-Framework
            //   um verstecktes Default-Setzen zu erweitern.
            //
            // 2026-09-03 nachtraeglich doch uebernommen (Kundenmeldung: beim
            // Neuanlegen wurde entweder nichts erzeugt - "bezeichnung" ist
            // Pflichtfeld und require_fields() lehnte das leere Feld ab -
            // oder die Teilabgabe-Bezeichnung "t_bezeichnung" blieb leer):
            // Auto-Ausfuellen von bezeichnung/rechbezeichnung (Hauptdatensatz)
            // und t_bezeichnung/t_rechbezeichnung (Teilabgabe = "minimale
            // Abgabeeinheit") aus "{Praeparatname} {Menge} {Einheit}" bzw.
            // "{Praeparatname} 1 {Einheit}", falls leer gelassen - 1:1 aus
            // stamm/medikament.php::a_post_ins_detail() (nur beim Neuanlegen,
            // a_post_edit_detail hatte diesen Block nicht). Sitzt in
            // medikament_berechne_preise() in zentral-api.php (holt
            // vs_med_typ.bezeichnung selbst per eigener Query), nicht hier im
            // generischen Feld-Framework.
            //
            // 'art'/'gruppe'/'lieferant_id' liegen als echte Spalten auf
            // vs_med_typ (Praeparat), nicht auf vs_medikament selbst (siehe
            // Kommentar bei 'med_typ' oben) - seit dem Master-Detail-Umbau
            // der Medikamente-Ansicht (stamm.php, isMedikament())
            // deshalb ausschliesslich noch im 'med_typ'-Feldsatz vorhanden,
            // nicht mehr hier dupliziert (vorher per 'virtual_table'-Marker
            // in dieses Formular eingeblendet und separat zurueckgeschrieben -
            // dieser Shim ist mit dem Umbau entfallen).
            'fields' => [
                'bezeichnung'     => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 100, 'required' => true],
                'kurz'            => ['type' => 'text', 'label' => 'Kurz', 'maxlength' => 12],
                // Label bewusst "Praeparat" statt "Medikamenten-Art" (bis
                // 2026-07-28 der Feldname hier) - kollidierte begrifflich mit
                // dem separaten 'art'-Feld bei 'med_typ' (F/A/V/B-
                // Rezeptpflicht-Klassifikation), das Nutzer faelschlich fuer
                // "die Art" hielten. vs_medikament.med_typ_id bleibt der
                // Pflicht-Fremdschluessel auf vs_med_typ.
                'med_typ_id'      => ['type' => 'select_ref', 'label' => 'Präparat', 'refModule' => 'med_typ', 'refField' => 'bezeichnung', 'store' => 'id', 'required' => true],
                'preis'           => ['type' => 'float', 'label' => 'Preis netto (€)', 'ampreisv' => true],
                'epreis'          => ['type' => 'float', 'label' => 'EK (€)'],
                'op_menge_tp'     => ['type' => 'int', 'label' => 'OP enthält', 'default' => 1],
                'tp_einheit'      => ['type' => 'select', 'label' => 'Einheit', 'default' => 'Tab', 'options' => [
                    'ml' => 'ml', 'l' => 'l', 'g' => 'g', 'kg' => 'kg', 'Tab' => 'Tab', 'Kap' => 'Kap',
                    'Ktab' => 'Ktab', 'Pip' => 'Pip', 'Amp' => 'Amp', 'Ampp' => 'Ampp', 'Tub' => 'Tub',
                    'Stk' => 'Stk', 'Fl' => 'Fl', 'Fla' => 'Fla', 'Opht' => 'Opht',
                ]],
                'barcode'         => ['type' => 'text', 'label' => 'Barcode', 'maxlength' => 30],
                'delta'           => ['type' => 'text', 'label' => 'Delta', 'maxlength' => 30],
                'charge'          => ['type' => 'text', 'label' => 'Charge', 'maxlength' => 20],
                'verfalldatum'    => ['type' => 'date', 'label' => 'Verfalldatum'],
                'verfuegbar'      => ['type' => 'select', 'label' => 'Verfügbar', 'options' => ['1' => 'ja', '0' => 'nein'], 'default' => '1'],
                'rechbezeichnung' => ['type' => 'text', 'label' => 'Rechnungstext', 'maxlength' => 120],
                'dosierung'       => ['type' => 'text', 'label' => 'Dosierung', 'maxlength' => 200],
                'warnhinweis'     => ['type' => 'text', 'label' => 'Hinweis', 'maxlength' => 80],
                'kommentar'       => ['type' => 'text', 'label' => 'Kommentar', 'maxlength' => 80],
                'memo'            => ['type' => 'longtext', 'label' => 'Memo'],
                'teilabgabe_titel' => ['type' => 'divider', 'label' => 'Teilabgabe (Abgabeeinheit)'],
                't_bezeichnung'     => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 110],
                't_kurz'            => ['type' => 'text', 'label' => 'Kurz', 'maxlength' => 12],
                't_ek'              => ['type' => 'float', 'label' => 'EK (€)'],
                't_vk'              => ['type' => 'float', 'label' => 'VK (€)', 'ampreisv' => true],
                't_verpackung'      => ['type' => 'float', 'label' => 'Verpackung (€)'],
                'barsoi_pnr'        => ['type' => 'int', 'label' => 'PNR (Barsoi)'],
                'min_menge'         => ['type' => 'int', 'label' => 'Mindestmenge', 'default' => 0],
                't_rechbezeichnung' => ['type' => 'text', 'label' => 'Rechnungstext', 'maxlength' => 120],
                't_kommentar'       => ['type' => 'text', 'label' => 'Kommentar', 'maxlength' => 80],
            ],
        ],
        'waren' => [
            'table' => 'vs_waren',
            'id' => 'waren_id',
            'label' => 'Waren',
            'icon' => 'box',
            'group' => 'preise',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung'     => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 110, 'required' => true],
                'kurz'            => ['type' => 'text', 'label' => 'Kurz', 'maxlength' => 12],
                'rang'            => ['type' => 'int', 'label' => 'Rang'],
                'gruppe'          => ['type' => 'select_ref', 'label' => 'Gruppe', 'refModule' => 'waren_gruppe', 'refField' => 'bezeichnung', 'store' => 'text'],
                'artikel_nr'      => ['type' => 'text', 'label' => 'Artikel-Nr.', 'maxlength' => 50],
                'lieferant_id'    => ['type' => 'select_ref', 'label' => 'Lieferant', 'refModule' => 'lieferant', 'refField' => 'name', 'store' => 'id'],
                'barcode'         => ['type' => 'text', 'label' => 'Barcode', 'maxlength' => 20],
                'preis'           => ['type' => 'float', 'label' => 'Preis netto (€)'],
                'epreis'          => ['type' => 'float', 'label' => 'EK (€)'],
                'rechbezeichnung' => ['type' => 'text', 'label' => 'Rechnungstext', 'maxlength' => 120],
                'kommentar'       => ['type' => 'text', 'label' => 'Kommentar', 'maxlength' => 80],
                'memo'            => ['type' => 'longtext', 'label' => 'Memo'],
            ],
        ],
        'verbrauch' => [
            'table' => 'vs_verbrauchsmaterial',
            'id' => 'verbrauchsmaterial_id',
            'label' => 'Verbrauchsmaterial',
            'icon' => 'boxes',
            'group' => 'preise',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung'     => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 110, 'required' => true],
                'kurz'            => ['type' => 'text', 'label' => 'Kurz', 'maxlength' => 12],
                'rang'            => ['type' => 'int', 'label' => 'Rang'],
                'gruppe'          => ['type' => 'select_ref', 'label' => 'Gruppe', 'refModule' => 'verbrauchsmaterial_gruppe', 'refField' => 'bezeichnung', 'store' => 'text'],
                'lieferant_id'    => ['type' => 'select_ref', 'label' => 'Lieferant', 'refModule' => 'lieferant', 'refField' => 'name', 'store' => 'id'],
                'barcode'         => ['type' => 'text', 'label' => 'Barcode', 'maxlength' => 20],
                'preis'           => ['type' => 'float', 'label' => 'Preis netto (€)'],
                'epreis'          => ['type' => 'float', 'label' => 'EK (€)'],
                'rechbezeichnung' => ['type' => 'text', 'label' => 'Rechnungstext', 'maxlength' => 120],
                'kommentar'       => ['type' => 'text', 'label' => 'Kommentar', 'maxlength' => 80],
                'memo'            => ['type' => 'longtext', 'label' => 'Memo'],
            ],
        ],
        'impfung' => [
            'table' => 'vs_impfung',
            'id' => 'impfung_id',
            'label' => 'Impfungen',
            'icon' => 'shield-plus',
            'group' => 'preise',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung'     => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 20, 'required' => true],
                'kurz'            => ['type' => 'text', 'label' => 'Kurz', 'maxlength' => 12],
                'rang'            => ['type' => 'int', 'label' => 'Rang'],
                'tierart'         => ['type' => 'text', 'label' => 'Tierart', 'maxlength' => 20],
                'lieferant_id'    => ['type' => 'select_ref', 'label' => 'Lieferant', 'refModule' => 'lieferant', 'refField' => 'name', 'store' => 'id'],
                'barcode'         => ['type' => 'text', 'label' => 'Barcode', 'maxlength' => 20],
                'charge'          => ['type' => 'text', 'label' => 'Charge', 'maxlength' => 20],
                'verfalldatum'    => ['type' => 'date', 'label' => 'Verfalldatum'],
                'preis'           => ['type' => 'float', 'label' => 'Preis netto (€)', 'ampreisv' => true],
                'epreis'          => ['type' => 'float', 'label' => 'EK (€)'],
                'nachimpfung'     => ['type' => 'int', 'label' => 'Nachimpfung (Tage)'],
                'verfuegbar'      => ['type' => 'select', 'label' => 'Verfügbar', 'options' => ['1' => 'ja', '0' => 'nein'], 'default' => '1'],
                'rechbezeichnung' => ['type' => 'text', 'label' => 'Rechnungstext', 'maxlength' => 120],
                'kommentar'       => ['type' => 'text', 'label' => 'Kommentar', 'maxlength' => 80],
                'memo'            => ['type' => 'longtext', 'label' => 'Memo'],
                // 1:1 aus stamm/impfung.php (bs_tmce_memo "ietext") - Text
                // fuer die personalisierte Impferinnerung je Impfstoff,
                // aktiv gelesen von tools/impferinnerung-api.php. Im
                // Original ohne eigenes Label (leerer String) - hier ein
                // sprechendes Label ergaenzt.
                'ietext'          => ['type' => 'richtext', 'label' => 'Impferinnerungstext'],
            ],
        ],
        'futter' => [
            'table' => 'vs_futter',
            'id' => 'futter_id',
            'label' => 'Futter',
            'icon' => 'cup',
            'group' => 'preise',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung'     => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 110, 'required' => true],
                'kurz'            => ['type' => 'text', 'label' => 'Kurz', 'maxlength' => 12],
                'rang'            => ['type' => 'int', 'label' => 'Rang'],
                'gruppe'          => ['type' => 'select_ref', 'label' => 'Gruppe', 'refModule' => 'futter_gruppe', 'refField' => 'bezeichnung', 'store' => 'text'],
                'lieferant_id'    => ['type' => 'select_ref', 'label' => 'Lieferant', 'refModule' => 'lieferant', 'refField' => 'name', 'store' => 'id'],
                'barcode'         => ['type' => 'text', 'label' => 'Barcode', 'maxlength' => 20],
                'preis'           => ['type' => 'float', 'label' => 'Preis netto (€)'],
                'epreis'          => ['type' => 'float', 'label' => 'EK (€)'],
                'verfuegbar'      => ['type' => 'select', 'label' => 'Verfügbar', 'options' => ['1' => 'ja', '0' => 'nein'], 'default' => '1'],
                'rechbezeichnung' => ['type' => 'text', 'label' => 'Rechnungstext', 'maxlength' => 120],
                'kommentar'       => ['type' => 'text', 'label' => 'Kommentar', 'maxlength' => 80],
                'memo'            => ['type' => 'longtext', 'label' => 'Memo'],
                // Teilabgabe-Block 1:1 aus stamm/futter.php (eigene
                // "TEILABGABE"-Formularsektion) - anders als bei waren/
                // verbrauch (dort existieren dieselben DB-Spalten, werden
                // aber in keinem Klassik-Formular gerendert, siehe Analyse).
                // Kein AMPreisV-Bezug (nur fuer Medikamente/Impfungen
                // relevant), deshalb kein 'ampreisv' hier.
                'teilabgabe_titel'  => ['type' => 'divider', 'label' => 'Teilabgabe'],
                't_bezeichnung'     => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 110],
                't_vk'              => ['type' => 'float', 'label' => 'VK netto (€)'],
                'barsoi_pnr'        => ['type' => 'int', 'label' => 'PNR (Barsoi)'],
                't_rechbezeichnung' => ['type' => 'text', 'label' => 'Rechnungstext', 'maxlength' => 120],
            ],
        ],
        'fremdleistung' => [
            'table' => 'vs_fremdleistung',
            'id' => 'fremdleistung_id',
            'label' => 'Fremdleistungen',
            'icon' => 'link-45deg',
            'group' => 'preise',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung'     => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 40, 'required' => true],
                'kurz'            => ['type' => 'text', 'label' => 'Kurz', 'maxlength' => 12],
                'rang'            => ['type' => 'int', 'label' => 'Rang'],
                // Im Original ein bs_listbox mit genau diesen 4 hartkodierten
                // Optionen (keine Lookup-Tabelle wie bei Waren/Verbrauchs-
                // material/Futter) - siehe stamm/fremdleistung.php.
                'gruppe'          => ['type' => 'select', 'label' => 'Gruppe', 'options' => ['Labor' => 'Labor', 'Pathologie' => 'Pathologie', 'Kremieren' => 'Kremieren', 'Sonstige' => 'Sonstige']],
                'lieferant_id'    => ['type' => 'select_ref', 'label' => 'Lieferant', 'refModule' => 'lieferant', 'refField' => 'name', 'store' => 'id'],
                'barcode'         => ['type' => 'text', 'label' => 'Barcode', 'maxlength' => 20],
                'preis'           => ['type' => 'float', 'label' => 'Preis netto (€)'],
                'epreis'          => ['type' => 'float', 'label' => 'EK (€)'],
                'rechbezeichnung' => ['type' => 'text', 'label' => 'Rechnungstext', 'maxlength' => 120],
                'kommentar'       => ['type' => 'text', 'label' => 'Kommentar', 'maxlength' => 80],
                'memo'            => ['type' => 'longtext', 'label' => 'Memo'],
            ],
        ],
        // Die folgenden 6 Module (Gruppentabellen + Labor-Einheiten) sind
        // im Original 7 fast identische db_tabelle_*.php-Kopien (nur
        // Tabellenname und Spaltenbreite unterscheiden sich) - hier reine
        // Konfiguration, kein eigener Code noetig (siehe zentral-api.php).
        'futter_gruppe' => [
            'table' => 'vs_futter_gruppe',
            'id' => 'futter_gruppe_id',
            'label' => 'Futtergruppen',
            'icon' => 'tag',
            'group' => 'gruppen',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung' => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 30, 'required' => true],
            ],
        ],
        'med_gruppe' => [
            'table' => 'vs_med_gruppe',
            'id' => 'med_gruppe_id',
            'label' => 'Medikamentengruppen',
            'icon' => 'tag',
            'group' => 'gruppen',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung' => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 80, 'required' => true],
            ],
        ],
        'verbrauchsmaterial_gruppe' => [
            'table' => 'vs_verbrauchsmaterial_gruppe',
            'id' => 'verbrauchsmaterial_gruppe_id',
            'label' => 'Verbrauchsmaterialgruppen',
            'icon' => 'tag',
            'group' => 'gruppen',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung' => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 30, 'required' => true],
            ],
        ],
        'waren_gruppe' => [
            'table' => 'vs_waren_gruppe',
            'id' => 'waren_gruppe_id',
            'label' => 'Warengruppen',
            'icon' => 'tag',
            'group' => 'gruppen',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung' => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 30, 'required' => true],
            ],
        ],
        // Muss vor 'laborwert' stehen (dessen 'einheit'-Feld per select_ref
        // hierauf verweist).
        'labor_einheit' => [
            'table' => 'vs_labor_einheit',
            'id' => 'labor_einheit_id',
            'label' => 'Labor-Einheiten',
            'icon' => 'tag',
            'group' => 'kataloge',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung' => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 20, 'required' => true],
            ],
        ],
        'etikette' => [
            'table' => 'vs_etikette',
            'id' => 'etikette_id',
            'label' => 'Etikettenformate',
            'icon' => 'tag',
            'group' => 'kataloge',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung' => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 40, 'required' => true],
            ],
        ],
        // Die folgenden 6 Module sind im Original fast identische
        // db_tabelle_*.php-Kopien (reine An-/Briefanreden-/Status-Kataloge
        // plus die schreibgeschuetzte DB-Versionshistorie) - hier wie bei
        // den Gruppentabellen oben reine Konfiguration, kein eigener Code.
        'anrede' => [
            'table' => 'vs_anrede',
            'id' => 'anrede_id',
            'label' => 'Anreden',
            'icon' => 'tag',
            'group' => 'texte',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung' => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 20, 'required' => true],
            ],
        ],
        'titel' => [
            'table' => 'vs_titel',
            'id' => 'titel_id',
            'label' => 'Titel',
            'icon' => 'tag',
            'group' => 'texte',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung' => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 20, 'required' => true],
            ],
        ],
        'briefanrede' => [
            'table' => 'vs_briefanrede',
            'id' => 'briefanrede_id',
            'label' => 'Briefanreden',
            'icon' => 'tag',
            'group' => 'texte',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung' => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 50, 'required' => true],
            ],
        ],
        'status' => [
            'table' => 'vs_status',
            'id' => 'status_id',
            'label' => 'Status',
            'icon' => 'tag',
            'group' => 'system',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung' => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 60, 'required' => true],
            ],
        ],
        // e_typ ist der eigentliche fachliche Schluessel (FK-Ziel von
        // vs_bes_event.typ, UNIQUE) - die technische bes_event_typ_id ist
        // nur Tabellen-PK, wie im Original.
        'bes_event_typ' => [
            'table' => 'vs_bes_event_typ',
            'id' => 'bes_event_typ_id',
            'label' => 'Event-Typen',
            'icon' => 'tag',
            'group' => 'system',
            'order' => 'bes_event_typ_id',
            'fields' => [
                'name'  => ['type' => 'text', 'label' => 'Name', 'maxlength' => 30, 'required' => true],
                'e_typ' => ['type' => 'int', 'label' => 'Menü-Option (e_typ)', 'required' => true],
            ],
        ],
        // Original war komplett "NUR LESEN" (keine a_ins/a_del/a_post_edit-
        // Faelle) - Verlauf der DB-Migrationen, wird von Update-Skripten
        // gepflegt, nicht von Hand. 'readonly' unterbindet create/update/
        // delete in zentral-api.php (siehe dort), list bleibt moeglich.
        'db_version' => [
            'table' => 'vs_db_version',
            'id' => 'db_version_id',
            'label' => 'Datenbank-Versionen',
            'icon' => 'tag',
            'group' => 'system',
            'order' => 'db_version_id',
            'readonly' => true,
            'fields' => [
                'db_version'           => ['type' => 'text', 'label' => 'DB-Version', 'maxlength' => 10],
                'db_version_aktiv'     => ['type' => 'text', 'label' => 'Aktiv', 'maxlength' => 1],
                'db_version_bemerkung' => ['type' => 'text', 'label' => 'Bemerkung', 'maxlength' => 255],
            ],
        ],
        // Fuer den Terminkalender (tools/termin.php) - Farbe als
        // kuratiertes select statt Freitext-Hex, damit im Kalender immer
        // ein gueltiger CSS-Farbwert ankommt.
        'terminart' => [
            'table' => 'vs_terminart',
            'id' => 'terminart_id',
            'label' => 'Terminarten',
            'icon' => 'palette',
            'group' => 'system',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung' => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 60, 'required' => true],
                'farbe'       => ['type' => 'select', 'label' => 'Farbe', 'options' => [
                    '#4e79a7' => 'Blau', '#f28e2b' => 'Orange', '#e15759' => 'Rot',
                    '#59a14f' => 'Grün', '#edc948' => 'Gelb', '#b07aa1' => 'Violett',
                    '#76b7b2' => 'Türkis', '#9c755f' => 'Braun',
                ], 'default' => '#4e79a7'],
                'ohne_besitzer' => ['type' => 'bool', 'label' => 'Termin ohne Besitzer buchbar (z.B. Neukunde)'],
            ],
        ],
        'textbaustein' => [
            'table' => 'vs_textbaustein',
            'id' => 'textbaustein_id',
            'label' => 'Textbausteine',
            'icon' => 'file-text',
            'group' => 'texte',
            'order' => 'bezeichnung',
            'fields' => [
                // 1:1 aus dem Original (textbaustein.php) - dort ein
                // bs_listbox mit genau diesen 4 hartkodierten Optionen.
                'bezeichnung' => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 40, 'required' => true],
                'typ'         => ['type' => 'select', 'label' => 'Typ', 'options' => ['Allgemein' => 'Allgemein', 'Behandlung' => 'Behandlung', 'Labor' => 'Labor', 'Roentgen' => 'Röntgen'], 'default' => 'Allgemein'],
                'text'        => ['type' => 'longtext', 'label' => 'Text'],
            ],
        ],
        'laborwert' => [
            'table' => 'vs_laborwert',
            'id' => 'laborwert_id',
            'label' => 'Laborwerte',
            'icon' => 'clipboard2-pulse',
            'group' => 'kataloge',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung'        => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 80, 'required' => true],
                'kurz'               => ['type' => 'text', 'label' => 'Kurz', 'maxlength' => 80],
                'einheit'            => ['type' => 'select_ref', 'label' => 'Einheit', 'refModule' => 'labor_einheit', 'refField' => 'bezeichnung', 'store' => 'text'],
                'normaltext_hund'    => ['type' => 'text', 'label' => 'Normaltext Hund', 'maxlength' => 25],
                'untergrenze_hund'   => ['type' => 'float', 'label' => 'Untergrenze Hund'],
                'obergrenze_hund'    => ['type' => 'float', 'label' => 'Obergrenze Hund'],
                'normaltext_katze'   => ['type' => 'text', 'label' => 'Normaltext Katze', 'maxlength' => 25],
                'untergrenze_katze'  => ['type' => 'float', 'label' => 'Untergrenze Katze'],
                'obergrenze_katze'   => ['type' => 'float', 'label' => 'Obergrenze Katze'],
                'obergrenze_text'    => ['type' => 'longtext', 'label' => 'Obergrenze-Text'],
                'untergrenze_text'   => ['type' => 'longtext', 'label' => 'Untergrenze-Text'],
                'bemerkung'          => ['type' => 'longtext', 'label' => 'Bemerkung'],
                'vergleich_id'       => ['type' => 'text', 'label' => 'Vergleich-ID', 'maxlength' => 25],
            ],
        ],
        'rasse' => [
            'table' => 'vs_rasse',
            'id' => 'rasse_id',
            'label' => 'Tierrassen',
            'icon' => 'paw',
            'group' => 'kataloge',
            'order' => 'bezeichnung',
            'fields' => [
                'kurz'         => ['type' => 'text', 'label' => 'Kurz', 'maxlength' => 12],
                'bezeichnung'  => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 40, 'required' => true],
                // Ersetzt das alte freitextliche 'tierart'-Feld (Duplikat,
                // im Original neben tierart_id nie bereinigt) - hier direkt
                // der echte Fremdschluessel.
                'tierart_id'   => ['type' => 'select_ref', 'label' => 'Tierart', 'refModule' => 'tierart', 'refField' => 'bezeichnung', 'store' => 'id'],
                'ugw'          => ['type' => 'float', 'label' => 'Untergrenze Gewicht (kg, weiblich)'],
                'ogw'          => ['type' => 'float', 'label' => 'Obergrenze Gewicht (kg, weiblich)'],
                // Beschriftung war faelschlich "Monate" statt "maennlich" -
                // 1:1 aus stamm/rasse.php: ugm/ogm sind das Gewichts-
                // Pendant zu ugw/ogw fuer maennliche Tiere, keine
                // Alters-/Monatsangabe (gefunden bei der Feldabdeckungs-
                // Pruefung vor dem Loeschen der Klassik-Seite).
                'ugm'          => ['type' => 'float', 'label' => 'Untergrenze Gewicht (kg, männlich)'],
                'ogm'          => ['type' => 'float', 'label' => 'Obergrenze Gewicht (kg, männlich)'],
                'hoehe'        => ['type' => 'int', 'label' => 'Höhe (cm)'],
                'beschreibung' => ['type' => 'longtext', 'label' => 'Beschreibung'],
                'memo'         => ['type' => 'longtext', 'label' => 'Memo'],
                // 'bild' (Bild-Upload) bewusst nicht uebernommen - im
                // Original bereits auskommentiert/nie fertig implementiert.
            ],
        ],
        'mustertext' => [
            'table' => 'vs_mustertext',
            'id' => 'mustertext_id',
            'label' => 'Mustertexte',
            'icon' => 'file-richtext',
            'group' => 'texte',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung' => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 40, 'required' => true],
                // Im Original ein Freitextfeld ohne festes Options-Set
                // (anders als textbaustein.typ) - deshalb 'text', kein 'select'.
                'typ'         => ['type' => 'text', 'label' => 'Typ', 'maxlength' => 10],
                'text'        => ['type' => 'richtext', 'label' => 'Text'],
                'datapath'    => ['type' => 'text', 'label' => 'Datapath', 'maxlength' => 80],
            ],
        ],
        // Admin-CRUD fuer die Weblinks - der Launcher/Browser dafuer ist
        // eine eigene, schlanke Seite (tools/weblinks.php, nutzt
        // dieses Modul rein lesend ueber action=wwwlink/list), analog zum
        // Original (stamm/wwwlink.php = CRUD, tools/showlink.php = Browser).
        'wwwlink' => [
            'table' => 'vs_wwwlink',
            'id' => 'wwwlink_id',
            'label' => 'Weblinks',
            'icon' => 'link',
            'group' => 'kataloge',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung' => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 40, 'required' => true],
                'adresse'     => ['type' => 'text', 'label' => 'Adresse (URL)', 'maxlength' => 100, 'required' => true],
                'gruppe'      => ['type' => 'group', 'label' => 'Gruppe', 'maxlength' => 30],
                'text'        => ['type' => 'longtext', 'label' => 'Text'],
                'show_iframe' => ['type' => 'select', 'label' => 'Im Fenster einbetten', 'options' => ['0' => 'Nein, neuer Tab', '1' => 'Ja, eingebettet'], 'default' => '0'],
                // 'wwwaction' bewusst nicht uebernommen - im Original ein
                // totes Feld (wird nirgends gelesen).
            ],
        ],
    ];
}
