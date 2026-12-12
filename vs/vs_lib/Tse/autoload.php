<?php
/*
 *      Autoloader fuer die Vetsoft-Klassen (Namespaces Vetsoft\Tse,
 *      Vetsoft\Kasse und Vetsoft\Dsfinvk, Verzeichnisse vs_lib/Tse/,
 *      vs_lib/Kasse/ und vs_lib/Dsfinvk/).
 *      Bewusst eigenstaendig statt ueber Composer: vendor/ wird bei einem Update
 *      nicht zwingend neu erzeugt, die Kasse muss trotzdem laufen.
 *      Eine Klasse je Datei, Dateiname = Klassenname.
 */
spl_autoload_register(static function (string $klasse): void {
    static $praefixe = [
        'Vetsoft\\Tse\\' => __DIR__,
        'Vetsoft\\Kasse\\' => __DIR__ . '/../Kasse',
        'Vetsoft\\Dsfinvk\\' => __DIR__ . '/../Dsfinvk',
    ];
    foreach ($praefixe as $praefix => $verzeichnis) {
        if (strncmp($klasse, $praefix, strlen($praefix)) !== 0) {
            continue;
        }
        $datei = $verzeichnis . '/' . str_replace('\\', '/', substr($klasse, strlen($praefix))) . '.php';
        if (is_file($datei)) {
            require $datei;
        }
        return;
    }
});
