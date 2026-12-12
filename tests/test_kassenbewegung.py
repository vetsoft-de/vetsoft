"""
Regressionstests fuer Kassenbewegungen (vs/tools/kassenbewegung-api.php,
Modul "bewegung") - Phase 1 des Kassenbereich-Plans.

Kasse ist praxisweit, nicht besitzerbezogen - anders als bei Rechnung gibt es
keinen AUTOTEST_-Besitzer, ueber den Testdaten isoliert/aufgeraeumt werden
koennten. Testdaten werden stattdessen ueber "AUTOTEST_" im beschreibung-Feld
gekennzeichnet und ueber den Test-only-Endpunkt bewegung/test_cleanup (hart
auf dieses Muster begrenzt) wieder entfernt.

Diese Tests rufen tatsaechlich die Fiskaly-TSE-**Sandbox** auf (wie die
Rechnung-Tests) - beabsichtigt, kein Mock.
"""
import pytest
from conftest import BASE_URL


@pytest.fixture
def bewegung_cleanup(api):
    yield
    api.delete("tools", "kassenbewegung-api.php?action=bewegung/test_cleanup")


def _create(api, bewegungsart, betrag=10, beschreibung="AUTOTEST_Bewegung"):
    return api.post_json("tools", "kassenbewegung-api.php?action=bewegung/create", {
        "datum": "2026-01-01", "bewegungsart": bewegungsart, "betrag": betrag, "beschreibung": beschreibung,
    })


@pytest.mark.parametrize("bewegungsart,erwartetes_vorzeichen", [
    ("Privatentnahme", -1),
    ("Privateinlage", 1),
    ("Auszahlung", -1),
    ("Geldtransit zu", 1),
    ("Geldtransit ab", -1),
])
def test_vorzeichen_und_mapping_je_bewegungsart(api, bewegung_cleanup, bewegungsart, erwartetes_vorzeichen):
    code, data = _create(api, bewegungsart)
    assert code == 201, data

    code, item = api.get("tools", f"kassenbewegung-api.php?action=bewegung/get/{data['id']}")
    assert code == 200
    assert item["betrag"] == 10 * erwartetes_vorzeichen
    assert item["bewegungsart"] == bewegungsart
    assert item["transaction_id"], "TSE-Transaktion haette angelegt werden sollen"


def test_ungueltige_bewegungsart_wird_abgelehnt(api, bewegung_cleanup):
    code, data = _create(api, "Nicht-existent")
    assert code == 422
    assert "Bewegungsart" in data["error"]


def test_negativer_betrag_wird_abgelehnt(api, bewegung_cleanup):
    code, data = _create(api, "Privateinlage", betrag=-5)
    assert code == 422


def test_storno_kehrt_betrag_um_und_erzeugt_zweite_tse_buchung(api, bewegung_cleanup):
    code, data = _create(api, "Privateinlage", betrag=25)
    assert code == 201, data
    bewegung_id = data["id"]

    code, storno = api.post_json("tools", f"kassenbewegung-api.php?action=bewegung/storno/{bewegung_id}", {})
    assert code == 200, storno

    code, item = api.get("tools", f"kassenbewegung-api.php?action=bewegung/get/{bewegung_id}")
    assert item["storno"] is True

    # Zweites Storno wird abgelehnt.
    code, data = api.post_json("tools", f"kassenbewegung-api.php?action=bewegung/storno/{bewegung_id}", {})
    assert code == 422


def test_liste_liefert_neue_bewegung(api, bewegung_cleanup):
    code, data = _create(api, "Auszahlung", betrag=5, beschreibung="AUTOTEST_Listentest")
    assert code == 201, data

    code, liste = api.get("tools", "kassenbewegung-api.php?action=bewegung/list")
    assert code == 200
    assert any(b["id"] == data["id"] for b in liste)
