// app.js
// Gemeinsamer Vue-Mixin fuer die "26"-Vue/REST-Seiten (stamm.php,
// besitzerkarte.php, patientenkarte.php, karteikarte.php).
// Vorher in jeder Seite wortgleich dupliziert. Erwartet, dass die einbindende
// Komponente ein `message`-Feld in data() hat.

// Vorher in ueber 30 -26.php-Dateien wortgleich dupliziertes Markup fuer
// Erfolgs-/Fehlermeldung und Ladeanzeige. `white-space: pre-line` ist fuer
// normalen einzeiligen Text wirkungslos, erlaubt aber mehrzeilige Meldungen
// (admin.php nutzte dafuer bisher eine abweichende Variante mit eigenem
// <span>).
const App26Alert = {
    props: ['message'],
    template: `<div v-if="message" class="alert" :class="'alert-' + message.type" role="alert">
        <i class="bi" :class="message.type === 'success' ? 'bi-check-circle' : 'bi-exclamation-circle'"></i>
        <span style="white-space: pre-line;">{{ message.text }}</span>
        <slot></slot>
        <button type="button" class="btn-close" @click="$emit('close')"></button>
    </div>`
};

// Kein eigenes v-if in der Komponente - der Aufrufer steuert Sichtbarkeit
// per v-if="loading" auf dem <app-loading>-Tag selbst, sonst reisst das
// v-if/v-else-if/v-else der umgebenden Liste ab (Vue braucht die Kette auf
// direkt aufeinanderfolgenden Geschwister-Elementen).
const App26Loading = {
    props: { padding: { type: String, default: 'py-4' } },
    template: `<div class="text-center" :class="padding"><div class="loading-spinner"></div></div>`
};

// Ersatz fuer die Browser-eigene Formularverlaufs-Vorschlagsliste (frueher
// z.B. "Schmidt, W" beim erneuten Tippen in einem Suchfeld) - die greift bei
// den Vue-Seiten nicht, weil die Suchfelder AJAX-gebunden sind (v-model)
// statt echter <form>-Uebermittlung mit name-Attribut. @mousedown.prevent
// statt @click, damit der Klick auf einen Eintrag nicht zuerst das
// blur-Event des Suchfelds ausloest (das die Liste sonst schon vor dem
// Klick ausblenden wuerde).
const App26RecentSearches = {
    props: { items: Array, label: { type: String, default: 'Letzte Suchen' } },
    emits: ['pick'],
    template: `<div class="list-group">
        <div class="list-group-item small text-muted py-1 px-2" style="cursor:default;">
            <i class="bi bi-clock-history"></i> {{ label }}
        </div>
        <div v-for="(v, i) in items" :key="i" class="list-group-item list-group-item-action py-1 px-2"
             @mousedown.prevent="$emit('pick', v)">
            {{ v }}
        </div>
    </div>`
};

