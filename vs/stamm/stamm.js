// Vue-App der Stammdaten (stamm.php). MODULES, MED_TYP_MODULE, PERMS,
// INITIAL_MODULE, CATEGORY_LABELS und INITIAL_CATEGORY setzt die Seite vorher.
createApp({
    mixins: [app26Mixin],
    data() {
        return {
            modules: MODULES,
            perms: PERMS,
            activeModule: INITIAL_MODULE,
            activeCategory: INITIAL_CATEGORY,
            items: [],
            selected: null,
            searchQuery: '',
            loading: false,
            saving: false,
            message: null,
            sortByGOT: false,
            selectedGruppe: '',
            batchMode: false,
            selectedIds: [],
            // Cache der select_ref-Optionslisten, je Ziel-Modulname
            // (nicht je Feld - mehrere Felder koennten theoretisch
            // dasselbe refModule teilen).
            refOptions: {},
            // Typeahead-Zustand fuer die Praeparat-Suche - wird nur
            // noch im "Nicht zugeordnet"-Abgabeeinheit-Formular
            // gebraucht (siehe praeparatSucheGeaendert()), um einer
            // verwaisten Abgabeeinheit nachtraeglich ein Praeparat
            // zuzuweisen.
            praeparatSuche: '',
            praeparatTreffer: [],
            praeparatSelectedIndex: 0,
            // Master-Detail-Zustand fuer die Medikamente-Ansicht
            // (siehe isMedikament()): medikamente ist der komplette,
            // clientseitig gehaltene vs_medikament-Cache (~2100
            // Zeilen, analog zum vormaligen refOptions.med_typ-Cache
            // fuer die Praeparat-Suche), medForm das Inline-
            // Bearbeitungsformular fuer eine einzelne Abgabeeinheit.
            medikamente: [],
            medForm: null,
            // Referenzzahlen (Behandlungspositionen/Wareneingaenge/
            // Standardbehandlungen) je Abgabeeinheit-ID - siehe
            // ladeMedikamentReferenzen(). Objekt statt Array, da
            // Ergebnis der API direkt als {id: {...}} zurueckkommt.
            medikamentReferenzen: {},
        };
    },
    computed: {
        // Die 5 Kategorien (siehe $categoryLabels/CATEGORY_LABELS)
        // in fester Reihenfolge, je mit Anzahl der zugehoerigen
        // Module - fuer die Kategorie-Liste ganz links.
        categories() {
            return Object.keys(CATEGORY_LABELS).map(key => ({
                key,
                label: CATEGORY_LABELS[key].label,
                icon: CATEGORY_LABELS[key].icon,
                count: Object.values(this.modules).filter(mod => mod.group === key).length,
            }));
        },
        // Nur die Module der gerade gewaehlten Kategorie (Modul-
        // Reihenfolge aus PHP, stabil) - fuer die Tab-Leiste rechts
        // neben der Kategorie-Liste.
        moduleEntries() {
            return Object.entries(this.modules)
                .filter(([, mod]) => mod.group === this.activeCategory)
                .map(([key, mod]) => ({ key, mod }));
        },
        currentModule() {
            return this.modules[this.activeModule];
        },
        // 'medikament' ist der einzige Tab mit Master-Detail
        // (Praeparat/vs_med_typ als Sidebar-Master, Abgabeeinheiten/
        // vs_medikament als 1:n-Kindliste rechts) - siehe
        // Kopfkommentar bei $medTypModule oben.
        isMedikament() {
            return this.activeModule === 'medikament';
        },
        // Kontextsensitiver Hilfe-Link (kleines "?"-Icon oben, siehe
        // Template) - liefert den passenden Anker im Anwenderhandbuch
        // fuer das gerade aktive Modul, oder null, wenn es dafuer
        // (noch) keinen eigenen Abschnitt gibt (Icon bleibt dann
        // versteckt statt auf etwas Unpassendes zu verlinken).
        hilfeAnker() {
            const anker = {
                leistung: 'gebuhren', medikament: 'medikamente', impfung: 'impfungen',
                futter: 'tierfutter', fremdleistung: 'fremdleistungen', verbrauch: 'verbrauchsmaterial',
                waren: 'abgabewaren', laborwert: 'laborwerte', mustertext: 'mustertext',
                textbaustein: 'textbaustein',
            };
            return anker[this.activeModule] || null;
        },
        // Zentraler Hebel des Umbaus: fuer 'medikament' rendert das
        // Kopf-Formular (Sidebar-Auswahl + generischer Feld-Loop)
        // die PRAEPARAT-Felder statt der Abgabeeinheit-Felder - das
        // zieht hasGruppe/hasPreis/groups/loadRefOptions() etc.
        // automatisch korrekt auf "Praeparat" um, ohne diese selbst
        // anfassen zu muessen. Die Abgabeeinheit-Felder fuers
        // Kind-Formular kommen separat aus abgabeFields().
        currentFields() {
            return this.isMedikament ? MED_TYP_MODULE.fields : this.currentModule.fields;
        },
        kopfLabel() {
            return this.isMedikament ? 'Präparat' : this.currentModule.label;
        },
        // Feldliste fuers Abgabeeinheit-Kind-Formular - med_typ_id
        // wird nie generisch gerendert (entweder implizit auf das
        // gewaehlte Praeparat gesetzt, oder im "Nicht
        // zugeordnet"-Fall ueber den Praeparat-Typeahead separat
        // gesetzt, siehe Template).
        abgabeFields() {
            return Object.fromEntries(
                Object.entries(this.modules.medikament.fields).filter(([name]) => name !== 'med_typ_id')
            );
        },
        abgabeHatAmpreisvFelder() {
            return Object.values(this.abgabeFields).some(def => def.ampreisv);
        },
        // Abgabeeinheiten ohne Praeparat-Zuordnung (med_typ_id NULL) -
        // auf der Produktiv-DB ~343 Zeilen, KEIN Datenmuell (haengen
        // an tausenden echten Behandlungspositionen/Wareneingaengen,
        // siehe Plan) - bleiben ueber diesen Pseudo-Sidebar-Eintrag
        // sichtbar/zuordenbar statt unerreichbar zu werden.
        nichtZugeordnet() {
            return this.medikamente.filter(m => !m.med_typ_id);
        },
        // Abgabeeinheiten des aktuell gewaehlten Praeparats (oder,
        // im Pseudo-Eintrag-Fall, die "Nicht zugeordnet"-Liste) -
        // rein clientseitige Filterung des schon geladenen Caches,
        // kein Server-Roundtrip noetig.
        kinder() {
            if (!this.isMedikament || !this.selected) return [];
            if (this.selected.__nichtZugeordnet) return this.nichtZugeordnet;
            return this.medikamente.filter(m => String(m.med_typ_id) === String(this.selected.id));
        },
        hasGOT() {
            return 'got' in this.currentFields;
        },
        hatAmpreisvFelder() {
            return Object.values(this.currentFields).some(def => def.ampreisv);
        },
        hasGruppe() {
            return 'gruppe' in this.currentFields;
        },
        hasPreis() {
            return 'preis' in this.currentFields;
        },
        selectRefFields() {
            return Object.entries(this.currentFields).filter(([, def]) => def.type === 'select_ref');
        },
        richtextFieldName() {
            const entry = Object.entries(this.currentFields).find(([, def]) => def.type === 'richtext');
            return entry ? entry[0] : null;
        },
        groups() {
            if (!this.hasGruppe) return [];
            const set = new Set();
            this.items.forEach(item => { if (item.gruppe) set.add(item.gruppe); });
            return Array.from(set).sort();
        },
        filtered() {
            const q = this.searchQuery.toLowerCase();
            let result;
            // Cross-Level-Suche fuer Medikamente: die Sidebar zeigt
            // nur noch Praeparat-Namen ("Advantage Hund"), Nutzer
            // suchen aber oft nach der Packungsgroesse ("4x250"), die
            // nur auf der Abgabeeinheit steht - ohne diesen Zweig
            // waere die Suche gegenueber der alten flachen Liste eine
            // Verschlechterung. Treffer auf einer Abgabeeinheit
            // zeigen deren Praeparat (siehe auch kindTreffer()).
            if (this.isMedikament) {
                if (!q) {
                    result = this.items;
                } else {
                    const treffernKindIds = new Set(
                        this.medikamente
                            .filter(m => m.med_typ_id && ((m.bezeichnung || '').toLowerCase().includes(q) || (m.kurz || '').toLowerCase().includes(q)))
                            .map(m => String(m.med_typ_id))
                    );
                    result = this.items.filter(p =>
                        (p.bezeichnung || '').toLowerCase().includes(q) || treffernKindIds.has(String(p.id))
                    );
                }
            } else {
                result = this.items.filter(item =>
                    (item.bezeichnung && item.bezeichnung.toLowerCase().includes(q)) ||
                    (item.kurz && item.kurz.toLowerCase().includes(q))
                );
            }
            if (this.hasGruppe && this.selectedGruppe) {
                result = result.filter(item => item.gruppe === this.selectedGruppe);
            }
            if (this.hasGOT && this.sortByGOT) {
                result = [...result].sort((a, b) => {
                    if (!a.got && !b.got) return 0;
                    if (!a.got) return 1;
                    if (!b.got) return -1;
                    return (parseFloat(a.got) || 0) - (parseFloat(b.got) || 0);
                });
            }
            return result;
        },
        selectedCount() {
            return this.selectedIds.length;
        },
        canSave() {
            if (!this.selected || this.currentModule.readonly) return false;
            return this.selected.id ? this.perms.can_edit : this.perms.can_insert;
        }
    },
    methods: {
        // Kategorie wechseln (Klick links in der Kategorie-Liste) -
        // waehlt zusaetzlich automatisch das erste Modul dieser
        // Kategorie, damit die Tab-Leiste rechts nie leer bleibt.
        switchCategory(catKey) {
            this.activeCategory = catKey;
            const first = Object.entries(this.modules).find(([, mod]) => mod.group === catKey);
            if (first) this.switchModule(first[0]);
        },
        async switchModule(key) {
            this.activeModule = key;
            this.activeCategory = this.modules[key].group;
            this.selected = null;
            this.medForm = null;
            this.searchQuery = '';
            this.selectedGruppe = '';
            this.sortByGOT = false;
            this.batchMode = false;
            this.selectedIds = [];
            await Promise.all([this.loadItems(), this.loadRefOptions()]);
        },
        async loadItems() {
            this.loading = true;
            try {
                if (this.isMedikament) {
                    // Praeparate (Sidebar-Master) UND die komplette
                    // Abgabeeinheiten-Liste (Kind-Cache fuer kinder()/
                    // Cross-Level-Suche/"Nicht zugeordnet") parallel
                    // laden - kein neuer Server-Filter-Parameter
                    // noetig, die ~2100 Zeilen sind clientseitig
                    // unproblematisch (analog zum vormaligen
                    // refOptions.med_typ-Cache).
                    const [medTypRes, medRes] = await Promise.all([
                        this.apiFetch('./zentral-api.php?action=med_typ/list'),
                        this.apiFetch('./zentral-api.php?action=medikament/list'),
                    ]);
                    const medTypData = await medTypRes.json();
                    const medData = await medRes.json();
                    if (!medTypRes.ok) throw new Error(medTypData.error || 'Fehler beim Laden');
                    if (!medRes.ok) throw new Error(medData.error || 'Fehler beim Laden');
                    this.items = medTypData;
                    this.medikamente = medData;
                } else {
                    const res = await this.apiFetch(`./zentral-api.php?action=${this.activeModule}/list`);
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.error || 'Fehler beim Laden');
                    this.items = data;
                }
            } catch (error) {
                this.showMessage(error.message, 'danger');
            } finally {
                this.loading = false;
            }
        },
        async loadMedikamenteListe() {
            const res = await this.apiFetch('./zentral-api.php?action=medikament/list');
            this.medikamente = await res.json();
        },
        // Laedt fuer jedes select_ref-Feld des aktuellen Moduls die
        // Optionsliste des Ziel-Moduls nach (gecacht je refModule,
        // damit ein Hin-und-Herwechseln der Tabs nicht staendig neu
        // laedt).
        async loadRefOptions() {
            for (const [, def] of this.selectRefFields) {
                if (this.refOptions[def.refModule]) continue;
                try {
                    const res = await this.apiFetch(`./zentral-api.php?action=${def.refModule}/list`);
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.error || 'Fehler beim Laden der Auswahlliste');
                    this.refOptions[def.refModule] = data;
                } catch (error) {
                    this.showMessage(error.message, 'danger');
                }
            }
        },
        // TinyMCE bindet sich an ein festes DOM-Element (id=
        // "richtext-editor") statt per Vue v-model - muss deshalb
        // beim Wechsel des editierten Eintrags manuell ab-/wieder
        // aufgebaut werden (siehe watch:selected unten).
        initRichtext() {
            const name = this.richtextFieldName;
            if (!name || typeof tinymce === 'undefined') return;
            tinymce.init({
                selector: '#richtext-editor',
                plugins: ['advlist autolink lists link image charmap preview anchor', 'searchreplace visualblocks code fullscreen', 'insertdatetime media table paste'],
                language: 'de',
                height: 320,
                toolbar: 'undo redo | styleselect | bold italic | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | link image',
                setup: (editor) => {
                    editor.on('change keyup', () => { this.selected[name] = editor.getContent(); });
                }
            });
        },
        teardownRichtext() {
            if (typeof tinymce === 'undefined') return;
            const inst = tinymce.get('richtext-editor');
            if (inst) inst.remove();
        },
        toggleBatchMode() {
            this.batchMode = !this.batchMode;
            this.selectedIds = [];
            if (this.batchMode) this.selected = null;
        },
        toggleSelected(id) {
            const idx = this.selectedIds.indexOf(id);
            if (idx > -1) this.selectedIds.splice(idx, 1);
            else this.selectedIds.push(id);
        },
        selectAll() {
            this.selectedIds = this.filtered.map(item => item.id);
        },
        selectItem(item) {
            if (this.batchMode) {
                this.toggleSelected(item.id);
                return;
            }
            this.selected = JSON.parse(JSON.stringify(item));
            this.medForm = null;
        },
        // Waehlt den Pseudo-Sidebar-Eintrag "Nicht zugeordnet" - kein
        // echter vs_med_typ-Datensatz, daher id:null. Das Kopf-
        // Formular wird dafuer im Template ausgeblendet, die
        // Kind-Tabelle zeigt ueber kinder() automatisch
        // nichtZugeordnet() statt normaler Praeparat-Kinder.
        waehleNichtZugeordnet() {
            if (this.batchMode) return;
            this.selected = { id: null, __nichtZugeordnet: true, bezeichnung: 'Nicht zugeordnet' };
            this.medForm = null;
        },
        newItem() {
            const blank = { id: null };
            for (const [name, def] of Object.entries(this.currentFields)) {
                blank[name] = def.default !== undefined ? def.default : (def.type === 'float' || def.type === 'int' ? 0 : '');
            }
            this.selected = blank;
            this.batchMode = false;
            this.medForm = null;
            this.praeparatSuche = '';
            this.praeparatTreffer = [];
        },
        // Setzt das Praeparat-Suchfeld (im "Nicht zugeordnet"-Kind-
        // Formular) auf die Bezeichnung des aktuell in medForm
        // gewaehlten Praeparats zurueck - die Optionsliste ist ueber
        // this.items (Sidebar-Praeparate) bereits vollstaendig
        // geladen.
        praeparatSucheZuruecksetzen() {
            this.praeparatTreffer = [];
            if (!this.medForm || !this.medForm.med_typ_id) {
                this.praeparatSuche = '';
                return;
            }
            const medTyp = this.items.find(m => String(m.id) === String(this.medForm.med_typ_id));
            this.praeparatSuche = medTyp ? medTyp.bezeichnung : '';
        },
        // Rein clientseitige Filterung der bereits geladenen
        // Praeparat-Liste (this.items, ~2000 Eintraege, unproblematisch
        // im Speicher zu halten) - kein Server-Roundtrip noetig.
        praeparatSucheGeaendert() {
            this.praeparatSelectedIndex = 0;
            const q = this.praeparatSuche.trim().toLowerCase();
            if (!q) {
                this.praeparatTreffer = [];
                return;
            }
            this.praeparatTreffer = this.items
                .filter(m => (m.bezeichnung || '').toLowerCase().includes(q))
                .slice(0, 30);
        },
        // Gleiches Tastatur-Muster wie die Schnellerfassung in
        // karteikarte.php (onAllKeydown): Pfeiltasten bewegen
        // die Markierung, Enter uebernimmt den markierten Treffer.
        praeparatSucheKeydown(e) {
            if (!this.praeparatTreffer.length) return;
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                this.praeparatSelectedIndex = Math.min(this.praeparatSelectedIndex + 1, this.praeparatTreffer.length - 1);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                this.praeparatSelectedIndex = Math.max(this.praeparatSelectedIndex - 1, 0);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                const opt = this.praeparatTreffer[this.praeparatSelectedIndex];
                if (opt) this.praeparatWaehlen(opt);
            }
        },
        praeparatWaehlen(opt) {
            this.medForm.med_typ_id = opt.id;
            this.praeparatSuche = opt.bezeichnung;
            this.praeparatTreffer = [];
        },
        async createMedTyp() {
            const bezeichnung = await this.promptText('Neues Präparat');
            if (!bezeichnung || !bezeichnung.trim()) return;
            try {
                const res = await this.apiFetch('./zentral-api.php?action=med_typ/create', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ bezeichnung: bezeichnung.trim(), art: 'A' }),
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Fehler beim Anlegen des Präparats');
                const neu = {
                    id: data.id, bezeichnung: bezeichnung.trim(), art: 'A', gruppe: '',
                    lieferant_id: null, barsoiindex: '', zulassung: '', wirkstoffe: '', waschzettel: '',
                };
                this.items = [...this.items, neu];
                this.medForm.med_typ_id = data.id;
                this.praeparatSuche = neu.bezeichnung;
                this.praeparatTreffer = [];
                this.showMessage('Präparat angelegt', 'success');
            } catch (error) {
                this.showMessage(error.message, 'danger');
            }
        },
        // Zeigt bei einer Sidebar-Zeile an, ob der aktuelle Suchtext
        // NICHT auf den Praeparat-Namen selbst, sondern auf eine
        // seiner Abgabeeinheiten (z.B. eine Packungsgroesse wie
        // "4x250") trifft - siehe filtered()-Kommentar. Gibt die
        // gefundene Abgabeeinheit-Bezeichnung zurueck oder null.
        kindTreffer(item) {
            if (!this.isMedikament || !this.searchQuery.trim()) return null;
            const q = this.searchQuery.trim().toLowerCase();
            if ((item.bezeichnung || '').toLowerCase().includes(q)) return null;
            const treffer = this.medikamente.find(m =>
                m.med_typ_id && String(m.med_typ_id) === String(item.id) &&
                ((m.bezeichnung || '').toLowerCase().includes(q) || (m.kurz || '').toLowerCase().includes(q))
            );
            return treffer ? treffer.bezeichnung : null;
        },
        kinderVon(praeparatId) {
            return this.medikamente.filter(m => String(m.med_typ_id) === String(praeparatId));
        },
        // Loescht zuerst alle Abgabeeinheiten (ueber den
        // bestehenden Einzel-Endpunkt, der auch vs_stapos mit
        // aufraeumt), dann das Praeparat selbst - Reihenfolge
        // zwingend, da vs_medikament.med_typ_id -> vs_med_typ ON
        // DELETE RESTRICT ist. Kein neuer Bulk-Endpunkt, analog zum
        // sequentiellen Muster in admin/migrationstool.php's
        // praeparatZusammenfuehren().
        async loescheKinderUndPraeparat(praeparat, kinder) {
            for (const k of kinder) {
                const res = await this.apiFetch(`./zentral-api.php?action=medikament/delete/${k.id}`, { method: 'DELETE' });
                const result = await res.json();
                if (!res.ok) {
                    throw new Error(`"${praeparat.bezeichnung}": Abgabeeinheit "${k.bezeichnung || ('ID ' + k.id)}" ` +
                        `konnte nicht gelöscht werden (${result.error || 'Fehler'}) - Präparat wurde NICHT gelöscht.`);
                }
            }
            const res2 = await this.apiFetch(`./zentral-api.php?action=med_typ/delete/${praeparat.id}`, { method: 'DELETE' });
            const result2 = await res2.json();
            if (!res2.ok) throw new Error(`"${praeparat.bezeichnung}" konnte nicht gelöscht werden (${result2.error || 'Fehler'})`);
        },
        newMedikament() {
            const blank = { id: null, med_typ_id: this.selected.__nichtZugeordnet ? null : this.selected.id };
            for (const [name, def] of Object.entries(this.abgabeFields)) {
                blank[name] = def.default !== undefined ? def.default : (def.type === 'float' || def.type === 'int' ? 0 : '');
            }
            this.medForm = blank;
            if (this.selected.__nichtZugeordnet) this.praeparatSucheZuruecksetzen();
        },
        editMedikament(m) {
            this.medForm = { ...m };
            if (this.selected.__nichtZugeordnet) this.praeparatSucheZuruecksetzen();
        },
        async saveMedikament() {
            const isNew = !this.medForm.id;
            // bezeichnung/t_bezeichnung nur beim Neuanlegen von der
            // Pflichtfeld-Pruefung ausnehmen - server-seitig
            // (medikament_berechne_preise() in zentral-api.php)
            // werden sie dann aus dem Praeparatnamen automatisch
            // gebildet ("minimale Abgabeeinheit"), genau wie im
            // Original. Beim Bearbeiten bleibt beides Pflicht (kein
            // Autofill beim Aendern, siehe dortiger Kommentar).
            const missing = Object.entries(this.abgabeFields).some(
                ([name, def]) => def.required && !(isNew && (name === 'bezeichnung' || name === 't_bezeichnung'))
                    && !String(this.medForm[name] || '').trim()
            );
            if (missing || (this.selected.__nichtZugeordnet && !this.medForm.med_typ_id)) {
                this.showMessage('Bitte alle Pflichtfelder (inkl. Präparat) ausfüllen', 'warning');
                return;
            }
            this.saving = true;
            try {
                const payload = { ...this.medForm, med_typ_id: this.selected.__nichtZugeordnet ? this.medForm.med_typ_id : this.selected.id };
                const url = isNew
                    ? './zentral-api.php?action=medikament/create'
                    : `./zentral-api.php?action=medikament/update/${this.medForm.id}`;
                const res = await this.apiFetch(url, {
                    method: isNew ? 'POST' : 'PUT',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload),
                });
                const result = await res.json();
                if (!res.ok) throw new Error(result.error || 'Fehler beim Speichern');
                this.showMessage(isNew ? 'Abgabeeinheit angelegt' : 'Änderungen gespeichert', 'success');
                this.medForm = null;
                // Volles Neuladen statt Diffing - stellt sicher, dass
                // ein serverseitig neu berechneter AMPreisV-Preis
                // sofort sichtbar wird (gleiche Begruendung wie beim
                // Reload in saveItem()).
                await this.loadMedikamenteListe();
            } catch (error) {
                this.showMessage(error.message, 'danger');
            } finally {
                this.saving = false;
            }
        },
        // Laedt Referenzzahlen (Behandlungspositionen/Wareneingaenge/
        // Standardbehandlungen) fuer die uebergebenen Abgabeeinheit-
        // IDs nach, sofern noch nicht gecacht - rein informativ,
        // damit vor dem Loeschen (besonders im "Nicht
        // zugeordnet"-Bereich, siehe Kopfkommentar beim Endpunkt in
        // zentral-api.php) sichtbar ist, wie viel an einer
        // vermeintlich unwichtigen Zeile haengt.
        async ladeMedikamentReferenzen(ids) {
            const fehlende = ids.filter(id => !(id in this.medikamentReferenzen));
            if (!fehlende.length) return;
            try {
                const res = await this.apiFetch('./zentral-api.php?action=medikament/referenzen', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ ids: fehlende }),
                });
                if (!res.ok) return;
                const data = await res.json();
                this.medikamentReferenzen = { ...this.medikamentReferenzen, ...data };
            } catch (error) {
                // Rein informative Anzeige - bei Fehlschlag bleibt
                // die Spalte bei "…", blockiert aber nicht das
                // eigentliche Bearbeiten/Loeschen.
            }
        },
        referenzSumme(id) {
            const r = this.medikamentReferenzen[id];
            if (!r) return 0;
            return r.vs_behposition + r.vs_med_zugang + r.vs_stapos;
        },
        referenzHinweis(id) {
            const r = this.medikamentReferenzen[id];
            if (!r || this.referenzSumme(id) === 0) return '';
            const zuletzt = r.letzte_verwendung ? `, zuletzt verwendet ${r.letzte_verwendung}` : '';
            return ` (${r.vs_behposition} Behandlungsposition(en), ${r.vs_med_zugang} Wareneingang/-gänge, ${r.vs_stapos} Standardbehandlung(en) betroffen${zuletzt}!)`;
        },
        async deleteMedikament(m) {
            await this.ladeMedikamentReferenzen([m.id]);
            const warnung = `Abgabeeinheit "${m.bezeichnung || ('ID ' + m.id)}" wirklich löschen?${this.referenzHinweis(m.id)}`;
            if (!await this.confirmText(warnung, 'Löschen')) return;
            try {
                const res = await this.apiFetch(`./zentral-api.php?action=medikament/delete/${m.id}`, { method: 'DELETE' });
                const result = await res.json();
                if (!res.ok) throw new Error(result.error || 'Fehler beim Löschen');
                this.showMessage('Abgabeeinheit gelöscht', 'success');
                await this.loadMedikamenteListe();
            } catch (error) {
                this.showMessage(error.message, 'danger');
            }
        },
        async saveItem() {
            if (this.isMedikament && this.selected?.__nichtZugeordnet) return;
            const missing = Object.entries(this.currentFields).some(
                ([name, def]) => def.required && !String(this.selected[name] || '').trim()
            );
            if (missing) {
                this.showMessage('Bitte alle Pflichtfelder ausfüllen', 'warning');
                return;
            }

            this.saving = true;
            try {
                const isNew = !this.selected.id;
                // Bei 'medikament' zeigt die Sidebar Praeparate
                // (vs_med_typ) - das Kopf-Formular speichert deshalb
                // gegen med_typ/*, nicht gegen medikament/* (das ist
                // jetzt ausschliesslich fuer die Kind-Zeilen ueber
                // saveMedikament() zustaendig).
                const targetModule = this.isMedikament ? 'med_typ' : this.activeModule;
                const url = isNew
                    ? `./zentral-api.php?action=${targetModule}/create`
                    : `./zentral-api.php?action=${targetModule}/update/${this.selected.id}`;

                const res = await this.apiFetch(url, {
                    method: isNew ? 'POST' : 'PUT',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(this.selected)
                });
                const result = await res.json();
                if (!res.ok) throw new Error(result.error || 'Fehler beim Speichern');

                // Server berechnet bei manchen Feldern (z.B. preis/
                // t_vk/t_ek bei Medikamenten, preis bei Impfungen -
                // siehe medikament_berechne_preise()/
                // impfung_berechne_preis() in zentral-api.php) beim
                // Speichern selbst Werte, die create/update NICHT
                // zurueckliefern - ohne Neuladen wuerden Formular und
                // Liste weiter den alten (meist leeren/0) Client-
                // Wert zeigen, obwohl die DB schon den berechneten
                // Wert enthaelt.
                const savedId = isNew ? result.id : this.selected.id;
                await this.loadItems();
                const frisch = this.items.find(i => String(i.id) === String(savedId));
                if (frisch) this.selectItem(frisch);

                this.showMessage(isNew ? 'Eintrag erstellt' : 'Änderungen gespeichert', 'success');
            } catch (error) {
                this.showMessage(error.message, 'danger');
            } finally {
                this.saving = false;
            }
        },
        async deleteItem() {
            if (this.isMedikament) {
                if (this.selected.__nichtZugeordnet) return;
                const kinder = this.kinderVon(this.selected.id);
                await this.ladeMedikamentReferenzen(kinder.map(k => k.id));
                const warnung = kinder.length
                    ? `"${this.selected.bezeichnung}" wird zusammen mit ${kinder.length} Abgabeeinheit(en) unwiderruflich gelöscht:\n` +
                      kinder.map(k => `- ${k.bezeichnung || ('(ohne Bezeichnung, ID ' + k.id + ')')}${this.referenzHinweis(k.id)}`).join('\n') +
                      `\n\nFortfahren?`
                    : `"${this.selected.bezeichnung}" wirklich löschen?`;
                if (!await this.confirmText(warnung, 'Löschen')) return;

                this.saving = true;
                try {
                    await this.loescheKinderUndPraeparat(this.selected, kinder);
                    this.showMessage('Präparat gelöscht', 'success');
                    this.selected = null;
                    await this.loadItems();
                } catch (error) {
                    this.showMessage(error.message, 'danger');
                    await this.loadItems();
                } finally {
                    this.saving = false;
                }
                return;
            }

            if (!await this.confirmText('Diesen Eintrag wirklich löschen?', 'Löschen')) return;

            this.saving = true;
            try {
                const res = await this.apiFetch(
                    `./zentral-api.php?action=${this.activeModule}/delete/${this.selected.id}`,
                    { method: 'DELETE' }
                );
                const result = await res.json();
                if (!res.ok) throw new Error(result.error || 'Fehler beim Löschen');

                this.items = this.items.filter(i => i.id !== this.selected.id);
                this.selected = null;
                this.showMessage('Eintrag gelöscht', 'success');
            } catch (error) {
                this.showMessage(error.message, 'danger');
            } finally {
                this.saving = false;
            }
        },
        async batchDelete() {
            if (this.isMedikament) {
                const ausgewaehlt = this.items.filter(p => this.selectedIds.includes(p.id));
                const alleKinder = ausgewaehlt.flatMap(p => this.kinderVon(p.id));
                await this.ladeMedikamentReferenzen(alleKinder.map(k => k.id));
                const gesamtKinder = alleKinder.length;
                const gesamtReferenzen = alleKinder.reduce((s, k) => s + this.referenzSumme(k.id), 0);
                const details = ausgewaehlt.map(p => {
                    const kinder = this.kinderVon(p.id);
                    const refs = kinder.reduce((s, k) => s + this.referenzSumme(k.id), 0);
                    return `- ${p.bezeichnung} (${kinder.length} Abgabeeinheit(en)${refs ? ', ' + refs + ' Referenz(en) betroffen!' : ''})`;
                }).join('\n');
                if (!await this.confirmText(
                    `${ausgewaehlt.length} Präparat(e) inkl. insgesamt ${gesamtKinder} Abgabeeinheit(en) unwiderruflich löschen` +
                    `${gesamtReferenzen ? ` (insgesamt ${gesamtReferenzen} Referenzen betroffen!)` : ''}:\n` +
                    `${details}\n\nFortfahren?`, 'Löschen'
                )) return;

                this.saving = true;
                let erfolgreich = 0;
                const fehler = [];
                for (const p of ausgewaehlt) {
                    try {
                        await this.loescheKinderUndPraeparat(p, this.kinderVon(p.id));
                        erfolgreich++;
                    } catch (error) {
                        fehler.push(error.message);
                    }
                }
                this.selectedIds = [];
                this.batchMode = false;
                await this.loadItems();
                this.showMessage(
                    fehler.length
                        ? `${erfolgreich} von ${ausgewaehlt.length} Präparaten gelöscht. Fehler: ${fehler.join(' | ')}`
                        : `${erfolgreich} Präparat(e) gelöscht`,
                    fehler.length ? 'warning' : 'success'
                );
                this.saving = false;
                return;
            }

            if (!await this.confirmText(`${this.selectedIds.length} Einträge wirklich löschen?`, 'Löschen')) return;

            this.saving = true;
            try {
                const res = await this.apiFetch('./zentral-api.php?action=batch/delete', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ module: this.activeModule, ids: this.selectedIds })
                });
                const result = await res.json();
                if (!res.ok) throw new Error(result.error || 'Fehler beim Löschen');

                this.items = this.items.filter(i => !this.selectedIds.includes(i.id));
                this.selectedIds = [];
                this.batchMode = false;
                this.showMessage(`${result.deleted} Einträge gelöscht`, 'success');
            } catch (error) {
                this.showMessage(error.message, 'danger');
            } finally {
                this.saving = false;
            }
        },
        exportData() {
            window.location.href = `./zentral-api.php?action=export&module=${this.activeModule}`;
        },
        cancelEdit() {
            this.selected = null;
            this.medForm = null;
            this.batchMode = false;
            this.selectedIds = [];
        }
    },
    watch: {
        // Ab-/Wiederaufbau von TinyMCE bei jedem Wechsel des
        // editierten Eintrags (neuer Eintrag, anderer Eintrag,
        // abgewaehlt) - siehe initRichtext()/teardownRichtext().
        selected(newVal) {
            this.teardownRichtext();
            if (newVal && this.richtextFieldName) {
                this.$nextTick(() => this.initRichtext());
            }
        },
        // Laedt Referenzzahlen nach, sobald sich die angezeigte
        // Abgabeeinheiten-Liste aendert (Praeparat gewechselt, neue
        // Abgabeeinheit gespeichert/geloescht, "Nicht
        // zugeordnet"-Ansicht geoeffnet) - siehe
        // ladeMedikamentReferenzen().
        kinder(neueKinder) {
            if (this.isMedikament && neueKinder.length) {
                this.ladeMedikamentReferenzen(neueKinder.map(k => k.id));
            }
        }
    },
    async mounted() {
        await Promise.all([this.loadItems(), this.loadRefOptions()]);
    }
}).component('app-alert', App26Alert).component('app-loading', App26Loading).mount('#app');
