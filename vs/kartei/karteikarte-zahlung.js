// karteikarte-zahlung.js
// Methoden der Behandlungsleiste-Bezahlfunktionen (Einzelabrechnung +
// Sammelzahlung/Kasse), ausgelagert aus dem vorher ueber 1000 Zeilen langen
// methods-Block von karteikarte.php (gleiche Technik wie app26Mixin: ein
// Vue-Mixin, das per <script>-Tag vor dem Haupt-Script geladen und dort per
// mixins:[...] eingebunden wird - reine Verschiebung, keine
// Verhaltensaenderung). Bewusst nicht Teil des "Leistungen"-Tabs, da die
// Behandlungsleiste (und damit diese Aktionen) auf allen Tabs sichtbar ist.
const KarteiZahlungMixin = {
    methods: {
        // Wie behandlungleiste() in position_functions.php (Zeile 368-396,
        // "Bezahlen (Einzelabrechnung)"-Badge bei rechnung_id==0 und
        // er_possible==0): legt trotz des Namens KEINE alte Einzelrechnung/
        // Quittung an, sondern eine normale Sammelrechnung fuer genau diese
        // Behandlung und leitet direkt zur Zahlung weiter (a_ins_einzelrechnung
        // in rechnung.php macht dasselbe klassisch).
        async bezahleEinzelabrechnung() {
            if (!this.selectedBehandlung) return;
            // Tab SOFORT (noch synchron im Klick-Handler) oeffnen, sonst
            // blockieren Browser den window.open()-Aufruf nach den
            // folgenden awaits als Popup (verifiziert: wird selbst nach
            // trivialen awaits als "nicht mehr direkt auf Nutzeraktion"
            // gewertet) - Ziel-URL erst nachtraeglich setzen.
            const zielTab = window.open('', '_blank');
            try {
                const res1 = await this.apiFetch('../rechnung/rechnung-api.php?action=rechnung/create', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        besitzer_id: this.besitzerId,
                        rechnungdatum: this.todayIso(),
                        ausgabeart: 'd',
                    }),
                });
                const data1 = await res1.json();
                if (!res1.ok) throw new Error(data1.error || 'Rechnung konnte nicht angelegt werden');

                const res2 = await this.apiFetch(
                    `../rechnung/rechnung-api.php?action=position/add/${this.selectedBehandlung.id}&rechnung_id=${data1.id}`,
                    { method: 'POST' }
                );
                const data2 = await res2.json();
                if (!res2.ok) throw new Error(data2.error || 'Behandlung konnte nicht zur Rechnung hinzugefügt werden');

                if (zielTab) zielTab.location.href = `../rechnung/rechnung.php?besitzer_id=${this.besitzerId}&rechnung_id=${data1.id}&tab=abrechnung`;
                await this.selectBehandlung(this.selectedBehandlung);
                await this.loadBesitzer();
            } catch (error) {
                if (zielTab) zielTab.close();
                this.showMessage(error.message, 'danger');
            }
        },
        // Port von behbez_dialog.php (make_bez_window()) - Kassen-
        // Sammelzahlung: alle offenen Behandlungen des Besitzers/
        // Patienten oder nur die aktuelle Behandlung OHNE Rechnung
        // direkt quittieren.
        async openSammelzahlung() {
            if (!this.besitzerId) return;
            this.sammelzahlungForm = {
                auswahl: this.selectedBehandlung ? 'beh' : 'bes',
                datum: this.todayIso(),
                typ: 'B',
                quittung: false,
                tse_ignorieren: false,
                gegeben: 0,
                trans: '',
                bemerkung: '',
                summen: { bes_sum: 0, pat_sum: 0, beh_sum: 0 },
                error: '',
            };
            if (!this.zahlweiseListe.length) {
                try {
                    const res = await this.apiFetch('./karteikarte-api.php?action=sammelzahlung/zahlweise');
                    const data = await res.json();
                    if (res.ok) this.zahlweiseListe = data.zahlweise || [];
                } catch (error) {
                    this.showMessage(error.message, 'danger');
                }
            }
            await this.loadSammelzahlungSummen();
        },
        async loadSammelzahlungSummen() {
            if (!this.sammelzahlungForm) return;
            try {
                const params = new URLSearchParams({ besitzer_id: this.besitzerId });
                if (this.patientId) params.set('patient_id', this.patientId);
                if (this.selectedBehandlung) params.set('behandlung_id', this.selectedBehandlung.id);
                const res = await this.apiFetch(`./karteikarte-api.php?action=sammelzahlung/summen&${params}`);
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Fehler beim Ermitteln der offenen Summen');
                this.sammelzahlungForm.summen = data;
            } catch (error) {
                this.showMessage(error.message, 'danger');
            }
        },
        onSammelzahlungAuswahlChange() {
            if (this.sammelzahlungForm) this.sammelzahlungForm.gegeben = 0;
        },
        async submitSammelzahlung() {
            if (!this.sammelzahlungForm) return;
            this.saving = true;
            this.sammelzahlungForm.error = '';
            try {
                const res = await this.apiFetch('./karteikarte-api.php?action=sammelzahlung/insert', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        auswahl: this.sammelzahlungForm.auswahl,
                        besitzer_id: this.besitzerId,
                        patient_id: this.patientId,
                        behandlung_id: this.selectedBehandlung ? this.selectedBehandlung.id : null,
                        datum: this.sammelzahlungForm.datum,
                        typ: this.sammelzahlungForm.typ,
                        quittung: this.sammelzahlungForm.quittung,
                        tse_ignorieren: this.sammelzahlungForm.tse_ignorieren,
                        trans: this.sammelzahlungForm.trans,
                        bemerkung: this.sammelzahlungForm.bemerkung,
                        erwartete_summe: this.sammelzahlungSumme,
                    }),
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Fehler beim Verbuchen der Zahlung');
                this.showMessage(`${data.anzahl_behandlungen} Behandlung(en) bezahlt`
                    + (data.tse_fehler ? ` – TSE-Fehler, Signatur fehlt: ${data.tse_fehler.join(' / ')}` : ''),
                    data.tse_fehler ? 'warning' : 'success');
                if (data.quittung) {
                    window.open(`behbez_quittung.php?time_id=${data.time_id}`, 'quittung', 'width=1000,height=600,top=10,left=10');
                }
                this.sammelzahlungForm = null;
                await this.loadBehandlungen();
                if (this.selectedBehandlung) await this.selectBehandlung(this.selectedBehandlung);
                await this.loadBesitzer();
            } catch (error) {
                this.sammelzahlungForm.error = error.message;
            } finally {
                this.saving = false;
            }
        },
    }
};
