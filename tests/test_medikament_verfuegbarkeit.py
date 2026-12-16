"""
Regressionstests fuer die Extras-Seite zur Verfuegbarkeit von
Medikamenten-Abgabeeinheiten.
"""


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

    code, liste = api.get(
        "tools",
        "medikament-verfuegbarkeit-api.php?action=medikament/list"
        "&q=AUTOTEST_Verfuegbarkeit&per_page=20&page=1",
    )
    assert code == 200, liste
    assert liste["per_page"] == 20
    assert liste["total"] >= 1
    assert isinstance(liste["ohne_bezeichnung_verfuegbar"], int)
    item = next((i for i in liste["items"] if i["id"] == med_id), None)
    assert item is not None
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
    item = next(i for i in liste["items"] if i["id"] == med_id)
    assert item["verfuegbar"] == "0"

    code, data = api.post_json(
        "tools",
        "medikament-verfuegbarkeit-api.php?action=medikament/save",
        {"items": [{"id": med_id, "verfuegbar": "1"}]},
    )
    assert code == 200, data
