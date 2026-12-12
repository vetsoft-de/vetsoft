#!/bin/sh
# Synchronisiert /opt/pytest-venv bei jedem Container-Start gegen die
# echte tests/requirements.txt (per Volume unter /var/www/html/tests
# gemountet, siehe docker-compose.yml) - verhindert, dass das venv
# gegenueber requirements.txt driftet, wenn dort ein Package
# hinzukommt/sich aendert, ohne dass das Docker-Image neu gebaut wird.
#
# Noetig, weil der Build-Context fuer dieses Image nur ./docker-compose/
# ist (siehe docker-compose.yml), die echte tests/requirements.txt aber
# ausserhalb liegt und beim Image-Build selbst nicht per COPY erreichbar
# ist - das venv wird dort deshalb nur mit einer im Dockerfile fest
# hinterlegten Baseline angelegt. Dieser Sync hier laeuft dagegen bei
# jedem Start, wenn das Volume (und damit die echte Datei) bereits
# gemountet ist - pip ist dabei ein guenstiges No-Op, wenn ohnehin schon
# alles passt.
set -e

if [ -f /var/www/html/tests/requirements.txt ]; then
    /opt/pytest-venv/bin/pip install --no-cache-dir -q -r /var/www/html/tests/requirements.txt \
        || echo "WARNUNG: pytest-venv-Sync gegen tests/requirements.txt fehlgeschlagen" >&2
fi

# vsdata/int_data und vsdata/ldt muessen fuer den php-fpm-Worker (laeuft
# als www-data, UID 33) beschreibbar sein - bei einem frischen Bind-Mount
# von ./vs auf einem Kundensystem gehoert das Host-Verzeichnis aber oft
# einem anderen Host-User (klassischer Docker-Bind-Mount-UID-Mismatch),
# das Anlegen/Loeschen einzelner Dateien (Uploads, LDT-Ergebnis-Import/
# -Loeschen) schlaegt dann mit "Permission denied" fehl. Bisher musste das
# manuell per chmod behoben werden (siehe int_data-Vorfall) - hier bei
# jedem Container-Start automatisch nachziehen, damit es nicht erneut
# manuell pro Verzeichnis/Kunde gefixt werden muss. Laeuft selbst als
# root (kein USER im Dockerfile), kann also chmod fremder Verzeichnisse.
mkdir -p /var/www/html/vs/vsdata/int_data /var/www/html/vs/vsdata/ldt
chmod -R 777 /var/www/html/vs/vsdata/int_data /var/www/html/vs/vsdata/ldt

exec docker-php-entrypoint "$@"
