-- Zahlungsverhalten (Besitzerkarte) verschlanken
--
-- Betrifft: vs_besitzer.zahl_typ, standard_zahlweise, rechnungnach, zahlfrist, maxoffen
-- Bleiben erhalten: rabatt, faktor, konto, blz, rechnungoffen, einzug, impferinnerung
--
-- Der Code-Pfad ist vollstaendig bereinigt, inklusive Rechnungs-/Mahnwesen:
--   - kartei/besitzer_functions.php (bes_area, besitzer_aendern, make_neuer_besitzer;
--     Funktion standard_zahlweise() samt automatischer Faktor-Anpassung entfernt)
--   - kartei/kartei.php (a_post_ins_besitzer, a_post_edit_besitzer, sowie alle
--     5 Aufrufstellen von standard_zahlweise() nach Zahlungsbuchungen)
--   - kartei/besitzer_info.php, kartei/besitzer_event.php, kartei/behbez_dialog.php
--   - rechnung/rechnung.php, rechnung/rechnung_switch.php (Aufrufe von
--     standard_zahlweise() entfernt; die toten "select zahlfrist from vs_besitzer"-
--     Leseblöcke entfernt, deren Ergebnis ohnehin nie verwendet wurde)
--   - rechnung/m_1_ausdruck.php, m_2_ausdruck.php, m_3_ausdruck.php (automatische
--     Zahltyp-Eskalation beim Mahnungsdruck entfernt)
--   - vs_office_inc/config.inc.php (auto_detect_standard_zw, auto_edit_zw_faktor,
--     bes_zw1-4_faktor entfernt)
--
-- Geprueft: die Mahngebuehren (mahnung_1/2/3_gebuehr auf vs_rechnung) werden manuell
-- erfasst und haben keinen Bezug zu diesen Spalten oder zu faktor.
--
-- Damit ist dieses Skript jetzt sicher ausfuehrbar. Trotzdem vorher ein Backup/Dump
-- ziehen, DROP COLUMN ist nicht umkehrbar.

BEGIN;

ALTER TABLE vs_besitzer
	DROP COLUMN IF EXISTS zahl_typ,
	DROP COLUMN IF EXISTS standard_zahlweise,
	DROP COLUMN IF EXISTS rechnungnach,
	DROP COLUMN IF EXISTS zahlfrist,
	DROP COLUMN IF EXISTS maxoffen;

COMMIT;
