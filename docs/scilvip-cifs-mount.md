# scilvip-Freigabe per CIFS einbinden

Server-seitiges Setup, damit `php-fpm-praxis` unter
`vs/vsdata/scilvip/{requests,results}` auf die Windows-Freigabe des
scilvip-Systems zugreifen kann. Zwei Dienste sind beteiligt: der
systemd-Mount `mnt-scilvip.mount` (CIFS-Freigabe) und der
Docker-Compose-Service `php-fpm-praxis` (bindet die Freigabe ein).

Nur relevant für Server, die die scilvip-Anbindung nutzen — kein
Bestandteil der normalen Installation (siehe [INSTALL.md](../INSTALL.md)).

## 1. Zugangsdaten für die Freigabe hinterlegen

```bash
sudo vi /etc/samba/scilvip.credentials
```
Inhalt (Format, Werte hier nicht wiederholt):
```
username=<benutzer>
password=<passwort>
domain=<falls nötig>
```
```bash
sudo chmod 600 /etc/samba/scilvip.credentials
sudo chown root:root /etc/samba/scilvip.credentials
```
→ Nur root darf die Datei lesen, da dort das Klartext-Passwort liegt.

## 2. Mountpunkt anlegen

```bash
sudo mkdir -p /mnt/scilvip
```

## 3. systemd-`.mount`-Unit erstellen (reboot-fest)

```bash
sudo vi /etc/systemd/system/mnt-scilvip.mount
```
Inhalt:
```ini
[Unit]
Description=CIFS-Mount fuer Windows-Freigabe scilvip
After=network-online.target
Wants=network-online.target

[Mount]
What=//<IP-DES-SCILVIP-RECHNERS>/scil vIP data
Where=/mnt/scilvip
Type=cifs
Options=credentials=/etc/samba/scilvip.credentials,uid=1000,gid=33,file_mode=0664,dir_mode=0775,vers=3.0,_netdev

[Install]
WantedBy=multi-user.target
```
Wichtig: Der Dateiname der Unit **muss** dem Pfad entsprechen
(`/mnt/scilvip` → `mnt-scilvip.mount`), sonst mountet systemd woanders
hin.

`uid=1000`/`gid=33` sind der Host-User, unter dem VetSoft läuft (Eigentümer, Schreibzugriff)
und die Gruppe von `www-data` (ebenfalls Schreibzugriff, damit
`php-fpm-praxis` als `www-data` in den Bind-Mount schreiben kann). CIFS
erzwingt pro Mount nur einen uid- und einen gid-Wert für alle Dateien
(`forceuid`/`forcegid`), echte Mehrbenutzer-ACLs sind nicht möglich —
`file_mode=0664`/`dir_mode=0775` geben Eigentümer und Gruppe Schreibrechte,
"andere" bleiben wie zuvor nur lesend.

