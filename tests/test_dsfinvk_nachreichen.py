"""
Nachreichen/Neuaufbau der DSFinV-K-Abschluesse ab einem Datum
(vs/fisk_cli_v2/dsfinvk_nachreichen.php, Vetsoft\\Dsfinvk\\Nachreichung).
Ruft die Fiskaly-DSFinV-K-**Sandbox** auf (kein Mock), nur gegen die
Test-DB (--db=demo) und nur mit AUTOTEST_-Abschluessen in einem eigenen,
reservierten Zeitraum (April 2026).
"""
import os
import shutil
import subprocess

import pytest

SKRIPT = os.path.join(os.path.dirname(__file__), "..", "vs", "fisk_cli_v2", "dsfinvk_nachreichen.php")


@pytest.fixture
def kasse_cleanup(api):
    yield
    api.delete("tools", "kasse-api.php?action=kasse/test_cleanup")


def _tagesabschluss(api, api_umsatz, datum, ist):
    code, data = api.post_json("tools", "kasse-api.php?action=kasse/create", {
        "datum": datum, "ist": ist, "bemerkung": f"AUTOTEST_Nachreichen_{datum}",
    })
    assert code == 201, data
    kasse_id = data["id"]
    code, item = api_umsatz.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id}")
    code, data = api_umsatz.post_json("tools", f"kasse-api.php?action=kasse/update/{kasse_id}", {
        "ist": ist, "bemerkung": f"AUTOTEST_Nachreichen_{datum}", "_version": item["_version"], "tse": True,
    })
    assert code == 200, data
    assert data["dsfinvk_closing_id"], data.get("dsfinvk_fehler")
    return kasse_id, data["dsfinvk_closing_id"]


def _cli(*args):
    r = subprocess.run(["php", SKRIPT, "--db=demo", *args], capture_output=True, text=True, timeout=300)
    return r.returncode, r.stdout + r.stderr


@pytest.mark.skipif(shutil.which("php") is None or not os.path.isdir("/var/www/html/vs"),
                    reason="nur im PHP-Container (Skript braucht dessen DB-Zugang)")
def test_nachreichen_ersetzt_abschluesse_ab_datum(api, api_umsatz, kasse_cleanup):
    eins = _tagesabschluss(api, api_umsatz, "2026-04-01", 10)
    zwei = _tagesabschluss(api, api_umsatz, "2026-04-02", 12)

    code, aus = _cli("--ab=2026-04-01")
    assert code == 0, aus
    assert "Kassenabschlüsse ab 2026-04-01: 2 (davon 2 schon eingereicht" in aus, aus
    assert "Nur Vorschau, nichts geändert" in aus
    for kasse_id, closing_id in (eins, zwei):
        code, item = api_umsatz.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id}")
        assert item["dsfinvk_closing_id"] == closing_id, "Vorschau darf nichts aendern"

    code, aus = _cli("--ab=2026-04-01", "--ausfuehren")
    assert code == 0, aus
    assert "Gelöscht: 2, eingereicht: 2" in aus, aus
    for kasse_id, closing_id in (eins, zwei):
        code, item = api_umsatz.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id}")
        assert item["dsfinvk_closing_id"] and item["dsfinvk_closing_id"] != closing_id

    # wiederholbar
    code, aus = _cli("--ab=2026-04-01", "--ausfuehren")
    assert code == 0, aus
    assert "Gelöscht: 2, eingereicht: 2" in aus, aus


@pytest.mark.skipif(shutil.which("php") is None, reason="php nicht installiert")
def test_ohne_datenbankangabe_abgelehnt():
    r = subprocess.run(["php", SKRIPT, "--ab=2026-04-01"], capture_output=True, text=True, timeout=60)
    assert r.returncode == 2 and "--db=neu" in r.stderr
