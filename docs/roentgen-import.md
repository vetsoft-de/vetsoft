# Röntgenbilder aus Konica Minolta ImagePilot übernehmen

Stand: 16.11.2026. Ziel: Röntgenaufnahmen aus ImagePilot (auf dem Röntgen-NUC)
landen ohne Handarbeit in der VetSoft-Karteikarte. Die Original-DICOMs bleiben auf dem
Server liegen. VetSoft bekommt je Aufnahme ein JPG zum Anzeigen und einen Eintrag in
`vs_roentgen`.

## Überblick

```
ImagePilot-Rechner                      Server (Host)                           VetSoft (Container)
Freigabe          --Samba, nur lesen-->  /mnt/roentgen (systemd-Automount)
  Image\  <Nr>.0.Img / .OrgImg                 │
  Header\ <Nr>.0.ihd / .Orgihd                 │  job.sh  (crontab alle 15 min, 7-20 Uhr,
  DB\KIMDB-Zuordnung.txt (alle 15 min)         │                    oder Button in Extras)
                                               ├─ 0. Freigabe prüfen, ggf. Remount anstoßen
                                               ├─ 1. km2dicom.py      -> ~/Dokumente/DICOM/<Tier>/<Datum>_<Nr>_{bearbeitet,roh}.dcm
                                               └─ 2. import.py    -> vs/vsdata/int_data/roentgen_ip<Nr>.jpg
                                                                          + vs_roentgen (+ ggf. vs_behandlung)
                                                                                      │
                                                     vs/vsdata/roentgen/  <── Trigger/Status ──> Extras -> Röntgenbilder-Import
                                                                                      Karteikarte -> Röntgen: Ansehen / In Weasis öffnen
```

Warum der Job auf dem Host und nicht im PHP-Container läuft wie `scilvip-cron-import.php`:
Die Umwandlung braucht Python mit numpy, pydicom und Pillow sowie die NUC-Freigabe, und beides
gibt es im Container nicht. Die Freigabe muss dafür auch nicht in den Container durchgereicht
werden (anders als bei scil vIP), weil die JPGs in `vs/vsdata/int_data` landen, das der
Container ohnehin sieht.

## Dateien im Repo

| Datei | Zweck |
|---|---|
| `integrationen/roentgen/km2dicom.py` | ImagePilot `.Img`/`.OrgImg` + Header → DICOM (oder JPG/PNG). Packformat: `"KM"` + obere 8 Bit + untere 4 Bit, siehe Kopfkommentar. Bereits umgewandelte Bilder werden vor dem Lesen der Header übersprungen. |
| `integrationen/roentgen/import.py` | DICOM → JPG + `vs_roentgen`. Übernimmt nur Aufnahmen, deren `roentgen_ip<Nr>.jpg` noch nicht in der DB steht, ist also beliebig oft wiederholbar. Optionen: `--testlauf ORDNER` (nur JPGs, SQL und Prüfliste, DB unverändert), `--jpg-erneuern`, `--nur NR,...`, `--offen-json`. |
| `integrationen/roentgen/job.sh` | Ablauf für einen Lauf: Freigabe prüfen bzw. reparieren, dann km2dicom und Import. Schreibt `.lauf-status` und `job.log`. |
| `integrationen/roentgen/remount.sh` | läuft als root über `roentgen-remount.path` und hängt `/mnt/roentgen` neu ein. Ergebnis in `.remount-result`. Muster wie `integrationen/scilvip/remount.sh`. |
| `integrationen/roentgen/einrichten.sh` | einmalige Einrichtung auf dem Server (siehe unten). Liest die Einstellungen aus `roentgen.conf` (Vorlage `roentgen.conf.example`). |
| `vs/tools/roentgen-import.php`, `-api.php` | Extras → „Röntgenbilder-Import“ (nur Sysadmin). |
| `vs/kartei/karteikarte*.php/.js` | Röntgen-Reiter: Link „In Weasis öffnen“ für übernommene Bilder. |
| `tests/test_roentgen_import_26.py` | API-Tests (Rechte, Status, Trigger). |

