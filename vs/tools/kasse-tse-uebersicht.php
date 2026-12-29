<?php
/*
 * kasse-tse-uebersicht.php
 * Buendelt die vorhandenen Kassen- und TSE-Seiten unter Steuern & Buchhaltung.
 * Die Seite rechnet selbst nichts und veraendert keine Daten.
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";
include_once "../vs_lib/module.php";

$db = new vs_db();
$db->connect();
office_login($db);
$db->close();

$tse_aktiv = vs_modul_aktiv('tse');
$darf_umsatz = $can_view_umsatz === '1';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kasse und TSE - VS-Office</title>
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

    <nav class="navbar navbar-expand-lg navbar-light bg-light border-bottom">
        <div class="container-fluid">
            <h1 class="navbar-brand mb-0">
                <i class="bi bi-safe"></i> Kasse und TSE
                <small class="text-muted" style="font-size: 0.6em;">Abrechnungen und Prüfungsunterlagen</small>
            </h1>
        </div>
    </nav>

    <main class="container-fluid py-4">
        <div class="alert alert-info" role="note">
            Kassenbewegungen und Kassenabrechnungen sind zusätzlich über die Startkacheln erreichbar.
            Beide Seiten öffnen Sie auch über die Schaltflächen unten; hier stehen außerdem die
            zugehörigen Nachweise und Exporte.
        </div>

        <div class="row g-4">
            <div class="col-lg-6">
                <article class="card h-100">
                    <div class="card-body d-flex flex-column">
                        <h2 class="h5"><i class="bi bi-calendar-check text-primary"></i> Kassenabrechnungen</h2>
                        <p class="text-muted">
                            Tagesabschlüsse, Soll- und Ist-Bestand prüfen. Abschließen und Stornieren richten
                            sich weiterhin nach der vorhandenen Berechtigung.
                        </p>
                        <div class="mt-auto">
                            <a class="btn btn-primary" href="kasse.php">Kassenabrechnungen öffnen</a>
                        </div>
                    </div>
                </article>
            </div>

            <div class="col-lg-6">
                <article class="card h-100">
                    <div class="card-body d-flex flex-column">
                        <h2 class="h5"><i class="bi bi-arrow-left-right text-primary"></i> Kassenbewegungen</h2>
                        <p class="text-muted">
                            Ein- und Auszahlungen außerhalb einer Rechnung erfassen und ihren TSE-Bezug prüfen.
                        </p>
                        <div class="mt-auto">
                            <a class="btn btn-primary" href="kassenbewegung.php">Kassenbewegungen öffnen</a>
                        </div>
                    </div>
                </article>
            </div>

            <div class="col-12">
                <article class="card">
                    <div class="card-body d-flex flex-wrap gap-3 align-items-center justify-content-between">
                        <div>
                            <h2 class="h5"><i class="bi bi-file-earmark-arrow-down text-primary"></i> DSFinV-K-Export</h2>
                            <?php if ($tse_aktiv): ?>
                            <p class="text-muted mb-0">
                                TSE-Belege und Kassenabschlüsse je Kalenderjahr exportieren und bei Fiskaly
                                einreichen. Dafür wird die Berechtigung <strong>Umsatz einsehen</strong> benötigt.
                            </p>
                            <?php else: ?>
                            <p class="text-muted mb-0">Das Modul TSE und DSFinV-K ist für diese Praxis nicht aktiv.</p>
                            <?php endif; ?>
                        </div>
                        <?php if ($tse_aktiv && $darf_umsatz): ?>
                        <a class="btn btn-primary" href="../tools/dsfinvk.php">DSFinV-K-Export öffnen</a>
                        <?php elseif ($tse_aktiv): ?>
                        <span class="btn btn-outline-secondary disabled">DSFinV-K-Export öffnen</span>
                        <?php endif; ?>
                    </div>
                </article>
            </div>
        </div>
    </main>

    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
