"""
Regressionstests fuer das DSFinV-K-Export-Interface (Phase C des
DSFinV-K-Plans): vs/tools/dsfinvk-api.php, Modul "export".

Rufen tatsaechlich die Fiskaly-DSFinV-K-**Sandbox** auf (kein Mock).
Erzeugt zunaechst einen echten Kassenabschluss (siehe
test_dsfinvk_closing.py) fuer ein reserviertes Testdatum, loest dafuer
einen Export aus, pollt auf COMPLETED und prueft den Download.
"""
import time

import pytest


@pytest.fixture
def kasse_cleanup(api):
    yield
    api.delete("tools", "kasse-api.php?action=kasse/test_cleanup")


def _tagesabschluss_erzeugen(api, api_umsatz, datum, ist, bemerkung):
    code, data = api.post_json("tools", "kasse-api.php?action=kasse/create", {
        "datum": datum, "ist": ist, "bemerkung": bemerkung,
    })
    assert code == 201, data
    kasse_id = data["id"]
    code, item = api_umsatz.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id}")
    code, data = api_umsatz.post_json("tools", f"kasse-api.php?action=kasse/update/{kasse_id}", {
        "ist": ist, "bemerkung": bemerkung, "_version": item["_version"], "tse": True,
    })
    assert code == 200, data
    assert data["dsfinvk_closing_id"], data.get("dsfinvk_fehler")
    return kasse_id


def test_export_fuer_zeitraum_mit_abschluss_liefert_download(api, api_umsatz, kasse_cleanup):
    _tagesabschluss_erzeugen(api, api_umsatz, "2026-02-01", 10, "AUTOTEST_DsfinvkExport1")

    # Fiskaly braucht nach dem Einreichen eines cash_point_closing (state
    # zunaechst PENDING) einen kurzen Moment, bis es fuer einen Export
    # auffindbar ist (empirisch beobachtet) - deshalb kurzer Retry statt
    # eines einzelnen Versuchs direkt im Anschluss.
    for versuch in range(5):
        code, data = api_umsatz.post_json("tools", "dsfinvk-api.php?action=export/create", {
            "date_start": "2026-01-31", "date_end": "2026-02-02", "format": "zip",
        })
        if code == 201:
            break
        time.sleep(2)
    assert code == 201, data
    export_id = data["export_id"]

    # Grosszuegigeres Budget: seit der Kassenabschluss automatisch selbst
    # schon einen (ueberlappenden) Export ausloest (siehe kasse-
    # api.php), braucht die Sandbox fuer diesen zweiten, manuell hier
    # ausgeloesten Export spuerbar laenger.
    state = data["state"]
    for _ in range(20):
        if state == "COMPLETED":
            break
        time.sleep(1.5)
        code, items = api_umsatz.get("tools", "dsfinvk-api.php?action=export/list")
        assert code == 200, items
        eintrag = next((e for e in items if e["export_id"] == export_id), None)
        assert eintrag, items
        state = eintrag["state"]
    assert state == "COMPLETED", state

    import os
    base_url = os.environ.get("VETSOFT_TEST_BASE_URL", "http://localhost:8080")
    r = api_umsatz.session.get(f"{base_url}/tools/dsfinvk-api.php?action=export/download/{export_id}")
    assert r.status_code == 200
    # Magic-Bytes einer ZIP-Datei ("PK\x03\x04").
    assert r.content[:2] == b"PK"


def test_export_ohne_treffer_liefert_422(api_umsatz):
    code, data = api_umsatz.post_json("tools", "dsfinvk-api.php?action=export/create", {
        "date_start": "1999-01-01", "date_end": "1999-01-02", "format": "zip",
    })
    assert code == 422, data


def test_export_create_ohne_can_view_umsatz_wird_abgelehnt(api):
    code, data = api.post_json("tools", "dsfinvk-api.php?action=export/create", {
        "date_start": "2026-01-01", "date_end": "2026-01-02", "format": "zip",
    })
    assert code == 403, data


def test_export_list_zeigt_eigene_exports(api_umsatz):
    code, items = api_umsatz.get("tools", "dsfinvk-api.php?action=export/list")
    assert code == 200
    assert isinstance(items, list)
