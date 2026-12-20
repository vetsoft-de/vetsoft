// karteikarte-leistungen.js
// Methoden des "Leistungen"-Tabs der Karteikarte, ausgelagert aus dem vorher
// ueber 1000 Zeilen langen methods-Block von karteikarte.php (gleiche
// Technik wie app26Mixin: ein Vue-Mixin, das per <script>-Tag vor dem
// Haupt-Script geladen und dort per mixins:[...] eingebunden wird - reine
// Verschiebung, keine Verhaltensaenderung).
const KarteiLeistungenMixin = {
    methods: {
        async loadBehpositionen() {
            if (!this.selectedBehandlung) return;
            const res = await this.apiFetch(`./karteikarte-api.php?action=behposition/list&behandlung_id=${this.selectedBehandlung.id}`);
            const data = await res.json();
            this.behpositionen = data.items;
            this.behpositionSumme = data.summe;
            await this.loadHumanrezepte();
        },
        async loadHumanrezepte() {
            if (!this.selectedBehandlung) return;
            try {
                const res = await this.apiFetch(`./karteikarte-api.php?action=humanrezept/list&behandlung_id=${this.selectedBehandlung.id}`);
                const data = await res.json();
                if (res.ok) this.humanrezepte = data;
                const configRes = await this.apiFetch('./karteikarte-api.php?action=humanrezept/config');
                const config = await configRes.json();
                if (configRes.ok) this.humanrezeptVorlage = config.zusatzvorlage || '';
            } catch (error) { this.humanrezepte = []; }
        },
        async saveHumanrezeptVorlage() {
            try {
                const res = await this.apiFetch('./karteikarte-api.php?action=humanrezept/config', {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ zusatzvorlage: this.humanrezeptVorlage }),
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Vorlage konnte nicht gespeichert werden');
                this.showMessage('Praxis-Zusatzvorlage gespeichert', 'success');
            } catch (error) { this.showMessage(error.message, 'danger'); }
        },
        async storniereHumanrezept(rezept, grund) {
            const fall = this.selectedBehandlung?.id;
            if (!fall || this.humanrezeptStornoLaeuft || !grund.trim()) return;
            this.humanrezeptStornoLaeuft = true;
            try {
                const res = await this.apiFetch(`./karteikarte-api.php?action=humanrezept/storno/${rezept.id}`, {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ behandlung_id: fall, grund }),
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Storno fehlgeschlagen');
                this.showMessage(`Rezept Nr. ${data.nummer} storniert`, 'success');
                if (this.selectedBehandlung?.id === fall) await this.loadHumanrezepte();
            } catch (error) {
                this.showMessage(error.message, 'danger');
            } finally {
                this.humanrezeptStornoLaeuft = false;
            }
        },
        // Wie loadBehpositionen(), aber fuer den periodischen
        // Hintergrund-Refresh: wenn dieselbe Karteikarte an einer
        // zweiten Station offen ist (z.B. Behandlungszimmer traegt
        // ein Medikament nach, waehrend am Empfang dieselbe Behandlung
        // offen ist), zeigte sich das bisher erst nach F5. Laeuft
        // still (keine Fehlermeldung bei Netzwerk-Hakler) und ruehrt
        // behpositionForm nicht an - eine gerade offene Neu-/
        // Bearbeiten-Eingabe ist eine Kopie (siehe editBehposition())
        // und wird von einem Listen-Refresh nicht beruehrt.
        async refreshBehpositionenSilently() {
            if (!this.selectedBehandlung || this.activeTab !== 'leistungen') return;
            try {
                const res = await this.apiFetch(`./karteikarte-api.php?action=behposition/list&behandlung_id=${this.selectedBehandlung.id}`);
                const data = await res.json();
                if (res.ok) {
                    this.behpositionen = data.items;
                    this.behpositionSumme = data.summe;
                }
            } catch (error) {
                // still
            }
        },
        // Behandlungsleiste (Zeile ~429ff.) zeigt "Bezahlen
        // (Einzelabrechnung)" sobald brutto>0 - wie im Original
        // (behandlungleiste() in position_functions.php, dort per
        // vollem Server-Rerender nach jedem Positions-Submit sofort
        // sichtbar). behposition/create/update/delete aktualisieren
        // brutto/offen aber nur in vs_behandlung, nicht im geladenen
        // selectedBehandlung-Objekt - deshalb hier explizit
        // nachladen, damit der Button ohne Neuauswahl der Behandlung
        // sofort erscheint.
        async refreshBehandlungSumme() {
            if (!this.selectedBehandlung) return;
            const behandlungId = this.selectedBehandlung.id;
            try {
                const res = await this.apiFetch(`./karteikarte-api.php?action=behandlung/get/${behandlungId}`);
                const data = await res.json();
                if (res.ok && this.selectedBehandlung && this.selectedBehandlung.id === behandlungId) {
                    this.selectedBehandlung.brutto = data.brutto;
                    this.selectedBehandlung.offen = data.offen;
                    this.selectedBehandlung.rechnung_id = data.rechnung_id;
                }
            } catch (error) {
                // Stille Aktualisierung im Hintergrund - ein Fehlschlag hier
                // soll das eigentliche Speichern/Loeschen nicht als
                // fehlgeschlagen melden.
            }
        },
        newBehposition() {
            // einzelpreis startet leer/roh (noch nicht mit Faktor verrechnet) -
            // behposLoadedFaktor bleibt daher 1, unabhaengig vom defaultFaktor
            // (siehe Kommentar bei behposVorschau()).
            this.behposLoadedFaktor = 1;
            this.behpositionForm = {
                id: null, typ: 'L', bezeichnung: '', rechbezeichnung: '',
                menge: 1, einzelpreis: 0, mwst: (this.lookups.mwst && this.lookups.mwst[0]) ? this.lookups.mwst[0].value : '19', epreis: 0,
                faktor: this.defaultFaktor, brutto: 0,
            };
            this.syncBehposBrutto();
        },
        editBehposition(p) {
            // p.brutto kommt aus behposition/list (siehe dortiger Kommentar in
            // karteikarte-api.php) und ist der tatsaechlich gespeicherte
            // Endpreis - startet das Formular also mit dem echten aktuellen
            // Wert statt der reinen Menge*Einzelpreis-Vorschau.
            //
            // behposLoadedFaktor merkt sich den beim Laden gueltigen Faktor, damit
            // behposVorschau() ihn aus dem geladenen einzelpreis herausrechnen kann,
            // bevor der (ggf. vom Anwender geaenderte) aktuelle Faktor erneut
            // angewandt wird - sonst wuerde der Faktor doppelt einfliessen (siehe
            // dortiger Kommentar).
            this.behposLoadedFaktor = (p.typ === 'L' && Number(p.faktor) > 0) ? Number(p.faktor) : 1;
            this.behpositionForm = { ...p };
        },
        // Haelt behpositionForm.brutto synchron mit der Menge/Einzelpreis/
        // MwSt/Faktor-Vorschau (behposVorschau, per Watcher dort aufgerufen) -
        // solange der Anwender nicht selbst in das Brutto-Feld tippt, bleibt
        // es also eine reine Live-Vorschau wie zuvor. Sobald direkt
        // hineingetippt wird, "gewinnt" dieser Wert bis zur naechsten
        // Aenderung von Menge/Einzelpreis/MwSt/Faktor (gleiches Verhalten
        // wie das Original-Dreieck Einzelpreis/Netto/Brutto in
        // zeige_behposition()).
        syncBehposBrutto() {
            if (!this.behpositionForm) return;
            this.behpositionForm.brutto = this.behposVorschau.brutto;
        },
        async saveBehposition() {
            this.saving = true;
            try {
                const isNew = !this.behpositionForm.id;
                const payload = { ...this.behpositionForm, behandlung_id: this.selectedBehandlung.id, patient_id: this.patientId };
                // faktor haelt bei typ M/A/I die zweckentfremdete
                // medikament_id/impfung_id ("wegen Bilanzierung") -
                // das Formular zeigt das Feld fuer diese Typen gar
                // nicht an (siehe GOT-Faktor-Eingabe weiter oben, nur
                // v-if typ==='L'), trotzdem hier defensiv aus dem
                // Payload entfernen, damit ein kuenftiger Formular-
                // Umbau nicht versehentlich einen Client-Wert schickt
                // (serverseitig ohnehin nochmal abgesichert).
                if (payload.typ !== 'L') delete payload.faktor;
                const url = isNew
                    ? './karteikarte-api.php?action=behposition/create'
                    : `./karteikarte-api.php?action=behposition/update/${this.behpositionForm.id}`;
                const res = await this.apiFetch(url, {
                    method: isNew ? 'POST' : 'PUT',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const result = await res.json();
                if (!res.ok) throw new Error(result.error || 'Fehler beim Speichern');
                this.showMessage(isNew ? 'Position angelegt' : 'Änderungen gespeichert', 'success');
                this.behpositionForm = null;
                await this.loadBehpositionen();
                await this.refreshBehandlungSumme();
            } catch (error) {
                this.showMessage(error.message, 'danger');
            } finally {
                this.saving = false;
            }
        },
        async deleteBehposition(p) {
            if (p.umwidmung && !await this.confirmText('Position einschließlich der zugehörigen Umwidmungsdokumentation löschen?', 'Löschen')) return;
            try {
                const res = await this.apiFetch(`./karteikarte-api.php?action=behposition/delete/${p.id}`, { method: 'DELETE' });
                const result = await res.json();
                if (!res.ok) throw new Error(result.error || 'Fehler beim Löschen');
                this.showMessage('Position gelöscht', 'success');
                await this.loadBehpositionen();
                await this.refreshBehandlungSumme();
            } catch (error) {
                this.showMessage(error.message, 'danger');
            }
        },
        async doAllSearch(seq) {
            if (seq !== this.allSearchSeq) return;
            const text = this.allText.trim();
            this.allSelectedIndex = 0;
            if (text.length < 2) {
                this.allResults = [];
                this.allError = '';
                this.allMeta = null;
                this.allPreview = null;
                return;
            }
            this.allSearching = true;
            this.allError = '';
            try {
                const res = await this.apiFetch(`./karteikarte-api.php?action=behposition/all-search&text=${encodeURIComponent(text)}`);
                const result = await res.json();
                if (seq !== this.allSearchSeq) return;
                if (!res.ok) {
                    this.allResults = [];
                    this.allMeta = null;
                    this.allPreview = null;
                    this.humanUmwidmungForm = null;
                    this.humanUmwidmungItem = null;
                    this.allError = result.error || 'Fehler bei der Suche';
                    return;
                }
                this.allResults = result.items;
                this.allMeta = { typ: result.typ, tp: result.tp, menge: result.menge };
            } catch (error) {
                if (seq === this.allSearchSeq) this.allError = error.message;
            } finally {
                if (seq === this.allSearchSeq) this.allSearching = false;
            }
        },
        onAllKeydown(e) {
            if (!this.allResults.length) return;
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                this.allSelectedIndex = Math.min(this.allSelectedIndex + 1, this.allResults.length - 1);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                this.allSelectedIndex = Math.max(this.allSelectedIndex - 1, 0);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                const item = this.allResults[this.allSelectedIndex];
                if (item) this.chooseAllResult(item);
            }
        },
        async chooseAllResult(item) {
            if (!this.allMeta || this.allConfirming || this.humanUmwidmungForm) return;
            const isMedication = ['M', 'A'].includes(this.allMeta.typ);
            if (item.humanarzneimittel || isMedication) {
                this.allSelectedIndex = this.allResults.indexOf(item);
                const fall = this.selectedBehandlung.id;
                clearTimeout(this.allPreviewTimer);
                this.allConfirming = true;
                try {
                    await this.loadAllPreview();
                } finally {
                    this.allConfirming = false;
                }
                if (this.selectedBehandlung?.id !== fall || this.allResults[this.allSelectedIndex] !== item) return;
                const tamAbweichung = !!this.allPreview?.tam_pruefung?.abweichung;
                if (!this.allPreview?.humanarzneimittel && !tamAbweichung) {
                    if (!item.humanarzneimittel) {
                        await this.confirmAllResult(item);
                        return;
                    }
                    this.showMessage('Präparat bitte erneut suchen und prüfen.', 'warning');
                    return;
                }
                this.humanUmwidmungItem = item;
                this.humanUmwidmungForm = {
                    indikation: this.selectedBehandlung?.diagnose || '',
                    begruendung: this.allPreview?.tam_pruefung?.abweichung
                        ? `TAM-Listenhinweis: ${this.allPreview.tam_pruefung.arzneimittel || 'Arzneimittel'} ist für die Tierart ${this.allPreview.tam_pruefung.tierart} nicht als zugelassen gelistet. Fachliche Prüfung und Entscheidung dokumentieren.`
                        : (this.allPreview?.apothekenliste_text || ''),
                    tierart: this.patient?.tierart || '',
                    gewicht: this.selectedBehandlung?.pat_gewicht || this.patient?.gewicht || '',
                    grundlage: [
                        this.allPreview?.tam_pruefung?.abweichung
                            ? `HI-Tier TAM-Abgleich: ${this.allPreview.tam_pruefung.znr || ''} / ${this.allPreview.tam_pruefung.pid || ''}; gelistete Tierarten: ${this.allPreview.tam_pruefung.gelistete_tierarten || 'keine'}. Listenhinweis, keine automatische Zulassungsentscheidung.`
                            : (this.allPreview?.umwidmung_grundlage || 'Erklärung: Verschreibung gem. Art. 112 VO (EU) 2019/6 (Umwidmung)'),
                        this.allPreview?.umwidmung_unterschrift || '',
                    ].filter(Boolean).join('\n\n'),
                    pruefdatum: new Date().toLocaleDateString('sv-SE'),
                    apothekenliste_text: this.allPreview?.apothekenliste_text || '',
                    rechnung_text: this.allPreview?.apothekenliste_text || '',
                    beleg_text: this.allPreview?.apothekenliste_text || '',
                    wartezeit: '',
                };
                return;
            }
            await this.confirmAllResult(item);
        },
        cancelHumanUmwidmung() {
            this.humanUmwidmungForm = null;
            this.humanUmwidmungItem = null;
        },
        onHumanUmwidmungEnter(event) {
            // In mehrzeiligen Feldern bleibt Enter ein Zeilenumbruch.
            if (event.target.tagName === 'TEXTAREA' || event.isComposing) return;
            event.preventDefault();
            this.confirmHumanUmwidmung();
        },
        async confirmHumanUmwidmung() {
            if (!this.humanUmwidmungItem || this.allConfirming) return;
            await this.confirmAllResult(this.humanUmwidmungItem, this.humanUmwidmungForm);
        },
        humanrezeptMedikamenteDerBehandlung() {
            return (this.behpositionen || []).filter(p => ['M', 'A'].includes(p.typ));
        },
        startHumanrezept() {
            this.activeTab = 'leistungen';
            this.humanrezeptOpen = true;
            this.humanrezeptForm = null;
            this.humanrezeptPositionId = null;
            this.humanrezeptActiveItem = null;
            this.humanrezeptQueue = [];
            this.humanrezeptSelectedMedIds = [];
            this.humanrezeptManualName = '';
        },
        queueHumanrezeptMedikamente() {
            const selected = new Set((this.humanrezeptSelectedMedIds || []).map(Number));
            for (const p of this.humanrezeptMedikamenteDerBehandlung()) {
                if (!selected.has(Number(p.id))) continue;
                const key = `position-${p.id}`;
                if (!this.humanrezeptQueue.some(item => item.key === key)) {
                    this.humanrezeptQueue.push({ key, position_id: Number(p.id), arzneimittel: p.bezeichnung, erledigt: false });
                }
            }
            this.humanrezeptSelectedMedIds = [];
        },
        addManualHumanrezeptMedikament() {
            const name = (this.humanrezeptManualName || '').trim();
            if (!name) return;
            this.humanrezeptQueue.push({ key: `manual-${Date.now()}-${this.humanrezeptQueue.length}`, position_id: null, arzneimittel: name, erledigt: false });
            this.humanrezeptManualName = '';
        },
        async newHumanrezept(p = null) {
            const b = this.besitzer || {};
            const patient = this.patient || {};
            this.humanrezeptOpen = true;
            this.humanrezeptActiveItem = p && p.key ? p : null;
            this.humanrezeptPositionId = p ? (p.position_id ?? p.id ?? null) : null;
            this.humanrezeptForm = {
                arzneimittel: p ? (p.arzneimittel || p.bezeichnung || '') : '',
                heimtier_bestaetigt: false,
                kein_btm_bestaetigt: false,
                ausgestellt_am: new Date().toLocaleDateString('sv-SE'),
                gueltig_bis: '',
                tierhalter_name: [b.titel, b.vorname, b.name].filter(Boolean).join(' '),
                tierhalter_anschrift: [b.strasse, [b.plz, b.wohnort].filter(Boolean).join(' ')].filter(Boolean).join(', '),
                tier_name: patient.name || '', tierart: patient.tierart || '',
                staerke: '', darreichungsform: '', menge: '', dosierung: '', anwendungsdauer: '',
                verschreibende_person: '', berufsbezeichnung: 'Tierärztin / Tierarzt', praxis_name: '',
                praxis_anschrift: '', praxis_telefon: '', apotheke: '',
                rezeptur: false, rezeptur_zusammensetzung: '', gebrauchsanweisung: '', zusatztext: this.humanrezeptVorlage || '',
            };
            const form = this.humanrezeptForm;
            const fall = this.selectedBehandlung?.id;
            if (!fall) return;
            const params = new URLSearchParams({
                behandlung_id: fall,
                behposition_id: this.humanrezeptPositionId || '',
            });
            try {
                const res = await this.apiFetch(`./karteikarte-api.php?action=humanrezept/vorbelegung&${params}`);
                if (!res.ok) throw new Error();
                const defaults = await res.json();
                if (this.humanrezeptForm !== form || this.selectedBehandlung?.id !== fall) return;
                for (const [feld, wert] of Object.entries(defaults)) {
                    if (form[feld] === '' && wert) form[feld] = wert;
                }
            } catch {
                if (this.humanrezeptForm === form) {
                    this.showMessage('Praxis- und Medikamentendaten konnten nicht vorausgefüllt werden.', 'warning');
                }
            }
        },
        async saveHumanrezept() {
            if (!this.humanrezeptForm || !this.selectedBehandlung) return;
            try {
                const res = await this.apiFetch('./karteikarte-api.php?action=humanrezept/create', {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ ...this.humanrezeptForm, behandlung_id: this.selectedBehandlung.id,
                        patient_id: this.patientId, behposition_id: this.humanrezeptPositionId }),
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Rezept konnte nicht archiviert werden');
                this.showMessage(`Rezept ${data.nummer} unveränderlich archiviert`, 'success');
                window.open(`./karteikarte-api.php?action=humanrezept/print/${data.id}`, '_blank', 'noopener');
                if (this.humanrezeptActiveItem) {
                    const savedKey = this.humanrezeptActiveItem.key;
                    this.humanrezeptQueue = this.humanrezeptQueue.map(item => item.key === savedKey ? { ...item, erledigt: true } : item);
                }
                this.humanrezeptForm = null;
                this.humanrezeptPositionId = null;
                this.humanrezeptActiveItem = null;
                await this.loadHumanrezepte();
            } catch (error) {
                this.showMessage(error.message, 'danger');
            }
        },
        humanrezepteFuerPosition(positionId) {
            return this.humanrezepte.filter(r => Number(r.position_id) === Number(positionId));
        },
        async confirmAllResult(item, umwidmung = null) {
            this.allConfirming = true;
            try {
                const res = await this.apiFetch('./karteikarte-api.php?action=behposition/all-confirm', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        behandlung_id: this.selectedBehandlung.id,
                        patient_id: this.patientId,
                        typ: this.allMeta.typ,
                        tp: this.allMeta.tp,
                        menge: this.allMeta.menge,
                        item_id: item.id,
                        faktor: this.allFaktor || 1,
                        umwidmung: umwidmung,
                    })
                });
                const result = await res.json();
                if (!res.ok) {
                    this.showMessage(result.error || 'Fehler beim Übernehmen', result.lager_links?.length ? 'warning' : 'danger');
                    this.message.lagerLinks = result.lager_links;
                    return;
                }
                this.showMessage(result.warnung ? result.warnung : 'Position übernommen', result.warnung ? 'warning' : 'success');
                this.message.lagerLinks = result.lager_links;
                this.cancelHumanUmwidmung();
                this.allText = '';
                this.allResults = [];
                this.allMeta = null;
                this.allPreview = null;
                await this.loadBehpositionen();
                await this.refreshBehandlungSumme();
            } catch (error) {
                this.showMessage(error.message, 'danger');
            } finally {
                this.allConfirming = false;
            }
        },
        // Live-Vorschau (Preis + Medikamenteninfos) fuer den aktuell
        // hervorgehobenen Treffer - Pendant zu dem, was die Klassik
        // beim Waehlen in der Trefferliste rechts neben der Suche per
        // Ajax einblendete (all_lb_changed() in kartei.js), hier ueber
        // den allPreviewKey-Watcher ausgeloest statt per onchange. Wie
        // im Original bleibt die zuletzt geladene Vorschau stehen, bis
        // die naechste da ist - kein eigener "Lade..."-Zwischenzustand,
        // der beim schnellen Durchwandern der Trefferliste nur staendig
        // aufblitzt, bevor das Zielmedikament erreicht ist.
        async loadAllPreview() {
            const item = this.allResults[this.allSelectedIndex];
            if (!item || !this.allMeta) {
                this.allPreview = null;
                return;
            }
            // Reihenfolge-Schutz: bei schnellem Zeilenwechsel koennte
            // eine ältere Anfrage nach einer neueren zurueckkommen und
            // deren Ergebnis wieder ueberschreiben - ohne den frueheren
            // Lade-Zwischenzustand wuerde das sonst unbemerkt eine
            // falsche Vorschau stehen lassen.
            const seq = ++this.allPreviewSeq;
            try {
                const params = new URLSearchParams({
                    typ: this.allMeta.typ,
                    tp: this.allMeta.tp ? 1 : 0,
                    id: item.id,
                    patient_id: this.patientId,
                    behandlung_id: this.selectedBehandlung?.id || '',
                    menge: this.allMeta.menge,
                    faktor: this.allFaktor || 1,
                });
                const res = await this.apiFetch(`./karteikarte-api.php?action=behposition/all-preview&${params}`);
                const result = await res.json();
                if (seq !== this.allPreviewSeq) return;
                this.allPreview = res.ok ? result : null;
            } catch (error) {
                if (seq === this.allPreviewSeq) this.allPreview = null;
            }
        },
    }
};
