// karteikarte-labor.js
// Methoden des "Labor"-Tabs der Karteikarte, ausgelagert aus dem vorher
// ueber 1000 Zeilen langen methods-Block von karteikarte.php (gleiche
// Technik wie app26Mixin: ein Vue-Mixin, das per <script>-Tag vor dem
// Haupt-Script geladen und dort per mixins:[...] eingebunden wird - reine
// Verschiebung, keine Verhaltensaenderung).
const KarteiLaborMixin = {
    methods: {
        async loadLaborus() {
            if (!this.selectedBehandlung) return;
            const res = await this.apiFetch(`./karteikarte-api.php?action=laborus/list&behandlung_id=${this.selectedBehandlung.id}`);
            this.laborusListe = await res.json();
            this.setAnhangAnzahl('labor_anzahl', this.laborusListe.length);
        },
        newLaborus() {
            this.laborusForm = {
                id: null, datum: this.todayIso(), laborwert_id: '', ergebnistext: '',
                wert: 0, labor: (this.lookups.labor && this.lookups.labor[0]) || '', bemerkung: '',
            };
        },
        editLaborus(l) {
            this.laborusForm = { ...l };
        },
        async saveLaborus() {
            this.saving = true;
            try {
                const isNew = !this.laborusForm.id;
                const payload = { ...this.laborusForm, behandlung_id: this.selectedBehandlung.id, patient_id: this.patientId };
                const url = isNew
                    ? './karteikarte-api.php?action=laborus/create'
                    : `./karteikarte-api.php?action=laborus/update/${this.laborusForm.id}`;
                const res = await this.apiFetch(url, {
                    method: isNew ? 'POST' : 'PUT',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const result = await res.json();
                if (!res.ok) throw new Error(result.error || 'Fehler beim Speichern');
                this.showMessage(isNew ? 'Laborwert angelegt' : 'Änderungen gespeichert', 'success');
                this.laborusForm = null;
                await this.loadLaborus();
            } catch (error) {
                this.showMessage(error.message, 'danger');
            } finally {
                this.saving = false;
            }
        },
        async deleteLaborus(l) {
            try {
                const res = await this.apiFetch(`./karteikarte-api.php?action=laborus/delete/${l.id}`, { method: 'DELETE' });
                const result = await res.json();
                if (!res.ok) throw new Error(result.error || 'Fehler beim Löschen');
                this.showMessage('Laborwert gelöscht', 'success');
                await this.loadLaborus();
            } catch (error) {
                this.showMessage(error.message, 'danger');
            }
        },
        // Port von neue_laborus_scilvip_geraet()/neue_laborus_scilvip_auftrag()
        // (labus_functions.php) - Schritt 1 (Geraet waehlen) und Schritt 2
        // (Tierart/Profil/Parameter) hier in einem Formular zusammengefasst,
        // da beide Schritte reine Vorbereitung ohne Server-Schreibzugriff sind.
        async newScilvipOrder() {
            this.scilvipForm = {
                device: '', devices: [], tierart: '', species_id: null,
                profiles: [], device_infos_error: null,
                profile_name: '', params_text: '', description: '',
                mount_issue: null, remounting: false, remount_message: null,
            };
            // Mount-Check schon beim Oeffnen, nicht erst beim Senden - siehe
            // scilvip_mount_ok() (kartei/scilvip.php): ein fehlender
            // CIFS-Mount faellt sonst erst nach dem Ausfuellen des ganzen
            // Formulars auf (oder im schlimmsten Fall gar nicht, wenn Docker
            // beim Container-Start klaglos einen leeren lokalen Ersatzordner
            // angelegt hat).
            try {
                const mres = await this.apiFetch('./karteikarte-api.php?action=scilvip/mount_check');
                const mdata = await mres.json();
                if (mres.ok && !mdata.ok) this.scilvipForm.mount_issue = mdata.message;
            } catch (error) {
                // Mount-Check selbst fehlgeschlagen (z.B. Netzwerkfehler) - nicht
                // blockieren, das eigentliche Senden prueft ohnehin nochmal.
            }
            try {
                const res = await this.apiFetch('./karteikarte-api.php?action=scilvip/devices');
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Fehler beim Abrufen der Geräteliste');
                this.scilvipForm.devices = data;
                this.scilvipForm.device = data[0]?.device || '';
            } catch (error) {
                this.showMessage(error.message, 'danger');
                this.scilvipForm = null;
                return;
            }
            this.onScilvipDeviceChange();
        },
        async onScilvipDeviceChange() {
            if (!this.scilvipForm) return;
            this.scilvipForm.profile_name = '';
            this.scilvipForm.params_text = '';
            try {
                const res = await this.apiFetch(`./karteikarte-api.php?action=scilvip/species&patient_id=${this.patientId}`);
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Fehler beim Ermitteln der Tierart');
                this.scilvipForm.tierart = data.tierart;
                this.scilvipForm.species_id = data.species_id;
            } catch (error) {
                this.showMessage(error.message, 'danger');
                return;
            }
            if (this.scilvipForm.species_id === null) return;
            try {
                const res = await this.apiFetch('./karteikarte-api.php?action=scilvip/device_infos');
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Fehler beim Abrufen der Geräteinfos');
                this.scilvipForm.device_infos_error = data.error;
                const info = (data.infos || []).find(d => d.DeviceName === this.scilvipForm.device);
                this.scilvipForm.profiles = (info && Array.isArray(info.Profiles)) ? info.Profiles : [];
            } catch (error) {
                this.scilvipForm.device_infos_error = error.message;
                this.scilvipForm.profiles = [];
            }
        },
        async sendScilvipOrder() {
            if (!this.scilvipCanSubmit) return;
            this.saving = true;
            this.scilvipForm.mount_issue = null;
            try {
                const params = this.scilvipForm.profile_name ? [] : this.scilvipForm.params_text.split(',').map(p => p.trim());
                const res = await this.apiFetch('./karteikarte-api.php?action=scilvip/order', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        behandlung_id: this.selectedBehandlung.id,
                        patient_id: this.patientId,
                        device: this.scilvipForm.device,
                        species_id: this.scilvipForm.species_id,
                        description: this.scilvipForm.description,
                        profile_name: this.scilvipForm.profile_name,
                        params,
                    }),
                });
                const data = await res.json();
                if (!res.ok) {
                    // scilrequestsdir/scilresultsdir nicht beschreibbar (CIFS-Mount
                    // down) - eigener Hinweis mit Reconnect-Button statt nur Toast,
                    // siehe scilvip_send_order()/scilvip_request_remount() (scilvip.php).
                    if (data.code === 'mount_write_failed') {
                        this.scilvipForm.mount_issue = data.error;
                        return;
                    }
                    throw new Error(data.error || 'Fehler beim Senden des Auftrags');
                }
                this.showMessage(`Auftrag ${data.order_no} gesendet`, 'success');
                this.scilvipForm = null;
                await this.loadLaborus();
            } catch (error) {
                this.showMessage(error.message, 'danger');
            } finally {
                this.saving = false;
            }
        },
        // Stoesst den Host-seitigen CIFS-Remount an (Datei-Trigger, siehe
        // scilvip_request_remount() in scilvip.php und
        // docs/scilvip-cifs-mount.md) und pollt bis zum Ergebnis.
        async requestScilvipRemount() {
            if (!this.scilvipForm) return;
            this.scilvipForm.remounting = true;
            this.scilvipForm.remount_message = null;
            try {
                const res = await this.apiFetch('./karteikarte-api.php?action=scilvip/remount_request', { method: 'POST' });
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Verbindungsaufbau fehlgeschlagen');
                if (data.status === 'cooldown' || data.status === 'error') {
                    this.scilvipForm.remounting = false;
                    this.scilvipForm.remount_message = data.message;
                    return;
                }
                await this.pollScilvipRemount();
            } catch (error) {
                this.scilvipForm.remounting = false;
                this.scilvipForm.remount_message = error.message;
            }
        },
        async pollScilvipRemount(triesLeft = 20) {
            if (!this.scilvipForm) return;
            try {
                const res = await this.apiFetch('./karteikarte-api.php?action=scilvip/remount_status');
                const data = await res.json();
                if (data.status === 'pending' || data.status === 'unknown') {
                    if (triesLeft <= 0) {
                        this.scilvipForm.remounting = false;
                        this.scilvipForm.remount_message = 'Zeitüberschreitung - bitte in ein paar Sekunden erneut versuchen oder IT informieren.';
                        return;
                    }
                    setTimeout(() => this.pollScilvipRemount(triesLeft - 1), 2000);
                    return;
                }
                this.scilvipForm.remounting = false;
                this.scilvipForm.remount_message = data.message || (data.status === 'ok' ? 'Verbindung wiederhergestellt.' : 'Verbindungsaufbau fehlgeschlagen.');
                if (data.status === 'ok') this.scilvipForm.mount_issue = null;
            } catch (error) {
                this.scilvipForm.remounting = false;
                this.scilvipForm.remount_message = error.message;
            }
        },
        // Port von vetabc_dialog.php/reflovet_dialog.php - Feldnamen/-liste
        // siehe vetabcFelder/reflovetFelder oben, muessen zu
        // VETABC_FELDER/REFLOVET_FELDER in karteikarte-api.php passen.
        newGeraetForm(geraet) {
            const felder = geraet === 'vetabc' ? this.vetabcFelder : this.reflovetFelder;
            this.geraetForm = { geraet, werte: Object.fromEntries(felder.map(([key]) => [key, ''])) };
        },
        async saveGeraetForm() {
            this.saving = true;
            try {
                const res = await this.apiFetch('./karteikarte-api.php?action=geraet_labor/insert', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        geraet: this.geraetForm.geraet,
                        behandlung_id: this.selectedBehandlung.id,
                        patient_id: this.patientId,
                        werte: this.geraetForm.werte,
                    }),
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Fehler beim Speichern');
                this.showMessage(`${data.inserted} Laborwert(e) übernommen`, 'success');
                this.geraetForm = null;
                await this.loadLaborus();
            } catch (error) {
                this.showMessage(error.message, 'danger');
            } finally {
                this.saving = false;
            }
        },
    }
};