## 4. Dienst 1: Mount-Unit aktivieren und starten

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now mnt-scilvip.mount
```
Prüfen:
```bash
systemctl status mnt-scilvip.mount
mount | grep scilvip
```
Damit ist die Freigabe unter `/mnt/scilvip/{requests,results,reports}`
verfügbar und übersteht einen Reboot automatisch (`_netdev` sorgt
dafür, dass erst nach Netzwerkverfügbarkeit gemountet wird).

### 4.1 Docker erst nach dem Mount starten lassen

`docker.service` und `mnt-scilvip.mount` hängen beide nur von
`network-online.target` ab und werden ohne weitere Ordnung parallel
gestartet - reines Glückssache, wer zuerst fertig ist. Gewinnt Docker
das Rennen (live beobachtet 2026-09-09, Docker ca. 1s vor dem Mount
fertig), legt es beim Erstellen des `php-fpm-praxis`-Containers die in
Abschnitt 9 beschriebenen leeren lokalen Ersatzordner an, **bevor** die
CIFS-Freigabe überhaupt existiert. Die spätere `rslave`-Propagation aus
Abschnitt 8 kann das nicht mehr reparieren, weil der Bind-Mount beim
Erstellen nie Kind eines echten Mounts war - nur ein
`docker compose up -d --force-recreate php-fpm-praxis` (Abschnitt 6)
hilft dann noch.

Fix: `docker.service` per Drop-in explizit hinter `mnt-scilvip.mount`
einordnen (`Wants=`, nicht `Requires=`, damit Docker trotzdem startet,
falls das scil-vIP-Notebook beim Boot mal nicht erreichbar ist - nur
die Reihenfolge wird erzwungen, kein harter Fehlschlag):
```bash
sudo mkdir -p /etc/systemd/system/docker.service.d
sudo tee /etc/systemd/system/docker.service.d/scilvip-mount-order.conf <<'EOF'
[Unit]
After=mnt-scilvip.mount
Wants=mnt-scilvip.mount
EOF
sudo systemctl daemon-reload
```
Prüfen:
```bash
systemctl show docker.service -p After -p Wants
```
(sollte `mnt-scilvip.mount` in beiden Zeilen zeigen). Kein Docker-Neustart
nötig, das Drop-in wirkt erst beim nächsten Boot.

*Stolperstein während der Einrichtung:* Erste Mount-Versuche schlugen
mit `error 2 opening credential file` fehl, weil die Credentials-Datei
noch unter dem alten Pfad `/etc/scilvip-credentials` lag bzw. die
Unit-Datei noch nicht den finalen Pfad referenzierte. Nach Korrektur
auf `/etc/samba/scilvip.credentials` lief der Mount durch.

## 5. Bind-Mounts in `docker-compose.yml`

Beim Service `php-fpm-praxis`:
```yaml
- /mnt/scilvip/requests:/var/www/html/vs/vsdata/scilvip/requests
- /mnt/scilvip/results:/var/www/html/vs/vsdata/scilvip/results
```

## 6. Dienst 2: Container neu erstellen, damit die Mounts greifen

```bash
docker compose up -d --force-recreate php-fpm-praxis
```
(Bind-Mounts werden nur beim Erstellen des Containers übernommen, ein
reiner `restart` reicht nicht.)

Prüfen. `<PHP-CONTAINER>` ist der Name des PHP-Containers; er setzt sich aus dem Namen des
Compose-Projekts (Name des Repo-Ordners) und dem Service zusammen, also `<projekt>-php-fpm-praxis-1`.
Nachsehen mit:
```bash
docker ps --format '{{.Names}}' | grep php-fpm-praxis
```
Dann:
```bash
docker exec <PHP-CONTAINER> ls -la \
  /var/www/html/vs/vsdata/scilvip/requests \
  /var/www/html/vs/vsdata/scilvip/results
```

## 7. Automatischer Import per Cron

`vs/tools/scilvip-cron-import.php` verteilt neu angekommene Ergebnis-XML
automatisch (gleiches Matching wie der interaktive Import unter
`tools/scilvip-import.php`, siehe Kopfkommentar der Datei). Erfolgreich
verteilte Dateien wandern nach `results/importiert/JJJJ-MM/`, damit
`results/` klein bleibt; Dateien, die eine manuelle Zuordnung brauchen,
bleiben liegen und sind weiterhin über `tools/scilvip-import.php` zu
bearbeiten.

Host-Crontab (`<PHP-CONTAINER>` wie in Abschnitt 6 ermittelt):
```
*/5 * * * * docker exec <PHP-CONTAINER> \
    php /var/www/html/vs/tools/scilvip-cron-import.php \
    >> <REPO>/scilvip-import.log 2>&1
