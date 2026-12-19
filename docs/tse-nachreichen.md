# Kasse und Finanzamt: Altlasten der früheren Oberfläche nachholen

Diese Seite erklärt für Praxen, die Vetsoft schon vor August 2026 mit TSE
betrieben haben, was bei der Kasse (TSE und DSFinV-K) in Ordnung gebracht
wird, warum, und was die Praxis dafür tun muss. Ein Abschnitt für den
Techniker steht am Ende. Neue Installationen betrifft das nicht.

## Worum geht es?

**Die TSE** ist die gesetzlich vorgeschriebene „Sicherheitseinrichtung“
der Kasse. Jeder Kassenvorgang (eine Zahlung, eine Entnahme aus der Kasse,
ein Tagesabschluss) wird bei Fiskaly, dem Anbieter der Cloud-TSE,
fälschungssicher „signiert“, also mit Uhrzeit und laufender Nummer
versiegelt.

**Die DSFinV-K** ist das Format, in dem das Finanzamt bei einer
Kassenprüfung die Kassendaten bekommt. Dafür wird jeder Tagesabschluss
zusätzlich bei Fiskaly „eingereicht“. Bei einer Prüfung erzeugt man daraus
auf der Seite *DSFinV-K-Export* eine Datei für den gewünschten Zeitraum.

Bei der Überprüfung der Kasse im November 2026 sind drei Altlasten der
früheren Oberfläche aufgefallen. Keine davon
bedeutet, dass Geld fehlt oder falsch gebucht wurde: Rechnungen, Zahlungen
und Kassenbuch sind in Vetsoft vollständig. Es fehlt bzw. stimmt nur
etwas in der Übermittlung an Fiskaly.

## 1. Tagesabschlüsse bei Fiskaly (DSFinV-K)

> **Abschlüsse der früheren Oberfläche:** Die frühere Oberfläche (bis August
> 2026) hat die Tagesabschlüsse zeitnah eingereicht, nur hat Vetsoft die
> Einreichung nicht gespeichert. Diese alten Abschlüsse sind
> **vollständiger** als die heute erzeugten: Sie enthalten jeden Beleg
> einzeln (Positionen, Kunde, Mitarbeiter, Zahlart Bar/EC-Karte). Sie
> bleiben deshalb bestehen und werden nie ersetzt.

**Vor dem Start** die Zuordnung zum Kassen-Client prüfen. Eine fehlende
lokale ID allein belegt keine fehlende Übermittlung. Der Neuaufbau ersetzt
bereits eingereichte Abschlüsse im gewählten Zeitraum. Bei erkannten
Altabschlüssen mit Einzelaufzeichnungen, abweichendem Kassen-Client oder
fehlendem Ersatz für einen gültigen gemeldeten Abschluss stoppt er vor
dem ersten Löschen. Ältere Zeiträume mit eigenem Client separat prüfen.

**Stornierte Tagesabschlüsse:** Wurde ein Tagesabschluss nach dem
Einreichen storniert und neu gemacht, stecken seine Belege im nächsten
Abschluss. Die alte Einreichung wird deshalb beim Nachreichen
zurückgezogen, sonst würden die Belege doppelt gezählt. Das zeigt die Vorschau als
„Zurückzuziehen“ an.

**Falls die Praxis früher eine andere TSS hatte** (z. B. beim
Anbieterwechsel oder nach einem Austausch), werden die Tage aus dieser
Zeit übersprungen, weil sie zu einem anderen Kasseneintrag bei Fiskaly
gehören. Das zeigt die Vorschau an. Ob sie sich noch nachreichen lassen,
hängt davon ab, ob die alte TSS im Fiskaly-Konto noch existiert.

## 2. Kassenbewegungen, bei denen die Verknüpfung zur TSE fehlte

