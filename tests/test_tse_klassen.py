"""Unit-Tests der TSE-Klassen (vs/vs_lib/Tse) ohne Netz und Datenbank.

Die eigentlichen Pruefungen stehen in tests/php/tse_klassen_test.php
(Fake-Fiskaly, Fake-DB); hier wird das Skript nur gestartet und das
Ergebnis ausgewertet. Laeuft auf dem Host und im PHP-Container."""
import json
import os
import shutil
import subprocess

import pytest

SKRIPT = os.path.join(os.path.dirname(__file__), "php", "tse_klassen_test.php")


@pytest.mark.skipif(shutil.which("php") is None, reason="php nicht installiert")
def test_tse_klassen():
    r = subprocess.run(["php", "-d", "display_errors=stderr", SKRIPT], capture_output=True, text=True, timeout=60)
    assert r.stdout.strip(), f"keine Ausgabe, stderr: {r.stderr[-2000:]}"
    ergebnis = json.loads(r.stdout.strip().splitlines()[-1])
    assert not ergebnis["fehler"], "\n".join(ergebnis["fehler"])
    assert ergebnis["ok"] > 50
