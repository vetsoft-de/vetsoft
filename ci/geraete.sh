#!/bin/bash
# Geräte-APIs gegen die laufende Demo-DB mit flüchtigem Dateiaustausch testen.
set -euo pipefail
cd "$(dirname "$0")/.."
php_container=$(docker compose ps -q php-fpm-praxis)
image=$(docker inspect -f '{{.Image}}' "$php_container")
network=$(docker inspect -f '{{.HostConfig.NetworkMode}}' "$php_container")
docker run --rm --network "$network" --entrypoint sh \
    -v "$PWD/vs:/var/www/html/vs:ro" -v "$PWD/tests:/var/www/html/tests:ro" \
    --tmpfs /var/www/html/vs/vsdata -w /var/www/html/tests \
    -e VETSOFT_TEST_DB=demo -e VETSOFT_TEST_BASE_URL=http://127.0.0.1:8080 \
    -e VETSOFT_TEST_SCILVIP_REQUESTS_DIR=/var/www/html/vs/vsdata/scilvip/requests \
    -e VETSOFT_TEST_GERAETE_TMPFS=1 "$image" -ec '
        mkdir -p ../vs/vsdata/scilvip/requests ../vs/vsdata/scilvip/results ../vs/vsdata/roentgen
        php -S 127.0.0.1:8080 -t ../vs >/tmp/php.log 2>&1 &
        exec /opt/pytest-venv/bin/python -m pytest -p no:cacheprovider -q -rs \
            test_scilvip_import_26.py test_scilvip_order_26.py test_roentgen_import_26.py \
            test_roentgen_worklist.py test_roe_worklist_26.py test_module.py
    '