## Einrichtung auf einem Server

Optional: die Anbindung wird nur auf Servern eingerichtet, die ein ImagePilot-Gerät haben
(Überblick: [integrationen/README.md](../integrationen/README.md)). Die Menüpunkte erscheinen erst,
wenn `einrichten.sh` das Verzeichnis `vs/vsdata/roentgen/` angelegt hat.

Voraussetzungen: Auf dem ImagePilot-Rechner besteht die Freigabe `Roentgenbilder` mit dem Samba-Benutzer
(auf dem NUC eingerichtet mit `bilderfreigabe-einrichten.sh`; das Passwort steht dort in
`~/.config/roentgen/lan-passwort.txt`). Außerdem `cifs-utils` und `smbclient` auf dem Server.

1. Konfiguration anlegen (steht in `.gitignore`, nie einchecken):
   `cp integrationen/roentgen/roentgen.conf.example integrationen/roentgen/roentgen.conf`, dann `NUC`
   (IP des ImagePilot-Rechners), `FREIGABE` und `SMB_BENUTZER` eintragen. Optionale Werte (Benutzer,
   DICOM-Ablage, Werkzeug-Ordner, Postgres-Container, Datenbank) stehen auskommentiert in der Vorlage.
2. Passwort testen, ohne etwas einzuhängen:
   `smbclient //<NUC>/Roentgenbilder -U <SMB_BENUTZER> -c ls` (es müssen `Image`, `Header`, `DB` erscheinen).
3. In einem echten Terminal (sudo braucht eine Passwortabfrage, mit dem `!` aus Claude Code geht das nicht):
   `sudo bash integrationen/roentgen/einrichten.sh` fragt das Passwort verdeckt ab.
   `--neues-passwort` ersetzt ein gespeichertes Passwort. `--passwort-datei DATEI` liest es aus einer
   Datei (die nach erfolgreichem Test gelöscht wird). Das Skript ist idempotent (auch nach `git pull`
   erneut ausführbar) und legt an:
   - `/etc/samba/roentgen.credentials` (root, 600)
   - `/etc/systemd/system/mnt-roentgen.mount` + `.automount` (`ro`, `vers=3.0`, `soft`, Trennen nach 10 min ohne Zugriff)
   - `vs/vsdata/roentgen/` (Job-Benutzer:www-data, 2775) für Trigger/Status
   - `/usr/local/sbin/roentgen-remount.sh` → Symlink ins Repo
   - `roentgen-remount.path/.service` (root) und `roentgen-lauf.path/.service` (Job-Benutzer)
4. Python-Bibliotheken: numpy, pydicom und Pillow für Python 3.14 werden unter
   `~/roentgen/km2dicom-lib` erwartet. Ein anderer Ort lässt sich mit `WERKZEUG=` in der
   `roentgen.conf` (oder der Umgebungsvariable `ROENTGEN_WERKZEUG`) setzen, für `job.sh` und `import.py`.
5. crontab des Job-Benutzers: `einrichten.sh` gibt die fertige Zeile am Ende aus, sie lautet
   ```
   */15 7-20 * * * /usr/bin/flock -n /tmp/roentgen-job.lock /bin/bash <REPO>/integrationen/roentgen/job.sh >> <REPO>/vs/vsdata/roentgen/job.log 2>&1
   ```

**Umstellung von der alten Ablage (bis 17.11.2026 lagen die Skripte in der Repo-Wurzel):** nach dem `git pull`
`roentgen.conf` anlegen, `einrichten.sh` einmal erneut ausführen (schreibt Symlink und Units auf die neuen Pfade)
und in der crontab den Pfad `…/roentgen-job.sh` durch `…/integrationen/roentgen/job.sh` ersetzen.

Stolpersteine:
- Einen Mount von Hand auf `/mnt/roentgen` nicht neben dem Automount versuchen. Das gibt
  „No such device“, weil systemd den Pfad überwacht. Nach mehreren Fehlversuchen steht der
  Automount auf `mount-start-limit-hit`, dann hilft `remount.sh` bzw. das Einrichtungsskript.
