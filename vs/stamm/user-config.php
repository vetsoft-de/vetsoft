<?php
/*
 *      user-config.php
 *      Feldkonfiguration fuer die Benutzerverwaltung
 *      (user.php / user-api.php). 1:1 aus dem Original
 *      (stamm/user.php) - zwei Dinge bewusst NICHT hier drin:
 *      - Passwort: braucht bcrypt-Sonderbehandlung (nur hashen, wenn ein
 *        neuer Wert mitgeschickt wurde), wird direkt in user-api.php
 *        behandelt statt ueber die generische Feldkonfiguration.
 *
 *      'self' => true markiert Felder, die auch ein Nicht-Sysadmin an
 *      seinem eigenen Datensatz aendern darf (Entsprechung zu
 *      zeige_mich() im Original) - alle anderen Felder (insbesondere
 *      db_user, kurz und saemtliche Rechte-Flags) sind serverseitig nur
 *      fuer Sysadmins schreibbar, siehe user-api.php.
 */

function user_fields()
{
    return [
        'db_user'             => ['type' => 'text', 'label' => 'Benutzername', 'maxlength' => 30, 'required' => true],
        'kurz'                => ['type' => 'text', 'label' => 'Kürzel', 'maxlength' => 2, 'required' => true],
        'anrede'              => ['type' => 'select', 'label' => 'Anrede', 'options' => ['' => '(keine Angabe)', 'Frau' => 'Frau', 'Herr' => 'Herr'], 'self' => true],
        'name'                => ['type' => 'text', 'label' => 'Name', 'maxlength' => 30, 'self' => true],
        'vorname'             => ['type' => 'text', 'label' => 'Vorname', 'maxlength' => 30, 'self' => true],
        'adresse'             => ['type' => 'text', 'label' => 'Adresse', 'maxlength' => 30, 'self' => true],
        'plz'                 => ['type' => 'text', 'label' => 'PLZ', 'maxlength' => 5, 'self' => true],
        'ort'                 => ['type' => 'text', 'label' => 'Wohnort', 'maxlength' => 30, 'self' => true],
        'krankenkasse'        => ['type' => 'text', 'label' => 'Krankenkasse', 'maxlength' => 30, 'self' => true],
        'versnummer'          => ['type' => 'text', 'label' => 'Vers.-Nr.', 'maxlength' => 30, 'self' => true],
        'steuerklasse'        => ['type' => 'text', 'label' => 'Steuerklasse', 'maxlength' => 1, 'self' => true],
        'eintritt'            => ['type' => 'date', 'label' => 'Eintritt'],
        'austritt'            => ['type' => 'date', 'label' => 'Austritt'],
        'user_chat_color'     => ['type' => 'text', 'label' => 'Chat-Farbe', 'self' => true],
        'bemerkung'           => ['type' => 'longtext', 'label' => 'Bemerkung'],
        'can_view_umsatz'     => ['type' => 'bool', 'label' => 'Umsatz sehen'],
        'can_view_abrechnung' => ['type' => 'bool', 'label' => 'Abrechnung sehen'],
        'kk_beh_ins'          => ['type' => 'bool', 'label' => 'Behandlung neu'],
        'kk_beh_del'          => ['type' => 'bool', 'label' => 'Behandlung löschen'],
        'kk_beh_edit'         => ['type' => 'bool', 'label' => 'Behandlung ändern'],
        'kk_pos_ins'          => ['type' => 'bool', 'label' => 'Position neu'],
        'kk_pos_del'          => ['type' => 'bool', 'label' => 'Position löschen'],
        'kk_pos_edit'         => ['type' => 'bool', 'label' => 'Position ändern'],
        'kk_bez_ins'          => ['type' => 'bool', 'label' => 'Bezahlung neu'],
        'kk_bez_del'          => ['type' => 'bool', 'label' => 'Bezahlung löschen'],
        'kk_bez_edit'         => ['type' => 'bool', 'label' => 'Bezahlung ändern'],
        'can_insert'          => ['type' => 'bool', 'label' => 'Stammdaten neu'],
        'can_delete'          => ['type' => 'bool', 'label' => 'Stammdaten löschen'],
        'can_edit'            => ['type' => 'bool', 'label' => 'Stammdaten ändern'],
        'is_tierarzt'         => ['type' => 'bool', 'label' => 'Tierarzt'],
        'aktiv'               => ['type' => 'bool', 'label' => 'Aktiv'],
        'is_sysadmin'         => ['type' => 'bool', 'label' => 'Sysadmin'],
    ];
}

// Reine UI-Auswahlliste (kein DB-Fremdschluessel) - 1:1 aus user.php
// uebernommen (dort in zeige_user()/zeige_mich()/neuer_user() jeweils
// wortgleich dupliziert).
function user_chat_colors()
{
    return [
        'black'   => 'schwarz',
        'blue'    => 'blau',
        'aqua'    => 'hellblau',
        'green'   => 'grün',
        'lime'    => 'hellgrün',
        'olive'   => 'olivgrün',
        'purple'  => 'violett',
        'red'     => 'rot',
        'fuchsia' => 'rosarot',
        'gray'    => 'grau',
        'orange'  => 'orange',
        'brown'   => 'braun',
        'maroon'  => 'dunkelbraun',
    ];
}

// Feldnamen, die ein Nicht-Sysadmin an seinem eigenen Datensatz aendern
// darf - server- UND clientseitige Whitelist (siehe user-api.php).
function user_self_fields()
{
    return array_keys(array_filter(user_fields(), fn($d) => !empty($d['self'])));
}
