// Rückruf-Erfassung in der Behandlungsleiste der Karteikarte.
const KarteiRueckrufMixin = {
    methods: {
        rueckrufPlusTage(tage) {
            const datum = new Date(this.todayIso() + 'T12:00:00');
            datum.setDate(datum.getDate() + tage);
            const jahr = datum.getFullYear();
            const monat = String(datum.getMonth() + 1).padStart(2, '0');
            const tag = String(datum.getDate()).padStart(2, '0');
            return `${jahr}-${monat}-${tag}`;
        },
        rueckrufFormZuruecksetzen() {
            this.rueckrufForm = {
                faellig_am: this.rueckrufPlusTage(7),
                grund: '',
                fehler: '',
            };
        },
        async loadPatientRueckrufe() {
            if (!this.patientId) {
                this.patientRueckrufe = [];
                return;
            }
            try {
                const res = await this.apiFetch(`../tools/rueckruf-api.php?action=rueckruf/list&status=offen&patient_id=${this.patientId}`);
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Rückrufe konnten nicht geladen werden');
                this.patientRueckrufe = data;
            } catch (error) {
                this.patientRueckrufe = [];
                this.showMessage(error.message, 'danger');
            }
        },
        async toggleRueckruf() {
            this.rueckrufOpen = !this.rueckrufOpen;
            if (!this.rueckrufOpen) return;
            if (!this.rueckrufForm) this.rueckrufFormZuruecksetzen();
            await this.loadPatientRueckrufe();
        },
        async saveRueckruf() {
            if (!this.rueckrufForm || !this.patientId || !this.selectedBehandlung) return;
            const grund = this.rueckrufForm.grund.trim();
            if (!this.rueckrufForm.faellig_am) {
                this.rueckrufForm.fehler = 'Bitte ein Fälligkeitsdatum wählen.';
                return;
            }
            if (!grund) {
                this.rueckrufForm.fehler = 'Bitte kurz angeben, warum zurückgerufen werden soll.';
                return;
            }
            this.rueckrufSaving = true;
            this.rueckrufForm.fehler = '';
            try {
                const res = await this.apiFetch('../tools/rueckruf-api.php?action=rueckruf/create', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        patient_id: this.patientId,
                        behandlung_id: this.selectedBehandlung.id,
                        faellig_am: this.rueckrufForm.faellig_am,
                        grund,
                    }),
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Rückruf konnte nicht angelegt werden');
                this.showMessage('Rückruf angelegt', 'success');
                this.rueckrufFormZuruecksetzen();
                await this.loadPatientRueckrufe();
            } catch (error) {
                this.rueckrufForm.fehler = error.message;
            } finally {
                this.rueckrufSaving = false;
            }
        },
    },
};
