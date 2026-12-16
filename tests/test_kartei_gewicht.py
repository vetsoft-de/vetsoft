def _patient(api, patient_id):
    code, data = api.get("kartei", f"kartei-api.php?action=patient/get/{patient_id}")
    assert code == 200, data
    return data["item"], data.get("gewichtshistorie", [])


def test_gewichtshistorie_und_neuberechnung_bei_behandlung_aendern_und_loeschen(
    api, scratch_besitzer, scratch_patient, scratch_behandlung,
):
    besitzer_id = scratch_besitzer()
    patient_id = scratch_patient(besitzer_id, name="AUTOTEST_Gewicht")
    aeltere = scratch_behandlung(patient_id, datum="2026-01-01", pat_gewicht=4.2)
    mittlere = scratch_behandlung(patient_id, datum="2026-02-01", pat_gewicht=5.0)
    neueste = scratch_behandlung(patient_id, datum="2026-03-01", pat_gewicht=6.0)
    ohne_gewicht = scratch_behandlung(patient_id, datum="2026-04-01", pat_gewicht=0)

    patient, historie = _patient(api, patient_id)
    assert patient["gewicht"] == 6.0
    assert [eintrag["gewicht"] for eintrag in historie] == [4.2, 5.0, 6.0]

    patient["gewicht"] = 99
    code, data = api.put_json(
        "kartei", f"kartei-api.php?action=patient/update/{patient_id}", patient,
    )
    assert code == 200, data
    patient, _ = _patient(api, patient_id)
    assert patient["gewicht"] == 6.0

    code, behandlung = api.get("kartei", f"karteikarte-api.php?action=behandlung/get/{neueste}")
    assert code == 200, behandlung
    behandlung["pat_gewicht"] = 0
    code, data = api.put_json(
        "kartei", f"karteikarte-api.php?action=behandlung/update/{neueste}", behandlung,
    )
    assert code == 200, data

    patient, _ = _patient(api, patient_id)
    assert patient["gewicht"] == 5.0

    code, behandlung = api.get("kartei", f"karteikarte-api.php?action=behandlung/get/{mittlere}")
    assert code == 200, behandlung
    behandlung["datum"] = "2025-12-01"
    code, data = api.put_json(
        "kartei", f"karteikarte-api.php?action=behandlung/update/{mittlere}", behandlung,
    )
    assert code == 200, data
    patient, _ = _patient(api, patient_id)
    assert patient["gewicht"] == 4.2

    code, data = api.delete("kartei", f"karteikarte-api.php?action=behandlung/delete/{aeltere}")
    assert code == 200, data
    patient, _ = _patient(api, patient_id)
    assert patient["gewicht"] == 5.0

    code, data = api.delete("kartei", f"karteikarte-api.php?action=behandlung/delete/{mittlere}")
    assert code == 200, data
    patient, _ = _patient(api, patient_id)
    assert patient["gewicht"] == 5.0

    code, data = api.delete("kartei", f"karteikarte-api.php?action=behandlung/delete/{neueste}")
    assert code == 200, data
    patient, _ = _patient(api, patient_id)
    assert patient["gewicht"] == 5.0

    # Ein Eintrag ohne Gewicht veraendert den Stammwert ebenfalls nicht.
    code, data = api.delete("kartei", f"karteikarte-api.php?action=behandlung/delete/{ohne_gewicht}")
    assert code == 200, data
    patient, historie = _patient(api, patient_id)
    assert patient["gewicht"] == 5.0
    assert historie == []