Die frühere Oberfläche von Vetsoft (bis August 2026) hat Kassenbewegungen,
also Geldtransit zur Bank, Auszahlungen und Privatentnahmen oder
-einlagen, bei der TSE ordnungsgemäß signiert. Sie hat sich die Antwort der
TSE aber nicht vollständig gemerkt: Im Vetsoft-Journal stand nur, dass der
Vorgang begonnen wurde, und bei vielen Buchungen fehlte im Kassenbuch der
Verweis auf den signierten Beleg. Für Vetsoft sahen diese Vorgänge deshalb
„offen“ aus, obwohl sie bei der TSE längst abgeschlossen waren.

In aller Regel sind diese Vorgänge bei der TSE signiert, mit dem damaligen
Datum. Wie viele es in der eigenen Praxis sind, zeigt die Vorschau (Schritt 2
im Technikerteil).

**Was passiert:**

- Vetsoft fragt bei der TSE für jeden dieser Vorgänge den echten Stand ab.
  Ist er dort abgeschlossen, übernimmt Vetsoft den signierten Beleg
  unverändert in sein Journal. Bei der TSE ändert sich dadurch nichts.
- Kassenbuchungen ohne Verweis werden mit ihrem Beleg verknüpft, aber nur,
  wenn Belegnummer, Art und Betrag übereinstimmen und die Zuordnung
  eindeutig ist.
- Nur Vorgänge, die auch bei der TSE wirklich noch offen sind, werden dort
  als **abgebrochen** markiert. Sie werden bewusst *nicht* nachträglich
  signiert: Die TSE würde dabei das heutige Datum eintragen, und ein
  Vorgang von 2022 bekäme einen Beleg von 2026. Das wäre nicht korrekt und
  würde bei einer Prüfung eher Fragen aufwerfen als beantworten.

Erst danach werden die Tagesabschlüsse nachgereicht (Abschnitt 1), damit
sie die Kassenbewegungen enthalten. Seit der neuen Oberfläche (August 2026)
werden Kassenbewegungen vollständig gespeichert und verknüpft.

**Was die Praxis tun sollte:** einen Vermerk in die
Verfahrensdokumentation der Kasse aufnehmen, siehe Vorschlag unten.

## 3. Alte Teilzahlungs-Belege

Bei Rechnungen, die in Raten bezahlt wurden, hat Vetsoft früher beim
ersten Teilbetrag einen zusätzlichen Beleg „Forderung entstanden“
signiert, und zwar fälschlich als negative Barzahlung. Diese Belege
bleiben bei der TSE, wie sie sind (signierte Belege werden nie geändert).
In die nachgereichten Tagesabschlüsse kommen sie aber **nicht**, weil sie
dort den Barbestand und den Umsatz verfälschen würden, obwohl kein Geld
geflossen ist. Seit dem 20.11.2026 werden Teilzahlungen richtig
abgebildet.

## Was ändert sich im Alltag?

Nichts. Die Kasse wird bedient wie bisher. Neu ist nur:

- Die **Versteuerung** (Ist oder Soll) wird einmal unter *Stammdaten → Verwaltung →
  Einstellungen, Gruppe System → Kasse* eingestellt. Welche gilt, steht im Steuerbescheid
  bzw. weiß die Steuerberatung; voreingestellt ist Ist-Versteuerung.
- Der **TSE-Stichtag** wird einmal gesetzt (am besten der Tag nach einem
  Tagesabschluss). Ab dann gelten die korrigierten Regeln, z. B. wird eine
  Kartenzahlung als „unbar“ gemeldet.

## Vorschlag für den Vermerk in der Verfahrensdokumentation