- `install -d` auf den schon eingehängten (nur lesbaren) Mountpunkt schlägt fehl. Das Skript
  fasst ihn deshalb nur an, wenn er fehlt.
- Die NUC-Adresse steht in `roentgen.conf` (`NUC=`), der Name lässt sich nur über NetBIOS
  auflösen. Im Router sollte der NUC eine feste IP bekommen. Nach einer Änderung `einrichten.sh`
  erneut ausführen (oder einmalig `NUC=<ip> sudo -E bash integrationen/roentgen/einrichten.sh`).

## Betrieb

- **Extras → Röntgenbilder-Import**: letzter Lauf, Zustand der Freigabe, „Lauf jetzt starten“,
  „Freigabe neu verbinden“, Protokoll, Reiter „Zuordnung prüfen“ (mit „geprüft“, das den Hinweis
  im Memo ersetzt) und „Ohne Zuordnung“. Der Container sieht die Freigabe nicht selbst. Der
  angezeigte Zustand stammt aus dem letzten Lauf bzw. Verbindungsversuch.
- **Trigger** (in `vs/vsdata/roentgen/`): `.lauf-request` startet den Job, `.remount-request` hängt
  neu ein. Rückmeldung in `.lauf-status`, `.remount-result`, `job.log` und `.ohne-zuordnung.json`.
  nginx gibt Punktdateien und `*.log` nicht aus.
- **Prüflisten/SQL** jedes Laufs mit neuen Aufnahmen: `~/Dokumente/Roentgen-Import/` (bewusst nicht
  im Web-Verzeichnis, sie enthalten Patientendaten).
- **Karteikarte → Röntgen**: „Ansehen“ zeigt das JPG. „In Weasis öffnen“ startet über
  `weasis://$dicom:get -l "<pfad>"` die am Server installierte Weasis (Snap) mit der Original-DICOM.
  Das funktioniert nur im Browser auf dem Server selbst, weil der Pfad dort lokal ist; an anderen
  Arbeitsplätzen bleibt „Ansehen“ (JPG). `file://`-Links blocken Browser von http-Seiten aus.
- **Datensicherung**: `integrationen/haertung/backup.sh` sichert die DB und `vs/vsdata/` (also auch die
  JPGs). Die DICOM-Ablage (Standard `~/Dokumente/DICOM`) liegt außerhalb und muss eigens gesichert werden.

## Zuordnung Aufnahme → Patient

Die Patienten-ID wird in ImagePilot von Hand eingetippt (die Röntgen-Worklist kann nichts an
ImagePilot übergeben) und soll `vs_patient.pat_ident` entsprechen, z. B. `NAME_12345`, wobei die
Zahl die `patient_id` ist.

| Klasse | Regel | Ergebnis |
|---|---|---|
| A | PatientID == `pat_ident` | übernommen |
| B | Zahl in der ID ist eine `patient_id`, Tiername passt (auch ähnlich) | übernommen |
| C | Tiername + Behandlung am Aufnahmetag eindeutig | übernommen, Memo „Zuordnung bitte prüfen“ |
| D | Zahl ist eine `patient_id`, Name weicht ab | übernommen, Memo „Zuordnung bitte prüfen“ |
| X | kein Treffer / mehrdeutig | nicht übernommen, Liste „Ohne Zuordnung“ |

Behandlung: die erste Behandlung des Patienten am Aufnahmetag, sonst wird eine neue Behandlung
„Röntgen (Import)“ angelegt. `vs_roentgen`: `bezeichnung` = „Röntgen ImagePilot Nr. <Nr>“,
`nummer` = ImagePilot-Nr. (DataItemLID), `filename` = `roentgen_ip<Nr>.jpg`, `memo` = DICOM-Pfad,
ImagePilot-ID/-Name, ggf. der Prüfhinweis. Übernommen werden nur die bearbeiteten Bilder, die
Rohbilder bleiben als DICOM liegen.

## Graustufen: MONOCHROME1

