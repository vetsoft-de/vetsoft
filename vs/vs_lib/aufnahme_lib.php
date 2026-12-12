<?php
/*
 *      aufnahme_lib.php
 *      Gemeinsame Helfer fuer die Notdienst-Tablet-Aufnahme:
 *      aufnahme/aufnahme-api.php (oeffentlich, Geraete-Token statt Login)
 *      und kartei/aufnahme-eingang-api.php (Praxis-Seite, normaler Login).
 *
 *      Geraete-Token: "<db>.<64 Hex-Zeichen>", <db> ist 'demo' oder 'neu'.
 *      Das Tablet hat keine Browser-Session, ueber die sich die aktive
 *      Datenbank bestimmen liesse (vs_active_constring()) - deshalb traegt
 *      der Token selbst, in welche DB er gehoert. Gespeichert wird nur der
 *      SHA-256-Hash des kompletten Tokens; der Klartext wird genau einmal
 *      beim Anlegen angezeigt.
 */

// Port, unter dem nginx NUR das Verzeichnis aufnahme/ ausliefert (Host-Port
// aus docker-compose.yml bzw. der nginx-Konfig der Installation). Nur fuer
// den Adress-Vorschlag in der Geraeteverwaltung - die Absicherung selbst
// macht nginx.
const AUFNAHME_TABLET_PORT = 8082;

function aufnahme_token_erzeugen($dbKey)
{
    return $dbKey . '.' . bin2hex(random_bytes(32));
}

function aufnahme_token_hash($token)
{
    return hash('sha256', (string)$token);
}

// Liefert den Connection-String zur DB, in die der Token gehoert, oder null
// bei einem formal ungueltigen Token.
function aufnahme_token_constring($token)
{
    if (!preg_match('/^(demo|neu)\.[0-9a-f]{64}$/', (string)$token, $m)) {
        return null;
    }
    return $m[1] === 'neu' ? vs_constring_neu : vs_constring_demo;
}

// Auswahlwerte fuers Tablet. Bewusst nur die Anreden, die ein Mensch fuer
// sich selbst waehlt (die uebrigen vs_anrede-Werte wie "An die" sind
// Briefanschriften).
function aufnahme_anrede_options()
{
    return ['Frau', 'Herr', 'Familie'];
}

// Feldlaengen = Zielspalten in vs_besitzer/vs_patient (siehe Migration
// 2026-10-04_tablet_aufnahme.sql). 'required' gilt fuer die Tablet-Eingabe.
function aufnahme_fields()
{
    return [
        'anrede'            => ['label' => 'Anrede', 'max' => 15],
        'name'              => ['label' => 'Nachname', 'max' => 30, 'required' => true],
        'vorname'           => ['label' => 'Vorname', 'max' => 20],
        'strasse'           => ['label' => 'Straße', 'max' => 30, 'required' => true],
        'plz'               => ['label' => 'PLZ', 'max' => 5, 'required' => true],
        'wohnort'           => ['label' => 'Wohnort', 'max' => 30, 'required' => true],
        'telefon_mobil'     => ['label' => 'Telefon', 'max' => 25, 'required' => true],
        'mail'              => ['label' => 'E-Mail', 'max' => 125],
        'tier_name'         => ['label' => 'Name des Tieres', 'max' => 30, 'required' => true],
        'tierart'           => ['label' => 'Tierart', 'max' => 25, 'required' => true],
        'rasse'             => ['label' => 'Rasse', 'max' => 40],
        'geschlecht'        => ['label' => 'Geschlecht', 'max' => 20],
        'geburtstag'        => ['label' => 'Geburtsdatum', 'type' => 'date'],
        'farbe'             => ['label' => 'Farbe', 'max' => 60],
        'chip'              => ['label' => 'Chipnummer', 'max' => 25],
        'vorstellungsgrund' => ['label' => 'Grund des Besuchs', 'max' => 2000, 'required' => true],
        'vorerkrankungen'   => ['label' => 'Vorerkrankungen/Medikamente', 'max' => 2000],
    ];
}
