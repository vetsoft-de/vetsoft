// karteikarte-patient.js
// Methoden rund um Besitzer/Patient im Kopf der Karteikarte (Patienten-Infos,
// neuer Patient, Besitzerwechsel, Wartezimmer-Status, Patienten-Umschalter),
// 2026-11 aus karteikarte.php ausgelagert - gleiche Technik wie die
// Tab-Mixins (karteikarte-labor.js usw.), reine Verschiebung.
const KarteiPatientMixin = {
    methods: {
        togglePatientInfo() {
            this.patientInfoOpen = !this.patientInfoOpen;
        },
        async toggleNeuerPatient() {
            this.neuerPatientOpen = !this.neuerPatientOpen;
            if (this.neuerPatientOpen) {
                this.neuerPatientForm = { name: '', tierart: '' };
                if (!this.tierartOptions.length) {
                    const res = await this.apiFetch('./kartei-api.php?action=lookups');
                    const data = await res.json();
                    this.tierartOptions = data.tierart || [];
                }
            }
        },
        async saveNeuerPatient() {
            if (!this.neuerPatientForm.name.trim()) {
                this.showMessage('Name ist erforderlich', 'warning');
                return;
            }
            this.saving = true;
            try {
                const res = await this.apiFetch('./kartei-api.php?action=patient/create', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        besitzer_id: this.besitzerId,
                        name: this.neuerPatientForm.name,
                        tierart: this.neuerPatientForm.tierart,
                    }),
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Fehler beim Anlegen');
                this.showMessage('Patient angelegt', 'success');
                this.neuerPatientOpen = false;
                this.neuerPatientForm = null;
                this.patientId = data.id;
                await this.init(true);
            } catch (error) {
                this.showMessage(error.message, 'danger');
            } finally {
                this.saving = false;
            }
        },
        toggleBesitzerwechsel() {
            this.besitzerwechselOpen = !this.besitzerwechselOpen;
            this.wechselQuery = '';
            this.wechselResults = [];
        },
        async doWechselSearch() {
            const q = this.wechselQuery.trim();
            if (q.length < 2) { this.wechselResults = []; return; }
            const res = await this.apiFetch(`./kartei-api.php?action=besitzer/list&q=${encodeURIComponent(q)}`);
            this.wechselResults = await res.json();
        },
        async chooseNeuerBesitzer(owner) {
            this.saving = true;
            try {
                const res = await this.apiFetch(`./kartei-api.php?action=patient/besitzerwechsel/${this.patientId}`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ besitzer_id_neu: owner.id }),
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Fehler beim Besitzerwechsel');
                this.showMessage('Besitzerwechsel durchgeführt', 'success');
                this.besitzerwechselOpen = false;
                this.besitzerId = owner.id;
                this.besitzer = null;
                await this.loadPatient();
                await this.loadWartezimmer();
            } catch (error) {
                this.showMessage(error.message, 'danger');
            } finally {
                this.saving = false;
            }
        },
        async loadWartezimmer() {
            if (!this.besitzerId) return;
            try {
                const res = await this.apiFetch(`./karteikarte-api.php?action=wartezimmer/status&besitzer_id=${this.besitzerId}`);
                const data = await res.json();
                if (res.ok) this.wartezimmer = { ...data, zusatz: '' };
            } catch (error) {
                this.showMessage(error.message, 'danger');
            }
        },
        async saveWartezimmer() {
            this.saving = true;
            try {
                const res = await this.apiFetch('./karteikarte-api.php?action=wartezimmer/update', {
                    method: 'POST',
                    body: JSON.stringify({
                        wartezimmer_id: this.wartezimmer.wartezimmer_id,
                        status: this.wartezimmer.status,
                        zusatz: this.wartezimmer.zusatz,
                        _version: this.wartezimmer._version,
                    }),
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Fehler beim Speichern');
                this.wartezimmer = { ...this.wartezimmer, status: data.status, memo: data.memo, _version: data._version, zusatz: '' };
                this.showMessage('Wartezimmer-Status aktualisiert');
            } catch (error) {
                this.showMessage(error.message, 'danger');
            } finally {
                this.saving = false;
            }
        },
        // Scroll+Pfeil-Navigation fuer den Patienten-Umschalter,
        // Vue-Neubau des klassischen patient_tabs.js (dort per
        // vanilla JS auf festen Element-IDs, hier per $refs).
        scrollPatients(dir) {
            const el = this.$refs.patientScroll;
            if (!el) return;
            el.scrollBy({ left: dir * el.clientWidth * 0.6, behavior: 'smooth' });
        },
        updatePatientArrows() {
            const el = this.$refs.patientScroll;
            if (!el) return;
            const maxScroll = el.scrollWidth - el.clientWidth;
            this.patientArrows.prev = el.scrollLeft > 1;
            this.patientArrows.next = maxScroll > 1 && el.scrollLeft < maxScroll - 1;
        },
        scrollActivePatientIntoView() {
            this.$nextTick(() => {
                const el = this.$refs.patientScroll;
                const active = el && el.querySelector('.patient-tab.active');
                if (active) active.scrollIntoView({ inline: 'center', block: 'nearest' });
                this.updatePatientArrows();
            });
        },
        choosePatient(id) {
            if (id === this.patientId) return;
            this.patientId = id;
            this.selectedBehandlung = null;
            this.behandlungForm = null;
            // URL mitfuehren, damit Reload/Zurueck-Button beim
            // richtigen Patienten bleiben (die URL wurde bisher nur
            // beim ersten Aufruf mit patient_id vorbelegt, ein
            // Patientenwechsel per Klick aenderte sie nicht).
            const url = new URL(window.location.href);
            url.searchParams.set('patient_id', id);
            url.searchParams.delete('behandlung_id');
            history.pushState({}, '', url);
            this.init(true);
        },
    },
};