const app26Mixin = {
    methods: {
        // key = fester Bezeichner pro Suchfeld (z.B. 'wartezimmer_besitzer'),
        // damit die Verlaeufe verschiedener Felder sich nicht mischen.
        recentSearchGet(key) {
            try {
                const raw = localStorage.getItem('vsRecentSearch:' + key);
                return raw ? JSON.parse(raw) : [];
            } catch (e) {
                return [];
            }
        },
        recentSearchSave(key, value) {
            value = (value || '').trim();
            if (value.length < 2) return;
            try {
                let list = this.recentSearchGet(key).filter(v => v.toLowerCase() !== value.toLowerCase());
                list.unshift(value);
                localStorage.setItem('vsRecentSearch:' + key, JSON.stringify(list.slice(0, 8)));
            } catch (e) {
                // localStorage nicht verfuegbar (Privatmodus/voll) - Verlauf einfach uebersprungen
            }
        },
        // Wartezimmer (tools/wartezimmer.php + Startseite): wartezeit_min
        // rechnet wartezimmer-api.php serverseitig (Uhr der Praxis-PCs
        // spielt so keine Rolle); die Listen laden ohnehin alle 15/30s neu.
        wartezeitMin(w) {
            return w && Number.isInteger(w.wartezeit_min) ? w.wartezeit_min : null;
        },
        wartezeitText(w) {
            const min = this.wartezeitMin(w);
            if (min === null) return '';
            if (min < 60) return `${min} Min.`;
            return `${Math.floor(min / 60)} Std. ${String(min % 60).padStart(2, '0')}`;
        },
        // Farbe nur, solange jemand tatsaechlich wartet (Status leer oder
        // "wartet ..."); "im OP"/"zur Abrechnung" usw. bleiben neutral.
        wartezeitKlasse(w) {
            const wartet = !w.status || /wartet/i.test(w.status);
            const min = this.wartezeitMin(w);
            if (!wartet || min === null) return 'text-muted';
            if (min >= 60) return 'text-danger fw-bold';
            if (min >= 30) return 'text-warning-emphasis fw-bold';
            return 'text-muted';
        },
        async apiFetch(url, opts) {
            const res = await fetch(url, opts);
            if (res.status === 401) {
                window.location.href = '../home/login_form.php';
                throw new Error('Nicht angemeldet');
            }
            return res;
        },
        showMessage(text, type = 'info') {
            this.message = { text, type };
            // Nur Erfolgsmeldungen automatisch ausblenden - Fehler/Warnungen
            // (danger/warning) verschwanden bisher nach denselben 5s wie
            // Erfolgsmeldungen, obwohl sie oft erst nach einer laengeren
            // Unterbrechung (z.B. Dateiauswahl beim naechsten Upload-Versuch)
            // gelesen werden. Bleiben jetzt stehen, bis per Schliessen-Button
            // (bereits vorhanden, @click="message = null") oder die naechste
            // Meldung sie ersetzt. Kundenmeldung 2026-08-12.
            if (type === 'success') {
                setTimeout(() => { this.message = null; }, 10000);
            }
        },
        confirmText(text, confirmLabel, danger = true) {
            return this.confirmDialog(this.escapeHtml(text).replaceAll('\n', '<br>'), {
                confirmLabel, confirmClass: danger ? 'btn-danger' : 'btn-primary'
            });
        },
        promptText(title) {
            return this.confirmDialog('', { title, input: true, confirmLabel: 'Anlegen' });
        },
        // Ersetzt window.confirm() (haesslicher, nicht stylbarer Browser-
        // Standarddialog) durch einen Bootstrap-Modal mit gleicher
        // Promise<boolean>-Semantik (true = bestaetigt, false =
        // abgebrochen/Escape/Backdrop-Klick). `message` ist rohes HTML
        // (fuer <br>/<ul>/<strong> etc.) und wird NICHT escaped - dynamische
        // Werte (Namen, Freitext) vorher zwingend durch escapeHtml()
        // schicken, sonst XSS-Luecke.
        confirmDialog(message, opts = {}) {
            return new Promise((resolve) => {
                const id = 'app26-confirm-' + Math.random().toString(36).slice(2);
                const trigger = document.activeElement;
                const el = document.createElement('div');
                el.className = 'modal fade';
                el.id = id;
                el.setAttribute('aria-labelledby', id + '-title');
                el.tabIndex = -1;
                el.innerHTML = `
                    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                        <form class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title" id="${id}-title">${opts.title ?? 'Bitte bestätigen'}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Schließen"></button>
                            </div>
                            <div class="modal-body">${message}</div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">${opts.cancelLabel ?? 'Abbrechen'}</button>
                                <button type="submit" class="btn ${opts.confirmClass ?? 'btn-primary'}" id="${id}-ok">${opts.confirmLabel ?? 'OK'}</button>
                            </div>
                        </form>
                    </div>`;
                const body = el.querySelector('.modal-body');
                let input;
                if (opts.input) {
                    body.innerHTML = `<label class="form-label" for="${id}-input">Bezeichnung</label>
                        <input class="form-control" id="${id}-input" required pattern=".*\\S.*"
                               title="Bitte eine Bezeichnung eingeben">`;
                    input = body.querySelector('input');
                } else {
                    body.id = id + '-message';
                    el.setAttribute('aria-describedby', body.id);
                }
                document.body.appendChild(el);
                const modal = new bootstrap.Modal(el);
                let result = opts.input ? null : false;
                el.addEventListener('shown.bs.modal', () => {
                    (input ?? el.querySelector('.modal-footer button')).focus();
                });
                el.querySelector('form').addEventListener('submit', event => {
                    event.preventDefault();
                    result = input ? input.value.trim() : true;
                    modal.hide();
                });
                el.addEventListener('hidden.bs.modal', () => {
                    modal.dispose();
                    el.remove();
                    trigger?.focus({ preventScroll: true });
                    resolve(result);
                });
                modal.show();
            });
        },
        // Siehe confirmDialog()-Kommentar - fuer dynamische Werte innerhalb
        // von dessen `message` verwenden.
        escapeHtml(str) {
            const div = document.createElement('div');
            div.textContent = String(str ?? '');
            return div.innerHTML;
        }
    }
};
