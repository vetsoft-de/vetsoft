# Zahnröntgen aus QuantorDentVet (FireCR Dental) übernehmen

Stand: 16.11.2026. Ziel wie bei [roentgen-import.md](roentgen-import.md): Aufnahmen landen ohne Handarbeit in der
VetSoft-Karteikarte, je Aufnahme ein JPG zum Anzeigen, eine DICOM-Datei für Weasis und ein Eintrag in `vs_roentgen`. Die Originaldaten bleiben auf
dem Windows-Rechner.

QuantorDentVet 3.0 läuft auf demselben Windows-Rechner wie scil vIP (Adresse: `WIN` in `dentvet.conf`). Dessen Freigabe
„scil vIP data“ (`/mnt/scilvip`, siehe [scilvip-cifs-mount.md](scilvip-cifs-mount.md)) enthält nur `requests`,
`results` und `reports`. Der DentVet-Ordner `C:\QuantorDentVet 3.0\Database` ist bisher **nicht** freigegeben und
braucht eine eigene Freigabe (nur lesen).

```
Windows-Rechner (scil vIP + QuantorDentVet)          Server (Host)                              VetSoft
Freigabe Database        --Samba, nur lesen-->  /mnt/dentvet (systemd-Automount)
  studyDentVet.db (SQLite)                            │  job.sh (crontab alle 15 min, 7-20 Uhr)
  <Datum>\<Uhrzeit>.<Nr>\DXnnnnn_P.fpd, .thm          ├─ 0. Freigabe prüfen, ggf. Remount anstoßen
                                                      └─ 1. import.py -> vs/vsdata/int_data/dentvet_*.jpg
                                                                                 + ~/Dokumente/DICOM-DentVet/*.dcm
                                                                                 + vs_roentgen (+ ggf. vs_behandlung)
```

## Dateien im Repo

| Datei | Zweck |
|---|---|
| `integrationen/dentvet/import.py` | Liest `studyDentVet.db` (als Kopie), wandelt neue Aufnahmen in JPG und DICOM um, ordnet sie einem Patienten zu, schreibt `vs_roentgen`. Beliebig oft wiederholbar. Optionen: `--testlauf ORDNER` (nur JPGs, SQL und Prüfliste, DB unverändert), `--patient ID,...`, `--quelle`, `--dicom-ziel`, `--db`, `--max`. |
| `integrationen/dentvet/job.sh` | Ablauf für einen Lauf: Freigabe prüfen bzw. reparieren, dann Import. Status in `vs/vsdata/roentgen/.dentvet-status`. |
| `integrationen/dentvet/remount.sh` | läuft als root über `dentvet-remount.path` und hängt `/mnt/dentvet` neu ein (Muster wie `integrationen/roentgen/remount.sh`). |
| `integrationen/dentvet/einrichten.sh` | einmalige Einrichtung auf dem Server (siehe unten). Liest die Einstellungen aus `dentvet.conf` (Vorlage `dentvet.conf.example`). |
| `vs/tools/roentgen-import*.php` | Extras → „Röntgenbilder-Import“ zeigt jetzt auch DentVet: Zähler, letzter Lauf, „Zuordnung prüfen“ und „Ohne Zuordnung“ enthalten beide Quellen. |

## Einrichtung auf einem Server

1. **Windows-Rechner (einmalig, als Administrator):** `C:\QuantorDentVet 3.0\Database` als Freigabe `Database`
   freigeben, für den scil-vIP-Benutzer nur „Lesen“. In PowerShell:
   `New-SmbShare -Name Database -Path 'C:\QuantorDentVet 3.0\Database' -ReadAccess <Benutzer>`
