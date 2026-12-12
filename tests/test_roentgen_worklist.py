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
from conftest import BASE_URL, FIXTURE_PATIENT_ID, FIXTURE_BEHANDLUNG_OHNE_RECHNUNG


def test_worklist_action_creates_roe_worklist_entry(api, http_session):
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

        # Aufraeumen ueber die App-eigene Loeschfunktion der klassischen
        # Worklist-Verwaltung (kein Raw-SQL) - siehe roe_worklist.php a_del_roe_wl.
        http_session.post(f"{BASE_URL}/kartei/roe_worklist.php", data={
            "action": "a_del_roe_wl", "roe_worklist_id": data["roe_worklist_id"],
        })
    finally:
        api.delete("kartei", f"karteikarte-api.php?action=roentgen/delete/{roentgen_id}")
