<?php
// Synchronisiert das Patienten-Stammgewicht mit der neuesten Behandlung,
// die ein positives Gewicht enthaelt.
function patient_gewicht_recalculate($db, $patientId)
{
    $db->query_params(
        "UPDATE vs_patient SET gewicht = COALESCE((" .
        "SELECT NULLIF(b.pat_gewicht, 0) FROM vs_behandlung b " .
        "WHERE b.patient_id = $1 AND b.pat_gewicht > 0 " .
        "ORDER BY b.datum DESC, b.behandlung_id DESC LIMIT 1" .
        "), gewicht) WHERE patient_id = $1",
        [$patientId]
    );
    if ($db->result === false) {
        api_fail(500, 'Aktuelles Patientengewicht konnte nicht aktualisiert werden.');
    }
    $db->free_result();
}
