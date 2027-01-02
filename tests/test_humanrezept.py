"""Regressionstests für die Heimtier-Rezept-API."""

import requests

from conftest import BASE_URL, FIXTURE_PATIENT_ID


def _payload(behandlung_id):
    return {
        "behandlung_id": behandlung_id,
        "patient_id": FIXTURE_PATIENT_ID,
        "heimtier_bestaetigt": True,
        "kein_btm_bestaetigt": True,
        "ausgestellt_am": "2027-01-02",
        "gueltig_bis": "2027-01-12",
        "tierhalter_name": "AUTOTEST Halter",
        "tierhalter_anschrift": "Teststr. 1, 00000 Testort",
        "tier_name": "AUTOTEST Tier",
        "tierart": "Hund",
        "arzneimittel": "AUTOTEST Arznei",
        "staerke": "10 mg",
        "darreichungsform": "Tabletten",
        "menge": "10 Stück",
        "dosierung": "1 Tablette je Tier und Tag",
        "anwendungsdauer": "5 Tage",
        "verschreibende_person": "Dr. Test",
        "berufsbezeichnung": "Tierärztin",
        "praxis_name": "Testpraxis",
        "praxis_anschrift": "Testweg 1",
        "praxis_telefon": "0123456789",
    }


def test_rezept_api_verlangt_anmeldung():
    response = requests.get(
        f"{BASE_URL}/kartei/karteikarte-api.php?action=humanrezept/list&behandlung_id=1"
    )
    assert response.status_code == 401


def test_rezept_lehnt_rueckwaertsdatum_und_zu_lange_felder_ab(api, scratch_behandlung):
    behandlung_id = scratch_behandlung(FIXTURE_PATIENT_ID, diagnose="AUTOTEST_Rezeptpruefung")
    faelle = [
        ({"gueltig_bis": "2027-01-01"}, "nicht vor dem Ausstellungsdatum"),
        ({"tierhalter_name": "x" * 301}, "höchstens 300 Zeichen"),
        ({"tierart": "x" * 101}, "höchstens 100 Zeichen"),
    ]
    for aenderung, erwarteter_hinweis in faelle:
        antwort = dict(_payload(behandlung_id), **aenderung)
        code, data = api.post_json("kartei", "karteikarte-api.php?action=humanrezept/create", antwort)
        assert code == 422, data
        assert erwarteter_hinweis in data["error"]
