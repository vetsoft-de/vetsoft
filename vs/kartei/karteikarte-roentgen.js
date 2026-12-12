// karteikarte-roentgen.js
// Methoden des "Roentgen"-Tabs der Karteikarte, ausgelagert aus dem vorher
// ueber 1000 Zeilen langen methods-Block von karteikarte.php (gleiche
// Technik wie app26Mixin: ein Vue-Mixin, das per <script>-Tag vor dem
// Haupt-Script geladen und dort per mixins:[...] eingebunden wird - reine
// Verschiebung, keine Verhaltensaenderung).
const KarteiRoentgenMixin = {
    methods: {
        roentgenFileUrl(roentgenId) {
            return `./karteikarte-api.php?action=roentgen/file/${roentgenId}`;
        },
        // Startet Weasis (auf dem Server als Snap installiert, registriert weasis://) mit der
        // Original-DICOM - nur am Server selbst nutzbar, der Pfad ist dort lokal.
        weasisUrl(pfad) {
            return 'weasis://' + encodeURIComponent(`$dicom:get -l "${pfad}"`);
        },
        async loadRoentgenBilder() {
            if (!this.selectedBehandlung) return;
            const res = await this.apiFetch(`./karteikarte-api.php?action=roentgen/list&behandlung_id=${this.selectedBehandlung.id}`);
            this.roentgenBilder = await res.json();
            this.setAnhangAnzahl('roentgen_anzahl', this.roentgenBilder.length);
        },
        newRoentgen() {
            this.roentgenForm = {
                id: null, bezeichnung: '', nummer: '', kv: 0, mas: 0,
                format: '', raster: '', qualitaet: '', personen: '', memo: '', has_file: false,
            };
            this.roentgenFile = null;
        },
        editRoentgen(r) {
            this.roentgenForm = { ...r };
            this.roentgenFile = null;
        },
        onRoentgenFileChange(e) {
            this.roentgenFile = e.target.files[0] || null;
        },
        async saveRoentgen() {
            this.saving = true;
            try {
                const fd = new FormData();
                for (const key of ['bezeichnung', 'nummer', 'kv', 'mas', 'format', 'raster', 'qualitaet', 'personen', 'memo']) {
                    fd.append(key, this.roentgenForm[key] ?? '');
                }
                fd.append('behandlung_id', this.selectedBehandlung.id);
                fd.append('patient_id', this.patientId);
                if (this.roentgenFile) fd.append('file', this.roentgenFile);

                const isNew = !this.roentgenForm.id;
                const url = isNew
                    ? './karteikarte-api.php?action=roentgen/create'
                    : `./karteikarte-api.php?action=roentgen/update/${this.roentgenForm.id}`;
                const res = await this.apiFetch(url, { method: 'POST', body: fd });
                const result = await res.json();
                if (!res.ok) throw new Error(result.error || 'Fehler beim Speichern');
                this.showMessage(isNew ? 'Röntgenbild angelegt' : 'Änderungen gespeichert', 'success');
                this.roentgenForm = null;
                await this.loadRoentgenBilder();
            } catch (error) {
                this.showMessage(error.message, 'danger');
            } finally {
                this.saving = false;
            }
        },
        async deleteRoentgen(r) {
            try {
                const res = await this.apiFetch(`./karteikarte-api.php?action=roentgen/delete/${r.id}`, { method: 'DELETE' });
                const result = await res.json();
                if (!res.ok) throw new Error(result.error || 'Fehler beim Löschen');
                this.showMessage('Röntgenbild gelöscht', 'success');
                await this.loadRoentgenBilder();
            } catch (error) {
                this.showMessage(error.message, 'danger');
            }
        },
        async addToWorklist(r) {
            try {
                const res = await this.apiFetch(`./karteikarte-api.php?action=roentgen/worklist/${r.id}`, { method: 'POST' });
                const result = await res.json();
                if (!res.ok) throw new Error(result.error || 'Fehler beim Anlegen in der Worklist');
                this.showMessage('In Röntgen-Worklist aufgenommen', 'success');
            } catch (error) {
                this.showMessage(error.message, 'danger');
            }
        },
    }
};
