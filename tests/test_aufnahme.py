"""
Regressionstests fuer die Notdienst-Tablet-Aufnahme:
- vs/aufnahme/aufnahme-api.php (oeffentlich, Geraete-Token statt Login)
- vs/kartei/aufnahme-eingang-api.php (Eingangskorb + Geraeteverwaltung)
- nginx-Port nur fuer aufnahme/ (my_nginx.conf, listen 82 -> Host 8082)

Tablets anlegen/loeschen ist Sysadmin-only, deshalb laufen die Ablauf-Tests
ueber api_umsatz (User 'vetsoft'). Aufgeraeumt wird ausschliesslich ueber
App-Endpunkte (verwerfen, patient/besitzer/wartezimmer delete, geraet/delete).
"""
import os

import pytest
import requests

from conftest import BASE_URL

TABLET_URL = os.environ.get("VETSOFT_TEST_TABLET_URL", "http://localhost:8082")
EINGANG = "aufnahme-eingang-api.php"


def _tablet(path, token=None, method="GET", **kw):
    headers = kw.pop("headers", {})
    if token is not None:
        headers["X-Aufnahme-Token"] = token
    r = requests.request(method, f"{BASE_URL}/aufnahme/{path}", headers=headers, **kw)
    try:
        return r.status_code, r.json()
    except ValueError:
        return r.status_code, r.text


def _anmeldung(**overrides):
    payload = {
        "anrede": "Frau", "name": "AUTOTEST_Tablet", "vorname": "Anna",
        "telefon_mobil": "+49 171 9876543", "mail": "", "strasse": "Teststr. 1",
        "plz": "00000", "wohnort": "Testort", "tier_name": "AUTOTEST_Tier", "tierart": "Hund",
        "rasse": "", "geschlecht": "weiblich kastriert", "geburtstag": "2020-01-01",
        "farbe": "", "chip": "", "vorstellungsgrund": "AUTOTEST Grund",
        "vorerkrankungen": "AUTOTEST Vorerkrankung", "einwilligung": True, "zahlung": True,
    }
    payload.update(overrides)
    return payload


@pytest.fixture
def tablet_token(api_umsatz):
    """Legt ein AUTOTEST-Tablet an und loescht es nach dem Test wieder -
    vorher werden noch offene Eingaben dieses Tablets verworfen."""
    code, data = api_umsatz.post_json("kartei", f"{EINGANG}?action=geraet/create", {"bezeichnung": "AUTOTEST_Tablet"})
    assert code == 201, data
    geraet_id = data["id"]
    yield data["token"], geraet_id

    _, liste = api_umsatz.get("kartei", f"{EINGANG}?action=aufnahme/list")
    for a in liste.get("items", []):
        if a["geraet"] == "AUTOTEST_Tablet":
            api_umsatz.delete("kartei", f"{EINGANG}?action=aufnahme/verwerfen/{a['id']}")
    api_umsatz.delete("kartei", f"{EINGANG}?action=geraet/delete/{geraet_id}")


def _eingang_von(api, name):
    code, liste = api.get("kartei", f"{EINGANG}?action=aufnahme/list")
    assert code == 200, liste
    treffer = [a for a in liste["items"] if a["name"] == name]
    assert len(treffer) == 1, liste
    return treffer[0]


# ---------- Zugriffsschutz ----------

def test_tablet_api_ohne_token_wird_abgelehnt():
    code, _ = _tablet("aufnahme-api.php?action=meta")
    assert code == 401


def test_tablet_api_mit_unbekanntem_token_wird_abgelehnt():
    code, _ = _tablet("aufnahme-api.php?action=meta", token="demo." + "0" * 64)
    assert code == 401


def test_geraeteverwaltung_ohne_sysadmin_wird_abgelehnt(api):
    code, data = api.get("kartei", f"{EINGANG}?action=geraet/list")
    assert code == 403, data
    code, data = api.post_json("kartei", f"{EINGANG}?action=geraet/create", {"bezeichnung": "AUTOTEST_x"})
    assert code == 403, data


