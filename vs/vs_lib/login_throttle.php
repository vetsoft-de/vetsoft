<?php
/*
 *      login_throttle.php
 *
 *      Schutz gegen Passwort-Raten an der Anmeldemaske (home/login_form.php).
 *      Vorher: unbegrenzt viele Versuche, keine Verzoegerung.
 *
 *      Regeln (Fenster 15 Minuten, jeweils nur FEHLversuche):
 *        - Benutzer + IP : ab 5 Fehlversuchen 15 Minuten gesperrt
 *        - Benutzer      : ab 25 Fehlversuchen von beliebigen Adressen 15 Minuten gesperrt
 *                          (faengt wechselnde Absenderadressen ab)
 *        - IP            : ab 60 Fehlversuchen (auch mit wechselnden Namen) 15 Minuten gesperrt
 *      Jeder Fehlversuch kostet ausserdem 0,3 s. Ein erfolgreicher Login setzt den
 *      Zaehler "Benutzer + IP" zurueck. Waehrend einer Sperre wird das Passwort gar nicht
 *      erst geprueft (auch das richtige nicht).
 *
 *      Ablage: JSON-Datei <datadir>/.vs_login_throttle.json (sonst Temp-Verzeichnis),
 *      gesperrt per flock(); es werden nur SHA-256-Hashe der Schluessel gespeichert,
 *      nie Passwoerter. Kein Datenbank-Schema noetig.
 *
 *      Konfigurierbar per Konstanten vor dem Include (z. B. in Tests):
 *      VS_THROTTLE_PAIR, VS_THROTTLE_USER, VS_THROTTLE_IP, VS_THROTTLE_WINDOW, VS_THROTTLE_LOCK.
 */

function vs_throttle_cfg($name, $default)
{
    return defined($name) ? constant($name) : $default;
}

// Absenderadresse. Hinter einem Reverse-Proxy (z. B. Caddy im Docker-Netz) ist REMOTE_ADDR
// die Proxy-Adresse; X-Forwarded-For wird nur dann beachtet, wenn die Anfrage von einer
// privaten/Loopback-Adresse kommt (also vom eigenen Proxy), nie direkt aus dem Internet.
function vs_client_ip()
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $privat = $ip !== '' && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    if ($privat && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $first = trim(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if (filter_var($first, FILTER_VALIDATE_IP)) {
            return $first;
        }
    }
    return $ip !== '' ? $ip : 'unbekannt';
}

function vs_throttle_pfad()
{
    $dir = (defined('datadir') && is_dir(datadir) && is_writable(datadir)) ? datadir : sys_get_temp_dir();
    return rtrim($dir, '/') . '/.vs_login_throttle.json';
}

function vs_throttle_key($art, $wert)
{
    return $art . ':' . hash('sha256', mb_strtolower(trim((string)$wert)) . '|vs');
}

// Liest die Datei unter Sperre, ruft $fn(array &$daten, int $jetzt) und schreibt zurueck.
// Gibt den Rueckgabewert von $fn zurueck; bei Dateifehlern 0 (= nicht gesperrt, kein Absturz).
function vs_throttle_update(callable $fn)
{
    $fh = @fopen(vs_throttle_pfad(), 'c+');
    if (!$fh) {
        return 0;
    }
    $ergebnis = 0;
    if (flock($fh, LOCK_EX)) {
        $daten = json_decode((string)stream_get_contents($fh), true);
        if (!is_array($daten)) {
            $daten = [];
        }
        $jetzt = time();
        $fenster = (int)vs_throttle_cfg('VS_THROTTLE_WINDOW', 900);
        foreach ($daten as $k => $e) {   // Altlasten aufraeumen
            $ende = max((int)($e['until'] ?? 0), (int)($e['first'] ?? 0) + $fenster);
            if ($ende < $jetzt) {
                unset($daten[$k]);
            }
        }
        $ergebnis = $fn($daten, $jetzt);
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($daten));
        fflush($fh);
        flock($fh, LOCK_UN);
    }
    fclose($fh);
    @chmod(vs_throttle_pfad(), 0600);
    return $ergebnis;
}

// Verbleibende Sperrzeit in Sekunden (0 = nicht gesperrt).
function vs_login_gesperrt($user, $ip)
{
    $keys = [vs_throttle_key('pair', $user . '|' . $ip), vs_throttle_key('user', $user), vs_throttle_key('ip', $ip)];
    return (int)vs_throttle_update(function (&$d, $jetzt) use ($keys) {
        $rest = 0;
        foreach ($keys as $k) {
            if (isset($d[$k]['until']) && $d[$k]['until'] > $jetzt) {
                $rest = max($rest, $d[$k]['until'] - $jetzt);
            }
        }
        return $rest;
    });
}

function vs_login_fehlschlag($user, $ip)
{
    $grenzen = [
        vs_throttle_key('pair', $user . '|' . $ip) => (int)vs_throttle_cfg('VS_THROTTLE_PAIR', 5),
        vs_throttle_key('user', $user)             => (int)vs_throttle_cfg('VS_THROTTLE_USER', 25),
        vs_throttle_key('ip', $ip)                 => (int)vs_throttle_cfg('VS_THROTTLE_IP', 60),
    ];
    $sperre = (int)vs_throttle_cfg('VS_THROTTLE_LOCK', 900);
    vs_throttle_update(function (&$d, $jetzt) use ($grenzen, $sperre) {
        foreach ($grenzen as $k => $max) {
            $e = $d[$k] ?? ['n' => 0, 'first' => $jetzt, 'until' => 0];
            $e['n']++;
            if ($e['n'] >= $max) {
                $e['until'] = $jetzt + $sperre;
                $e['n'] = 0;
                $e['first'] = $jetzt;
            }
            $d[$k] = $e;
        }
        return 0;
    });
    usleep(300000);
}

function vs_login_erfolg($user, $ip)
{
    $k = vs_throttle_key('pair', $user . '|' . $ip);
    vs_throttle_update(function (&$d, $jetzt) use ($k) {
        unset($d[$k]);
        return 0;
    });
}
