<?php
if (!defined('KARTEI26_API')) { http_response_code(404); exit; }

if ($method === 'POST' && in_array($action, ['pdf', 'docx'], true)) {
    $daten = json_decode(file_get_contents('php://input'), true);
    $text = $daten['text'] ?? null;
    if (!is_string($text) || trim($text) === '' || strlen($text) > 500000) {
        api_fail(422, 'Bitte einen Bericht mit höchstens 500 KB Text eingeben.');
    }

    if ($action === 'docx') {
        require_once __DIR__ . '/lib_bericht_docx.php';
        $datei = vs_bericht_docx_erstellen($text);
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment; filename="Bericht.docx"');
        header('Cache-Control: no-store');
        echo $datei;
        return;
    }

    require_once __DIR__ . '/../../vendor/autoload.php';
    $pdf = new class extends TCPDF {
        public function __construct()
        {
            parent::__construct('P', 'mm', 'A4', true, 'UTF-8');
            $this->tcpdflink = false;
        }
    };
    $pdf->SetTitle('Tierärztlicher Bericht');
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(20, 20, 20);
    $pdf->SetAutoPageBreak(true, 20);
    $pdf->AddPage();
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    [$titel, $inhalt] = array_pad(explode("\n", $text, 2), 2, '');
    $pdf->SetFont('dejavusans', 'B', 15);
    $pdf->MultiCell(0, 0, $titel, 0, 'L');
    $pdf->Ln(3);
    $pdf->SetFont('dejavusans', '', 10);
    $pdf->MultiCell(0, 0, $inhalt, 0, 'L');

    $datei = $pdf->Output('Bericht.pdf', 'S');
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="Bericht.pdf"');
    header('Cache-Control: no-store');
    echo $datei;
    return;
}

if ($method !== 'GET' || $action !== 'entwurf') api_fail(400, 'Ungültige Anfrage');

$vorlagen = [
    'klinik' => ['Kliniküberweisung', "Empfangende Klinik:\nÜberweisungsgrund / Fragestellung:\nErbetene Untersuchung oder Weiterbehandlung:"],
    'versicherung' => ['Versicherungsbericht', "Versicherung:\nVersicherungs- / Schadennummer:\nAnlass des Berichts:"],
    'labor' => ['Labor-/Diagnosebericht', "Empfänger:\nKlinische Fragestellung:\nBeurteilung und weiteres Vorgehen:"],
];
$vorlage = $_GET['vorlage'] ?? '';
if (!is_string($vorlage) || !isset($vorlagen[$vorlage])) api_fail(422, 'Unbekannte Berichtsvorlage');
[$titel, $eingabefelder] = $vorlagen[$vorlage];