```
Vor dem Eintragen einmal manuell testen (`docker exec ...` ohne die
Cron-Umleitung ausführen) und die Log-Ausgabe prüfen.

*Stolperstein:* `new vs_db()` ohne Parameter verbindet über
`vs_active_constring()` zur **per Browser-Session gewählten** Datenbank
(Demo-/Lernversion `vetsoft` vs. echte Praxis `vetsoft_neu`, siehe
`vs_db_objects_inc.php`). Unter CLI gibt es keine Session, der Fallback
wäre sonst immer die Demo-DB - `scilvip-cron-import.php` setzt deshalb
`$_SESSION['vs_active_db'] = 'neu'`, bevor es `config.inc.php` einbindet.
Bei einer Installation mit nur einer Datenbank ist das wirkungslos.

## 8. Automatischer Remount über die Karteikarte

Schlägt `scilvip_send_order()` (vs/kartei/scilvip.php) beim Schreiben der
Auftrags-XML fehl (z.B. weil `mnt-scilvip.mount` nach einem Server-Reboot
nicht hochkam, bevor der scil-vIP-Windows-Rechner erreichbar war), zeigt die
Karteikarte einen Hinweis mit Button "Verbindung zur scil-vIP-Freigabe
wiederherstellen". Der `php-fpm-praxis`-Container hat aber keinen Zugriff auf
den Host-`systemd` - der Button stößt den Remount deshalb per Trigger-Datei
an, die ein Host-seitiger `systemd`-Path-Unit abfängt (siehe
`scilvip_request_remount()`/`scilvip_remount_status()` in scilvip.php und
`requestScilvipRemount()`/`pollScilvipRemount()` in karteikarte.php).

Damit der neu eingebundene Mount ohne Container-Neustart im laufenden
Container sichtbar wird, sind die beiden Bind-Mounts in `docker-compose.yml`
auf `propagation: rslave` gesetzt (statt der kurzen Bind-Syntax) - das
erfordert, dass `/mnt/scilvip` auf dem Host als "shared" markiert ist, sonst
verhält es sich wie ein normaler `rprivate`-Bind und ein Remount bräuchte
wieder `docker compose up -d --force-recreate php-fpm-praxis` (Abschnitt 6).

### 8.1 Verzeichnis für die Trigger-/Status-Dateien freigeben

```bash
sudo chgrp www-data <REPO>/vs/vsdata/scilvip
sudo chmod 775 <REPO>/vs/vsdata/scilvip
```
→ `www-data` (Container-User, gid 33 - selbe gid wie beim CIFS-Mount in
Abschnitt 3) muss dort die Trigger-Datei anlegen und die Ergebnis-Datei lesen
können. Nicht die beiden CIFS-gemounteten Unterordner `requests/`/`results/`
selbst verwenden - die sind bei genau dem Fehler, den dieser Mechanismus
beheben soll, möglicherweise gar nicht eingehängt.

### 8.2 `/mnt/scilvip` einmalig als "shared" markieren

```bash
sudo mount --make-shared /mnt/scilvip
```
→ Muss vor dem Container-Neustart in Schritt 8.4 passiert sein, sonst wird
die `rslave`-Propagation beim Anlegen des Bind-Mounts nicht mit dem
richtigen Peer greifen. `integrationen/scilvip/remount.sh` (Schritt 8.3) wiederholt diesen
Befehl bei jedem Remount automatisch, weil die Markierung bei einem
kompletten Neu-Mount (CIFS macht kein echtes `remount`, sondern
unmount+mount) verloren geht.

### 8.3 Watcher-Skript und systemd-Units einrichten

Das Skript liegt im Repo (`integrationen/scilvip/remount.sh`, bereits ausführbar; `<REPO>` ist der Ordner des VetSoft-Repos, die
Skripte leiten ihre Pfade selbst daraus ab):
```bash
sudo ln -sf <REPO>/integrationen/scilvip/remount.sh /usr/local/sbin/scilvip-remount.sh
```
(Bis 17.11.2026 lag das Skript in der Repo-Wurzel als `scilvip-remount.sh`. Wer den Symlink damals angelegt hat,
muss ihn mit demselben `ln -sf` einmal auf den neuen Pfad umsetzen, sonst läuft der Remount-Button ins Leere.)

```bash
sudo vi /etc/systemd/system/scilvip-remount.service
```
Inhalt:
```ini
[Unit]
Description=Fuehrt scil-vIP CIFS-Remount aus (Trigger aus der Karteikarte)

[Service]
Type=oneshot
ExecStart=/usr/local/sbin/scilvip-remount.sh
```

```bash
sudo vi /etc/systemd/system/scilvip-remount.path
```
Inhalt:
```ini
[Unit]
Description=Watch fuer scil-vIP Remount-Trigger aus der Karteikarte

