"""Ratsche gegen neue SQL-Injection-Stellen: zaehlt je PHP-Datei die ->query()-Aufrufe, deren
SQL-Text Variablen enthaelt (tests/sql_scan.php, Tokenizer-basiert). Die Zahl darf gegenueber
tests/sql_baseline.json nicht steigen und es darf keine neue Datei dazukommen. Wer Stellen auf
query_params() umstellt, senkt die Baseline entsprechend (JSON von Hand/per Skript anpassen).

Laeuft im PHP-Container (docker exec) bzw. mit einem lokalen php, falls vorhanden."""
import json
import os
import shutil
import subprocess

import pytest

HIER = os.path.dirname(os.path.abspath(__file__))
WURZEL = os.path.dirname(HIER)


def _scan():
    scanner = os.path.join(HIER, "sql_scan.php")
    if shutil.which("php"):
        cmd = ["php", scanner, os.path.join(WURZEL, "vs")]
    elif shutil.which("docker"):
        name = subprocess.run(["docker", "ps", "--format", "{{.Names}}"], capture_output=True, text=True).stdout
        container = next((n for n in name.split() if "php-fpm-praxis" in n), None)
        if not container:
            pytest.skip("kein PHP und kein php-fpm-Container verfuegbar")
        cmd = ["docker", "exec", container, "php", "/var/www/html/tests/sql_scan.php", "/var/www/html/vs"]
    else:
        pytest.skip("weder php noch docker verfuegbar")
    out = subprocess.run(cmd, capture_output=True, text=True, timeout=120).stdout
    start = out.find("{")
    return json.loads(out[start:]) if start >= 0 else {}


def test_keine_neuen_sql_interpolationen():
    ist = {f: len(z) for f, z in _scan().items()}
    soll = json.load(open(os.path.join(HIER, "sql_baseline.json"), encoding="utf-8"))["dateien"]
    neu = {f: n for f, n in ist.items() if n > soll.get(f, 0)}
    assert not neu, (
        "Neue ->query()-Aufrufe mit Variablen im SQL-Text (stattdessen query_params() mit $1,$2 nutzen): "
        + ", ".join(f"{f}: {soll.get(f, 0)} -> {n}" for f, n in sorted(neu.items()))
    )
