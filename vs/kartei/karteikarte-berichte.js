const KarteiBerichteMixin = {
    data() {
        return { bericht: null };
    },
    watch: {
        patientId() {
            if (this.$refs.berichtDialog?.open) this.$refs.berichtDialog.close();
            this.closeBericht();
        },
    },
    methods: {
        openBericht() {
            // Die Vollansicht liefert ISO, die Liste kann das deutsche Format liefern.
            const datum = this.selectedBehandlung?.datum || this.todayIso();
            const tag = datum.includes('.') ? datum.split('.').reverse().join('-') : datum;
            this.bericht = {
                patientId: this.patientId, vorlage: 'klinik', von: tag, bis: tag,
                notizen: true, text: null, laedt: false, fehler: '', pdfUrl: '',
            };
            this.$refs.berichtDialog.showModal();
        },
        closeBericht() {
            // Ein verspätetes close-Ereignis soll einen neuen Entwurf nicht verwerfen.
            if (this.$refs.berichtDialog?.open) return;
            this.closeBerichtVorschau();
            this.bericht = null;
        },
        async entwurfErstellen() {
            const bericht = this.bericht;
            if (!bericht || bericht.laedt || bericht.text !== null) return;
            bericht.fehler = '';
            if (bericht.von > bericht.bis) {
                bericht.fehler = 'Das Enddatum muss am oder nach dem Startdatum liegen.';
                return;
            }
            bericht.laedt = true;
            try {
                const params = new URLSearchParams({
                    patient_id: bericht.patientId, vorlage: bericht.vorlage, von: bericht.von,
                    bis: bericht.bis, notizen: bericht.notizen ? '1' : '0',
                });
                const res = await this.apiFetch(`./karteikarte-api.php?action=bericht/entwurf&${params}`);
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Der Bericht konnte nicht erstellt werden.');
                if (this.bericht !== bericht || this.patientId !== bericht.patientId) return;
                bericht.text = data.text;
                this.$nextTick(() => this.$refs.berichtText?.focus());
            } catch (error) {
                bericht.fehler = error.message;
            } finally {
                bericht.laedt = false;
            }
        },
        closeBerichtVorschau() {
            if (!this.bericht?.pdfUrl) return;
            URL.revokeObjectURL(this.bericht.pdfUrl);
            this.bericht.pdfUrl = '';
            this.$nextTick(() => this.$refs.berichtText?.focus());
        },
        async berichtPdf(alsVorschau) {
            const bericht = this.bericht;
            if (!bericht?.text?.trim() || bericht.laedt) return;
            if (bericht.pdfUrl) {
                this.downloadBerichtDatei(bericht.pdfUrl, 'pdf');
                return;
            }
            bericht.laedt = true;
            bericht.fehler = '';
            try {
                const res = await this.apiFetch('./karteikarte-api.php?action=bericht/pdf', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ text: bericht.text }),
                });
                if (!res.ok) {
                    const data = await res.json();
                    throw new Error(data.error || 'Das PDF konnte nicht erstellt werden.');
                }
                const pdf = await res.blob();
                if (this.bericht !== bericht || this.patientId !== bericht.patientId) return;
                if (pdf.type !== 'application/pdf') throw new Error('Das PDF konnte nicht erstellt werden.');
                const url = URL.createObjectURL(pdf);
                if (alsVorschau) {
                    bericht.pdfUrl = url;
                    this.$nextTick(() => this.$refs.berichtZurueck?.focus());
                } else {
                    this.downloadBerichtDatei(url, 'pdf');
                    setTimeout(() => URL.revokeObjectURL(url), 1000);
                }
            } catch (error) {
                bericht.fehler = error.message;
            } finally {
                bericht.laedt = false;
            }
        },
        downloadBericht() {
            const url = URL.createObjectURL(new Blob([this.bericht.text], { type: 'text/plain;charset=utf-8' }));
            this.downloadBerichtDatei(url, 'txt');
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        },
        downloadBerichtDatei(url, endung) {
            const { vorlage, patientId, von, bis } = this.bericht;
            const link = document.createElement('a');
            link.href = url;
            link.download = `Bericht-${vorlage}-${patientId}-${von}--${bis}.${endung}`;
            link.click();
        },
    },
};
