"""
Regressionstests fuer die Extras-Seite zur Verfuegbarkeit von
Medikamenten-Abgabeeinheiten.
"""

import pytest


@pytest.fixture
def scratch_stamm(api):
    created = []

    def _create(module, **payload):
        code, data = api.post_json("stamm", f"zentral-api.php?action={module}/create", payload)
        assert code == 201, data
        created.append((module, data["id"]))
        return data["id"]

    yield _create

    for module, item_id in reversed(created):
        api.delete("stamm", f"zentral-api.php?action={module}/delete/{item_id}")


def test_verfuegbarkeit_liste_paginiert_und_speichert(api, scratch_stamm):
    med_typ_id = scratch_stamm(
        "med_typ",
        bezeichnung="AUTOTEST_VerfuegbarkeitPraeparat",
    )
    med_id = scratch_stamm(
        "medikament",
        bezeichnung="AUTOTEST_VerfuegbarkeitEinheit",
        med_typ_id=med_typ_id,
        verfuegbar="1",
    )
    med_id = int(med_id)

    code, liste = api.get(
        "tools",
        "medikament-verfuegbarkeit-api.php?action=medikament/list"
        "&q=AUTOTEST_Verfuegbarkeit&per_page=20&page=1",
    )
    assert code == 200, liste
    assert liste["per_page"] == 20
    assert liste["total"] >= 1
    assert isinstance(liste["ohne_bezeichnung_verfuegbar"], int)
    assert isinstance(liste["betroffene_benannte_verfuegbar"], int)
    item = next((i for i in liste["items"] if i["id"] == med_id), None)
    assert item is not None, (med_id, liste)
    assert item["praeparat"] == "AUTOTEST_VerfuegbarkeitPraeparat"
    assert item["verfuegbar"] == "1"
    assert all(
        i["bezeichnung"] is not None and i["bezeichnung"].strip()
        for i in liste["items"]
    )

    code, data = api.post_json(
        "tools",
        "medikament-verfuegbarkeit-api.php?action=medikament/save",
        {"items": [{"id": med_id, "verfuegbar": "0"}]},
    )
    assert code == 200, data
    assert data["updated"] == 1

    code, liste = api.get(
        "tools",
        "medikament-verfuegbarkeit-api.php?action=medikament/list"
        "&q=AUTOTEST_Verfuegbarkeit&per_page=20&page=1",
    )
    assert code == 200, liste
    item = next((i for i in liste["items"] if i["id"] == med_id), None)
    assert item is not None, (med_id, liste)
    assert item["verfuegbar"] == "0"

    code, data = api.post_json(
        "tools",
        "medikament-verfuegbarkeit-api.php?action=medikament/save",
        {"items": [{"id": med_id, "verfuegbar": "1"}]},
    )
    assert code == 200, data


def test_verfuegbarkeit_sperrt_benannte_medikamente_mit_bestand(api, scratch_stamm):
    med_typ_id = scratch_stamm(
        "med_typ",
        bezeichnung="AUTOTEST_VerfuegbarkeitStockTyp",
    )
    med_id = scratch_stamm(
        "medikament",
        bezeichnung="AUTOTEST_VerfuegbarkeitStockMed",
        med_typ_id=med_typ_id,
        verfuegbar="1",
    )
    med_id = int(med_id)

    code, zugang = api.post_json("tools", "lagerbestand-api.php?action=zugang/create", {
        "typ": "medikament",
        "item_id": med_id,
        "datum": "2026-12-17",
        "menge": 3,
        "lieferant": "",
        "memo": "AUTOTEST_Verfuegbarkeit",
    })
    assert code == 201, zugang

    code, liste = api.get(
        "tools",
        "medikament-verfuegbarkeit-api.php?action=medikament/list"
        "&q=AUTOTEST_VerfuegbarkeitStock&per_page=20&page=1",
    )
    assert code == 200, liste
    item = next(i for i in liste["items"] if i["id"] == med_id)
    assert item["bestand"] == 3
    assert item["ausbuchung_sperre"] is True
    assert "lagerbestand.php" in item["ausbuchung_url"]
    assert liste["betroffene_benannte_verfuegbar"] >= 1

    code, data = api.post_json(
        "tools",
        "medikament-verfuegbarkeit-api.php?action=medikament/save",
        {"items": [{"id": med_id, "verfuegbar": "0"}]},
    )
    assert code == 422, data
    assert data["blocked"][0]["id"] == med_id
    assert data["blocked"][0]["bestand"] == 3

    code, csv_data = api.get(
        "tools",
        "medikament-verfuegbarkeit-api.php?action=medikament/export",
    )
    assert code == 200
    assert "AUTOTEST_VerfuegbarkeitStockMed" in csv_data
    assert "lagerbestand.php" in csv_data

    code, deleted = api.delete(
        "tools",
        f"lagerbestand-api.php?action=zugang/delete/{zugang['id']}&typ=medikament",
    )
    assert code == 200, deleted


def test_verfuegbarkeit_setzt_medikamente_ohne_bezeichnung_automatisch_unverfuegbar(api, scratch_stamm):
    med_typ_id = scratch_stamm(
        "med_typ",
        bezeichnung="AUTOTEST_VerfuegbarkeitUnnamedTyp",
    )
    med_id = scratch_stamm(
        "medikament",
        bezeichnung="",
        med_typ_id=med_typ_id,
        verfuegbar="1",
    )

    code, data = api.post_json(
        "tools",
        "medikament-verfuegbarkeit-api.php?action=medikament/set-ohne-bezeichnung",
        {},
    )
    assert code == 200, data
    assert isinstance(data["updated"], int)

    code, liste = api.get(
        "tools",
        "medikament-verfuegbarkeit-api.php?action=medikament/list"
        "&q=AUTOTEST_VerfuegbarkeitUnnamed&per_page=20&page=1",
    )
    assert code == 200, liste
    assert liste["ohne_bezeichnung_verfuegbar"] == 0
