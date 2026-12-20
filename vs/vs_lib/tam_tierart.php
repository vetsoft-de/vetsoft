<?php
// Abgleich eines Vetsoft-Artikels mit der aktuell gültigen TAM-Packungszeile.
// Die TAM-Liste ist ein Prüfhinweis; nur eine vorhandene Zuordnung mit
// fehlendem Tierart-Flag erzeugt den hier verwendeten Abweichungsstatus.
function tam_tierart_pruefung($db, $medikamentId, $tierart, $pruefdatum = null)
{
    $out = ['abweichung' => false, 'status' => 'nicht_zugeordnet', 'tierart' => (string)$tierart];
    $medikamentId = (int)$medikamentId;
    if ($medikamentId <= 0 || trim((string)$tierart) === '') return $out;

    $db->query("SELECT to_regclass('vs_tam_zuordnung'), to_regclass('vs_tam_arznei')");
    $tables = $db->fetch_row();
    $db->free_result();
    if (!$tables || !$tables[0] || !$tables[1]) {
        $out['status'] = 'katalog_nicht_verfügbar';
        return $out;
    }

    $pruefdatum = is_string($pruefdatum) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $pruefdatum)
        ? $pruefdatum : date('Y-m-d');
    $db->query_params(
        "SELECT a.znr, a.enr, a.pid, a.name, a.katalog, a.tierarten, a.gueltig_von, a.gueltig_bis " .
        "FROM vs_tam_zuordnung z JOIN vs_tam_arznei a ON a.znr=z.znr AND a.pid=z.pid AND (z.enr IS NULL OR a.enr=z.enr) " .
        "WHERE z.medikament_id=$1 AND a.gueltig_von <= $2::date AND (a.gueltig_bis IS NULL OR a.gueltig_bis >= $2::date) " .
        "ORDER BY a.gueltig_von DESC LIMIT 1",
        [$medikamentId, $pruefdatum]
    );
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row) return $out;

    [$znr, $enr, $pid, $name, $katalog, $tierarten, $von, $bis] = $row;
    $out += ['znr'=>$znr, 'enr'=>$enr, 'pid'=>$pid, 'arzneimittel'=>$name, 'katalog'=>$katalog,
        'gelistete_tierarten'=>$tierarten, 'gueltig_von'=>$von, 'gueltig_bis'=>$bis];
    $out['status'] = 'gelistet';

    $normalize = static function ($value) {
        $value = mb_strtolower(trim((string)$value), 'UTF-8');
        $value = strtr($value, ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
        return preg_replace('/[^a-z0-9]+/u', '', $value);
    };
    $species = $normalize($tierart);
    $aliases = [
        'hund'=>['hund','hunde'], 'katze'=>['katze','katzen'], 'pferd'=>['pferd','pferde','pony'],
        'schaf'=>['schaf','schafe'], 'ziege'=>['ziege','ziegen'], 'kaninchen'=>['kaninchen','hase','hasen'],
        'rind'=>['rind','rinder'], 'schwein'=>['schwein','schweine'], 'huhn'=>['huhn','huehner'],
        'pute'=>['pute','puten'], 'fisch'=>['fisch','fische'],
    ];
    foreach ($aliases as $key => $forms) {
        if (in_array($species, array_map($normalize, $forms), true)) { $species = $key; break; }
    }
    $listed = array_filter(array_map('trim', explode(',', (string)$tierarten)));
    $listedNormalized = array_map($normalize, $listed);
    $speciesForms = $aliases[$species] ?? [$tierart];
    $matches = count(array_intersect(array_map($normalize, $speciesForms), $listedNormalized)) > 0;
    $veterinaryCatalog = in_array((int)$katalog, [1,3], true);
    if (!$veterinaryCatalog || !$matches) {
        $out['abweichung'] = true;
        $out['status'] = !$veterinaryCatalog ? 'kein_tierarzneimittel_katalog' : 'tierart_nicht_gelistet';
    }
    return $out;
}
