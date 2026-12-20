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


def test_kopie_ist_keine_neue_messung(api, scratch_besitzer, scratch_patient, scratch_behandlung):
    patient = scratch_patient(scratch_besitzer())
    alt = scratch_behandlung(patient, datum="2025-01-03", pat_gewicht=10)
    scratch_behandlung(patient, datum="2025-04-04", pat_gewicht=12)
    url = "karteikarte-api.php?action=behandlung/"
    code, kopie = api.call("kartei", url + f"copy/{alt}", "POST")
    assert code == 201, kopie
    try:
        aktuell, historie = _patient(api, patient)
        assert aktuell["gewicht"] == 12
        assert [m["gewicht"] for m in historie] == [10, 12]
    finally:
        api.delete("kartei", url + f"delete/{kopie['id']}")


def test_kopie_rollt_nach_positionsfehler_zurueck(api, scratch_besitzer, scratch_patient, scratch_behandlung):
    import psycopg2
    from psycopg2 import sql
    from test_impferinnerung import PG_HOST, PG_PORT, PG_DB, PG_USER, PG_PASSWORD

    patient = scratch_patient(scratch_besitzer())
    fall = scratch_behandlung(patient)
    for name in ("AUTOTEST_KopieErstePosition", "AUTOTEST_KopieFehlerposition"):
        code, result = api.post_json("kartei", "karteikarte-api.php?action=behposition/create", dict(
            patient_id=patient, behandlung_id=fall, typ="L", bezeichnung=name, menge=1, einzelpreis=1, mwst=19))
        assert code == 201, result

    db = psycopg2.connect(host=PG_HOST, port=PG_PORT, dbname=PG_DB, user=PG_USER, password=PG_PASSWORD)
    db.autocommit = True
    regel = sql.Identifier(f"autotest_kopie_{fall}")
    try:
        with db.cursor() as cur:
            cur.execute(sql.SQL("ALTER TABLE vs_behposition ADD CONSTRAINT {} "
                                "CHECK (patient_id <> %s OR behandlung_id = %s OR "
                                "bezeichnung <> 'AUTOTEST_KopieFehlerposition') NOT VALID").format(regel), (patient, fall))
            try:
                code, result = api.call("kartei", f"karteikarte-api.php?action=behandlung/copy/{fall}", "POST")
                assert code == 500 and "vollständig kopiert" in result["error"], result
                cur.execute("SELECT behandlung_id FROM vs_behandlung WHERE patient_id=%s", (patient,))
                assert cur.fetchall() == [(int(fall),)]
                cur.execute("SELECT behandlung_id FROM vs_behposition WHERE patient_id=%s", (patient,))
                assert cur.fetchall() == [(int(fall),), (int(fall),)]
            finally:
                cur.execute(sql.SQL("ALTER TABLE vs_behposition DROP CONSTRAINT {}").format(regel))
    finally:
        db.close()
