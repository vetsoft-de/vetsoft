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
                patientId: this.patientId, vorlage: 'klinik', datum: this.todayIso(), von: tag, bis: tag,
                behandlungId: this.selectedBehandlung?.id, felder: this.berichtFelder('klinik'),
                text: null, laedt: false, fehler: '', pdfUrl: '',
            };
            this.$refs.berichtDialog.showModal();
        },
        berichtFelder(vorlage) {
            return {
                besitzer: true, diagnosen: true, gewicht: true, leistungen: vorlage !== 'labor',
                medikamente: vorlage !== 'labor', labor: vorlage !== 'versicherung', notizen: vorlage !== 'versicherung',
            };
        },
        async berichtSpeichern() {
            const bericht = this.bericht;
            if (!bericht?.text?.trim() || bericht.laedt || !bericht.behandlungId) return;
            bericht.laedt = true;
            bericht.fehler = '';
            try {
                const formular = new FormData();
                formular.set('patient_id', bericht.patientId);
                formular.set('behandlung_id', bericht.behandlungId);
                formular.set('bezeichnung', bericht.titel);
                formular.set('bericht_datum', bericht.datum);
                const absatz = document.createElement('p');
                absatz.textContent = bericht.text;
                formular.set('memo', '<p>' + absatz.innerHTML.replace(/\r?\n/g, '<br>') + '</p>');
                const res = await this.apiFetch('./karteikarte-api.php?action=behdoc/create', {
                    method: 'POST', body: formular,
                });
                if (!res.ok) throw new Error((await res.json()).error || 'Speichern fehlgeschlagen.');
                if (this.bericht !== bericht) return;
                this.$refs.berichtDialog.close();
                this.showMessage('Bericht als Behandlungsdokument gespeichert.', 'success');
                if (this.selectedBehandlung?.id === bericht.behandlungId) await this.loadBehdocs();
            } catch (error) {
                bericht.fehler = error.message;
            } finally {
                bericht.laedt = false;
            }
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
                    bis: bericht.bis, bericht_datum: bericht.datum,
                });
                for (const [feld, aktiv] of Object.entries(bericht.felder)) params.set(feld, aktiv ? '1' : '0');
                const res = await this.apiFetch(`./karteikarte-api.php?action=bericht/entwurf&${params}`);
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Der Bericht konnte nicht erstellt werden.');
                if (this.bericht !== bericht || this.patientId !== bericht.patientId) return;
                bericht.titel = data.text.split('\n', 1)[0];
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
        async berichtDocx() {
            const bericht = this.bericht;
            if (!bericht?.text?.trim() || bericht.laedt) return;
            bericht.laedt = true;
            bericht.fehler = '';
            try {
                const res = await this.apiFetch('./karteikarte-api.php?action=bericht/docx', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ text: bericht.text }),
                });
                if (!res.ok) {
                    let data = {};
                    try { data = await res.json(); } catch (_) {}
                    throw new Error(data.error || 'Das Word-Dokument konnte nicht erstellt werden.');
                }
                const dokument = await res.blob();
                if (this.bericht !== bericht || this.patientId !== bericht.patientId) return;
                if (dokument.type !== 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') {
                    throw new Error('Das Word-Dokument konnte nicht erstellt werden.');
                }
                const url = URL.createObjectURL(dokument);
                this.downloadBerichtDatei(url, 'docx');
                setTimeout(() => URL.revokeObjectURL(url), 1000);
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
