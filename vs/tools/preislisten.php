<?php
/*
 *      preislisten.php
 *      Launcher fuer die Preislisten-PDFs, analog zu tools/weblinks.php
 *      - reiner Report/Ausdruck ohne eigene Geschaeftslogik, deshalb kein
 *      eigenes API-File. Die PDF-Erzeugung selbst (TCPDF) sitzt in
 *      preislisten-druck.php (1:1-Port aus dem geloeschten
 *      tools/preislisten.php), hier nur eine Startseite mit einer Kachel
 *      je Kategorie, die den Druck-Endpunkt in einem neuen Tab oeffnet.
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";

$db = new vs_db();
$db->connect();
office_login($db);
$db->close();

// 1:1 aus dem switch($vso_typ) in preislisten.php.
$kategorien = [
    ['typ' => 'leistung', 'label' => 'Leistungen', 'icon' => 'cash-coin'],
    ['typ' => 'medikament', 'label' => 'Medikamente', 'icon' => 'capsule'],
    ['typ' => 'impfung', 'label' => 'Impfungen', 'icon' => 'shield-plus'],
    ['typ' => 'futter', 'label' => 'Tierfutter', 'icon' => 'cup'],
    ['typ' => 'fremdleistung', 'label' => 'Fremdleistungen', 'icon' => 'link-45deg'],
    ['typ' => 'verbrauchsmaterial', 'label' => 'Verbrauchsmaterial', 'icon' => 'boxes'],
    ['typ' => 'waren', 'label' => 'Abgabewaren', 'icon' => 'box'],
    ['typ' => 'standard', 'label' => 'Standardbehandlungen', 'icon' => 'clipboard2-pulse'],
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Preislisten drucken - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/app.css">
</head>
<body>
    <?php
    echo '<div class="container border-1 bg-secondary bg-opacity-50">';
    include "../vs_office_inc/bs_navbar.php";
    echo '</div>';
    ?>
    <div id="app">
        <nav class="navbar navbar-expand-lg navbar-light bg-light border-bottom">
            <div class="container-fluid">
                <h1 class="navbar-brand mb-0">
                    <i class="bi bi-printer"></i> Preislisten drucken
                </h1>
            </div>
        </nav>

        <div class="container-fluid py-4">
            <p class="text-muted">Erzeugt ein PDF mit der aktuellen Preisliste der gewählten Kategorie (öffnet in einem neuen Tab).</p>
            <div class="row g-3">
                <?php foreach ($kategorien as $k): ?>
                <div class="col-lg-3 col-sm-6">
                    <a class="form-card d-block text-center text-decoration-none text-body" href="preislisten-druck.php?typ=<?php echo htmlspecialchars($k['typ']); ?>" target="_blank">
                        <i class="bi bi-<?php echo htmlspecialchars($k['icon']); ?>" style="font-size:2rem;"></i>
                        <div class="mt-2 fw-500 text-break"><?php echo htmlspecialchars($k['label']); ?></div>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
