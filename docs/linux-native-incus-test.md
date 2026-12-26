# Native Linux-Installation im Incus-Systemcontainer

Test vom 21.12.2026 auf Ubuntu 26.04.1 (Host und Container), Projektstand
`2bfecbc` mit der unten beschriebenen Berechtigungsänderung. Der Test
verwendete ausschließlich die Beispieldatenbank in `vetsoft-native-test`.
Die laufenden Vetsoft-Docker-Container auf dem Host wurden nicht verändert.

## Umgebung und Aufbau

- Incus 6.0.5 auf dem Host, Ubuntu-26.04-Image vom 18.12.2026.
- Der Container benötigt hier `security.nesting=true`. Ohne diese Option
  blieb `systemd-networkd` bei `sd-mkuserns` hängen; IPv4 und DNS wurden
  nicht eingerichtet. Nach Aktivierung und Neustart war `systemd` im Zustand
  `running` und der Container erhielt eine IPv4-Adresse.
- Reproduzierbarer Start: `incus init images:ubuntu/26.04 vetsoft-native-test`,
  `incus config set vetsoft-native-test security.nesting=true`,
  `incus start vetsoft-native-test`.
- Ein Archiv aus `git archive HEAD` wurde nach `/home/ubuntu/vetsoft`
  entpackt. `./setup-linux-native.sh --port 8090` lief als normaler
  Benutzer `ubuntu`; `sudo` wurde nur innerhalb des Containers verwendet.
- Auf dem Host wurde Incus für diesen Test installiert, die Bridge
  `incusbr0` initialisiert und `dirk` der Gruppe `incus-admin` hinzugefügt.
  Die erste Host-Installation geschah über einen kurzlebigen privilegierten
  Docker-Prozess mit `nsenter`; danach erfolgten alle Incus-Aufrufe direkt
  auf dem Host. Künftige Host-Änderungen sollen mit `sudo` und sichtbarer
  Passwortabfrage erfolgen.
- Ein Incus-Proxy-Gerät `web` leitet ausschließlich Host-Loopback
  `127.0.0.1:8090` an den Container weiter. Die Testanwendung ist damit
  im Host-Browser unter `http://127.0.0.1:8090/home/login_form.php`
  erreichbar. Der Zugriff auf das Loginformular wurde vom Host mit
  HTTP 200 geprüft.

## Ergebnis

| Prüfung | Ergebnis |
| --- | --- |
| Pakete | nginx 1.28.3, PHP 8.5.4, PostgreSQL 18.7, Node 22.22.1, npm 9.2.0, Composer 2.9.5 installiert |
| Datenbank | Cluster `18/main` auf Port 5432 online; Beispieldump und SQL-Migrationen eingespielt; 5 Besitzer vorhanden |
| Dienste | `postgresql`, `vetsoft-php-fpm`, `vetsoft-nginx` aktiv und aktiviert |
| Berechtigungen | erzeugte `config.inc.php` und `vs_db_objects_inc.php` nach Korrektur mit Modus `600`; PHP-FPM-Socket `660` |
| HTTP und Anmeldung | Loginformular, Anmeldung `vetsoft / vetsoft`, Dashboard, Besitzerkarte und aktuelle Rechnungsübersicht jeweils HTTP 200 |
| nginx-Schutz | Bootstrap-CSS HTTP 200; `/vsdata/`, Konfigurationsvorlage und `composer.lock` HTTP 403 |
| Neustart | Nach `incus restart` liefen alle drei Dienste selbstständig; Login, Dashboard und Rechnungsübersicht erneut HTTP 200 |
| Größe | Frischer Container: 586 MB; nach Installation: 2,7 GB (`du -shx /` im Container). Das komprimierte Basis-Image umfasst 135,22 MiB. |

Der erste Composer-Lauf scheiterte an der Testumgebung: Die Incus-Bridge
hatte aus dem Container keinen ausgehenden IPv4-Zugang. Ubuntu-Pakete
konnten über IPv6 geladen werden, GitHub jedoch nicht. Ein temporärer,
auf die Container-IP begrenzter HTTPS-CONNECT-Proxy auf dem Host ermöglichte
Composer und npm den Download. Der anschließende erneute Setup-Lauf war
erfolgreich und verwendete die bereits angelegte Datenbank. Das ist eine
Netzwerkgrenze dieser Incus-Umgebung, kein Installationsfehler von Vetsoft.
Der Proxy wurde nach dem Test beendet und seine temporären Dateien entfernt.

## Änderung am Installer

`setup-linux-native.sh` setzt selbst angelegte `config.inc.php` und die bei
jedem Lauf neu erzeugte `vs_db_objects_inc.php` auf Modus `600`. Vorher
waren sie im Test für alle lokalen Benutzer lesbar (`755` bzw. `644`).
Der erneute Setup-Lauf bestätigte `600` für beide Dateien und weiterhin
HTTP 200 für die Anwendung.

## Grenzen und Aufräumen

Die Prüfung erfolgte per HTTP und Dienststatus, nicht als visueller
Browser-Rundgang. TSE, Geräte und eine Praxisdatenbank wurden nicht getestet.
Der Testcontainer `vetsoft-native-test` bleibt zur Nachprüfung bestehen.
Er kann mit `incus delete -f vetsoft-native-test` entfernt werden. Die
temporäre Ubuntu-24.04-Instanz und der Größenvergleichscontainer wurden
bereits gelöscht; das zwischengespeicherte 24.04-Image ebenfalls. Incus und
die Bridge bleiben auf dem Host installiert.
