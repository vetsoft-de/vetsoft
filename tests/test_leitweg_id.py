"""Leitweg-ID-Pruefung (Format + Pruefziffer Mod 97-10) fuer XRechnung:
Unit-Test der Bibliothek (tests/php/leitweg_id_test.php) und Ablehnung
ungueltiger IDs beim Speichern ueber kartei-api.php."""
import json
import os
import shutil
import subprocess

import pytest

SKRIPT = os.path.join(os.path.dirname(__file__), "php", "leitweg_id_test.php")


@pytest.mark.skipif(shutil.which("php") is None, reason="php nicht installiert")
def test_leitweg_id_bibliothek():
    r = subprocess.run(["php", "-d", "display_errors=stderr", SKRIPT], capture_output=True, text=True, timeout=30)
    assert r.stdout.strip(), f"keine Ausgabe, stderr: {r.stderr[-2000:]}"
    ergebnis = json.loads(r.stdout.strip().splitlines()[-1])
    assert not ergebnis["fehler"], "\n".join(ergebnis["fehler"])
    assert ergebnis["ok"] >= 17


def test_create_mit_falscher_pruefziffer_wird_abgelehnt(api):
    code, data = api.post_json("kartei", "kartei-api.php?action=besitzer/create", {
        "name": "AUTOTEST_Besitzer", "vorname": "Test", "leitweg_id": "04011000-12345-04",
    })
    assert code == 422, data
    assert "Prüfziffer" in data["error"]


def test_gueltige_leitweg_id_wird_normalisiert_gespeichert(api, scratch_besitzer):
    besitzer_id = scratch_besitzer(leitweg_id=" 04011000-12345-03 ")
    code, data = api.get("kartei", f"kartei-api.php?action=besitzer/get/{besitzer_id}")
    assert code == 200, data
    assert data["item"]["leitweg_id"] == "04011000-12345-03"


def test_update_mit_ungueltigem_format_wird_abgelehnt(api, scratch_besitzer):
    besitzer_id = scratch_besitzer()
    code, data = api.get("kartei", f"kartei-api.php?action=besitzer/get/{besitzer_id}")
    assert code == 200, data
    item = dict(data["item"], leitweg_id="nicht-gueltig")
    code, data = api.put_json("kartei", f"kartei-api.php?action=besitzer/update/{besitzer_id}", item)
    assert code == 422, data
    assert "Format" in data["error"]