> **Kassensystem Vetsoft Office – Korrekturen vom [Datum]**
>
> 1. Die Tagesabschlüsse vom [erster Tag] bis [Tag vor der ersten
>    Einreichung] wurden am [Datum] erstmals an den DSFinV-K-Dienst der
>    Fiskaly GmbH übermittelt, jeweils mit dem ursprünglichen
>    Geschäftsdatum und den damals signierten TSE-Belegen. Der
>    Tagesabschluss vom [Datum der ersten Einreichung] war mit einem
>    fehlerhaften Zeitraum übermittelt worden und wurde dabei ersetzt.
>    [Falls zutreffend: Die Tagesabschlüsse vom [Datum] bis [Datum]
>    gehören zu einer früheren TSS und wurden nicht übermittelt.]
> 2. Die frühere Programmoberfläche hat Kassenbewegungen (Geldtransit,
>    Auszahlungen, Privatentnahmen/-einlagen) vom [Datum] bis [Datum] bei
>    der TSE signiert, die Signatur aufgrund eines Programmfehlers aber
>    nicht vollständig im Kassensystem gespeichert. Die [Anzahl]
>    signierten Belege wurden am [Datum] unverändert von der TSE
>    abgerufen und den Kassenbuchungen zugeordnet; bei der TSE wurde dabei
>    nichts verändert. [Anzahl] angemeldete, nie abgeschlossene
>    TSE-Vorgänge ohne Kassenbuchung wurden am [Datum] als abgebrochen
>    gekennzeichnet; eine nachträgliche Signatur erfolgte bewusst nicht.
>    [Falls zutreffend: [Anzahl] Kassenbewegungen vom [Datum] wurden nie
>    bei der TSE angemeldet; sie sind im Kassenbuch erfasst.] Seit
>    [Datum der Umstellung auf die neue Oberfläche] werden
>    Kassenbewegungen vollständig signiert und gespeichert.
> 3. Belege „Forderungsentstehung“ aus Teilzahlungen bis [Datum] wurden
>    programmfehlerbedingt als negative Zahlung signiert. Sie sind in der
>    TSE unverändert enthalten, werden in den DSFinV-K-Tagesabschlüssen
>    aber nicht berücksichtigt, da ihnen kein Zahlungsvorgang zugrunde
>    liegt. Seit dem [TSE-Stichtag] werden Teilzahlungen als Forderung
>    ohne Zahlung mit anschließender Forderungsauflösung abgebildet.
> 4. Versteuerung: [Soll-/Ist-]Versteuerung, eingestellt am [Datum].
>    TSE-Stichtag für die korrigierte Belegabbildung: [Datum].

Die Zahlen für die Platzhalter liefern die beiden Vorschauen (siehe
unten).

## Für den Techniker: Ablauf

Voraussetzung: `main` mit den TSE-Änderungen eingespielt, Migrationen
gelaufen (siehe [kasse-tse.md](kasse-tse.md), Rollout). Alle Befehle laufen im PHP-Container
und werden im Repo-Ordner aufgerufen, also dort, wo `docker-compose.yml`
liegt. `docker compose exec php-fpm-praxis` findet den Container unabhängig
vom Ordnernamen; `docker exec vs-php-fpm-praxis-1` gilt dagegen nur, wenn der
Ordner `vs` heißt. `--db=neu` ist die Praxisdatenbank. Ohne `--ausfuehren`
wird nur angezeigt, nichts geändert.

1. Datensicherung der Datenbank.
2. Vorschau der im Journal nur gestarteten TSE-Transaktionen, mit ihrem
   echten Stand bei Fiskaly (`--pruefen` fragt nur ab, ändert nichts):

   ```bash
   docker compose exec php-fpm-praxis php /var/www/html/vs/fisk_cli_v2/tse_offene_abbrechen.php --db=neu --pruefen
   ```

   `FINISHED` = bei Fiskaly abgeschlossen, wird ins Journal nachgezogen;
   `ACTIVE` = wirklich offen, wird abgebrochen. Am Ende steht, wie viele
   Kassenbuchungen ohne TSE-Verweis sich eindeutig zuordnen lassen.

