# Lagerbestand und Eingabewarnung

Der Bestand von Medikamenten und Impfstoffen wird aus erfassten Zugängen,
Behandlungspositionen und manuellen Ausbuchungen berechnet. Die Berechnung
berücksichtigt bei Medikamenten auch Teilpackungen.

Beim Erfassen einer Medikamenten-, Impfstoff- oder Teilabgabe zeigt die
Karteikarte einen Hinweis, wenn der berechnete Bestand für die Menge nicht
ausreicht oder null/negativ ist. Der Hinweis ist immer aktiv und muss nicht
bestätigt werden. Die Erfassung kann anschließend fortgesetzt werden.

Eine Praxis kann unter **Stammdaten → Verwaltung → Einstellungen → System →
Lager** die Einstellung **Lagerbestand-Eingabe sperren** aktivieren. Der
Standardwert ist **nein**. Wenn aktiviert, verhindert die Anwendung das
Speichern, sobald der berechnete Bestand die erfasste Menge nicht deckt.

Das Stammdatenfeld `verfuegbar` verhindert die Eingabe nicht. Eine
Lagerausbuchung ändert dieses Feld nicht automatisch.

Die Einstellung wird mit
[`2026-12-19_lagerbestand_eingabe_sperre.sql`](../vs/tools/sql/2026-12-19_lagerbestand_eingabe_sperre.sql)
angelegt und unterliegt der normalen Datenbankmigration.

## Verfall und Ausbuchung

Bei Medikamenten und Impfstoffen lassen sich Charge und Verfalldatum beim
Wareneingang optional erfassen. Die Startseite zeigt abgelaufene und in den
nächsten 60 Tagen ablaufende Einträge. Bei Medikamenten beruht der Hinweis
auf den dokumentierten Lieferungen. Eine vollständig für dieselbe Charge
und dasselbe Verfalldatum gebuchte Ausbuchung erledigt den Hinweis.
Eine Gegenbuchung öffnet ihn wieder. Behandlungsabgaben sind dem Artikel
zugeordnet. Die tatsächlich vorhandene Menge der Charge wird vor Ort geprüft.

Ein Klick auf den Verfalleintrag öffnet die Lageransicht mit dem Artikel und
dem vorausgefüllten Formular. Die Menge bleibt frei. Mit **Ausbuchen** wird
die Bewegung gebucht. **Abbrechen** schließt das Formular. Im manuellen
Formular sind bei gewähltem Artikel nur Menge und Grund Pflicht. Das
Buchungsdatum ist mit dem aktuellen Datum vorbelegt. Charge, Verfalldatum
und Memo können ergänzt werden.

**Rückgängig** erzeugt mit dem bestehenden Löschrecht eine positive
Gegenbuchung. Ursprungsbuchung und Korrektur behalten ihren eigenen
Erfassungszeitpunkt und Benutzer. Eine Ursprungsbuchung kann einmal
korrigiert werden. Das Buchungsdatum der Korrektur ist der aktuelle Tag oder,
bei einer erst künftig datierten Ausbuchung, deren Buchungsdatum.

Für diese Funktionen werden die normalen Datenbankmigrationen
[`2026-12-19_lager_ausbuchung_gegenbuchung.sql`](../vs/tools/sql/2026-12-19_lager_ausbuchung_gegenbuchung.sql)
und [`2026-12-19_med_zugang_verfall.sql`](../vs/tools/sql/2026-12-19_med_zugang_verfall.sql)
benötigt.

## Minusbestand beim Wareneingang ausgleichen

Wenn der Artikel vor der neuen Lieferung tatsächlich aufgebraucht war, kann
beim Erfassen der Lieferung **Minusbestand vor der Lieferung auf 0 setzen**
gewählt werden. Die Option ist standardmäßig ausgeschaltet. Vetsoft berechnet
den Bestand bis einschließlich des Lieferdatums vor dem neuen Zugang und
gleicht nur eine negative Differenz aus. Bei einem Bestand von −3 und einer
Lieferung von 10 erscheinen beispielsweise eine Bestandskorrektur von +3
und ein Zugang von +10 im Journal. Beide Bewegungen werden gemeinsam
gespeichert.

Die Bestandskorrektur bleibt bei Änderungen der Lieferung als eigene
Bewegung erhalten. Sie lässt sich mit dem bestehenden Löschrecht über
**Rückgängig** gegenbuchen. Voraussetzung ist die Migration
[`2026-12-20_lager_minusbestand_korrektur.sql`](../vs/tools/sql/2026-12-20_lager_minusbestand_korrektur.sql).
