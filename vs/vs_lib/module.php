<?php
/*
 *      module.php - Erweiterungsmodule ein-/ausblenden (siehe ARCHITEKTUR.md, "Erweiterungsmodule")
 *
 *      Je Modul ein Schalter vs_config.modul_<name> (Stammdaten -> Verwaltung -> Einstellungen, Gruppe System -> Module,
 *      Auswahl, gespeichert als Index):
 *          0 = automatisch  -> eingeschaltet, wenn das Modul erkennbar eingerichtet ist
 *          1 = an
 *          2 = aus
 *      Fehlt der Schalter (Migration 2026-11-28_module_schalter.sql noch nicht gelaufen),
 *      gilt "automatisch".
 *
 *      Der Schalter steuert nur, was angezeigt wird (Menüpunkte, Knöpfe, Badge). Die
 *      Seiten und APIs der Module bleiben erreichbar, damit ein Abschalten nichts kaputt
 *      macht und vorhandene Daten weiter lesbar sind.
 *
 *      Voraussetzung: config.inc.php ist eingebunden (vs_config als Konstanten).
 */

include_once __DIR__ . "/vs_db_objects.php";

// name => Titel (Reihenfolge = Anzeige)
function vs_module_definitionen(): array
{
    return [
        'tse'               => 'TSE und DSFinV-K (Fiskaly)',
        'labor_geraete'     => 'Laborgeräte Vet-ABC/Reflovet (Schnelleingabe)',
        'scilvip'           => 'Laborgeräte scil vIP',
        'ldt'               => 'Fremdlabor (LDT-Import)',
        'roentgen'          => 'Röntgenbilder-Import (ImagePilot, DentVet)',
        'roentgen_worklist' => 'Röntgen-Worklist (GDT)',
        'hit_tam'           => 'Antibiotika-Meldung (HI-Tier)',
        'tablet'            => 'Notdienst-Tablet-Aufnahme',
    ];
}

function vs_modul_konstante(string $name): string
{
    return defined($name) ? trim((string)constant($name)) : '';
}

// true, wenn die Tabelle existiert und mindestens eine Zeile hat.
// Feste SQL-Texte je Tabelle (keine String-Verkettung, siehe SQL-Ratchet).
function vs_modul_hat_daten(string $tabelle): bool
{
    $abfragen = [
        'vs_roe_worklist'    => "SELECT EXISTS (SELECT 1 FROM vs_roe_worklist)",
        'vs_tam_meldung'     => "SELECT EXISTS (SELECT 1 FROM vs_tam_meldung)",
        'vs_aufnahme_geraet' => "SELECT EXISTS (SELECT 1 FROM vs_aufnahme_geraet)",
    ];
    if (!isset($abfragen[$tabelle])) {
        return false;
    }
    static $db = null;
    if ($db === null) {
        $db = new vs_db();
        $db->connect();
    }
    $db->query_params("SELECT to_regclass($1) IS NOT NULL", [$tabelle]);
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row || ($row[0] !== 't' && $row[0] !== true)) {
        return false;
    }
    $db->query_params($abfragen[$tabelle], []);
    $row = $db->fetch_row();
    $db->free_result();
    return $row && ($row[0] === 't' || $row[0] === true);
}

// Erkennung für "automatisch": ist das Modul auf diesem System eingerichtet?
function vs_modul_erkannt(string $name): bool
{
    switch ($name) {
        case 'tse':
            return vs_modul_konstante('tse_id') !== '';
        case 'scilvip':
            return vs_modul_konstante('scilviphost') !== '';
        case 'roentgen':
            // legt integrationen/roentgen bzw. dentvet beim Einrichten an
            return is_dir(__DIR__ . '/../vsdata/roentgen');
        case 'roentgen_worklist':
            return vs_modul_hat_daten('vs_roe_worklist');
        case 'hit_tam':
            return vs_modul_konstante('hit_bnr') !== '' || vs_modul_hat_daten('vs_tam_meldung');
        case 'tablet':
            return vs_modul_hat_daten('vs_aufnahme_geraet');
        default:
            // labor_geraete, ldt: kein Merkmal erkennbar -> nur per Schalter "an"
            return false;
    }
}

function vs_modul_aktiv(string $name): bool
{
    static $cache = [];
    if (array_key_exists($name, $cache)) {
        return $cache[$name];
    }
    $wert = vs_modul_konstante('modul_' . $name);
    if ($wert === '1') {
        $aktiv = true;
    } elseif ($wert === '2') {
        $aktiv = false;
    } else {
        $aktiv = vs_modul_erkannt($name);
    }
    return $cache[$name] = $aktiv;
}

// name => bool für alle Module, z. B. für das Frontend (json_encode)
function vs_module_status(): array
{
    $status = [];
    foreach (array_keys(vs_module_definitionen()) as $name) {
        $status[$name] = vs_modul_aktiv($name);
    }
    return $status;
}
