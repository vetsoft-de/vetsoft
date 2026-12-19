"""
Regressionstest fuer die Roentgen-Worklist-Anbindung
(vs/kartei/karteikarte-api.php, Modul "roentgen", Aktion "worklist").

Deckt nur den Teil ab, der ohne aktivierte "digital"-Konfiguration (in dieser
Testumgebung nicht gesetzt) tatsaechlich pruefbar ist: dass ein
vs_roe_worklist-Eintrag angelegt wird. Die GDT-Dateierzeugung (gdt_functions.php)
wird bewusst nicht getestet, da sie ausserhalb der App in ein Verzeichnis
schreibt, das in dieser Umgebung nicht existiert (siehe Kommentar in
karteikarte-api.php).
"""
import pytest

from conftest import FIXTURE_PATIENT_ID, FIXTURE_BEHANDLUNG_OHNE_RECHNUNG


def test_worklist_action_creates_roe_worklist_entry(api):
    code, roentgen = api.call(
        "kartei", "karteikarte-api.php?action=roentgen/create", "POST",
        data={
            "bezeichnung": "AUTOTEST-Roentgen",
            "behandlung_id": str(FIXTURE_BEHANDLUNG_OHNE_RECHNUNG),
            "patient_id": str(FIXTURE_PATIENT_ID),
        },
    )
    assert code == 201, roentgen
    roentgen_id = roentgen["id"]

    try:
        code, data = api.call("kartei", f"karteikarte-api.php?action=roentgen/worklist/{roentgen_id}", "POST")
        assert code == 200
        assert data["success"] is True
        assert data["roe_worklist_id"] > 0

        code, result = api.delete("kartei", f"roe_worklist-api.php?action=roe_worklist/delete/{data['roe_worklist_id']}")
        assert code == 200 and result["success"], result
    finally:
        api.delete("kartei", f"karteikarte-api.php?action=roentgen/delete/{roentgen_id}")


@pytest.mark.parametrize("pfad,erlaubt", [
    ("/tmp/Röntgen Test (1)/Fall_01.dcm", True),
    ("/tmp/DentVet/001.DCM", True),
    ("relativ.dcm", False),
    ("/tmp/../anderer/fall.dcm", False),
    ('/tmp/a.dcm" -l "b.dcm', False),
    ("/tmp/fall.dcm $dicom:get b.dcm", False),
])
def test_weasis_pfad_aus_memo(api, pfad, erlaubt):
    basis = "karteikarte-api.php?action=roentgen/"
    code, bild = api.call("kartei", basis + "create", "POST", data={
        "bezeichnung": "AUTOTEST_Weasis", "memo": f"Bild\r\nDICOM: {pfad}\r\nEnde",
        "behandlung_id": FIXTURE_BEHANDLUNG_OHNE_RECHNUNG, "patient_id": FIXTURE_PATIENT_ID,
    })
    assert code == 201, bild
    try:
        code, detail = api.get("kartei", basis + f"get/{bild['id']}")
        assert code == 200, detail
        assert detail["dicom_pfad"] == (pfad if erlaubt else None)
    finally:
        api.delete("kartei", basis + f"delete/{bild['id']}")