[Path]
PathExists=<REPO>/vs/vsdata/scilvip/.remount-request
Unit=scilvip-remount.service

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now scilvip-remount.path
```
Testen (ohne die Karteikarte):
```bash
touch <REPO>/vs/vsdata/scilvip/.remount-request
sleep 2
cat <REPO>/vs/vsdata/scilvip/.remount-result
```

### 8.4 Container einmalig neu erstellen

Nur dieses eine Mal nötig, damit die `rslave`-Propagation aus der
docker-compose.yml-Änderung greift - danach braucht ein Remount über den
Karteikarte-Button keinen Container-Neustart mehr:
```bash
docker compose up -d --force-recreate php-fpm-praxis
```

### Falls die Propagation doch nicht durchschlägt

Shared-Subtree-Propagation mit einem CIFS-Mount, der bei jedem Remount
komplett neu ausgehängt statt "richtig" remountet wird, ist ein bekannt
fragiler Bereich im Linux-Mount-Namespace. Falls ein per Button ausgelöster
Remount laut `.remount-result` erfolgreich war, der Container das neue
Verzeichnis aber trotzdem nicht sieht (`docker exec <PHP-CONTAINER> ls
-la /var/www/html/vs/vsdata/scilvip/requests` zeigt weiterhin den alten
Stand), hilft nur der Fallback aus Abschnitt 6
(`docker compose up -d --force-recreate php-fpm-praxis`) - dann bräuchte der
Button zusätzlich diesen Schritt, was aber die laufende PHP-Anfrage selbst
unterbricht.

## 9. Erkennung eines nicht eingehängten Mounts aktivieren

Abschnitt 8 fängt nur den Fall ab, dass `scilvip_send_order()` beim Schreiben
der Auftrags-XML einen echten PHP-Fehler bekommt (z.B. Schreibrechte fehlen).
Fehlt der Host-Mount aber schon beim Start des Containers, legt Docker für
den Bind-Mount klaglos einen leeren lokalen Ersatzordner an (siehe
"Reihenfolge-Abhängigkeit" unten) - `is_dir()`/`file_put_contents()` liefern
dann "Erfolg", der Auftrag landet aber nie beim scil-vIP-Rechner, ohne dass
irgendwo ein Fehler auftaucht.

`scilvip_mount_ok()` (`vs/kartei/scilvip.php`) erkennt diesen Fall zusätzlich
über den tatsächlich gemounteten Dateisystemtyp (`stat -f`, folgt dabei durch
den Docker-Bind-Mount hindurch). Dafür in den Systemeinstellungen
(System:Sonstiges) den Wert **scil vIP Mount-Dateisystemtyp**
(`scilvip_mount_fstype`) auf `cifs,smb2` setzen - Standard ist leer, dann ist
die Prüfung deaktiviert (z.B. für lokale Entwicklung/Tests ohne echte
CIFS-Freigabe). Ist die Prüfung aktiv, wird sie sowohl proaktiv beim Öffnen
des Auftragsformulars (Button "scil vIP" im Labor-Reiter) als auch beim
tatsächlichen Senden ausgeführt - in beiden Fällen mit demselben Hinweis samt
Button "Verbindung zur scil-vIP-Freigabe wiederherstellen" wie in Abschnitt 8.

**Wichtig - `cifs` allein reicht nicht:** `mount`/fstab zeigen den Mount-Typ
einer CIFS-Freigabe immer als `cifs` an, egal welches SMB-Protokoll dabei
ausgehandelt wurde. `stat -f -c %T` (das `scilvip_mount_ok()` tatsächlich
auswertet) meldet aber je nach ausgehandeltem Protokoll `cifs` (SMB1) oder
`smb2` (SMB2/SMB3 - z.B. bei `vers=3.0` in der Mount-Unit, siehe unten). Ein
auf nur `cifs` gesetzter Wert meldet eine intakte SMB2/3-Freigabe fälschlich
als getrennt (live beobachtet 2026-09-08). Der konfigurierte Wert darf daher
eine kommagetrennte Liste sein (`cifs,smb2`) - `scilvip_mount_ok()` akzeptiert
jeden der genannten Typen.

## Reihenfolge-Abhängigkeit

Die beiden Dienste hängen voneinander ab: `mnt-scilvip.mount` muss
**vor** dem Docker-Container-Start aktiv sein, sonst bindet Docker ein
leeres Verzeichnis statt der Freigabe ein (Docker legt bei fehlendem
Mount sonst automatisch einen lokalen Ordner an). `_netdev` +
`WantedBy=multi-user.target` sorgen zwar dafür, dass der Mount nach
Netzwerkverfügbarkeit versucht wird, garantieren aber **keine**
Reihenfolge gegenüber Docker - beide hängen nur von
`network-online.target` ab und starten sonst parallel (live beobachtet
2026-09-09: Docker gewann das Rennen um ~1s). Der Drop-in aus Abschnitt
4.1 stellt die tatsächlich nötige Ordnung her.