$patientId = filter_var($_GET['patient_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($patientId === false) api_fail(422, 'Bitte einen Patienten auswählen.');

$von = $_GET['von'] ?? '';
$bis = $_GET['bis'] ?? '';
$berichtDatum = $_GET['bericht_datum'] ?? date('Y-m-d');
foreach ([$von, $bis, $berichtDatum] as $datum) {
    if (!is_string($datum) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $datum, $teile)
            || !checkdate((int)$teile[2], (int)$teile[3], (int)$teile[1])) {
        api_fail(422, 'Bitte gültige Datumsangaben eingeben.');
    }
}
if ($von > $bis) api_fail(422, 'Das Enddatum muss am oder nach dem Startdatum liegen.');
$auswahl = static fn(string $feld, bool $standard = true): bool =>
    isset($_GET[$feld]) ? $_GET[$feld] === '1' : $standard;
$besitzerdaten = $auswahl('besitzer');
$diagnosen = $auswahl('diagnosen');
$gewicht = $auswahl('gewicht');
$leistungen = $auswahl('leistungen', $vorlage !== 'labor');
$medikamente = $auswahl('medikamente', $vorlage !== 'labor');
$notizen = ($_GET['notizen'] ?? '') === '1';

$db->query_params(
    "SELECT p.name AS tiername, p.tierart, p.rasse, p.geschlecht, p.id AS kennzeichnung,
            to_char(p.geburtstag, 'DD.MM.YYYY') AS geburtstag,
            o.titel, o.vorname, o.name, o.strasse, o.plz, o.wohnort, o.telefon_1, o.telefon_mobil
     FROM vs_patient p LEFT JOIN vs_besitzer o ON o.besitzer_id = p.besitzer_id
     WHERE p.patient_id = $1",
    [$patientId]
);
$patient = $db->fetch_array();
$db->free_result();
if (!$patient) api_fail(404, 'Patient nicht gefunden');

$verbinden = static function (array $werte, string $trennzeichen = ' '): string {
    $werte = array_map(fn($wert) => trim((string)$wert), $werte);
    return implode($trennzeichen, array_filter($werte, fn($wert) => $wert !== ''));
};
$anzeigedatum = static fn(string $datum) => implode('.', array_reverse(explode('-', $datum)));
$dezimaleZahl = static fn($wert) => str_replace('.', ',', (string)$wert);
$zeilen = [$titel];
$feld = static function (string $name, $wert) use (&$zeilen): void {
    $wert = trim((string)$wert);
    if ($wert !== '') $zeilen[] = "$name: $wert";
};

$suffix = defined('aag') && (string)constant('aag') === '1' ? '_praxis' : '';
for ($nummer = 1; $nummer <= 5; $nummer++) {
    $key = 'zeile' . $nummer . $suffix;
    if (defined($key) && trim((string)constant($key)) !== '') $zeilen[] = trim((string)constant($key));
}
$zeilen[] = '';
$zeilen[] = 'Berichtsdatum: ' . $anzeigedatum($berichtDatum);
$zeilen[] = 'Zeitraum: ' . $anzeigedatum($von) . ' bis ' . $anzeigedatum($bis);
$zeilen[] = '';
$feld('Patient', $patient['tiername']);
$zeilen[] = 'Karteikarte: #' . $patientId;
foreach (['tierart' => 'Tierart', 'rasse' => 'Rasse', 'geschlecht' => 'Geschlecht', 'geburtstag' => 'Geburtsdatum',
          'kennzeichnung' => 'Chip-/Tätowierungsnummer'] as $spalte => $label) {
    $feld($label, $patient[$spalte]);
}
if ($besitzerdaten) {
    $feld('Tierhalter/in', $verbinden([$patient['titel'], $patient['vorname'], $patient['name']]));
    if ($vorlage !== 'labor') {
        $anschrift = $verbinden([$patient['strasse'], $verbinden([$patient['plz'], $patient['wohnort']])], ', ');
        if ($anschrift !== '') {
            $zeilen[] = '';
            $feld('Anschrift', $anschrift);
            $zeilen[] = '';
        }
    }
    if ($vorlage === 'klinik') {
        $feld('Telefon', $verbinden([$patient['telefon_1'], $patient['telefon_mobil']], ' / '));
    }
}
$zeilen[] = '';
$zeilen[] = $eingabefelder;
$zeitraum = [$patientId, $von, $bis];

$positionen = [];
if ($leistungen || $medikamente) {
    $db->query_params(
        "SELECT b.behandlung_id, p.typ, p.bezeichnung, p.menge
         FROM vs_behandlung b JOIN vs_behposition p ON p.behandlung_id = b.behandlung_id
         WHERE b.patient_id = $1 AND b.datum BETWEEN $2 AND $3
           AND (p.patient_id IS NULL OR p.patient_id = b.patient_id)
           AND p.typ IN ('L', 'R', 'A', 'M', 'I') AND btrim(p.bezeichnung) <> ''
         ORDER BY p.behposition_id",
        $zeitraum
    );
    while ($row = $db->fetch_row()) {
        if (in_array($row[1], ['L', 'R'], true) ? !$leistungen : !$medikamente) continue;
        $positionen[$row[0]][] = array_slice($row, 1);
    }
    $db->free_result();
}
$positionstypen = ['L' => 'Leistung', 'R' => 'Fremdleistung', 'A' => 'Medikament (Abgabe)',
                   'M' => 'Medikament', 'I' => 'Impfung'];

$zeilen[] = '';
$zeilen[] = $vorlage === 'labor' ? 'Behandlungen und Diagnosen' : 'Behandlungsverlauf';
$db->query_params(
    "SELECT behandlung_id, to_char(datum, 'DD.MM.YYYY') AS datum, diagnose, tierarzt,
            pat_gewicht, CASE WHEN $4::boolean THEN text END AS notiz
     FROM vs_behandlung WHERE patient_id = $1 AND datum BETWEEN $2 AND $3
     ORDER BY datum, behandlung_id",
    array_merge($zeitraum, [$notizen ? 'true' : 'false'])
);
$behandlungen = 0;
while ($fall = $db->fetch_array()) {
    $behandlungen++;
    $zeilen[] = '';
    $zeilen[] = $fall['datum'] . ' · Behandlung #' . $fall['behandlung_id'];
    if ($diagnosen) $feld('Diagnose', $fall['diagnose']);
    $feld('Tierarztkürzel', $fall['tierarzt']);
    if ($gewicht && (float)$fall['pat_gewicht'] > 0) $feld('Gewicht', $dezimaleZahl($fall['pat_gewicht']) . ' kg');
    foreach ($positionen[$fall['behandlung_id']] ?? [] as [$typ, $bezeichnung, $menge]) {
        $feld($positionstypen[$typ], $bezeichnung . ($menge === null ? '' : ' (gebuchte Menge: ' . $dezimaleZahl($menge) . ')'));
    }
    if (trim((string)$fall['notiz']) !== '') {
        $zeilen[] = 'Behandlungsnotiz aus der Karteikarte';
        $zeilen[] = trim($fall['notiz']);
    }
}
$db->free_result();
if ($behandlungen === 0) $zeilen[] = 'Keine Behandlungen im gewählten Zeitraum dokumentiert.';

$laborwerte = 0;
if ($auswahl('labor', $vorlage !== 'versicherung')) {
    $zeilen[] = '';
    $zeilen[] = 'Dokumentierte Laborbefunde';
    // Der Zeitraum bezieht sich hier auf das Befunddatum, auch wenn der
    // Laborwert zu einer früheren Behandlung gehört.
    $db->query_params(
        "SELECT l.laborus_id, l.behandlung_id, to_char(l.datum, 'DD.MM.YYYY') AS datum,
                l.bezeichnung, l.wert, l.einheit, l.ergebnistext, l.bewertung, l.labor,
                CASE WHEN $4::boolean THEN l.bemerkung END AS bemerkung
         FROM vs_laborus l LEFT JOIN vs_behandlung b ON b.behandlung_id = l.behandlung_id
         WHERE l.datum BETWEEN $2 AND $3
           AND (l.patient_id = $1 OR (l.patient_id IS NULL AND b.patient_id = $1))
           AND (b.patient_id IS NULL OR b.patient_id = $1)
         ORDER BY l.datum, l.laborus_id",
        array_merge($zeitraum, [$notizen ? 'true' : 'false'])
    );
    while ($wert = $db->fetch_array()) {
        $laborwerte++;
        $zeilen[] = '';
        $quelle = 'Laborwert #' . $wert['laborus_id'];
        if ($wert['behandlung_id'] !== null) $quelle .= ', Behandlung #' . $wert['behandlung_id'];
        $zeilen[] = $wert['datum'] . ' · ' . $verbinden([$wert['bezeichnung'], "($quelle)"]);
        if ($wert['wert'] !== null) $feld('Messwert', $verbinden([$dezimaleZahl($wert['wert']), $wert['einheit']]));
        $feld('Ergebnistext', $wert['ergebnistext']);
        $feld('Erfasste Bewertung', $wert['bewertung']);
        $feld('Labor', $wert['labor']);
        $feld('Bemerkung', $wert['bemerkung']);
    }
    $db->free_result();
    if ($laborwerte === 0) $zeilen[] = 'Keine datierten Laborbefunde im gewählten Zeitraum dokumentiert.';
}

$zeilen[] = '';
$zeilen[] = 'Tierärztliche Unterschrift:';
header('Cache-Control: no-store');
echo json_encode([
    'text' => implode("\n", $zeilen) . "\n",
    'behandlungen' => $behandlungen,
    'laborwerte' => $laborwerte,
], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
