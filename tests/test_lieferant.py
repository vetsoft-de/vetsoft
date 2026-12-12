"""
Regressionstests fuer die Seite Lieferanten
(vs/stamm/lieferant-api.php). Eigene Seite statt Teil des generischen
Stammdaten-Frameworks (siehe test_stamm_module.py), weil Lieferanten eine
Loesch-Sperre bei verknuepften Datensaetzen sowie eine "verwendet"-Anzeige
brauchen, die das generische Framework nicht abbildet.
"""
import pytest


@pytest.fixture
def scratch_lieferant(api):
    created_ids = []

    def _create(**overrides):
        payload = {"name": "AUTOTEST_Lieferant"}
        payload.update(overrides)
        code, data = api.post_json("stamm", "lieferant-api.php?action=lieferant/create", payload)
        assert code == 201, data
        created_ids.append(data["id"])
        return data["id"]

    yield _create

    for lid in created_ids:
        api.delete("stamm", f"lieferant-api.php?action=lieferant/delete/{lid}")


def test_create_list_get(api, scratch_lieferant):
    lieferant_id = scratch_lieferant(name="AUTOTEST_ListTest", ort="Teststadt")

    code, liste = api.get("stamm", "lieferant-api.php?action=lieferant/list")
    assert code == 200
    assert any(l["id"] == lieferant_id for l in liste)

    code, data = api.get("stamm", f"lieferant-api.php?action=lieferant/get/{lieferant_id}")
    assert code == 200
    assert data["item"]["name"] == "AUTOTEST_ListTest"
    assert data["item"]["ort"] == "Teststadt"
    assert "verwendet" in data
    # Frisch angelegter Lieferant hat keine verknuepften Datensaetze.
    for key in ("futter", "med_typ", "waren", "fremdleistung", "verbrauchsmaterial", "medikament", "impfung"):
        assert data["verwendet"][key]["count"] == 0


def test_update_mit_optimistic_concurrency(api, scratch_lieferant):
    lieferant_id = scratch_lieferant()
    code, data = api.get("stamm", f"lieferant-api.php?action=lieferant/get/{lieferant_id}")
    version = data["item"]["_version"]

    code, result = api.put_json("stamm", f"lieferant-api.php?action=lieferant/update/{lieferant_id}", {
        "name": "AUTOTEST_Umbenannt", "_version": version,
    })
    assert code == 200, result

    code, data2 = api.get("stamm", f"lieferant-api.php?action=lieferant/get/{lieferant_id}")
    assert data2["item"]["name"] == "AUTOTEST_Umbenannt"

    # Veraltete _version wird abgelehnt.
    code, result = api.put_json("stamm", f"lieferant-api.php?action=lieferant/update/{lieferant_id}", {
        "name": "AUTOTEST_Nochmal", "_version": version,
    })
    assert code == 409


def test_fehlender_name_wird_abgelehnt(api):
    code, data = api.post_json("stamm", "lieferant-api.php?action=lieferant/create", {"ort": "Ohne Name"})
    assert code == 422, data


def test_delete_ohne_verknuepfte_datensaetze_moeglich(api, scratch_lieferant):
    lieferant_id = scratch_lieferant()
    code, data = api.delete("stamm", f"lieferant-api.php?action=lieferant/delete/{lieferant_id}")
    assert code == 200, data

    code, data = api.get("stamm", f"lieferant-api.php?action=lieferant/get/{lieferant_id}")
    assert code == 404


def test_delete_mit_verknuepftem_futter_wird_abgelehnt(api, scratch_lieferant):
    # Nutzt einen bestehenden Fixture-Lieferanten aus der Demo-DB, der
    # nachweislich verknuepfte Datensaetze hat (id=1 "Selectavet", siehe
    # test_zeigt_verknuepfte_medikamente_ueber_med_typ) - kein eigener
    # AUTOTEST_-Lieferant, weil das Anlegen einer echten FK-Verknuepfung
    # (vs_futter.lieferant_id) eine App-eigene Schreibmoeglichkeit fuer
    # Futter braucht, die hier nicht extra aufgebaut werden soll.
    code, data = api.get("stamm", "lieferant-api.php?action=lieferant/get/1")
    assert code == 200
    assert data["verwendet"]["futter"]["count"] > 0, "Fixture-Annahme verletzt: Lieferant 1 sollte verknuepftes Futter haben"

    code, result = api.delete("stamm", "lieferant-api.php?action=lieferant/delete/1")
    assert code == 422, result
    assert "Futter" in result["error"]


def test_zeigt_verknuepfte_medikamente_ueber_med_typ(api):
    # vs_medikament hat keine eigene lieferant_id-Spalte, sondern haengt
    # indirekt ueber vs_med_typ.lieferant_id (siehe lieferant-api.php
    # ::lieferant_verwendet_medikamente() - Regressionsfall: eine fruehere
    # Fassung hatte hier faelschlich eine direkte lieferant_id-Spalte an
    # vs_medikament angenommen und crashte mit "Spalte lieferant_id
    # existiert nicht").
    code, data = api.get("stamm", "lieferant-api.php?action=lieferant/get/1")
    assert code == 200
    assert data["verwendet"]["medikament"]["count"] > 0
    assert data["verwendet"]["medikament"]["module"] == "medikament"
