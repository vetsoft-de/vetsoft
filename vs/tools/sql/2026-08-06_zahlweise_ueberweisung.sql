-- Nutzer-Hinweis: bei einer Kundeninstallation fehlt der Eintrag
-- "Ueberweisung" in der Zahlweise-Auswahl (rechnung-26.php). vs_zahlweise
-- wird nirgends per Migration angelegt/befuellt, nur ueber demo-data.sql
-- (Neuinstallation/Beispieldaten) - bestehende Installationen, deren
-- Tabelle vor Einfuehrung dieses Eintrags angelegt wurde, haben ihn
-- deshalb nie bekommen. zahldialog=0: taucht bewusst NICHT im
-- klassischen Bezahldialog (behbez_dialog.php, "where zahldialog = 1")
-- auf - eine Ueberweisung wird nicht ueber die Kasse/TSE gebucht.

BEGIN;

INSERT INTO vs_zahlweise (kurz, bezeichnung, reihenfolge, zahldialog)
SELECT 'U', 'Ueberweisung', 3, 0
WHERE NOT EXISTS (SELECT 1 FROM vs_zahlweise WHERE kurz = 'U');

COMMIT;
