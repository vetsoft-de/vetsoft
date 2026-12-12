2015-08-11 Klaus Munsteiner
Hier wird die Funktion der Rechnung (alt: Sammelrechnung) beschrieben.
Bitte diese Dokument ggf. ergaenzen!


Zur automatischen Erstellung einer Bezahlung / Rechnung aus der Behandlung wurden neue Teile eingebaut:
-------------------------------------------------------------------------------------------------------

function einzelrechnung_neu($db, $besitzer_id, $vso_er_behandlung_id)
//NEUE EINZELRECHNUNG   2015-05-31 KM

das ist eine copy/paste/modifizierte 
function rechnung_neu

$vso_er_behandlung_id enthaelt die behandlung_id
$vso_besitzer_id enthaelt die besitzer_id

Hier habe ich die $vso_besitzer_id noch und schreibe sie als rechnung_neu in vs_behandlung:
$db->query("update vs_behandlung set rechnung_neu = $vso_besitzer_id where behandlung_id = $vso_er_behandlung_id");


//-----------------------------------------------------------
//EINZELRECHNUNG erzeugen
//2015-05-31 KM
//-----------------------------------------------------------

case "a_ins_einzelrechnung": 
// Step 1 neue Einzelrechnung erstellen

das ist eine copy/paste/modifizierte 
case "a_ins": //Neue Rechnung erstellen

Es ist mir nicht gelungen die Behandlung (behandlung_id) zu finden, 
da im Programm beim Step 2 der Besitzer keinen Bezug zur Behandlung hatte.

Bei der Sammelrechnung war das auch nicht noetig, da die Behandlungen erst spaeter manuell zugeordnet wurden.

-------------
1. Darum wird die besitzer_id in "vs_behandlung" Spalte "rechnung_neu" rein geschrieben.
-------------
2. Jetzt kommt hier auch als Naechstes die Weiterleitung mit Javascript (Dirk)


//-----------------------------------------------------------
//EINZELRECHNUNG Uebernahmeroutine und Behandlung als Positition hinzufuegen
//2015-08-06 KM
//-----------------------------------------------------------

case "a_post_ins_einzelrechnung_add_position": 
// Step 2 neue Einzelrechnung erstellen und Behandlung als Positition hinzufuegen

-------------
1. Zuerst kommt hier eine copy/paste/modifizierte 
case "a_post_ins": //Step nach "case a_ins" (Neue Rechnung erstellen)
-------------
2.Dann habe ich in "vs_behandlung" "rechnung_neu" die besitzer_id
gesucht und den Behandlungsdatensatz gefunden den ich brauchte.
-------------
3. das naechste Stueck
// +++++++++++++++++++++
//add_position -- Behandlung einfuegen

ist eine copy/paste/modifizierte 
case "a_add_position": //Neue Rechnungsposition hinzufuegen
-------------
4. add_abrechnung
Diese Routine wird NUR fuer den Uebergang von der alten auf die neue Einzelabrechnung gebraucht.
Wenn schon Bezahlungen zur Behandlung erfolgt sind, ohne eine Quittung / Einzelrechnung zu erstellen, 
muessen diese Zahlungen der neuen Rechnung zugeordnet werden.
-------------
5. Der Seitenaufbau ist von
case "a_browse_abrechnung": 
//Zahlungseingaenge der Rechnung anzeigen

Hier wollen wir den Tab Abrechnung oeffnen.
-------------
case "a_post_ins_einzelrechnung_add_position": 

************************************************************************

Zusammenfassung:
Im Step 1 wird die Rechnung erstellt und die Nummer vergeben.
Im Step 2 wird die unbezahlte Behandlung der Rechnung hinzugefuegt,
gefunden wird diese ueber die Tabelle vs_behandlung Spalte rechnung_neu.
Im Hintergrund werden alle erforderlichen DB-Operationen ausgefuehrt.
Die besitzer_id in "vs_behandlung" Spalte "rechnung_neu" wird "0", 
wenn die Einzelrechnung angelegt und die Behandlung zugeordnet ist.
************************************************************************


Der folgende Text ist aus rechnung.php kopiert:

Uebersicht / Aufbau
===================


functions
=========

function make_rechnungnummer($pre, $offset, $int_rn, $post)
//erstellt Rechnungnummer als string


