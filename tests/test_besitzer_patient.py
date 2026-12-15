"""
Regressionstests fuer Besitzer/Patient loeschen (mit Abhaengigkeits-Sperre),
Besitzerwechsel und Foto-Upload (vs/kartei/kartei-api.php).

Besitzerwechsel und "Neuer Patient" sind sowohl von patientenkarte.php
als auch (als Schnellaktion direkt im Kopfbereich) von karteikarte.php
aus erreichbar - beide nutzen dieselben Endpunkte (patient/besitzerwechsel,
patient/create), die hier getestet werden.
"""
import io

import pytest
from conftest import BASE_URL, FIXTURE_PATIENT_ID

# 1x1-Pixel-PNG fuer den Foto-Upload-Test.
PNG_BYTES = bytes.fromhex(
    "89504e470d0a1a0a0000000d49484452000000010000000108020000009077"
    "53de0000000c4944415478da6360606060000000050001a5f645400000000049454e44ae426082"
)


def test_delete_besitzer_blocked_when_patients_exist(api, scratch_besitzer, scratch_patient):
    besitzer_id = scratch_besitzer()
    scratch_patient(besitzer_id)

    code, data = api.delete("kartei", f"kartei-api.php?action=besitzer/delete/{besitzer_id}")
    assert code == 422
    assert "Patienten" in data["error"]


def test_delete_patient_blocked_when_behandlungen_exist(api):
    code, data = api.delete("kartei", f"kartei-api.php?action=patient/delete/{FIXTURE_PATIENT_ID}")
    assert code == 422
    assert "Behandlungen" in data["error"]


def test_get_besitzer_reports_kann_loeschen(api, scratch_besitzer, scratch_patient):
    besitzer_id = scratch_besitzer()
    code, data = api.get("kartei", f"kartei-api.php?action=besitzer/get/{besitzer_id}")
    assert code == 200
    assert data["item"]["kann_loeschen"] is True

    scratch_patient(besitzer_id)
    code, data = api.get("kartei", f"kartei-api.php?action=besitzer/get/{besitzer_id}")
    assert data["item"]["kann_loeschen"] is False


def test_get_patient_reports_kann_loeschen(api):
    code, data = api.get("kartei", f"kartei-api.php?action=patient/get/{FIXTURE_PATIENT_ID}")
    assert code == 200
    assert data["item"]["kann_loeschen"] is False


def test_besitzerwechsel_updates_owner_and_writes_history(api, scratch_besitzer, scratch_patient):
    besitzer_a = scratch_besitzer(name="AUTOTEST_Alpha")
    besitzer_b = scratch_besitzer(name="AUTOTEST_Beta")
    patient_id = scratch_patient(besitzer_a)

    code, data = api.post_json(
        "kartei", f"kartei-api.php?action=patient/besitzerwechsel/{patient_id}",
        {"besitzer_id_neu": besitzer_b},
    )
    assert code == 200
    assert data["besitzer_id"] == besitzer_b

    code, patient = api.get("kartei", f"kartei-api.php?action=patient/get/{patient_id}")
    assert patient["besitzer"]["id"] == besitzer_b
    assert "Besitzerwechsel" in patient["item"]["geschichte"]


def test_create_patient_with_minimal_payload_wie_schnellformular(api, scratch_besitzer):
    """Das "Neuer Patient"-Schnellformular in karteikarte.php schickt
    nur besitzer_id/name/tierart - im Unterschied zur vollen
    scratch_patient-Fixture, die alle Felder mitschickt."""
    besitzer_id = scratch_besitzer()
    code, data = api.post_json("kartei", "kartei-api.php?action=patient/create", {
        "besitzer_id": besitzer_id, "name": "AUTOTEST_Schnellerfasst", "tierart": "Hund",
    })
    assert code == 201, data
    patient_id = data["id"]

    code, patient = api.get("kartei", f"kartei-api.php?action=patient/get/{patient_id}")
    assert code == 200
    assert patient["item"]["name"] == "AUTOTEST_Schnellerfasst"
    assert patient["item"]["tierart"] == "Hund"

    api.delete("kartei", f"kartei-api.php?action=patient/delete/{patient_id}")


def test_patient_head_status_and_chip(api, scratch_besitzer, scratch_patient):
    besitzer_id = scratch_besitzer()
    patient_id = scratch_patient(
        besitzer_id,
        tierart="Katze",
        chip="982000123456789",
        auslauf=True,
        vorsicht=True,
    )

    code, patient = api.get("kartei", f"kartei-api.php?action=patient/get/{patient_id}")
    assert code == 200
    assert patient["item"]["chip"] == "982000123456789"
    assert patient["item"]["auslauf"] is True
    assert patient["item"]["vorsicht"] is True


def test_foto_upload_download_and_delete(api, scratch_besitzer, scratch_patient):
    besitzer_id = scratch_besitzer()
    patient_id = scratch_patient(besitzer_id)

    files = {"foto": ("test.png", io.BytesIO(PNG_BYTES), "image/png")}
    code, data = api.call("kartei", f"kartei-api.php?action=patient/foto/{patient_id}", "POST", files=files)
    assert code == 200
    assert data["success"] is True

    r = api.session.get(f"{BASE_URL}/kartei/kartei-api.php?action=patient/foto/{patient_id}")
    assert r.status_code == 200
    assert r.headers.get("Content-Type") == "image/png"

    code, patient = api.get("kartei", f"kartei-api.php?action=patient/get/{patient_id}")
    assert patient["item"]["has_foto"] is True

    code, data = api.delete("kartei", f"kartei-api.php?action=patient/foto/{patient_id}")
    assert code == 200
    assert data["success"] is True

    code, patient = api.get("kartei", f"kartei-api.php?action=patient/get/{patient_id}")
    assert patient["item"]["has_foto"] is False


@pytest.mark.parametrize("faktor", [None, 0, ""])
def test_neuer_besitzer_bekommt_faktor_1_statt_0(api, scratch_besitzer, faktor):
    # Regressionsfall: besitzerkarte.php belegte beim Neuanlegen jedes
    # Zahlenfeld mit 0 vor - neue Karteikarten hatten dadurch Faktor 0.
    overrides = {} if faktor is None else {"faktor": faktor}
    besitzer_id = scratch_besitzer(**overrides)
    code, data = api.get("kartei", f"kartei-api.php?action=besitzer/get/{besitzer_id}")
    assert code == 200, data
    assert data["item"]["faktor"] == 1


def test_bewusst_gesetzter_faktor_bleibt_erhalten(api, scratch_besitzer):
    besitzer_id = scratch_besitzer(faktor=1.05)
    code, data = api.get("kartei", f"kartei-api.php?action=besitzer/get/{besitzer_id}")
    assert code == 200, data
    assert data["item"]["faktor"] == 1.05