def test_eingang_ohne_login_wird_abgelehnt():
    r = requests.get(f"{BASE_URL}/kartei/{EINGANG}?action=aufnahme/list")
    assert r.status_code == 401


@pytest.mark.parametrize("pfad", [
    "/home/login_form.php",
    "/kartei/aufnahme-eingang-api.php?action=aufnahme/list",
    "/node_modules/vue/dist/vue.global.js",
    "/vs_lib/aufnahme_lib.php",
    "/aufnahme/../home/start.php",
])
def test_tablet_port_liefert_nur_aufnahme_aus(pfad):
    try:
        requests.get(f"{TABLET_URL}/aufnahme/", timeout=3)
    except requests.ConnectionError:
        pytest.skip(f"Tablet-Port {TABLET_URL} nicht erreichbar")
    r = requests.get(TABLET_URL + pfad, allow_redirects=False, timeout=5)
    assert r.status_code == 404


def test_tablet_port_liefert_erfassungsseite():
    try:
        r = requests.get(f"{TABLET_URL}/aufnahme/", timeout=3)
    except requests.ConnectionError:
        pytest.skip(f"Tablet-Port {TABLET_URL} nicht erreichbar")
    assert r.status_code == 200
    assert "X-Aufnahme-Token" in r.text


# ---------- Tablet-Eingabe ----------

def test_meta_liefert_nur_auswahllisten(tablet_token):
    token, _ = tablet_token
    code, data = _tablet("aufnahme-api.php?action=meta", token=token)
    assert code == 200, data
    assert set(data) == {"geraet", "anrede_options", "tierart_options", "geschlecht_options"}
    assert "Hund" in data["tierart_options"]


def test_tablet_api_kann_nichts_lesen(tablet_token):
    token, _ = tablet_token
    for action in ["list", "get", "count"]:
        code, _ = _tablet(f"aufnahme-api.php?action={action}", token=token)
        assert code == 400


@pytest.mark.parametrize("overrides", [
    {"einwilligung": False},
    {"zahlung": False},
    {"name": ""},
    {"tier_name": ""},
    {"telefon_mobil": ""},
    {"vorstellungsgrund": ""},
    {"strasse": ""},
    {"strasse": "Teststraße"},
    {"plz": ""},
    {"wohnort": ""},
    {"plz": "12a45"},
    {"mail": "keine-mail"},
    {"geburtstag": "2099-01-01"},
    {"geschlecht": "erfunden"},
    {"name": "x" * 31},
])
def test_ungueltige_eingabe_wird_abgelehnt(tablet_token, overrides):
    token, _ = tablet_token
    code, data = _tablet("aufnahme-api.php?action=submit", token=token, method="POST", json=_anmeldung(**overrides))
    assert code == 422, data


def test_gesperrtes_tablet_wird_abgelehnt(api_umsatz, tablet_token):
    token, geraet_id = tablet_token
    code, _ = api_umsatz.post_json("kartei", f"{EINGANG}?action=geraet/sperren/{geraet_id}", {})
    assert code == 200
    code, _ = _tablet("aufnahme-api.php?action=meta", token=token)
    assert code == 401
    api_umsatz.post_json("kartei", f"{EINGANG}?action=geraet/entsperren/{geraet_id}", {})
    code, _ = _tablet("aufnahme-api.php?action=meta", token=token)
    assert code == 200


# ---------- Uebernahme ----------