2. **Konfiguration:** `cp integrationen/dentvet/dentvet.conf.example integrationen/dentvet/dentvet.conf` und `WIN` (Windows-Rechner) sowie `FREIGABE` eintragen. Die Datei steht in `.gitignore`.
3. **Server, in einem echten Terminal:** `sudo bash integrationen/dentvet/einrichten.sh`. Das Skript übernimmt die
   Zugangsdaten von `/etc/samba/scilvip.credentials` (gleicher Rechner), `--neues-passwort` fragt Benutzer und
   Passwort ab. Es legt `mnt-dentvet.mount/.automount`, `dentvet-remount.path/.service` und `vs/vsdata/roentgen/` an,
   testet die Freigabe und gibt die crontab-Zeile aus.
4. **crontab** des Benutzers, unter dem VetSoft läuft (das Skript gibt die fertige Zeile aus):
   ```
   */15 7-20 * * * /usr/bin/flock -n /tmp/dentvet-job.lock /bin/bash <REPO>/integrationen/dentvet/job.sh >> <REPO>/vs/vsdata/roentgen/dentvet-job.log 2>&1
   ```
5. Python mit numpy und Pillow (Python 3.14): systemweit oder unter `~/roentgen/km2dicom-lib` wie beim ImagePilot-Job
   (`WERKZEUG=` in der `dentvet.conf`). pydicom wird hier nicht gebraucht.
6. Beim ersten Lauf kommen alle bisherigen Aufnahmen auf einmal (bei einigen hundert Bildern wenige Minuten).
   Vorher einen `--testlauf` machen und die Prüfliste ansehen.

Ohne eigene Freigabe geht es notfalls über eine Kopie oder ein Backup des DentVet-Ordners `Database`:
`DENTVET_QUELLE=<Ordner> integrationen/dentvet/job.sh`. Das ist ein Abzug mit Verzögerung, kein Dauerbetrieb.

Zum Testen eines einzelnen Patienten ohne Freigabe:
`DENTVET_QUELLE=<Ordner> DENTVET_IMPORT_ARGS="--patient BELLO_12345" integrationen/dentvet/job.sh`

## Dateiformat (rückwärts erschlossen)

Kein DICOM. In jedem Vorgangsordner `<Datum>/<Uhrzeit>.<laufende Nr>/`:

| Datei | Inhalt |
|---|---|
| `DXnnnnn.fpd` | Rohdaten. 256 Byte Kopf (Magic `\0dpf`, Breite und Höhe als uint32 LE ab Byte 8), danach uint16 LE, 14 Bit. |
| `DXnnnnn_P.fpd` | bearbeitete Fassung (gleiches Format), das ist die Anzeige in DentVet |
| `DXnnnnn_S.fpd` | verkleinerte Fassung |
| `DXnnnnn.thm` | 8-Bit-Vorschau, 40 Byte Kopf |
| `DXnnnnn.ano` | Annotation (Rechteck), nur 4 Stück vorhanden, wird nicht eingezeichnet |
| `Canine.xml` / `Feline.xml` | Zahnschema-Vorlage des Vorgangs (nur Hund/Katze, hat mit der Tierart nichts zu tun) |

Die Darstellung wie in DentVet: `_P.fpd` auf das Fenster `imaProcess.wMin`..`wMax` skalieren, die Kontrastkurve
`imaProcess.lut` anwenden, umkehren (hoher Wert = dunkel) und nach `ima.flBeg/flDir` drehen bzw. spiegeln
((0,3) → vertikal, (2,1) → horizontal, (1,0) und (3,2) mit Drehung). Das Ergebnis wird gegen die `.thm`-Vorschau geprüft
(Korrelation etwa 0,99). Ist die Vorschau nicht eindeutig, gilt die feste Tabelle, und im Memo steht ein Hinweis.

Die `studyDentVet.db` (SQLite) liegt im selben Ordner. Wichtige Tabellen: `pat` (patId, Name, Besitzer), `stu` (Untersuchung),
`ser`, `ima` (Aufnahme: `trash` = in DentVet gelöscht, `acquired`, `acqdt`, `flBeg/flDir`), `imaProcess` (Fenster, Kurve).
Der Import liest eine **Kopie** der DB, weil DentVet sie auf dem Windows-Rechner gerade offen haben kann.

