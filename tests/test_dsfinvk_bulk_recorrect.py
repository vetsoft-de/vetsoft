"""
Regressionstests fuer die DSFinV-K-Massenkorrektur (Phase D des
DSFinV-K-Plans): vs/tools/dsfinvk-api.php, Aktion
"export/bulk_recorrect". Rufen tatsaechlich die Fiskaly-DSFinV-K-**Sandbox**
auf (kein Mock).
"""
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
    return kasse_id, data["dsfinvk_closing_id"]


def test_bulk_recorrect_ersetzt_closing_ids_im_zeitraum(api, api_umsatz, kasse_cleanup):
    kasse_id_1, closing_id_1 = _tagesabschluss_erzeugen(api, api_umsatz, "2026-03-01", 10, "AUTOTEST_Bulk1")
    kasse_id_2, closing_id_2 = _tagesabschluss_erzeugen(api, api_umsatz, "2026-03-02", 12, "AUTOTEST_Bulk2")

    code, result = api_umsatz.post_json("tools", "dsfinvk-api.php?action=export/bulk_recorrect", {
        "date_start": "2026-02-28", "date_end": "2026-03-03",
    })
    assert code == 200, result
    assert result["anzahl_gefunden"] >= 2
    assert result["anzahl_korrigiert"] >= 2
    assert result["actual_date_start"] <= "2026-03-01"
    assert not result["fehler"], result["fehler"]

    code, item1 = api_umsatz.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id_1}")
    code, item2 = api_umsatz.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id_2}")
    assert item1["dsfinvk_closing_id"] != closing_id_1
    assert item2["dsfinvk_closing_id"] != closing_id_2


def test_bulk_recorrect_klammert_zeitraum_auf_vorhandene_daten(api, api_umsatz, kasse_cleanup):
    _tagesabschluss_erzeugen(api, api_umsatz, "2026-03-10", 5, "AUTOTEST_Bulk3")

    # Angefragter Start liegt weit vor jedem vorhandenen Testdatensatz -
    # es darf zu keinem Fehler kommen, sondern nur die tatsaechlich
    # vorhandene (kleinere) Teilmenge wird korrigiert.
    code, result = api_umsatz.post_json("tools", "dsfinvk-api.php?action=export/bulk_recorrect", {
        "date_start": "1990-01-01", "date_end": "2026-03-11",
    })
    assert code == 200, result
    assert result["anzahl_gefunden"] >= 1
    assert result["actual_date_start"] >= "2026-01-01"


def test_bulk_recorrect_ohne_treffer_liefert_null_korrekturen(api_umsatz):
    code, result = api_umsatz.post_json("tools", "dsfinvk-api.php?action=export/bulk_recorrect", {
        "date_start": "1980-01-01", "date_end": "1980-01-02",
    })
    assert code == 200, result
    assert result["anzahl_gefunden"] == 0
    assert result["anzahl_korrigiert"] == 0
    assert result["export_id"] is None


def test_bulk_recorrect_ohne_can_view_umsatz_wird_abgelehnt(api):
    code, result = api.post_json("tools", "dsfinvk-api.php?action=export/bulk_recorrect", {
        "date_start": "2026-01-01", "date_end": "2026-01-02",
    })
    assert code == 403, result
