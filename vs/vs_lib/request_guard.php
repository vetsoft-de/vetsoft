<?php
/*
 *      request_guard.php
 *
 *      Entschaerft Request-Variablen, die die Altseiten per
 *          extract($_REQUEST, EXTR_PREFIX_ALL | EXTR_REFS, 'vso');
 *      als $vso_* in den globalen Namensraum holen und direkt in SQL-Text einsetzen
 *      ("... where besitzer_id=$vso_besitzer_id"): Alle Parameter, die auf "_id" enden, sind in
 *      diesem Schema ganzzahlige Schluessel. Enthaelt ein solcher Parameter etwas anderes als eine
 *      Ganzzahl (z. B. "1 OR 1=1" oder "1; DROP TABLE ..."), wird er auf seine fuehrende Ganzzahl
 *      reduziert ((int)"1 OR 1=1" = 1, (int)"abc" = 0). Leere Werte und echte Ganzzahlen bleiben
 *      unveraendert (manche Seiten pruefen auf "").
 *
 *      Aufruf direkt nach dem extract(): vs_request_ids_normalisieren();
 *      Das ist ein zusaetzlicher Schutzgurt - die eigentliche Loesung bleibt query_params().
 *      Der Zaehler tests/sql_baseline.json verhindert, dass neue Stellen ohne Parameter dazukommen.
 */
if (!function_exists('vs_request_ids_normalisieren')) {
    function vs_request_ids_normalisieren($prefix = 'vso_')
    {
        foreach (array_keys($GLOBALS) as $name) {
            if (strpos($name, $prefix) !== 0 || substr($name, -3) !== '_id') {
                continue;
            }
            $wert = $GLOBALS[$name];
            if (is_string($wert) && $wert !== '' && !preg_match('/^-?\d+$/', $wert)) {
                $GLOBALS[$name] = (int)$wert;
            }
        }
    }
}