Ein DentVet-Vorgang kann über Jahre weiterlaufen: ein Vorgang von 2020 kann auch Aufnahmen von 2025 enthalten.
Der Import ordnet deshalb jede Aufnahme über ihr eigenes Aufnahmedatum (`ima.acqdt`) der Behandlung zu.

## Was übernommen wird

- Nicht übernommen: in DentVet gelöschte Aufnahmen (`trash = 1`), nie aufgenommene (`acquired = 0`) und leere
  Aufnahmen. Als leer gilt ein Bild, dessen mittlerer Bereich (60 %) praktisch keinen Kontrast hat, also unbelichtete
  oder verbrannte Platten. Sie stehen in `~/Dokumente/Roentgen-Import/dentvet-leer.txt` und werden
  nicht erneut geprüft. Grauflächen mit Rauschen werden übernommen.
- JPG-Name: `dentvet_<Beginn der Untersuchung JJJJMMTThhmmss>_DXnnnnn.jpg` in `vs/vsdata/int_data/`. Dieser Name ist der
  Schlüssel gegen doppelte Übernahme.
- `vs_roentgen`: `bezeichnung` „Zahnröntgen TT.MM.JJJJ Nr. n“, `nummer` `DV-n`, `filename`, `memo` mit Untersuchung,
  Aufnahme, DentVet-ID, Name und Besitzer; erste Zeile `DICOM: <pfad>` → Karteikarte zeigt „In Weasis öffnen“.
- DICOM: `~/Dokumente/DICOM-DentVet/<DentVet-ID>/<Untersuchung JJJJMMTThhmmss>_DXnnnnn.dcm` (`--dicom-ziel`, bewusst
  außerhalb des Web-Verzeichnisses). Inhalt = dasselbe Bild wie das JPG (Fenster, Kontrastkurve, Ausrichtung wie in
  DentVet), aber mit 12 Bit statt 8; Modality `IO`, MONOCHROME2, UIDs fest aus Untersuchung + Aufnahme abgeleitet.
  Knapp 2,5 MB pro Aufnahme.
- Fehlt einer schon übernommenen Aufnahme die DICOM (Memo-Zeile oder Datei), trägt jeder Lauf sie nach: DICOM schreiben,
  `DICOM:`-Zeile vor das Memo setzen. JPG, Zuordnung und Behandlung bleiben unverändert.
- Die Zahn-Zuordnung aus `imaChartPos`/`imaDentition` wird nicht übernommen (Nummerierung der Vorlage unklar).

## Zuordnung Aufnahme → Patient

Die DentVet-Patienten-ID wird von Hand getippt und soll `vs_patient.pat_ident` entsprechen (z. B. `BELLO_12345`).
Zusätzlich prüft der Import den **Besitzernamen** (Nachname, auch bei „A/B“ und kleinen Tippfehlern). Die Tierart
von DentVet taugt dafür nicht: sie ist nur die gewählte Hund/Katze-Vorlage und stimmt bei Kaninchen, Meerschweinchen usw.
nicht.

| Klasse | Regel | Ergebnis |
|---|---|---|
| A | `pat_ident` == DentVet-ID und Besitzer passt | übernommen |
| B | Zahl in der ID ist eine `patient_id`, Tiername und Besitzer passen | übernommen |
| C | Tiername + Besitzer (oder + Behandlung am Aufnahmetag) eindeutig, ID fehlt/falsch | übernommen, Memo „Zuordnung bitte prüfen“ |
| D | ID zeigt auf einen Patienten, Tiername weicht ab (z. B. Klara/Karla), Besitzer passt | übernommen, Memo „Zuordnung bitte prüfen“ |
| X | kein Treffer, mehrdeutig, oder die ID zeigt auf ein Tier mit anderem Besitzer | nicht übernommen, Liste „Ohne Zuordnung“ |
| M | von Hand zugeordnet (siehe unten) | übernommen, Memo „Zuordnung: von Hand zugeordnet am … (Kürzel)“ |