function make_rechnung_tab($ins, $db, $active, $rechnung_id, $besitzer_id, $zahlstatus)
//KM: TABs


function img_leiste($db, $num_rows, $rechnung_id, $besitzer_id, $zahlstatus)
//KM: Leiste ueber Tabelle links


function make_seite($left, $right, $top, $bottom)
//KM: Seitenaufbau


function make_besitzertext($db, $besitzer_id)
//KM: Besitzertext im Kopf


function make_re_title($db, $besitzer_id)
//KM: Titel auf dem Browser-TAB


function make_top($db, $besitzer_id, $action, $zahlstatus, $enabled = 0)
//KM: Oberer Bereich der Rechnungsseite


function rechnung_browse($db, &$num_rows, &$rechnung_id, $besitzer_id, $zahlstatus)
//


function rechnung_neu($db, $besitzer_id)
//


function rechnung_position($db, $num_rows, $rechnung_id, $besitzer_id, $zahlstatus)
//
*************************************************
Hinweis:
-----------------
function rechnung_position, Zeile 758
//2015-06-01 KM: Es duerfen nur die Behandlungen angezeigt werden, wo
noch keine Zahlungen erfolgt sind.

Der Button mit dem Doppelpfeil wird nur noch angezeigt, wenn es keine
teilbezahlten Behandlungen nach dem alten Schema gibt. Sonst bekomme ich
nicht alle Daten sauber in die neue Rechnung.
*************************************************

function rechnung_abrechnung($db, $rechnung_id, $besitzer_id, $zahlstatus)
//


function make_rech_sql($zahlstatus, $besitzer_id) 
//evtl ergaenzen um andere Bezahlt_Optionen


function rechnung_offen($db, $rechnung_id, &$zahlstatus)
//


function einzelrechnung_neu($db, $besitzer_id, $vso_er_behandlung_id)
//NEUE EINZELRECHNUNG   2015-05-31 KM




$vso_action
===========

//--------------------------------------------------------
//TAB Angaben
//--------------------------------------------------------

case "a_browse": 
//TAB Angaben


case "a_post_edit": 
//nach dem Aendern


case "a_ins": 
//Neue Rechnung erstellen


case "a_post_ins": 
//Step nach "case a_ins" (Neue Rechnung erstellen)


case "a_del": 
//Rechnung loeschen

//----------------------------------------------------------
//TAB Positionen
//----------------------------------------------------------

case "a_browse_position": 
//Alle Positionen anzeigen


case "a_add_position": 
//Neue Rechnungsposition hinzufuegen


case "a_del_position": 
//Rechnungsposition loeschen


case "a_add_all_positions": 
//Alle offenen Behandlungen der Rechnung zufuegen


case "a_del_all_positions": 
//Alle Rechnungspositionen nach offene Behandlungen verschieben



//-----------------------------------------------------------
//TAB Abrechnung
//-----------------------------------------------------------

case "a_browse_abrechnung": 
//Zahlungseingaenge der Rechnung anzeigen


//KM TEST
case "a_post_ins_storno": 
//Rechnung stornieren

//KM TEST
case "a_post_del_storno": 
//Storno rueckgaengig machen


//-----------------------------------------------------------
//TAB Angaben   Baustelle Mahnung
//-----------------------------------------------------------

//KM TEST: wurde anscheinend nie aufgerufen, Baustelle? Mahnungsgebuehr wird nicht addiert.

case "a_post_ins_mahnung1":
//


//-----------------------------------------------------------
//TAB Abrechnung
//-----------------------------------------------------------

case "a_post_ins_bez": 
//Nach dem Einfuegen einer Zahlung


case "a_del_bez": 
//Nach dem Loeschen einer Zahlung



//-----------------------------------------------------------
//EINZELRECHNUNG erzeugen
//2015-05-31 KM
//-----------------------------------------------------------

case "a_ins_einzelrechnung": 
// Step 1 neue Einzelrechnung erstellen


//-----------------------------------------------------------
//EINZELRECHNUNG Uebernahmeroutine
//2015-05-31 KM
//-----------------------------------------------------------

case "a_post_ins_einzelrechnung_add_position": 
/// Step 2 neue Einzelrechnung erstellen und Behandlung als Positition hinzufuegen