def test_uebernahme_als_neuer_kunde_mit_wartezimmer(api_umsatz, tablet_token):
    token, _ = tablet_token
    code, data = _tablet("aufnahme-api.php?action=submit", token=token, method="POST", json=_anmeldung(name="AUTOTEST_Neu"))
    assert code == 201, data
    assert data == {"success": True}  # keine IDs o.ae. an das Tablet

    a = _eingang_von(api_umsatz, "AUTOTEST_Neu")
    code, res = api_umsatz.post_json("kartei", f"{EINGANG}?action=aufnahme/uebernehmen/{a['id']}", {"wartezimmer": True, "ta": "EGAL"})
    assert code == 200, res
    try:
        code, pat = api_umsatz.get("kartei", f"kartei-api.php?action=patient/get/{res['patient_id']}")
        assert code == 200, pat
        assert pat["item"]["name"] == "AUTOTEST_Tier"
        assert pat["item"]["geschlecht"] == "weiblich kastriert"
        assert "AUTOTEST Grund" in pat["item"]["geschichte"]
        assert pat["besitzer"]["id"] == res["besitzer_id"]

        code, wz = api_umsatz.get("tools", f"wartezimmer-api.php?action=wartezimmer/get/{res['wartezimmer_id']}")
        assert code == 200, wz
        assert wz["besitzer_id"] == res["besitzer_id"]

        # Eingabe ist aus dem Eingangskorb verschwunden
        code, _ = api_umsatz.post_json("kartei", f"{EINGANG}?action=aufnahme/uebernehmen/{a['id']}", {})
        assert code == 404
    finally:
        api_umsatz.delete("tools", f"wartezimmer-api.php?action=wartezimmer/delete/{res['wartezimmer_id']}")
        api_umsatz.delete("kartei", f"kartei-api.php?action=patient/delete/{res['patient_id']}")
        api_umsatz.delete("kartei", f"kartei-api.php?action=besitzer/delete/{res['besitzer_id']}")


def test_dublette_per_telefon_und_zuordnung_zu_bestehendem_besitzer(api_umsatz, tablet_token, scratch_besitzer):
    token, _ = tablet_token
    besitzer_id = scratch_besitzer(name="AUTOTEST_Bestand", telefon_mobil="0171 / 555 66 77")
    code, data = _tablet("aufnahme-api.php?action=submit", token=token, method="POST",
                         json=_anmeldung(name="AUTOTEST_Andersgeschrieben", telefon_mobil="+49 171 5556677"))
    assert code == 201, data

    a = _eingang_von(api_umsatz, "AUTOTEST_Andersgeschrieben")
    code, dub = api_umsatz.get("kartei", f"{EINGANG}?action=aufnahme/dubletten/{a['id']}")
    assert code == 200, dub
    treffer = [d for d in dub["items"] if d["id"] == besitzer_id]
    assert treffer and "Telefon" in treffer[0]["gruende"], dub

    code, res = api_umsatz.post_json("kartei", f"{EINGANG}?action=aufnahme/uebernehmen/{a['id']}",
                                     {"besitzer_id": besitzer_id, "wartezimmer": False})
    assert code == 200, res
    try:
        assert res["besitzer_id"] == besitzer_id
        assert res["wartezimmer_id"] is None
    finally:
        api_umsatz.delete("kartei", f"kartei-api.php?action=patient/delete/{res['patient_id']}")


def test_verwerfen_entfernt_eingabe(api_umsatz, tablet_token):
    token, _ = tablet_token
    _tablet("aufnahme-api.php?action=submit", token=token, method="POST", json=_anmeldung(name="AUTOTEST_Weg"))
    a = _eingang_von(api_umsatz, "AUTOTEST_Weg")
    code, _ = api_umsatz.delete("kartei", f"{EINGANG}?action=aufnahme/verwerfen/{a['id']}")
    assert code == 200
    code, liste = api_umsatz.get("kartei", f"{EINGANG}?action=aufnahme/list")
    assert all(x["id"] != a["id"] for x in liste["items"])


def test_geraet_mit_offenen_eingaben_kann_nicht_geloescht_werden(api_umsatz, tablet_token):
    token, geraet_id = tablet_token
    _tablet("aufnahme-api.php?action=submit", token=token, method="POST", json=_anmeldung(name="AUTOTEST_Offen"))
    code, data = api_umsatz.delete("kartei", f"{EINGANG}?action=geraet/delete/{geraet_id}")
    assert code == 422, data
