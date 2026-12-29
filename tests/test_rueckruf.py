"""Regressionstests für das Rückrufbrett und die Karteikarten-Anbindung."""

import os

import pytest
import requests

BASE_URL = os.environ.get("VETSOFT_TEST_BASE_URL", "http://localhost:8080")


@pytest.fixture
def rueckruf(api):
    ids = []

    def _create(patient_id, behandlung_id=None, **overrides):
        payload = {
            "patient_id": patient_id,
            "behandlung_id": behandlung_id,
            "faellig_am": "2026-12-30",
            "grund": "AUTOTEST_Ohr kontrollieren",
        }
        payload.update(overrides)
        code, data = api.post_json("tools", "rueckruf-api.php?action=rueckruf/create", payload)
        assert code == 201, data
        ids.append(data["id"])
        return data["id"]

    yield _create

    for rueckruf_id in ids:
        api.delete("tools", f"rueckruf-api.php?action=rueckruf/delete/{rueckruf_id}")


def test_rueckruf_aus_behandlung_erscheint_offen_und_gebunden(api, scratch_behandlung, rueckruf):
    behandlung_id = scratch_behandlung(1, diagnose="AUTOTEST_Rueckrufbezug")
    rueckruf_id = rueckruf(1, behandlung_id)

    code, data = api.get("tools", "rueckruf-api.php?action=rueckruf/list&status=offen&patient_id=1")
    assert code == 200, data
    item = next(r for r in data if r["id"] == rueckruf_id)
    assert item["besitzer_id"] == 1
    assert item["behandlung_id"] == behandlung_id
    assert item["behandlungsdatum"]
    assert item["status"] == "offen"
    assert item["grund"] == "AUTOTEST_Ohr kontrollieren"
    assert item["patient_name"] == "Bella"


def test_rueckruf_verweigert_fremde_behandlung(api, scratch_patient, scratch_behandlung):
    behandlung_id = scratch_behandlung(1, diagnose="AUTOTEST_Patient eins")
    fremder_patient = scratch_patient(1, name="AUTOTEST_Fremdes Tier")

    code, data = api.post_json("tools", "rueckruf-api.php?action=rueckruf/create", {
        "patient_id": fremder_patient,
        "behandlung_id": behandlung_id,
        "faellig_am": "2026-12-30",
        "grund": "AUTOTEST_darf nicht angelegt werden",
    })
    assert code == 422, data
    assert "gehört nicht" in data["error"]


def test_rueckruf_api_verlangt_anmeldung():
    response = requests.get(f"{BASE_URL}/tools/rueckruf-api.php?action=rueckruf/list")
    assert response.status_code == 401
    assert response.json()["error"] == "Nicht angemeldet"


def test_erledigen_und_wieder_oeffnen_mit_ergebnis_und_verlauf(api, rueckruf):
    id_ = rueckruf(1, grund="AUTOTEST_Laborergebnis durchgeben")
    code, item = api.get("tools", f"rueckruf-api.php?action=rueckruf/get/{id_}")
    assert code == 200, item

    code, data = api.post_json("tools", f"rueckruf-api.php?action=rueckruf/status/{id_}", {
        "status": "erledigt",
        "ergebnis": "AUTOTEST_Besitzer telefonisch informiert",
        "_version": item["_version"],
    })
    assert code == 200, data

    code, item = api.get("tools", f"rueckruf-api.php?action=rueckruf/get/{id_}")
    assert code == 200, item
    assert item["status"] == "erledigt"
    assert item["ergebnis"] == "AUTOTEST_Besitzer telefonisch informiert"
    assert item["abgeschlossen_am"]
    assert item["abgeschlossen_von"]
    assert "angelegt" in item["verlauf"]
    assert "Erledigt" in item["verlauf"]
    assert "AUTOTEST_Besitzer telefonisch informiert" in item["verlauf"]

    code, offen = api.get("tools", "rueckruf-api.php?action=rueckruf/list&status=offen&patient_id=1")
    assert code == 200, offen
    assert all(r["id"] != id_ for r in offen)
    code, zu = api.get("tools", "rueckruf-api.php?action=rueckruf/list&status=abgeschlossen&patient_id=1")
    assert code == 200, zu
    assert any(r["id"] == id_ for r in zu)

    code, data = api.post_json("tools", f"rueckruf-api.php?action=rueckruf/status/{id_}", {
        "status": "offen",
        "_version": item["_version"],
    })
    assert code == 200, data
    code, item = api.get("tools", f"rueckruf-api.php?action=rueckruf/get/{id_}")
    assert code == 200, item
    assert item["status"] == "offen"
    assert item["ergebnis"] == ""
    assert item["abgeschlossen_am"] is None
    assert "wieder geöffnet" in item["verlauf"]


def test_vertagen_und_veralteter_aenderungsstand(api, rueckruf):
    id_ = rueckruf(1)
    code, item = api.get("tools", f"rueckruf-api.php?action=rueckruf/get/{id_}")
    assert code == 200, item
    alte_version = item["_version"]

    code, data = api.post_json("tools", f"rueckruf-api.php?action=rueckruf/verschieben/{id_}", {
        "faellig_am": "2027-01-05",
        "notiz": "AUTOTEST_Besitzer erst dann erreichbar",
        "_version": alte_version,
    })
    assert code == 200, data
    code, item = api.get("tools", f"rueckruf-api.php?action=rueckruf/get/{id_}")
    assert code == 200, item
    assert item["faellig_am"] == "2027-01-05"
    assert item["status"] == "offen"
    assert "30.12.2026" in item["verlauf"]
    assert "05.01.2027" in item["verlauf"]
    assert "AUTOTEST_Besitzer erst dann erreichbar" in item["verlauf"]

    code, data = api.post_json("tools", f"rueckruf-api.php?action=rueckruf/verschieben/{id_}", {
        "faellig_am": "2027-01-08",
        "_version": alte_version,
    })
    assert code == 409, data
    assert "zwischenzeitlich" in data["error"]


def test_nicht_erreicht_und_loeschen(api, rueckruf):
    id_ = rueckruf(1)
    code, item = api.get("tools", f"rueckruf-api.php?action=rueckruf/get/{id_}")
    assert code == 200, item
    code, data = api.post_json("tools", f"rueckruf-api.php?action=rueckruf/status/{id_}", {
        "status": "nicht_erreicht",
        "ergebnis": "AUTOTEST_zweimal angerufen",
        "_version": item["_version"],
    })
    assert code == 200, data
    code, item = api.get("tools", f"rueckruf-api.php?action=rueckruf/get/{id_}")
    assert item["status"] == "nicht_erreicht"
    assert item["status_label"] == "Nicht erreicht"

    code, data = api.delete("tools", f"rueckruf-api.php?action=rueckruf/delete/{id_}")
    assert code == 200, data
    code, data = api.get("tools", f"rueckruf-api.php?action=rueckruf/get/{id_}")
    assert code == 404, data
