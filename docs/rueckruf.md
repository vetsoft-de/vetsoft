# Rückrufe und Nachkontrollen

Das Rückrufbrett **Kartei → Rückrufe · Heute dran** sammelt Nachkontrollen und
Rückrufe, die aus einer Behandlung entstehen. Typische Anlässe sind eine
Kontrolle in einigen Tagen, die Weitergabe eines Laborergebnisses oder ein
Anruf beim Tierhalter.

## Anlegen

In der Behandlungsleiste einer Karteikarte öffnet **Rückruf** ein kleines
Formular. Erforderlich sind ein Fälligkeitsdatum und ein kurzer Grund. Als
Fälligkeit ist eine Woche nach heute vorbelegt. Der Eintrag wird mit Patient
und der aktuell ausgewählten Behandlung verknüpft; dadurch führt das
Rückrufbrett später direkt zu diesem Fall.

Die Karteikarte zeigt offene Rückrufe desselben Tieres und einen Zähler am
Knopf. Ein neuer Rückruf wird auch auf der Startseite unter **Heute dran ·
Rückrufe** angezeigt.

## Tagesansicht

Die Seite ordnet offene Rückrufe in überfällig, heute, die nächsten sieben
Tage und später ein. Übersichtszahlen lassen die drei ersten Gruppen schnell
erkennen. Jede Zeile enthält Tier, Besitzer, eine Telefonnummer, Grund,
Anlagezeitpunkt und die ursprüngliche Behandlung.

- **Erledigt** schließt den Rückruf ab und kann ein Ergebnis aufnehmen.
- **Nicht erreicht** schließt ihn ebenfalls ab und hält den Versuch fest.
- **Vertagen** setzt ein neues Fälligkeitsdatum und lässt den Rückruf offen.
- **Wieder öffnen** macht einen irrtümlich abgeschlossenen Rückruf erneut
  fällig.
- **Löschen** entfernt einen Eintrag endgültig; dafür ist das Löschrecht
  erforderlich.

Abgeschlossene Einträge bleiben im aufgeklappten Bereich der letzten 100
Rückrufe samt Ergebnis, Bearbeiter und Abschlusszeit sichtbar. Ein Ergebnis
ist optional, damit ein schneller Abschluss ohne zusätzlichen Text möglich
bleibt. Anlegen, Abschließen, Vertagen und Wiederöffnen werden mit Zeitpunkt
und Benutzer im Verlauf protokolliert.

## Rechte und Daten

Angemeldete Benutzer können das Rückrufbrett lesen. Anlegen verlangt das
Anlagerecht, Abschließen, Vertagen und Wiederöffnen das Änderungsrecht und
Löschen das Löschrecht. Die API prüft diese Rechte unabhängig von der
Oberfläche.

Die Tabelle `vs_rueckruf` wird mit
`vs/tools/sql/2026-12-29_rueckruf.sql` angelegt. Das Skript muss mit der
Eigentümerrolle der Praxisobjekte ausgeführt werden. Wird die ursprüngliche
Behandlung später gelöscht, bleibt der Rückruf mit seinem Patientenbezug
erhalten. Wird der Patient gelöscht, entfallen seine Rückrufe mit ihm.

Die Verwaltung unter **Extras → Aufgaben** bleibt davon unabhängig. Rückrufe
versenden keine E-Mail, SMS oder Push-Nachricht und legen keine Termine an.
Sie sind die gemeinsame Arbeitsliste für eine Kontaktaufnahme; die
Behandlung oder Terminvereinbarung erfolgt weiterhin im zuständigen Ablauf.
