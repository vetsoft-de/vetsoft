<?php if (!defined('KARTEI26_SEITE')) { http_response_code(404); exit; } /* Rückruf-Erfassung in der Behandlungsleiste */ ?>
<div v-if="rueckrufOpen" class="behdoc-card kartei-rueckruf mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
        <div>
            <h6 class="mb-0"><i class="bi bi-alarm"></i> Rückruf für {{ patient?.name }}</h6>
            <small class="text-muted">Wird unter „Heute dran“ fällig und bleibt mit dieser Behandlung verknüpft.</small>
        </div>
        <button type="button" class="btn-close" aria-label="Rückrufbereich schließen" @click="rueckrufOpen = false"></button>
    </div>

    <div v-if="patientRueckrufe.length" class="kartei-rueckruf-liste mb-3">
        <div class="small fw-semibold text-muted mb-1">{{ patientRueckrufe.length }} offen{{ patientRueckrufe.length === 1 ? '' : 'e' }} Rückruf{{ patientRueckrufe.length === 1 ? '' : 'e' }} für dieses Tier</div>
        <div v-for="r in patientRueckrufe" :key="r.id" class="kartei-rueckruf-zeile">
            <span class="badge text-bg-light border text-nowrap">fällig {{ displayDate(r.faellig_am) }}</span>
            <span class="kartei-rueckruf-grund">{{ r.grund }}</span>
            <a :href="'../tools/rueckruf.php?rueckruf_id=' + r.id" target="_blank" rel="noopener" class="ms-auto text-nowrap">Bearbeiten</a>
        </div>
    </div>

    <form v-if="perms.can_insert && selectedBehandlung" @submit.prevent="saveRueckruf">
        <div class="row g-2 align-items-end">
            <div class="col-lg-3">
                <label for="kartei-rueckruf-faellig" class="form-label">Fällig am</label>
                <input id="kartei-rueckruf-faellig" type="date" class="form-control" v-model="rueckrufForm.faellig_am" required>
            </div>
            <div class="col-lg-7">
                <label for="kartei-rueckruf-grund" class="form-label">Grund</label>
                <input id="kartei-rueckruf-grund" type="text" class="form-control" v-model="rueckrufForm.grund" maxlength="500" required placeholder="z. B. Ohr kontrollieren, Laborergebnis durchgeben oder Verband wechseln">
            </div>
            <div class="col-lg-2 d-grid">
                <button type="submit" class="btn btn-primary" :disabled="rueckrufSaving">
                    <span v-if="rueckrufSaving" class="loading-spinner me-2"></span><i v-else class="bi bi-plus-circle"></i> Anlegen
                </button>
            </div>
        </div>
        <div class="small text-muted mt-2">
            Bezug: Behandlung vom {{ displayDate(selectedBehandlung.datum) }}<template v-if="selectedBehandlung.diagnose"> · {{ selectedBehandlung.diagnose }}</template>
        </div>
        <div v-if="rueckrufForm.fehler" class="alert alert-danger py-2 mt-2 mb-0">{{ rueckrufForm.fehler }}</div>
    </form>
</div>