ImagePilot speichert hoher Wert = dunkel (wie Film). `km2dicom.py` hatte die DICOMs bis zum
16.11.2026 als MONOCHROME2 gekennzeichnet und JPGs nicht umgekehrt, die Bilder waren dadurch
vertauscht (Knochen dunkel, Bleimarke schwarz). Korrigiert in `km2dicom.py` (DICOM als
MONOCHROME1, JPG/PNG umgekehrt) und `import.py`. Ein JPG aus der DICOM ist identisch
mit einem JPG direkt aus `.Img` (gleiche Pixel, gleiches Fenster 0,5–99,5 %, JPEG-Qualität 92).

## Erstübernahme eines Altbestands

1. **Ausgangslage:** ein DICOM-Export aus ImagePilot (je nach Bestand einige zehn GB) und die Werkzeuge
   (`km2dicom.py` mit Bibliotheken).
2. **Testlauf** mit Prüfliste (keine DB-Änderung), das erzeugte SQL vorab mit `ROLLBACK` prüfen.
3. **Sicherung** von `vs_roentgen` und `vs_behandlung`, z. B. nach
   `~/Dokumente/Roentgen-Import/sicherung_vor_import_*.sql.gz`.
4. **Einmal-Import:** übernimmt die Klassen A bis D und legt bei Bedarf Behandlungen „Röntgen (Import)“
   an. Ein zweiter Lauf kann einzelne Aufnahmen nachziehen, die erst durch eine im ersten Lauf angelegte
   Behandlung eindeutig werden.
5. **Prüfhinweise** (Klassen C und D) mit der Praxis durchgehen; bestätigte Zuordnungen behalten, den
   Hinweis im Memo entfernen.
6. **Bilder ohne DICOM** (in ImagePilot importierte PNG/JPG) bei Bedarf einmalig von Hand als
   `roentgen_ip<Nr>.png` eintragen. Der Importer bleibt bewusst auf DICOM beschränkt.
7. **Freigabe und Job einrichten** (`einrichten.sh`, crontab), danach übernimmt der Job neue Aufnahmen.

## Weasis prüfen

Weasis 4.8.1 für Linux hat die pydicom-Testdatei `CT_small.dcm` unter
dem Namen `Röntgen Test.dcm` über den kodierten Link geladen und die
Serie im 2D-Betrachter angezeigt. Der Test lief auf einem virtuellen
X-Server mit dem entpackten Debian-Paket. Die Option
[`dicom:get -l`](https://weasis.org/en/basics/commands/) öffnet lokale Dateien.

Der Link setzt eine Memozeile mit `DICOM: ` und einem absoluten lokalen
Pfad voraus. Buchstaben, Zahlen, Leerzeichen, Unterstriche, Punkte,
Kommas, Klammern, Plus und Bindestrich sind zulässig. Enthält der Pfad
Anführungszeichen, Steuerzeichen oder einen Verzeichniswechsel über
`..`, entfällt der Link. Das Memo bleibt erhalten.

Am Arbeitsplatz einen Testdatensatz mit lokal lesbarer DICOM auswählen,
den Link im Browser öffnen und die geladene Serie mit der Vorlage
vergleichen. Damit werden zusätzlich die Registrierung des Protokolls
und die Dateirechte der dort installierten Weasis-Version geprüft.

## Offene Punkte

- DICOM-Exporte, die vor dem 16.11.2026 mit `km2dicom.py` erzeugt wurden, sind noch als MONOCHROME2
  gekennzeichnet (siehe Graustufen) und bei Bedarf neu zu erzeugen.
- Der Rechner mit der ImagePilot-Freigabe sollte im Router eine feste IP haben.
- Optional: manuelle Zuordnung der Aufnahmen ohne Zuordnung auf der Extras-Seite.
- Direkte Geräteanbindung (Worklist an Sigma Vet/ImagePilot) ist pausiert: Sie braucht DICOM MWL und
  Storage statt GDT, die Klärung mit dem Hersteller steht aus. Bis dahin gilt die Übernahme über die
  NUC-Freigabe wie oben beschrieben.
