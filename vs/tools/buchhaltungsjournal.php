<?php
/*
 * Buchhaltungsjournal fuer das selbst konfigurierte ADDISON-Importprofil.
 * Die CSV-Erzeugung bleibt in umsatzbilanz-api.php, damit Vorschau und
 * Download weiterhin exakt dieselben Zeilen liefern.
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";

$db = new vs_db();
$db->connect();
office_login($db);
$db->close();

$darf_export = isset($can_view_umsatz) && $can_view_umsatz === '1';
$von = date('Y-m-01');
$bis = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buchhaltungsjournal (ADDISON) - VS-Office</title>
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
                <i class="bi bi-journal-text"></i> Buchhaltungsjournal
                <small class="text-muted" style="font-size: 0.6em;">ADDISON-Importprofil der Steuerberatung</small>
            </h1>
        </div>
    </nav>

    <main class="container-fluid py-4">
        <?php if (!$darf_export): ?>
        <div class="alert alert-warning" role="alert">
            Für den Buchhaltungsexport fehlt die Berechtigung <strong>Umsatz einsehen</strong>.
        </div>
        <?php else: ?>
        <div class="alert alert-info" role="alert">
            Diese Datei ist für das <strong>selbst konfigurierte ADDISON-Importprofil</strong> der
            Steuerberatung vorgesehen. Es handelt sich um ein Vetsoft-eigenes CSV und um kein
            Addison-Standardformat.
        </div>

        <div class="row g-4">
            <div class="col-lg-7">
                <section class="form-card" aria-labelledby="journal-download">
                    <h2 id="journal-download" class="h5">Buchhaltungsjournal herunterladen</h2>
                    <p class="text-muted">
                        Die Datei enthält die erzeugten Erlöszeilen aller Behandlungen,
                        tatsächliche Bar- und Kartenzahlungen sowie ausgewählte
                        Kassenbewegungen. Überweisungen werden nicht als separate
                        Zahlung dargestellt; die zugehörigen Behandlungserlöse sind enthalten.
                    </p>
                    <form method="get" action="umsatzbilanz-api.php" target="_blank" class="row g-3 align-items-end">
                        <input type="hidden" name="action" value="umsatzbilanz/export">
                        <div class="col-sm-5">
                            <label for="journal-von" class="form-label">Von</label>
                            <input id="journal-von" type="date" name="von" value="<?php echo htmlspecialchars($von, ENT_QUOTES, 'UTF-8'); ?>" class="form-control" required>
                        </div>
                        <div class="col-sm-5">
                            <label for="journal-bis" class="form-label">Bis</label>
                            <input id="journal-bis" type="date" name="bis" value="<?php echo htmlspecialchars($bis, ENT_QUOTES, 'UTF-8'); ?>" class="form-control" required>
                        </div>
                        <div class="col-sm-2 d-grid">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-download"></i> CSV
                            </button>
                        </div>
                    </form>
                    <p class="small text-muted mt-3 mb-0">
                        Dateiname: <code>BilanzJJJJ-MM-TT.csv</code>. Die Spalten bleiben für das
                        bestehende Importprofil unverändert.
                    </p>
                </section>
            </div>

            <div class="col-lg-5">
                <section class="form-card" aria-labelledby="journal-abgrenzung">
                    <h2 id="journal-abgrenzung" class="h5">Abgrenzung zum Zahlungsexport</h2>
                    <p class="text-muted">
                        Das Journal ist <strong>nicht</strong> abhängig von Ist- oder Soll-Versteuerung.
                        „Soll/Haben“ bezeichnet darin die Buchungsseiten.
                    </p>
                    <ul class="small">
                        <li>Behandlungserlöse: bezahlt und unbezahlt</li>
                        <li>tatsächliche Zahlungen: Bar und Karte</li>
                        <li>Kassenbewegungen: Privatentnahme, Privateinlage, Auszahlung und Geldtransit</li>
                        <li>keine separate Zahlungszeile für Überweisungen</li>
                    </ul>
                    <p class="small mb-2">
                        Der DATEV-/Lexware-Export enthält demgegenüber nur tatsächliche
                        Zahlungseingänge und keine Kassenbewegungen.
                    </p>
                    <a href="zahlung-abgabe.php?tab=export" class="btn btn-outline-secondary btn-sm">
                        Buchhaltungsexport (Zahlungseingänge) öffnen
                    </a>
                    <a href="exportprofile.php" class="btn btn-outline-secondary btn-sm">
                        Eigene CSV-Exportprofile
                    </a>
                </section>
            </div>
        </div>
        <?php endif; ?>
    </main>

    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