3. Abgleichen (kann mehrfach laufen): zieht bei Fiskaly Abgeschlossenes ins
   Journal nach, bricht wirklich Offenes ab (Revision laut Fiskaly) und
   verknüpft danach die Kassenbuchungen mit ihren Belegen:

   ```bash
   docker compose exec php-fpm-praxis php /var/www/html/vs/fisk_cli_v2/tse_offene_abbrechen.php --db=neu --ausfuehren
   ```

   Danach muss die Vorschau aus Schritt 2 „0“ offene Transaktionen zeigen.
   Kassenbuchungen, die übrig bleiben, haben keinen TSE-Beleg (nie
   angemeldet) - nur in der Verfahrensdokumentation vermerken.

4. Vorschau der Nachreichung (`--details` listet jeden Tag). Erst nach
   Schritt 3: Vorher fehlen die Kassenbewegungen in den Abschlüssen.
   **`--ab` nicht vor den ersten Abschluss der neuen Oberfläche legen**
   (den Tag der Umstellung auf die neue Oberfläche): Davor gibt es bei Fiskaly die vollständigen
   Abschlüsse der früheren Oberfläche. Das Programm bricht in dem Fall vor
   dem ersten Löschen ab.

   ```bash
   docker compose exec php-fpm-praxis php /var/www/html/vs/fisk_cli_v2/dsfinvk_nachreichen.php --db=neu --ab=JJJJ-MM-TT
   ```

5. Ausführen. Das dauert je nach Anzahl der Tage einige Minuten. Bricht der
   Lauf ab, den Befehl einfach wiederholen:

   ```bash
   docker compose exec php-fpm-praxis php /var/www/html/vs/fisk_cli_v2/dsfinvk_nachreichen.php --db=neu --ab=JJJJ-MM-TT --ausfuehren
   ```

6. Für jedes betroffene Jahr einen DSFinV-K-Export erzeugen und prüfen,
   dass er fertig wird - entweder auf der Seite *DSFinV-K-Export* oder
   automatisch (trägt die Exporte dort ein, wartet auf Fiskaly und legt die
   Dateien unter `vs/vsdata/dsfinvk-export/` ab):

   ```bash
   docker compose exec php-fpm-praxis php /var/www/html/vs/fisk_cli_v2/dsfinvk_jahresexport.php --db=neu --ausfuehren --herunterladen
   ```

   Ohne `--ausfuehren` nur Vorschau; `--jahre=2021-2026` schränkt ein.
7. Die Ausgaben der Schritte 2 bis 5 aufheben; daraus stammen die Zahlen
   für den Vermerk.


## Prüfung eines früheren Kassen-Clients

Im PHP-Container unter `/var/www/html/vs/fisk_cli_v2` zuerst
`php client_pruefen.php --db=neu` aufrufen. Das Werkzeug ermittelt
TSS, Client, Zeitraum und Umgebung aus den abgeschlossenen Vorgängen.
Mit `--client=UUID --details` für die ausgewählte Kennung eine lokale
Vorschau der Abschlüsse ohne Einreichungs-ID erstellen. Das verändert
weder den konfigurierten Client noch die Datenbank.

Nur im zugehörigen Fiskaly-Konto mit passendem Schlüssel zusätzlich
`--online` verwenden. Das Werkzeug prüft nach der Anmeldung per GET
den Client, den DSFinV-K-Kasseneintrag und die Abschlussliste. Bei
abweichender Umgebung oder Zuordnung bricht es ab. HTTP 404 kann auch
auf ein falsches Konto hinweisen. Bei Treffern die Export-IDs, Daten
und Status mit den Originalunterlagen abgleichen. Eine abweichende
Export-ID schließt eine vorhandene Meldung nicht aus.

Der normale Neuaufbau verwendet den aktuellen Client. Für frühere
Clients keine IDs in der laufenden Kasse austauschen und keinen
Neuaufbau über einen Clientwechsel starten. Ohne bestätigten Abgleich
bleiben die alten Tage unverändert.
