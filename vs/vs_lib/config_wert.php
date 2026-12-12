<?php
/*
 *      config_wert.php
 *
 *      Wandelt var_value aus vs_config in den Wert, den die Konstante zur
 *      Laufzeit haben soll.
 *
 *      Die Konfiguration speichert Zeilenumbrueche als \n (Typ Text) und
 *      Anfuehrungszeichen als \" (Typ HTML, addslashes), siehe
 *      admin/include/classes.inc.php EncodeDbValue(). Frueher schrieb
 *      admin/create_config-inc.php jeden Wert als define("name","wert") in
 *      eine statische config.inc.php, und PHP loeste die Escape-Folgen des
 *      String-Literals beim Laden auf. Der Live-Loader liest die Werte
 *      direkt aus der DB und muss das deshalb selbst tun, sonst stehen in
 *      Mahnungen und Mails wörtlich \n.
 *
 *      Nachgebildet sind die Escape-Folgen eines PHP-Strings in doppelten
 *      Anfuehrungszeichen, die in einer Konfiguration vorkommen koennen.
 *      Unbekannte Folgen behalten ihren Backslash, wie in PHP.
 */

function vs_config_wert_dekodieren($wert)
{
    if ($wert === null || strpos($wert, '\\') === false) {
        return $wert;
    }
    static $folgen = [
        'n' => "\n", 'r' => "\r", 't' => "\t", 'v' => "\v", 'e' => "\e", 'f' => "\f",
        '\\' => '\\', '$' => '$', '"' => '"',
    ];
    return preg_replace_callback('/\\\\([nrtvef\\\\$"])/', function ($m) use ($folgen) {
        return $folgen[$m[1]];
    }, $wert);
}
