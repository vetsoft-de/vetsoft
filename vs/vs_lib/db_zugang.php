<?php
/*
 *      db_zugang.php
 *
 *      DB-Zugangsdaten der App, unabhaengig von der lokalen (nicht versionierten)
 *      vs_db_objects_inc.php. Die dort hinterlegten Altwerte postgres/postgres werden beim
 *      Verbinden durch die eingeschraenkte App-Rolle ersetzt, sobald diese konfiguriert ist
 *      (Umstellung per integrationen/haertung/db-umbau.sh). Ohne Konfiguration aendert sich
 *      nichts (Kompatibilitaet fuer noch nicht umgestellte Installationen).
 *
 *      Quellen, in dieser Reihenfolge:
 *        1. Umgebungsvariablen VS_DB_USER / VS_DB_PASSWORD (Docker: .env -> docker-compose.yml)
 *        2. Datei vs_office_inc/db_zugang.local.php  (return ['user' => ..., 'password' => ...];
 *           fuer Installationen ohne Docker; liegt in .gitignore)
 *      Explizit uebergebene Verbindungen zu anderen Rechnern/Benutzern bleiben unangetastet:
 *      ersetzt wird nur, wenn der Verbindungstext user=postgres UND password=postgres enthaelt.
 */

function vs_db_zugang()
{
    static $z = null;
    if ($z !== null) {
        return $z;
    }
    $user = getenv('VS_DB_USER');
    $pw   = getenv('VS_DB_PASSWORD');
    if ($user === false || $user === '' || $pw === false || $pw === '') {
        $f = __DIR__ . '/../vs_office_inc/db_zugang.local.php';
        if (is_file($f)) {
            $d = include $f;
            if (is_array($d)) {
                if ($user === false || $user === '') { $user = $d['user'] ?? ''; }
                if ($pw === false || $pw === '')     { $pw   = $d['password'] ?? ''; }
            }
        }
    }
    $z = ($user !== false && $user !== '' && $pw !== false && $pw !== '') ? [(string)$user, (string)$pw] : null;
    return $z === null ? [] : $z;
}

function vs_conninfo_quote($wert)
{
    return "'" . str_replace(["\\", "'"], ["\\\\", "\\'"], (string)$wert) . "'";
}

function vs_constring_mit_zugang($constring)
{
    $z = vs_db_zugang();
    if (!$z || !is_string($constring)) {
        return $constring;
    }
    $re_user = '/\buser=(\'postgres\'|postgres)(?=\s|$)/';
    $re_pw   = '/\bpassword=(\'postgres\'|postgres)(?=\s|$)/';
    if (preg_match($re_user, $constring) && preg_match($re_pw, $constring)) {
        $constring = preg_replace($re_user, 'user=' . strtr(vs_conninfo_quote($z[0]), ['\\' => '\\\\', '$' => '\\$']), $constring, 1);
        $constring = preg_replace($re_pw, 'password=' . strtr(vs_conninfo_quote($z[1]), ['\\' => '\\\\', '$' => '\\$']), $constring, 1);
    }
    return $constring;
}
