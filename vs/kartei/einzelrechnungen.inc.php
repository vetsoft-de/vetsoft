<?php
if (!isset($unbezahlt)) { http_response_code(404); exit; }
require_once '../vs_lib/bs_form_objects.php';
require_once '../vs_office_inc/config.inc.php';
require_once '../home/login_function.php';

$db = new vs_db();
$db->connect();
office_login($db);
$seitentitel = $unbezahlt ? 'Unbezahlte Einzelrechnungen' : 'Bezahlte Quittungen und Einzelrechnungen';
if ($unbezahlt) {
    $db->query('select sum(offen) from vs_behandlung where rechnung_id = -1000');
    $summe = ptc($db->fetch_row()[0] ?? '0.00');
    $db->free_result();
}
$filter = $unbezahlt ? '>' : '<=';
$suche = trim((string)($_GET['suche'] ?? ''));
$proSeite = 50;
$quelle = "from vs_besitzer bes join vs_patient p on p.besitzer_id = bes.besitzer_id
           join vs_behandlung beh on beh.patient_id = p.patient_id
           where beh.offen $filter 0.00 and beh.rechnung_id = -1000";
$params = [];
if ($suche !== '') {
    $quelle .= " and strpos(lower(concat_ws(' ', bes.name, bes.vorname, bes.strasse, bes.wohnort)), lower($1)) > 0";
    $params[] = $suche;
}
$db->query_params("select count(*) $quelle", $params);
$anzahl = (int)$db->fetch_row()[0];
$db->free_result();
$seiten = max(1, (int)ceil($anzahl / $proSeite));
$seite = min($seiten, max(1, (int)($_GET['seite'] ?? 1)));
$offset = ($seite - 1) * $proSeite;
$db->query_params("select bes.besitzer_id, bes.name, bes.vorname, bes.strasse, bes.wohnort, beh.offen, bes.letzterbesuch
                   $quelle order by beh.offen, beh.datum desc, beh.behandlung_id
                   limit $proSeite offset $offset", $params);
require '../vs_office_inc/praxis-kopf.inc.php';
?>
<main class="container py-4">
    <div class="form-card">
        <header class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
            <div>
                <h1 class="h4 mb-1"><?= $seitentitel ?></h1>
                <span class="text-muted">Altes Schema · Alle Besitzer</span>
            </div>
            <?php if ($unbezahlt): ?>
                <strong class="badge rounded-pill text-bg-primary fs-6">Gesamtsumme: <?= htmlspecialchars($summe) ?> <?= currency_string ?></strong>
            <?php endif; ?>
        </header>
        <form class="input-group mb-3" role="search">
            <input class="form-control" type="search" name="suche" aria-label="Name oder Adresse"
                   placeholder="Name oder Adresse" value="<?= htmlspecialchars($suche) ?>">
            <button class="btn btn-primary">Suchen</button>
        </form>
        <table class="table table-hover align-middle offene-liste mb-0">
            <thead><tr><th>Besitzer</th><th>Adresse</th><th>Letzte Behandlung</th><th class="text-end">Offen</th><th></th></tr></thead>
            <tbody>
            <?php $leer = true; while ($row = $db->fetch_row()): $leer = false; ?>
                <tr>
                    <td class="fw-semibold"><?= htmlspecialchars(trim($row[1] . ', ' . $row[2], ', ')) ?></td>
                    <td class="offene-ort"><?= htmlspecialchars(trim($row[3] . ', ' . $row[4], ', ')) ?></td>
                    <td><span class="d-sm-none">Letzte Behandlung: </span><?= $row[6] ? htmlspecialchars(d_db2dis($row[6])) : '–' ?></td>
                    <td class="text-end"><span class="d-sm-none">Offen: </span><?= htmlspecialchars(ptc($row[5])) ?> <?= currency_string ?></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener"
                        href="karteikarte.php?besitzer_id=<?= (int)$row[0] ?>">Karteikarte öffnen</a></td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
        <?php if ($seiten > 1): ?>
            <nav aria-label="Seiten" class="d-flex flex-wrap gap-2 align-items-center justify-content-between mt-3">
                <?php if ($seite > 1): ?>
                    <a class="btn btn-outline-primary" href="?suche=<?= urlencode($suche) ?>&amp;seite=<?= $seite - 1 ?>">Zurück</a>
                <?php endif; ?>
                <span class="small text-muted">Seite <?= $seite ?> von <?= $seiten ?> · <?= $anzahl ?> Einträge</span>
                <?php if ($seite < $seiten): ?>
                    <a class="btn btn-outline-primary" href="?suche=<?= urlencode($suche) ?>&amp;seite=<?= $seite + 1 ?>">Weiter</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
        <?php if ($leer): ?><p class="text-muted mt-3 mb-0">Keine Einträge vorhanden.</p><?php endif; ?>
    </div>
</main>
</body>
</html>
<?php
$db->free_result();
$db->close();
