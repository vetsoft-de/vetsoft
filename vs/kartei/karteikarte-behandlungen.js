// karteikarte-behandlungen.js
// Methoden des "Behandlungen"-Tabs der Karteikarte, ausgelagert aus dem vorher
// ueber 1000 Zeilen langen methods-Block von karteikarte.php (gleiche
// Technik wie app26Mixin: ein Vue-Mixin, das per <script>-Tag vor dem
// Haupt-Script geladen und dort per mixins:[...] eingebunden wird - reine
// Verschiebung, keine Verhaltensaenderung).
const KarteiBehandlungenMixin = {
    data() {
        return { diagnoseFocused: false };
    },
    computed: {
        // Anders als die reinen Suchfelder (app.js::App26RecentSearches-
        // Nutzung dort) ist die Diagnose ein Freitextfeld ohne eigene Suche -
        // die Vorschlagsliste filtert deshalb schon waehrend des Tippens
        // (Teilstring-Treffer), nicht erst wenn das Feld leer ist.
        diagnoseSuggestions() {
            if (!this.diagnoseFocused || !this.behandlungForm) return [];
            const q = (this.behandlungForm.diagnose || '').trim().toLowerCase();
            const all = this.recentSearchGet('behandlung_diagnose');
            return q ? all.filter(v => v.toLowerCase() !== q && v.toLowerCase().includes(q)) : all;
        }
    },
    methods: {
        pickDiagnoseSuggestion(v) {
            this.behandlungForm.diagnose = v;
            this.diagnoseFocused = false;
        },
        newBehandlung() {
            this.activeTab = 'behandlungen';
            this.behandlungForm = {
                id: null, datum: this.todayIso(), diagnose: '', tierarzt: '',
                wiederbestellt: '', pat_gewicht: 0, abgeschlossen: false, text: '',
            };
        },
        editBehandlung() {
            this.behandlungForm = { ...this.selectedBehandlung };
        },
        async deleteBehandlung() {
            if (!this.selectedBehandlung) return;
            this.saving = true;
            try {
                const res = await this.apiFetch(`./karteikarte-api.php?action=behandlung/delete/${this.selectedBehandlung.id}`, { method: 'DELETE' });
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Fehler beim Löschen');
                this.showMessage('Behandlung gelöscht');
                this.selectedBehandlung = null;
                await this.loadBehandlungen();
                await this.loadPatient();
            } catch (error) {
                this.showMessage(error.message, 'danger');
            } finally {
                this.saving = false;
            }
        },
        async copyBehandlung() {
            if (!this.selectedBehandlung) return;
            this.saving = true;
            try {
                const res = await this.apiFetch(`./karteikarte-api.php?action=behandlung/copy/${this.selectedBehandlung.id}`, { method: 'POST' });
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Fehler beim Kopieren');
                this.showMessage('Behandlung kopiert');
                await this.loadBehandlungen();
                await this.loadPatient();
                const copy = this.behandlungen.find(b => b.id === data.id);
                if (copy) await this.selectBehandlung(copy);
            } catch (error) {
                this.showMessage(error.message, 'danger');
            } finally {
                this.saving = false;
            }
        },
        async insertTextbaustein() {
            if (!this.textbausteinId || !this.behandlungForm) return;
            try {
                const params = new URLSearchParams({
                    textbaustein_id: this.textbausteinId,
                    besitzer_id: this.besitzerId || '',
                    patient_id: this.patientId || '',
                    behandlung_id: this.behandlungForm.id || '',
                });
                const res = await this.apiFetch(`./karteikarte-api.php?action=behandlung/merge-textbaustein&${params}`);
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Fehler beim Einfügen');
                this.insertAtCursor(this.$refs.behtextArea, this.behandlungForm, 'text', data.text);
            } catch (error) {
                this.showMessage(error.message, 'danger');
            }
        },
        async saveBehandlung() {
            if (!String(this.behandlungForm.datum ?? '').trim()) {
                this.showMessage('Datum ist erforderlich', 'warning');
                return;
            }
            this.saving = true;
            try {
                const isNew = !this.behandlungForm.id;
                const payload = { ...this.behandlungForm, patient_id: this.patientId };
                const url = isNew
                    ? './karteikarte-api.php?action=behandlung/create'
                    : `./karteikarte-api.php?action=behandlung/update/${this.behandlungForm.id}`;
                const res = await this.apiFetch(url, {
                    method: isNew ? 'POST' : 'PUT',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const result = await res.json();
                if (!res.ok) throw new Error(result.error || 'Fehler beim Speichern');
                this.recentSearchSave('behandlung_diagnose', payload.diagnose);
                this.showMessage(isNew ? 'Behandlung angelegt' : 'Änderungen gespeichert', 'success');
                this.behandlungForm = null;
                await this.loadBehandlungen();
                await this.loadPatient();
                await this.selectBehandlung({ id: result.id });
            } catch (error) {
                this.showMessage(error.message, 'danger');
            } finally {
                this.saving = false;
            }
        },
    }
};
