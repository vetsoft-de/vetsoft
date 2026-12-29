<?php
/*
 * steuern-uebersicht.php
 * Einstieg in Steuerverfahren, steuerliche Auswertungen und Buchhaltungsexporte.
 * Die Seite rechnet selbst nichts und aendert keine Daten.
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";
include_once "../vs_lib/module.php";
include_once "../vs_lib/Steuer/Umsatzsteuer.php";

$db = new vs_db();
$db->connect();
office_login($db);
$db->close();

$versteuerung = defined('versteuerung')
    ? \Vetsoft\Steuer\Umsatzsteuer::versteuerungAusConfig((string)constant('versteuerung'))
    : null;
$versteuerung_label = match ($versteuerung) {
    \Vetsoft\Steuer\Umsatzsteuer::IST => 'Ist-Versteuerung',
    \Vetsoft\Steuer\Umsatzsteuer::SOLL => 'Soll-Versteuerung',
    default => 'Nicht eindeutig eingestellt',
};

$stichtag_roh = defined('tse_stichtag') ? trim((string)constant('tse_stichtag')) : '';
$stichtag = \DateTimeImmutable::createFromFormat('!Y-m-d', $stichtag_roh);
$stichtag_gueltig = $stichtag !== false && $stichtag->format('Y-m-d') === $stichtag_roh;
$stichtag_label = $stichtag_gueltig
    ? $stichtag->format('d.m.Y')
    : ($stichtag_roh === '' ? 'Nicht gesetzt' : 'Ungültiges Datum');

$tse_aktiv = vs_modul_aktiv('tse');
$darf_umsatz = $can_view_umsatz === '1';
$ist_sysadmin = $is_sysadmin === '1';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Steuern &amp; Buchhaltung - VS-Office</title>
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
                <i class="bi bi-receipt-cutoff"></i> Steuern &amp; Buchhaltung
                <small class="text-muted" style="font-size: 0.6em;">Übersicht</small>
            </h1>
        </div>
    </nav>

    <main class="container-fluid py-4">
        <section class="form-card mb-4" aria-labelledby="praxisrahmen">
            <div class="d-flex flex-wrap gap-3 align-items-start justify-content-between">
                <div>
                    <h2 id="praxisrahmen" class="h5 mb-3">Aktueller Rahmen der Praxis</h2>
                    <div class="d-flex flex-wrap gap-3">
                        <div>
                            <div class="small text-muted">Versteuerung</div>
                            <strong><?php echo htmlspecialchars($versteuerung_label, ENT_QUOTES, 'UTF-8'); ?></strong>
                        </div>
                        <div>
                            <div class="small text-muted">TSE-Stichtag</div>
                            <strong><?php echo htmlspecialchars($stichtag_label, ENT_QUOTES, 'UTF-8'); ?></strong>
                        </div>
                        <div>
                            <div class="small text-muted">Buchhaltungsübergabe</div>
                            <strong>Journal (ADDISON) oder Zahlungseingänge (DATEV/Lexware)</strong>
                        </div>
                    </div>
                </div>
                <?php if ($ist_sysadmin): ?>
                <a class="btn btn-outline-secondary" href="../admin/admin.php" target="_blank">
                    <i class="bi bi-gear"></i> Einstellungen verwalten
                </a>
                <?php endif; ?>
            </div>
        </section>

        <?php if (!$darf_umsatz): ?>
        <div class="alert alert-warning" role="alert">
            Für steuerliche Auswertungen und Exporte fehlt die Berechtigung <strong>Umsatz einsehen</strong>.
        </div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-lg-6">
                <article class="card h-100">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex align-items-start justify-content-between gap-3 mb-2">
                            <h2 class="h5"><i class="bi bi-calculator text-primary"></i> Umsatzsteuer vorbereiten</h2>
                            <span class="badge text-bg-secondary"><?php echo htmlspecialchars($versteuerung_label, ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <p class="text-muted">
                            Steuerübersicht eines Zeitraums. Bei Ist-Versteuerung werden Zahlungen ausgewertet,
                            bei Soll-Versteuerung die positiven Behandlungsumsätze.
                        </p>
                        <p class="small text-muted mb-3">
                            Die Ansicht ist eine Vorbereitung und übermittelt nichts an ELSTER.
                            Reine Kassenbewegungen sind keine steuerpflichtigen Praxisumsätze und werden
                            weder im Ist- noch im Soll-Modus angesetzt.
                        </p>
                        <div class="mt-auto">
                            <?php if ($darf_umsatz): ?>
                            <a class="btn btn-primary" href="ustva.php"><i class="bi bi-calculator"></i> Umsatzsteuer öffnen</a>
                            <?php else: ?>
                            <span class="btn btn-outline-secondary disabled">Umsatzsteuer öffnen</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            </div>

            <div class="col-lg-6">
                <article class="card h-100">
                    <div class="card-body d-flex flex-column">
                        <h2 class="h5">
                            <i class="bi bi-journal-text text-primary"></i> Buchhaltungsjournal (ADDISON)
                            <span class="badge text-bg-success ms-1">Standard</span>
                        </h2>
                        <p class="text-muted">
                            Vollständiges, selbst konfiguriertes Importprofil der Steuerberatung:
                            Behandlungserlöse bezahlt und unbezahlt, Bar- und Kartenzahlungen sowie
                            Kassenbewegungen.
                        </p>
                        <p class="small text-muted mb-3">
                            Unabhängig von Ist/Soll. Überweisungen sind nicht als separate Zahlungszeile
                            enthalten. „Soll/Haben“ bezeichnet hier Buchungsseiten.
                        </p>
                        <div class="mt-auto d-flex flex-wrap gap-2">
                            <?php if ($darf_umsatz): ?>
                            <a class="btn btn-primary" href="buchhaltungsjournal.php"><i class="bi bi-journal-text"></i> Buchhaltungsjournal öffnen</a>
                            <a class="btn btn-outline-secondary" href="exportprofile.php"><i class="bi bi-sliders"></i> CSV-Exportprofile</a>
                            <?php else: ?>
                            <span class="btn btn-outline-secondary disabled">Buchhaltungsjournal öffnen</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            </div>

            <div class="col-lg-6">
                <article class="card h-100">
                    <div class="card-body d-flex flex-column">
                        <h2 class="h5"><i class="bi bi-cash-stack text-primary"></i> Zahlungseingänge exportieren</h2>
                        <p class="text-muted">
                            Tatsächliche Bar-, Karten- und Überweisungseingänge als DATEV-EXTF-Buchungsstapel
                            oder als Datei für die Lexware-Desktop-Buchhaltung.
                        </p>
                        <p class="small text-muted mb-3">
                            Teilausgabe: keine unbezahlten Behandlungserlöse und keine Kassenbewegungen.
                            Die Versteuerungsart ist an diesem Export nicht beteiligt.
                        </p>
                        <div class="mt-auto">
                            <?php if ($darf_umsatz): ?>
                            <a class="btn btn-primary" href="zahlung-abgabe.php?tab=export"><i class="bi bi-download"></i> Zahlungsexport öffnen</a>
                            <?php else: ?>
                            <span class="btn btn-outline-secondary disabled">Zahlungsexport öffnen</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            </div>

            <div class="col-lg-6">
                <article class="card h-100">
                    <div class="card-body d-flex flex-column">
                        <h2 class="h5"><i class="bi bi-safe text-primary"></i> Kasse und TSE prüfen</h2>
                        <p class="text-muted">
                            Kassenabrechnungen ansehen und abschließen. Ist die TSE eingerichtet, stehen
                            außerdem TSE-Belege und Kassenabschlüsse für den DSFinV-K-Export bereit.
                        </p>
                        <p class="small text-muted mb-3">
                            <?php if ($tse_aktiv): ?>
                            Die beim jeweiligen Vorgang gespeicherte Beleglogik bleibt maßgeblich.
                            <?php else: ?>
                            Das Modul TSE und DSFinV-K ist für diese Praxis nicht aktiv.
                            <?php endif; ?>
                        </p>
                        <div class="mt-auto d-flex flex-wrap gap-2">
                            <a class="btn btn-primary" href="kasse-tse-uebersicht.php">Kasse und TSE öffnen</a>
                        </div>
                    </div>
                </article>
            </div>
        </div>
    </main>

    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
