<?php if (!defined('KARTEI26_SEITE')) { http_response_code(404); exit; } ?>
<dialog ref="berichtDialog" class="karteibericht-dialog rounded shadow" aria-labelledby="bericht-titel" @close="closeBericht">
    <div v-if="bericht" class="p-3 p-md-4">
        <h2 id="bericht-titel" class="h5 mb-1">Bericht aus Historie erzeugen</h2>
        <p class="text-muted mb-3">{{ patient?.name }}</p>
        <form v-if="bericht.text === null" @submit.prevent="entwurfErstellen">
            <fieldset :disabled="bericht.laedt">
                <div class="row g-3">
                    <div class="col-12">
                        <label for="bericht-vorlage" class="form-label">Vorlage</label>
                        <select id="bericht-vorlage" v-model="bericht.vorlage" class="form-select"
                                @change="bericht.felder = berichtFelder(bericht.vorlage)">
                            <option value="klinik">Kliniküberweisung</option>
                            <option value="versicherung">Versicherungsbericht</option>
                            <option value="labor">Labor-/Diagnosebericht</option>
                        </select>
                    </div>
                    <div class="col-sm-4">
                        <label for="bericht-von" class="form-label">Zeitraum von</label>
                        <input id="bericht-von" type="date" v-model="bericht.von" class="form-control" required>
                    </div>
                    <div class="col-sm-4">
                        <label for="bericht-bis" class="form-label">Zeitraum bis einschließlich</label>
                        <input id="bericht-bis" type="date" v-model="bericht.bis" :min="bericht.von" class="form-control" required>
                    </div>
                    <div class="col-sm-4">
                        <label for="bericht-datum" class="form-label">Berichtsdatum</label>
                        <input id="bericht-datum" type="date" v-model="bericht.datum" class="form-control" required>
                    </div>
                    <div class="col-12">
                        <fieldset>
                            <legend class="fs-6">In den Bericht übernehmen</legend>
                            <label v-for="(label, feld) in {besitzer: 'Besitzerdaten', diagnosen: 'Diagnosen', gewicht: 'Gewicht',
                                      leistungen: 'Leistungen', medikamente: 'Medikamente und Impfungen',
                                      labor: 'Laborbefunde', notizen: 'Freitextnotizen'}" :key="feld" class="form-check">
                                <input type="checkbox" class="form-check-input" v-model="bericht.felder[feld]">
                                {{ label }}
                            </label>
                        </fieldset>
                    </div>
                </div>
                <p v-if="bericht.fehler" class="text-danger mt-3 mb-0" role="alert">{{ bericht.fehler }}</p>
                <button type="submit" class="btn btn-primary mt-3">Entwurf erstellen</button>
            </fieldset>
            <button type="button" class="btn btn-outline-secondary mt-2" @click="$refs.berichtDialog.close()">Abbrechen</button>
            <span v-if="bericht.laedt" class="ms-2 text-muted" role="status">Entwurf wird erstellt …</span>
        </form>
        <div v-else-if="bericht.pdfUrl">
            <iframe :src="bericht.pdfUrl" title="Druckvorschau des Berichts"
                    class="w-100 border rounded karteibericht-pdf"></iframe>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <button type="button" class="btn btn-primary" @click="berichtPdf(false)">PDF herunterladen</button>
                <button type="button" ref="berichtZurueck" class="btn btn-outline-secondary" @click="closeBerichtVorschau">Zurück zum Entwurf</button>
                <button type="button" class="btn btn-outline-secondary" @click="$refs.berichtDialog.close()">Schließen</button>
            </div>
        </div>
        <div v-else>
            <label for="bericht-text" class="form-label">Berichtsentwurf</label>
            <textarea id="bericht-text" ref="berichtText" v-model="bericht.text" class="form-control" rows="16"
                      aria-describedby="bericht-hinweis" :readonly="bericht.laedt"></textarea>
            <p id="bericht-hinweis" class="form-text">Prüfe und ergänze den Entwurf vor der Weitergabe. Beim Schließen wird er verworfen.</p>
            <p class="form-text">Das <strong>bearbeitbare Dokument (.docx)</strong> enthält Titel, Abschnitte und Feldbezeichnungen als bearbeitbare Formatvorlagen. Sie können es in LibreOffice Writer oder Microsoft Word überarbeiten und dort später als PDF exportieren.</p>
            <p v-if="bericht.fehler" class="text-danger" role="alert">{{ bericht.fehler }}</p>
            <p v-if="bericht.laedt" class="text-muted" role="status">Bitte warten …</p>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <button v-if="perms.can_insert && bericht.behandlungId" type="button" class="btn btn-primary"
                        @click="berichtSpeichern" :disabled="bericht.laedt || !bericht.text.trim()">Als Behandlungsdokument speichern</button>
                <button type="button" class="btn btn-outline-primary" @click="berichtPdf(true)" :disabled="bericht.laedt || !bericht.text.trim()">Druckvorschau</button>
                <button type="button" class="btn btn-outline-secondary" @click="berichtPdf(false)" :disabled="bericht.laedt || !bericht.text.trim()">PDF herunterladen</button>
                <button type="button" class="btn btn-outline-secondary" @click="berichtDocx" :disabled="bericht.laedt || !bericht.text.trim()">Bearbeitbares Dokument (.docx)</button>
                <button type="button" class="btn btn-outline-secondary" @click="downloadBericht" :disabled="bericht.laedt || !bericht.text.trim()">Text herunterladen</button>
                <button type="button" class="btn btn-outline-secondary" @click="$refs.berichtDialog.close()">Schließen</button>
            </div>
        </div>
    </div>
</dialog>
