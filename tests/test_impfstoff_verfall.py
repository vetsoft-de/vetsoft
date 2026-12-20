"""
Regressionstests fuer die Warnung vor abgelaufenen Impfstoff-Chargen
(vs/vs_lib/impfstoff_verfall_lib.php): Startseiten-Liste
(lagerbestand-api.php?action=verfall) und Hinweis in der
Schnellerfassungs-Vorschau der Karteikarte (behposition/all-preview).

Das Buchen selbst (all-confirm) wird hier bewusst nicht getestet:
insert_impfung() legt zusaetzlich einen vs_patimpfung-Eintrag an, fuer den
es keinen Loesch-Endpunkt gibt - der Test wuerde Reste in der Demo-DB
hinterlassen. Die Buchung nutzt dieselbe impfstoff_verfall_hinweis() wie
die Vorschau.
"""
from datetime import date, timedelta

import pytest


@pytest.fixture
def autotest_impfung(api):
    def _create(verfalldatum, charge="AUTOTEST_VF"):
        code, imp = api.post_json("stamm", "zentral-api.php?action=impfung/create", {
            "bezeichnung": "AUTOTEST_Verfall", "epreis": 0,
            "charge": charge, "verfalldatum": verfalldatum,
        })
        assert code == 201, imp
        created.append(int(imp["id"]))
        return int(imp["id"])

    created = []
    zugaenge = []
    _create.zugaenge = zugaenge
    yield _create
    for zid in zugaenge:
        api.delete("tools", f"lagerbestand-api.php?action=zugang/delete/{zid}&typ=impfung")
    for iid in created:
        api.delete("stamm", f"zentral-api.php?action=impfung/delete/{iid}")


def _in_gebrauch_nehmen(api, factory, impfung_id):
    # Ein Zugang von heute macht den Impfstoff "in Gebrauch"; charge_aendern=0,
    # damit Charge/Verfalldatum am Katalogeintrag unveraendert bleiben.
    code, data = api.post_json("tools", "lagerbestand-api.php?action=zugang/create", {
        "typ": "impfung", "item_id": impfung_id, "datum": date.today().isoformat(),
        "menge": 1, "preis": 0, "charge_aendern": "0", "memo": "AUTOTEST",
    })
    assert code == 201, data
    factory.zugaenge.append(data["id"])


def _verfall_ids(api):
    code, liste = api.get("tools", "lagerbestand-api.php?action=verfall")
    assert code == 200, liste
    return {v["impfung_id"]: v for v in liste}


def test_abgelaufener_impfstoff_in_gebrauch_erscheint_auf_startseite(api, autotest_impfung):
    gestern = (date.today() - timedelta(days=1)).isoformat()
    impfung_id = autotest_impfung(gestern)

    # Ohne Zugang/Buchung = Altbestand -> nicht melden
    assert impfung_id not in _verfall_ids(api)

    _in_gebrauch_nehmen(api, autotest_impfung, impfung_id)
    eintrag = _verfall_ids(api).get(impfung_id)
    assert eintrag is not None
    assert eintrag["abgelaufen"] is True
    assert eintrag["rest_tage"] == -1
    assert eintrag["charge"] == "AUTOTEST_VF"
    assert eintrag["verfalldatum"] == gestern  # ISO, unabhaengig vom DateStyle der DB


def test_lange_haltbarer_impfstoff_wird_nicht_gemeldet(api, autotest_impfung):
    impfung_id = autotest_impfung((date.today() + timedelta(days=365)).isoformat())
    _in_gebrauch_nehmen(api, autotest_impfung, impfung_id)
    assert impfung_id not in _verfall_ids(api)


def test_bald_ablaufender_impfstoff_wird_gemeldet(api, autotest_impfung):
    impfung_id = autotest_impfung((date.today() + timedelta(days=10)).isoformat())
    _in_gebrauch_nehmen(api, autotest_impfung, impfung_id)
    eintrag = _verfall_ids(api).get(impfung_id)
    assert eintrag is not None
    assert eintrag["abgelaufen"] is False
    assert eintrag["rest_tage"] == 10


def test_vorschau_warnt_bei_abgelaufener_charge(api, autotest_impfung):
    impfung_id = autotest_impfung((date.today() - timedelta(days=3)).isoformat())
    code, preview = api.get("kartei", f"karteikarte-api.php?action=behposition/all-preview&typ=I&id={impfung_id}&menge=1")
    assert code == 200, preview
    assert "abgelaufen" in preview["warnhinweis"]
    assert "AUTOTEST_VF" in preview["warnhinweis"]
    assert preview["lager_link"] == f"../tools/lagerbestand.php?typ=impfung&item_id={impfung_id}"


def test_vorschau_zeigt_bei_gueltiger_charge_nur_die_charge(api, autotest_impfung):
    impfung_id = autotest_impfung((date.today() + timedelta(days=365)).isoformat())
    code, preview = api.get("kartei", f"karteikarte-api.php?action=behposition/all-preview&typ=I&id={impfung_id}&menge=1")
    assert code == 200, preview
    assert preview["warnhinweis"] == "Aktuelle Charge: AUTOTEST_VF"


def test_verfall_ausbuchen_speichert_charge_und_verfalldatum(api, autotest_impfung):
    gestern = (date.today() - timedelta(days=1)).isoformat()
    impfung_id = autotest_impfung(gestern)
    _in_gebrauch_nehmen(api, autotest_impfung, impfung_id)
    hinweis = _verfall_ids(api)[impfung_id]
    code, buchung = api.post_json("tools", "lagerbestand-api.php?action=ausbuchung/create", {
        "typ": "impfung", "item_id": impfung_id, "menge": 1, "grund": "verfallen",
        "charge": hinweis["charge"], "verfalldatum": hinweis["verfalldatum"],
    })
    assert code == 201, buchung
    try:
        assert buchung["datum"] == date.today().isoformat()
        assert buchung["bestand_nachher"] == 0
        code, protokoll = api.get("tools", f"lagerbestand-api.php?action=ausbuchung/list&typ=impfung&item_id={impfung_id}")
        assert code == 200, protokoll
        assert protokoll[0]["charge"] == hinweis["charge"]
        assert protokoll[0]["verfalldatum"]  # DB-DateStyle unabhängig vom Formular
    finally:
        code, data = api.post_json("tools", f"lagerbestand-api.php?action=ausbuchung/rueckgaengig/{buchung['id']}", {})
        assert code == 201, data
