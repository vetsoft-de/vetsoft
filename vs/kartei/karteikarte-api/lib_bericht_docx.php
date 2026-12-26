<?php
// Erzeugt aus dem bearbeiteten Berichtsentwurf ein strukturiertes
// Word-Dokument (OOXML/.docx), das LibreOffice und Microsoft Word oeffnen.
if (!defined('KARTEI26_API')) { http_response_code(404); exit; }

function vs_bericht_docx_xml(string $wert): string
{
    // XML 1.0 erlaubt Steuerzeichen im Text nicht. Zeilenumbrueche werden vor
    // dem Aufruf bereits in Absaetze zerlegt.
    $wert = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $wert) ?? '';
    return htmlspecialchars($wert, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function vs_bericht_docx_absatz(string $stil, array $laeufe): string
{
    $xml = '<w:p>';
    if ($stil !== '') {
        $xml .= '<w:pPr><w:pStyle w:val="' . vs_bericht_docx_xml($stil) . '"/></w:pPr>';
    }
    foreach ($laeufe as $lauf) {
        $eigenschaften = !empty($lauf['fett']) ? '<w:rPr><w:b/><w:bCs/></w:rPr>' : '';
        $xml .= '<w:r>' . $eigenschaften . '<w:t xml:space="preserve">'
            . vs_bericht_docx_xml((string)$lauf['text']) . '</w:t></w:r>';
    }
    return $xml . '</w:p>';
}

function vs_bericht_docx_dokument(string $text): string
{
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $abschnitte = ['Behandlungsverlauf', 'Behandlungen und Diagnosen', 'Dokumentierte Laborbefunde'];
    $titelGesetzt = false;
    $koerper = '';

    foreach (explode("\n", $text) as $zeile) {
        if (trim($zeile) === '') continue;
        $inhalt = trim($zeile);

        if (!$titelGesetzt) {
            $koerper .= vs_bericht_docx_absatz('Title', [['text' => $inhalt]]);
            $titelGesetzt = true;
            continue;
        }

        if (in_array($inhalt, $abschnitte, true)) {
            $koerper .= vs_bericht_docx_absatz('Heading1', [['text' => $inhalt]]);
            continue;
        }
        if ($inhalt === 'Behandlungsnotiz aus der Karteikarte') {
            $koerper .= vs_bericht_docx_absatz('Heading3', [['text' => $inhalt]]);
            continue;
        }
        // Behandlungen und Laborbefunde beginnen im Entwurf mit Datum und
        // Mittelpunkt. Die eigene Ueberschrift erleichtert spaeteres
        // Bearbeiten und die Navigation im Writer.
        if (preg_match('/^\d{2}\.\d{2}\.\d{4}\s+·\s+.+$/uD', $inhalt)) {
            $koerper .= vs_bericht_docx_absatz('Heading2', [['text' => $inhalt]]);
            continue;
        }

        // Bekannte Berichtsfelder wie "Diagnose: ..." oder auch die noch
        // leeren Eingabezeilen der Vorlage werden als Feld mit fettem Label
        // angelegt. Der Wert bleibt normal editierbarer Text.
        if (preg_match('/^(\p{Lu}[\p{L}\p{N} .()\/-]{0,79}):(?:[ \t]*(.*))$/uD', $inhalt, $teile)) {
            $laeufe = [['text' => $teile[1] . ':', 'fett' => true]];
            $wert = $teile[2] ?? '';
            if ($wert !== '') {
                $laeufe[] = ['text' => ' ' . $wert];
            }
            $stil = $teile[1] === 'Anschrift' ? 'Address' : '';
            $koerper .= vs_bericht_docx_absatz($stil, $laeufe);
            continue;
        }

        $koerper .= vs_bericht_docx_absatz('', [['text' => $inhalt]]);
    }

    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
        . '<w:body>' . $koerper
        . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/>'
        . '<w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134" '
        . 'w:header="567" w:footer="567" w:gutter="0"/></w:sectPr>'
        . '</w:body></w:document>';
}

function vs_bericht_docx_stile(): string
{
    return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
  <w:docDefaults>
    <w:rPrDefault><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:eastAsia="Arial" w:cs="Arial"/><w:sz w:val="22"/><w:szCs w:val="22"/><w:lang w:val="de-DE"/></w:rPr></w:rPrDefault>
    <w:pPrDefault><w:pPr><w:spacing w:after="120" w:line="276" w:lineRule="auto"/></w:pPr></w:pPrDefault>
  </w:docDefaults>
  <w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>
  <w:style w:type="paragraph" w:styleId="Title">
    <w:name w:val="Title"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/>
    <w:pPr><w:keepNext/><w:spacing w:before="0" w:after="240"/></w:pPr>
    <w:rPr><w:b/><w:bCs/><w:color w:val="104749"/><w:sz w:val="34"/><w:szCs w:val="34"/></w:rPr>
  </w:style>
  <w:style w:type="paragraph" w:styleId="Heading1">
    <w:name w:val="heading 1"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/><w:uiPriority w:val="9"/>
    <w:pPr><w:keepNext/><w:keepLines/><w:spacing w:before="240" w:after="120"/><w:outlineLvl w:val="0"/></w:pPr>
    <w:rPr><w:b/><w:bCs/><w:color w:val="104749"/><w:sz w:val="28"/><w:szCs w:val="28"/></w:rPr>
  </w:style>
  <w:style w:type="paragraph" w:styleId="Heading2">
    <w:name w:val="heading 2"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/><w:uiPriority w:val="9"/>
    <w:pPr><w:keepNext/><w:keepLines/><w:spacing w:before="180" w:after="80"/><w:outlineLvl w:val="1"/></w:pPr>
    <w:rPr><w:b/><w:bCs/><w:color w:val="276064"/><w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr>
  </w:style>
  <w:style w:type="paragraph" w:styleId="Heading3">
    <w:name w:val="heading 3"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/><w:uiPriority w:val="9"/>
    <w:pPr><w:keepNext/><w:spacing w:before="120" w:after="60"/><w:outlineLvl w:val="2"/></w:pPr>
    <w:rPr><w:b/><w:bCs/><w:sz w:val="22"/><w:szCs w:val="22"/></w:rPr>
  </w:style>
  <w:style w:type="paragraph" w:styleId="Address">
    <w:name w:val="Adressblock"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/>
    <w:pPr><w:keepLines/><w:spacing w:before="240" w:after="240"/></w:pPr>
  </w:style>
</w:styles>
XML;
}

function vs_bericht_docx_erstellen(string $text): string
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Die PHP-Erweiterung zip wird fuer das Word-Dokument benoetigt.');
    }

    $datei = tempnam(sys_get_temp_dir(), 'vetsoft-bericht-');
    if ($datei === false) {
        throw new RuntimeException('Das Word-Dokument konnte nicht vorbereitet werden.');
    }

    try {
        $zip = new ZipArchive();
        if ($zip->open($datei, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Das Word-Dokument konnte nicht erstellt werden.');
        }

        $teile = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
                . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
                . '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
                . '</Relationships>',
            'word/_rels/document.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                . '</Relationships>',
            'word/document.xml' => vs_bericht_docx_dokument($text),
            'word/styles.xml' => vs_bericht_docx_stile(),
        ];
        foreach ($teile as $name => $inhalt) {
            if (!$zip->addFromString($name, $inhalt)) {
                throw new RuntimeException('Das Word-Dokument konnte nicht erstellt werden.');
            }
        }
        if (!$zip->close()) {
            throw new RuntimeException('Das Word-Dokument konnte nicht erstellt werden.');
        }

        $inhalt = file_get_contents($datei);
        if ($inhalt === false) {
            throw new RuntimeException('Das Word-Dokument konnte nicht gelesen werden.');
        }
        return $inhalt;
    } finally {
        if (is_file($datei)) @unlink($datei);
    }
}
