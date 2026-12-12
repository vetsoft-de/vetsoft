"""
Regressionstests fuer die Röntgen-Worklist
(vs/kartei/roe_worklist-api.php). Neben, nicht anstelle von
kartei/roe_worklist.php (klassisch bleibt unveraendert).

Neue Einträge entstehen nicht über diese API, sondern über den bestehenden
"In Röntgen-Worklist aufnehmen"-Weg (karteikarte-api.php, Modul
"roentgen", Aktion "worklist" - siehe test_roentgen_worklist.py). Hier wird
nur die Übersicht/Pflege getestet: Liste, Detail (inkl. Besitzer-/
Patientendaten), Memo bearbeiten, Löschen.
"""
from conftest import FIXTURE_PATIENT_ID, FIXTURE_BESITZER_ID, FIXTURE_BEHANDLUNG_OHNE_RECHNUNG


def _create_worklist_entry(api):
    code, roentgen = api.call(
        "kartei", "karteikarte-api.php?action=roentgen/create", "POST",
        data={
            "bezeichnung": "AUTOTEST-RoeWorklist26",
            "behandlung_id": str(FIXTURE_BEHANDLUNG_OHNE_RECHNUNG),
            "patient_id": str(FIXTURE_PATIENT_ID),
        },
    )
    assert code == 201, roentgen
    roentgen_id = roentgen["id"]

    code, data = api.call("kartei", f"karteikarte-api.php?action=roentgen/worklist/{roentgen_id}", "POST")
    assert code == 200, data
    return roentgen_id, data["roe_worklist_id"]


def test_list_und_get_liefern_besitzer_und_patientendaten(api):
    roentgen_id, worklist_id = _create_worklist_entry(api)
    try:
        code, liste = api.get("kartei", "roe_worklist-api.php?action=roe_worklist/list")
        assert code == 200, liste
        item = next(w for w in liste if w["id"] == worklist_id)
        assert item["bezeichnung"] == "AUTOTEST-RoeWorklist26"
        assert item["besitzer_name"]
        assert item["patient_name"]

        code, detail = api.get("kartei", f"roe_worklist-api.php?action=roe_worklist/get/{worklist_id}")
        assert code == 200, detail
        assert detail["besitzer_id"] == FIXTURE_BESITZER_ID
        assert detail["patient_id"] == FIXTURE_PATIENT_ID
        assert detail["behandlung_id"] == FIXTURE_BEHANDLUNG_OHNE_RECHNUNG
        assert detail["besitzer_name"]
        assert detail["patient_name"]
    finally:
        api.delete("kartei", f"roe_worklist-api.php?action=roe_worklist/delete/{worklist_id}")
        api.delete("kartei", f"karteikarte-api.php?action=roentgen/delete/{roentgen_id}")


def test_get_unbekannte_id_liefert_404(api):
    code, data = api.get("kartei", "roe_worklist-api.php?action=roe_worklist/get/999999999")
    assert code == 404, data


def test_memo_wird_gespeichert(api):
    roentgen_id, worklist_id = _create_worklist_entry(api)
    try:
        code, data = api.put_json(
            "kartei", f"roe_worklist-api.php?action=roe_worklist/update/{worklist_id}", {"memo": "AUTOTEST Memo"},
        )
        assert code == 200, data

        code, detail = api.get("kartei", f"roe_worklist-api.php?action=roe_worklist/get/{worklist_id}")
        assert detail["memo"] == "AUTOTEST Memo"
    finally:
        api.delete("kartei", f"roe_worklist-api.php?action=roe_worklist/delete/{worklist_id}")
        api.delete("kartei", f"karteikarte-api.php?action=roentgen/delete/{roentgen_id}")


def test_delete_entfernt_den_eintrag(api):
    roentgen_id, worklist_id = _create_worklist_entry(api)
    try:
        code, data = api.delete("kartei", f"roe_worklist-api.php?action=roe_worklist/delete/{worklist_id}")
        assert code == 200, data

        code, liste = api.get("kartei", "roe_worklist-api.php?action=roe_worklist/list")
        assert not any(w["id"] == worklist_id for w in liste)
    finally:
        api.delete("kartei", f"karteikarte-api.php?action=roentgen/delete/{roentgen_id}")
