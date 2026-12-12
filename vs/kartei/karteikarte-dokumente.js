// karteikarte-dokumente.js
// Methoden des "Dokumente"-Tabs der Karteikarte, ausgelagert aus dem vorher
// ueber 1000 Zeilen langen methods-Block von karteikarte.php (gleiche
// Technik wie app26Mixin: ein Vue-Mixin, das per <script>-Tag vor dem
// Haupt-Script geladen und dort per mixins:[...] eingebunden wird - reine
// Verschiebung, keine Verhaltensaenderung).
//
// Dokumenttexte (vs_behdoc.memo) sind seit der klassischen Oberflaeche HTML
// (TinyMCE/CKEditor-Ausgabe, Mustertexte, behdoc_ausdruck.php druckt per
// writeHTMLCell). Anzeige daher als HTML in einem Sandbox-iframe, Bearbeiten
// im TinyMCE. Reine Textnotizen (z.B. "DICOM: /pfad.dcm") bleiben Text.
const BEHDOC_HTML_RE = /<\/?(html|body|p|br|div|span|table|tr|td|ul|ol|li|b|i|u|strong|em|h[1-6]|font)\b[^>]*>/i;

const KarteiDokumenteMixin = {
    data() {
        return { behdocRichtext: false };
    },
    watch: {
        // Nur bei Neuzuweisung (neues/anderes Dokument oder Schliessen),
        // nicht bei jeder Textaenderung.
        behdocForm(form) {
            this.teardownBehdocEditor();
            this.behdocRichtext = !!form && (!form.memo || this.isHtmlMemo(form.memo));
            if (this.behdocRichtext) this.$nextTick(() => this.initBehdocEditor());
        },
        activeTab(key) {
            if (key !== 'dokumente') this.behdocForm = null;
        },
    },
    methods: {
        isHtmlMemo(memo) {
            return BEHDOC_HTML_RE.test(memo || '');
        },
        behdocSrcdoc(memo) {
            const style = '<style>html,body{margin:0;padding:4px 6px;font:13px/1.4 system-ui,sans-serif;color:#495057;overflow-x:hidden}'
                + 'p{margin:0 0 .3em}table{border-collapse:collapse}td,th{padding:2px 6px}</style>';
            return style + memo;
        },
        fitBehdocFrame(e) {
            const frame = e.target;
            try {
                const doc = frame.contentDocument;
                if (doc && doc.documentElement) frame.style.height = (doc.documentElement.scrollHeight + 4) + 'px';
            } catch (_) { /* ohne Zugriff bleibt die CSS-Hoehe */ }
        },
        initBehdocEditor() {
            if (typeof tinymce === 'undefined' || !this.behdocForm || !document.getElementById('behdoc-memo-editor')) return;
            tinymce.init({
                selector: '#behdoc-memo-editor',
                language: 'de',
                height: 320,
                menubar: false,
                statusbar: false,
                plugins: ['advlist lists table paste code charmap textcolor'],
                toolbar: 'undo redo | bold italic underline | forecolor | alignleft aligncenter alignright | bullist numlist | table | code',
                setup: (editor) => {
                    editor.on('change keyup undo redo SetContent', () => {
                        if (this.behdocForm) this.behdocForm.memo = editor.getContent();
                    });
                },
            });
        },
        teardownBehdocEditor() {
            if (typeof tinymce === 'undefined') return;
            const inst = tinymce.get('behdoc-memo-editor');
            if (inst) inst.remove();
        },
        behdocEditor() {
            return (this.behdocRichtext && typeof tinymce !== 'undefined') ? tinymce.get('behdoc-memo-editor') : null;
        },
        fileUrl(behdocId) {
            return `./karteikarte-api.php?action=behdoc/file/${behdocId}`;
        },
        async loadBehdocs() {
            if (!this.selectedBehandlung) return;
            const res = await this.apiFetch(`./karteikarte-api.php?action=behdoc/list&behandlung_id=${this.selectedBehandlung.id}`);
            this.behdocs = await res.json();
            this.setAnhangAnzahl('dokumente_anzahl', this.behdocs.length);
        },
        newBehdoc() {
            this.behdocForm = { id: null, bezeichnung: '', memo: '', has_file: false };
            this.behdocFile = null;
        },
        editBehdoc(d) {
            this.behdocForm = { ...d };
            this.behdocFile = null;
        },
        onFileChange(e) {
            this.behdocFile = e.target.files[0] || null;
        },
        async fetchMergedMustertext() {
            const params = new URLSearchParams({
                mustertext_id: this.mustertextId,
                besitzer_id: this.besitzerId || '',
                patient_id: this.patientId || '',
                behandlung_id: this.selectedBehandlung ? this.selectedBehandlung.id : '',
            });
            const res = await this.apiFetch(`./karteikarte-api.php?action=behdoc/merge-mustertext&${params}`);
            const data = await res.json();
            if (!res.ok) throw new Error(data.error || 'Fehler beim Einfügen');
            return data.text;
        },
        async insertMustertext() {
            if (!this.mustertextId || !this.behdocForm) return;
            try {
                const text = await this.fetchMergedMustertext();
                const ed = this.behdocEditor();
                if (ed) { ed.insertContent(text); this.behdocForm.memo = ed.getContent(); return; }
                this.insertAtCursor(this.$refs.behdocMemoArea, this.behdocForm, 'memo', text);
            } catch (error) {
                this.showMessage(error.message, 'danger');
            }
        },
        async replaceMustertext() {
            if (!this.mustertextId || !this.behdocForm) return;
            try {
                const text = await this.fetchMergedMustertext();
                const ed = this.behdocEditor();
                if (ed) ed.setContent(text);
                this.behdocForm.memo = ed ? ed.getContent() : text;
            } catch (error) {
                this.showMessage(error.message, 'danger');
            }
        },
        async saveBehdoc() {
            this.saving = true;
            try {
                const ed = this.behdocEditor();
                if (ed) this.behdocForm.memo = ed.getContent();
                const fd = new FormData();
                fd.append('bezeichnung', this.behdocForm.bezeichnung);
                fd.append('memo', this.behdocForm.memo || '');
                fd.append('behandlung_id', this.selectedBehandlung.id);
                fd.append('patient_id', this.patientId);
                if (this.behdocFile) fd.append('file', this.behdocFile);

                const isNew = !this.behdocForm.id;
                const url = isNew
                    ? './karteikarte-api.php?action=behdoc/create'
                    : `./karteikarte-api.php?action=behdoc/update/${this.behdocForm.id}`;
                const res = await this.apiFetch(url, { method: 'POST', body: fd });
                const result = await res.json();
                if (!res.ok) throw new Error(result.error || 'Fehler beim Speichern');
                this.showMessage(isNew ? 'Dokument angelegt' : 'Änderungen gespeichert', 'success');
                this.behdocForm = null;
                await this.loadBehdocs();
            } catch (error) {
                this.showMessage(error.message, 'danger');
            } finally {
                this.saving = false;
            }
        },
        async deleteBehdoc(d) {
            try {
                const res = await this.apiFetch(`./karteikarte-api.php?action=behdoc/delete/${d.id}`, { method: 'DELETE' });
                const result = await res.json();
                if (!res.ok) throw new Error(result.error || 'Fehler beim Löschen');
                this.showMessage('Dokument gelöscht', 'success');
                await this.loadBehdocs();
            } catch (error) {
                this.showMessage(error.message, 'danger');
            }
        },
    }
};
