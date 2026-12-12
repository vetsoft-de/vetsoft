"""
Regressionstests fuer vs/kartei/kartei-api.php (Modul "patient").

Kein bestehendes Test-File fuer dieses Modul vorhanden - deckt hier gezielt
zwei am 2026-07-23 gefundene/behobene Punkte ab:
- patient/update schlug IMMER mit 409 fehl (row_version()-Spaltenliste dort
  wich von patient/get ab - echter, unabhaengig vom Patienten-Umschalter
  gefundener Bug).
- patient/get liefert jetzt zusaetzlich die Geschwister-Patientenliste
  (fuer den Patienten-Umschalter in karteikarte.php).
"""


def test_update_mit_korrektem_version_gelingt(api, scratch_besitzer, scratch_patient):
    besitzer_id = scratch_besitzer()
    patient_id = scratch_patient(besitzer_id, name="AUTOTEST_UpdateTier")

    code, data = api.get("kartei", f"kartei-api.php?action=patient/get/{patient_id}")
    assert code == 200, data
    item = data["item"]

    item["name"] = "AUTOTEST_UpdateTier_geaendert"
    code, data = api.put_json("kartei", f"kartei-api.php?action=patient/update/{patient_id}", item)
    assert code == 200, data

    code, data2 = api.get("kartei", f"kartei-api.php?action=patient/get/{patient_id}")
    assert data2["item"]["name"] == "AUTOTEST_UpdateTier_geaendert"


def test_update_mit_veraltetem_version_wird_abgelehnt(api, scratch_besitzer, scratch_patient):
    besitzer_id = scratch_besitzer()
    patient_id = scratch_patient(besitzer_id, name="AUTOTEST_ConflictTier")

    code, data = api.get("kartei", f"kartei-api.php?action=patient/get/{patient_id}")
    item = data["item"]
    item["name"] = "AUTOTEST_ConflictTier_A"
    api.put_json("kartei", f"kartei-api.php?action=patient/update/{patient_id}", item)

    # Zweiter Versuch mit derselben (jetzt veralteten) _version.
    item["name"] = "AUTOTEST_ConflictTier_B"
    code, data = api.put_json("kartei", f"kartei-api.php?action=patient/update/{patient_id}", item)
    assert code == 409, data


def test_update_mit_leerem_ident_generiert_es_aus_dem_namen(api, scratch_besitzer, scratch_patient):
    """Kundenmeldung 2026-08-25: Patient "Lasha" hatte ein komplett leeres
    IDENT, ein Geschwistertier eines mit IDENT ohne Namensteil ("_31518").
    Ursache: IDENT wurde nur beim Anlegen generiert, beim Speichern eines
    leeren IDENT-Felds wurde es dauerhaft leer geschrieben statt wie beim
    Anlegen aus dem Namen nachgezogen zu werden."""
    besitzer_id = scratch_besitzer()
    patient_id = scratch_patient(besitzer_id, name="AUTOTEST_IdentTier")

    code, data = api.get("kartei", f"kartei-api.php?action=patient/get/{patient_id}")
    assert code == 200, data
    item = data["item"]
    assert item["pat_ident"] == f"AUTOTEST_IDENTTIER_{patient_id}"

    item["pat_ident"] = ""
    code, data = api.put_json("kartei", f"kartei-api.php?action=patient/update/{patient_id}", item)
    assert code == 200, data

    code, data = api.get("kartei", f"kartei-api.php?action=patient/get/{patient_id}")
    assert data["item"]["pat_ident"] == f"AUTOTEST_IDENTTIER_{patient_id}"


def test_get_liefert_geschwister_patientenliste(api, scratch_besitzer, scratch_patient):
    besitzer_id = scratch_besitzer()
    patient_id_1 = scratch_patient(besitzer_id, name="AUTOTEST_Geschwister1")
    patient_id_2 = scratch_patient(besitzer_id, name="AUTOTEST_Geschwister2")

    code, data = api.get("kartei", f"kartei-api.php?action=patient/get/{patient_id_1}")
    assert code == 200, data
    ids = [p["id"] for p in data["patients"]]
    assert patient_id_1 in ids
    assert patient_id_2 in ids
    assert all("tot" in p for p in data["patients"])
