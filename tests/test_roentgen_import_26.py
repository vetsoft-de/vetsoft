"""
Regressionstests für Extras -> Röntgenbilder-Import (vs/tools/roentgen-import-api.php).

Nur is_sysadmin, daher api_umsatz (Login als "vetsoft"). Die API startet den Job bzw. den
Remount nur über Trigger-Dateien in vsdata/roentgen/. Ausgeführt werden sie von
systemd-Path-Units auf dem Host (integrationen/roentgen/einrichten.sh). Die Trigger-Tests laufen
deshalb nur, wenn diese Units auf dem Host aktiv sind, und werden sonst übersprungen.
Der Job ist idempotent (übernimmt nur noch nicht übernommene Aufnahmen), ein Testlauf
ändert also höchstens, was ohnehin beim nächsten Cron-Lauf passiert wäre.
"""
import os
import shutil
import subprocess
import time

import pytest

BASE = os.path.join(os.path.dirname(__file__), "..", "vs", "vsdata", "roentgen")


def _units_aktiv():
    if not shutil.which("systemctl") or not os.path.isdir(BASE):
        return False
    r = subprocess.run(["systemctl", "is-active", "roentgen-lauf.path", "roentgen-remount.path"],
                       capture_output=True, text=True)
    return r.returncode == 0


A = "roentgen-import-api.php?action="


def _get(api_umsatz, aktion):
    code, data = api_umsatz.get("tools", A + aktion)
    assert code == 200, data
    return data


def _post(api_umsatz, aktion, payload=None):
    return api_umsatz.post_json("tools", A + aktion, payload or {})


def _warte(api_umsatz, bedingung, sekunden=120):
    ende = time.time() + sekunden
    while time.time() < ende:
        st = _get(api_umsatz, "status")
        if bedingung(st):
            return st
        time.sleep(2)
    pytest.fail("Zeitüberschreitung beim Warten auf den Röntgen-Job")


def test_nur_sysadmin(api):
    code, _ = api.get("tools", A + "status")
    assert code == 403


def test_status_und_listen(api_umsatz):
    st = _get(api_umsatz, "status")
    for k in ("eingerichtet", "lauf", "lauf_angefordert", "remount", "remount_angefordert",
              "log", "importiert", "pruefen", "ohne_zuordnung"):
        assert k in st
    assert set(st["dentvet"]) >= {"lauf", "remount", "importiert", "pruefen"}
    assert isinstance(_get(api_umsatz, "pruefen"), list)
    offen = _get(api_umsatz, "offen")
    assert "aufnahmen" in offen


def test_geprueft_unbekannt(api_umsatz):
    code, _ = _post(api_umsatz, "geprueft", {"roentgen_id": 999999999})
    assert code == 404


def test_unbekannte_aktion(api_umsatz):
    code, _ = api_umsatz.get("tools", A + "gibtsnicht")
    assert code == 400


@pytest.mark.skipif(not _units_aktiv(), reason="roentgen-*.path-Units auf dem Host nicht aktiv")
def test_remount_trigger(api_umsatz):
    vorher = (_get(api_umsatz, "status").get("remount") or {}).get("time")
    _, r = _post(api_umsatz, "remount")
    if r["status"] == "cooldown":
        time.sleep(16)
        _, r = _post(api_umsatz, "remount")
    assert r["status"] == "pending", r
    st = _warte(api_umsatz, lambda s: not s["remount_angefordert"] and (s["remount"] or {}).get("time") != vorher, 90)
    assert st["remount"]["status"] in ("ok", "error")


@pytest.mark.skipif(not _units_aktiv(), reason="roentgen-*.path-Units auf dem Host nicht aktiv")
def test_lauf_trigger(api_umsatz):
    vorher = (_get(api_umsatz, "status").get("lauf") or {}).get("start")
    _, r = _post(api_umsatz, "lauf")
    assert r["status"] == "pending", r
    st = _warte(api_umsatz, lambda s: not s["lauf_angefordert"] and s["lauf"]
                and s["lauf"]["start"] != vorher and s["lauf"]["status"] != "laeuft")
    assert st["lauf"]["status"] in ("ok", "keine_freigabe"), st["lauf"]


@pytest.mark.skipif(os.getenv("VETSOFT_TEST_GERAETE_TMPFS") != "1", reason="nur in ci/geraete.sh")
@pytest.mark.parametrize("aktion", ["lauf", "remount"])
def test_trigger_ohne_hardware(api_umsatz, aktion):
    datei = os.path.join(BASE, f".{aktion}-request")
    assert not os.path.exists(datei)
    code, r = _post(api_umsatz, aktion)
    assert code == 200 and r["status"] == "pending", r
    assert _get(api_umsatz, "status")[aktion + "_angefordert"]
    assert os.path.isfile(datei)
    zeit = os.stat(datei).st_mtime_ns
    code, r = _post(api_umsatz, aktion)
    assert code == 200 and r["status"] == "pending", r
    assert os.stat(datei).st_mtime_ns == zeit
