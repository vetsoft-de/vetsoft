"""
Regressionstests fuer die Bestellungen (vs/tools/bestellung-api.php).

Braucht die Migration tools/sql/2026-07-23_bestellung_lieferant_id.sql
(lieferant_id-Spalte) - muss vor diesen Tests gegen die Test-DB angewendet
worden sein.
"""
import pytest


@pytest.fixture
def scratch_lieferant(api):
    created_ids = []

    def _create(**overrides):
        payload = {"name": "AUTOTEST_BestLieferant"}
        payload.update(overrides)
        code, data = api.post_json("stamm", "lieferant-api.php?action=lieferant/create", payload)
        assert code == 201, data
        created_ids.append(data["id"])
        return data["id"]

    yield _create

    for lid in created_ids:
        api.delete("stamm", f"lieferant-api.php?action=lieferant/delete/{lid}")


@pytest.fixture
def scratch_bestellung(api):
    created_ids = []

    def _create(lieferant_id, **overrides):
        payload = {"lieferant_id": lieferant_id, "datum_ziel": "2026-08-01", "bestellart": "Telefon"}
        payload.update(overrides)
        code, data = api.post_json("tools", "bestellung-api.php?action=bestellung/create", payload)
        assert code == 201, data
        created_ids.append(data["id"])
        return data["id"]

    yield _create

    for bid in created_ids:
        api.delete("tools", f"bestellung-api.php?action=bestellung/delete/{bid}")


def test_create_verknuepft_echte_lieferant_id(api, scratch_lieferant, scratch_bestellung):
    lieferant_id = scratch_lieferant()
    bestellung_id = scratch_bestellung(lieferant_id, bemerkung="AUTOTEST_Bestellung")

    code, item = api.get("tools", f"bestellung-api.php?action=bestellung/get/{bestellung_id}")
    assert code == 200
    assert item["lieferant_id"] == lieferant_id
    assert item["lieferant_name"] == "AUTOTEST_BestLieferant"
    assert item["status"] == 0


def test_fehlender_lieferant_wird_abgelehnt(api):
    code, data = api.post_json("tools", "bestellung-api.php?action=bestellung/create", {"datum_ziel": "2026-08-01"})
    assert code == 422


def test_statuswechsel_setzt_datum_bestellt_und_haengt_audit_zeile_an(api, scratch_lieferant, scratch_bestellung):
    lieferant_id = scratch_lieferant()
    bestellung_id = scratch_bestellung(lieferant_id)
    code, item = api.get("tools", f"bestellung-api.php?action=bestellung/get/{bestellung_id}")

    code, data = api.post_json("tools", f"bestellung-api.php?action=bestellung/update/{bestellung_id}", {
        "lieferant_id": lieferant_id, "datum_ziel": item["datum_ziel"], "bestellart": "Telefon",
        "bestelltext": item["bestelltext"], "erledigt": True, "_version": item["_version"],
    })
    assert code == 200, data

    code, item2 = api.get("tools", f"bestellung-api.php?action=bestellung/get/{bestellung_id}")
    assert item2["status"] == 1
    assert item2["datum_bestellt"]
    assert item2["bestellt_durch"]
    assert "hat die Bestellung aufgegeben" in item2["bestelltext"]


def test_katalog_medikament_ueber_med_typ_join(api, scratch_lieferant, scratch_bestellung):
    # vs_medikament haengt nicht direkt an lieferant_id, sondern indirekt
    # ueber vs_med_typ - Regressionsfall fuer denselben Bug wie
    # lieferant_verwendet_medikamente() in lieferant-api.php.
    lieferant_id = scratch_lieferant()
    bestellung_id = scratch_bestellung(lieferant_id)

    code, katalog = api.get("tools", f"bestellung-api.php?action=bestellung/katalog/{bestellung_id}&typ=medikament")
    assert code == 200
    assert katalog == []  # frischer AUTOTEST-Lieferant hat keine Medikamente


def test_katalog_unbekannter_typ_wird_abgelehnt(api, scratch_lieferant, scratch_bestellung):
    lieferant_id = scratch_lieferant()
    bestellung_id = scratch_bestellung(lieferant_id)
    code, data = api.get("tools", f"bestellung-api.php?action=bestellung/katalog/{bestellung_id}&typ=unbekannt")
    assert code == 400


def test_delete_entfernt_bestellung(api, scratch_lieferant, scratch_bestellung):
    lieferant_id = scratch_lieferant()
    bestellung_id = scratch_bestellung(lieferant_id)
    code, _ = api.delete("tools", f"bestellung-api.php?action=bestellung/delete/{bestellung_id}")
    assert code == 200

    code, _ = api.get("tools", f"bestellung-api.php?action=bestellung/get/{bestellung_id}")
    assert code == 404


def test_lieferant_mit_offener_bestellung_kann_nicht_geloescht_werden(api, scratch_lieferant, scratch_bestellung):
    lieferant_id = scratch_lieferant()
    scratch_bestellung(lieferant_id)

    code, data = api.delete("stamm", f"lieferant-api.php?action=lieferant/delete/{lieferant_id}")
    assert code == 422, data
    assert "Bestellungen" in data["error"]
