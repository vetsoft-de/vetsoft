<?php
/*
 * Gemeinsame Lagerbestand- und Ausbuchungslogik fuer Medikamente
 * und Impfstoffe.
 */

function lagerbestand_lager_map($typ)
{
    $map = [
        'medikament' => [
            'zugang_table' => 'vs_med_zugang',
            'zugang_fk' => 'medikament_id',
            'position_typen' => ['M', 'A'],
            'katalog_table' => 'vs_medikament',
            'katalog_id' => 'medikament_id',
            'teilpackung' => true,
        ],
        'impfung' => [
            'zugang_table' => 'vs_impfung_zugang',
            'zugang_fk' => 'impfung_id',
            'position_typen' => ['I'],
            'katalog_table' => 'vs_impfung',
            'katalog_id' => 'impfung_id',
            'teilpackung' => false,
        ],
    ];
    return $map[$typ] ?? null;
}

function lagerbestand_berechne($db, $typ, $itemId, $bisDatum = null, int $bestandsGenauigkeit = 2)
{
    $map = lagerbestand_lager_map($typ);
    if (!$map) return null;

    $zugangSql = "SELECT COALESCE(SUM(menge), 0) FROM {$map['zugang_table']} " .
        "WHERE {$map['zugang_fk']} = $1";
    $zugangParams = [(int)$itemId];
    if ($bisDatum !== null) {
        $zugangSql .= " AND datum <= $2";
        $zugangParams[] = $bisDatum;
    }
    $db->query_params($zugangSql, $zugangParams);
    $zugang = (float)($db->fetch_row()[0] ?? 0);
    $db->free_result();

    $abgang = 0.0;
    $tAnteil = 1.0;
    if ($map['teilpackung']) {
        $db->query_params(
            "SELECT t_anteil FROM {$map['katalog_table']} WHERE {$map['katalog_id']} = $1",
            [(int)$itemId]
        );
        $row = $db->fetch_row();
        $db->free_result();
        $tAnteil = $row && $row[0] !== null ? (float)$row[0] : 1.0;
    }

    $typPlaceholders = [];
    $typParams = [(int)$itemId];
    $n = 1;
    foreach ($map['position_typen'] as $positionTyp) {
        $typPlaceholders[] = '$' . (++$n);
        $typParams[] = $positionTyp;
    }
    $abgangSql = "SELECT p.menge, p.ziffer FROM vs_behposition p " .
        "JOIN vs_behandlung b ON p.behandlung_id = b.behandlung_id " .
        "WHERE p.faktor = $1 AND p.typ IN (" . implode(',', $typPlaceholders) . ")";
    if ($bisDatum !== null) {
        $abgangSql .= " AND b.datum <= $" . (count($typParams) + 1);
        $typParams[] = $bisDatum;
    }
    $db->query_params($abgangSql, $typParams);
    while ($row = $db->fetch_row()) {
        $menge = (float)$row[0];
        $abgang += $map['teilpackung'] && (string)$row[1] === '1'
            ? $menge * $tAnteil
            : $menge;
    }
    $db->free_result();

    $ausbuchung = 0.0;
    $db->query("SELECT to_regclass('vs_lager_ausbuchung') IS NOT NULL");
    $ausbuchungRow = $db->fetch_row();
    $ausbuchungTableVorhanden = $ausbuchungRow && ($ausbuchungRow[0] === true || $ausbuchungRow[0] === 't');
    $db->free_result();
    if ($ausbuchungTableVorhanden) {
        $ausbuchungSql = "SELECT COALESCE(SUM(menge), 0) FROM vs_lager_ausbuchung " .
            "WHERE typ = $1 AND item_id = $2";
        $ausbuchungParams = [(string)$typ, (int)$itemId];
        if ($bisDatum !== null) {
            $ausbuchungSql .= " AND datum <= $3";
            $ausbuchungParams[] = $bisDatum;
        }
        $db->query_params($ausbuchungSql, $ausbuchungParams);
        $ausbuchung = (float)($db->fetch_row()[0] ?? 0);
        $db->free_result();
    }

    return [
        'zugang' => round($zugang, 2),
        'abgang' => round($abgang, 2),
        'bestand' => round($zugang - $abgang - $ausbuchung, $bestandsGenauigkeit),
        't_anteil' => round($tAnteil, 6),
    ];
}

function lagerbestand_austragungsmenge($typ, $menge, $teilpackung, $tAnteil)
{
    $menge = (float)$menge;
    if ($typ === 'medikament' && $teilpackung) {
        return $menge * (float)$tAnteil;
    }
    return $menge;
}

function lagerbestand_reicht($db, $typ, $itemId, $menge, $teilpackung = false)
{
    $bestand = lagerbestand_berechne($db, $typ, $itemId);
    if ($bestand === null) return true;
    $benoetigt = lagerbestand_austragungsmenge(
        $typ,
        $menge,
        $teilpackung,
        $bestand['t_anteil']
    );
    return $bestand['bestand'] + 0.000001 >= $benoetigt;
}