**Zuordnung von Hand:** Extras → Röntgenbilder-Import → „Ohne Zuordnung“ zeigt je DentVet-Patient eine Zeile mit
Patientensuche (Tiername, Besitzer, Vorname, `pat_ident` oder Nummer; mehrere Wörter müssen alle passen). Die Wahl
landet in `vs/vsdata/roentgen/dentvet-zuordnung.json` (Schlüssel = DentVet `pat.id`), der nächste Lauf übernimmt die
Bilder. „nicht übernehmen“ (patient_id 0) nimmt den DentVet-Patienten dauerhaft aus der Liste. Zurücknehmen geht nur,
solange der Lauf die Bilder noch nicht übernommen hat; danach wie unter Rückbau beschrieben.

Die Besitzerprüfung ist wichtig: Eine getippte ID kann auf ein gleichnamiges Tier eines anderen Besitzers zeigen
(z. B. `NIKA_12345` mit Besitzer Müller in DentVet, in VetSoft gehört Nika zu Schmidt). Ohne die Prüfung landeten
solche Bilder in der falschen Karteikarte.

Behandlung: die erste Behandlung des Patienten am Aufnahmetag, sonst eine neue Behandlung „Röntgen (Import)“.

## Betrieb

- **Extras → Röntgenbilder-Import**: „Zahnröntgen aus QuantorDentVet in VetSoft“, Anzahl mit Prüfhinweis, letzter
  DentVet-Lauf; „Zuordnung prüfen“ und „Ohne Zuordnung“ enthalten ImagePilot- und DentVet-Bilder. Es gibt (noch) keinen
  eigenen Button für einen Sofort-Lauf, den Job startet man mit `integrationen/dentvet/job.sh`.
- **Dateien** in `vs/vsdata/roentgen/`: `.dentvet-status`, `.dentvet-ohne-zuordnung.json`, `.dentvet-remount-request`,
  `.dentvet-remount-result`, `dentvet-job.log`. **Prüflisten/SQL** jedes Laufs: `~/Dokumente/Roentgen-Import/dentvet-*`.
- **Datensicherung:** `vs/vsdata/` (also die JPGs) wird wie die ImagePilot-Bilder gesichert. Die DICOMs in
  `~/Dokumente/DICOM-DentVet` lassen sich jederzeit aus der DentVet-Freigabe neu erzeugen (Datei löschen → nächster Lauf).

## Inbetriebnahme

- Trockenlauf (`--testlauf`) über alle DentVet-Patienten und die Prüfliste ansehen: wie viele Aufnahmen
  zuordenbar sind (A–D), welche ohne Zuordnung bleiben und welche leer sind.
- Zuerst einzelne Patienten echt übernehmen (`--patient`), die Anzeige in der Karteikarte prüfen
  (Röntgen-Reiter, „Ansehen“, „In Weasis öffnen“). Ein zweiter Lauf muss „Keine neuen Aufnahmen“ melden.
- Danach alle übernehmen und den Job per crontab einrichten (alle 15 min, 7–20 Uhr).
- Aufnahmen ohne Zuordnung von Hand zuordnen (Klasse M, siehe oben).
- Rückbau: `DELETE FROM vs_roentgen WHERE filename LIKE 'dentvet\_%'`, die Dateien `vs/vsdata/int_data/dentvet_*.jpg`
  und `~/Dokumente/DICOM-DentVet/`
  (plus ggf. die Behandlungen „Röntgen (Import)“ mit Text „Zahnröntgenbild(er) aus QuantorDentVet übernommen“).

## Offene Punkte

- Medizinisch beurteilt wird nichts: die Bilder sind nur sichtbar gemacht, nicht befundet.

**Umstellung von der alten Ablage (bis 17.11.2026 lagen die Skripte in der Repo-Wurzel):** nach dem `git pull`
`dentvet.conf` anlegen, `einrichten.sh` einmal erneut ausführen und in der crontab `…/dentvet-job.sh` durch
`…/integrationen/dentvet/job.sh` ersetzen.
