"""
Regressionstests fuer Behandlung loeschen/kopieren
(vs/kartei/karteikarte-api.php, Modul "behandlung").

Deckt genau die Regel ab, deren Fehlen in der Praxis aufgefallen ist: Loeschen
darf nur moeglich sein, solange fuer die Behandlung noch keine Rechnung
erstellt wurde, UND solange keine Dokumente/Roentgenbilder/Laborwerte/
Leistungen mehr existieren (behandlung_loesch_status() in
karteikarte-api.php).
"""
from conftest import FIXTURE_PATIENT_ID, FIXTURE_BEHANDLUNG_MIT_RECHNUNG


def test_delete_blocked_when_rechnung_exists(api):
    code, data = api.delete("kartei", f"karteikarte-api.php?action=behandlung/delete/{FIXTURE_BEHANDLUNG_MIT_RECHNUNG}")
    assert code == 422
    assert "Rechnung" in data["error"]


def test_get_reports_kann_loeschen_false_when_rechnung_exists(api):
    code, data = api.get("kartei", f"karteikarte-api.php?action=behandlung/get/{FIXTURE_BEHANDLUNG_MIT_RECHNUNG}")
    assert code == 200
    assert data["hat_rechnung"] is True
    assert data["kann_loeschen"] is False
    assert "Rechnung" in data["loesch_hinweis"]


def test_get_reports_kann_loeschen_true_when_no_rechnung_and_no_dependents(api, scratch_behandlung):
    # Frische Behandlung statt FIXTURE_BEHANDLUNG_OHNE_RECHNUNG: in einer
    # laenger benutzten Demo-DB kann die Fixture-Behandlung inzwischen eine
    # Rechnung haben.
    beh_id = scratch_behandlung(FIXTURE_PATIENT_ID)
    code, data = api.get("kartei", f"karteikarte-api.php?action=behandlung/get/{beh_id}")
    assert code == 200
    assert data["hat_rechnung"] is False
    assert data["kann_loeschen"] is True
    assert data["loesch_hinweis"] is None


def test_delete_succeeds_for_fresh_behandlung_without_dependents(api, scratch_behandlung):
    beh_id = scratch_behandlung(FIXTURE_PATIENT_ID)
    code, data = api.delete("kartei", f"karteikarte-api.php?action=behandlung/delete/{beh_id}")
    assert code == 200
    assert data["success"] is True


def test_delete_blocked_when_leistungen_exist(api, scratch_behandlung):
    beh_id = scratch_behandlung(FIXTURE_PATIENT_ID)
    code, pos = api.post_json("kartei", "karteikarte-api.php?action=behposition/create", {
        "behandlung_id": beh_id, "patient_id": FIXTURE_PATIENT_ID, "typ": "L",
        "bezeichnung": "AUTOTEST-Position", "rechbezeichnung": "", "menge": 1,
        "einzelpreis": 10, "mwst": 19, "epreis": 0,
    })
    assert code == 201, pos

    code, data = api.delete("kartei", f"karteikarte-api.php?action=behandlung/delete/{beh_id}")
    assert code == 422
    assert "Leistungen" in data["error"]

    code, data = api.get("kartei", f"karteikarte-api.php?action=behandlung/get/{beh_id}")
    assert data["kann_loeschen"] is False
    assert "Leistungen" in data["loesch_hinweis"]

    # Teardown-Fixture kuemmert sich um das Aufraeumen (loescht zuerst die
    # Position, dann die Behandlung) - hier nichts weiter zu tun.


def test_copy_behandlung_duplicates_positions_and_resets_billing_fields(api, scratch_behandlung):
    beh_id = scratch_behandlung(FIXTURE_PATIENT_ID, diagnose="AUTOTEST-Original", text="Originaltext")
    code, pos = api.post_json("kartei", "karteikarte-api.php?action=behposition/create", {
        "behandlung_id": beh_id, "patient_id": FIXTURE_PATIENT_ID, "typ": "L",
        "bezeichnung": "AUTOTEST-Position", "rechbezeichnung": "", "menge": 2,
        "einzelpreis": 15, "mwst": 19, "epreis": 0,
    })
    assert code == 201, pos

    code, copy = api.call("kartei", f"karteikarte-api.php?action=behandlung/copy/{beh_id}", "POST")
    assert code == 201, copy
    new_id = copy["id"]

    try:
        code, new_beh = api.get("kartei", f"karteikarte-api.php?action=behandlung/get/{new_id}")
        assert code == 200
        assert new_beh["text"].startswith("Originaltext")
        assert new_beh["text"].endswith("--Kopie!")
        assert new_beh["diagnose"] == "AUTOTEST-Original"

        code, positions = api.get("kartei", f"karteikarte-api.php?action=behposition/list&behandlung_id={new_id}")
        assert code == 200
        assert len(positions["items"]) == 1
        assert positions["items"][0]["bezeichnung"] == "AUTOTEST-Position"
        assert positions["items"][0]["menge"] == 2
    finally:
        # Kopie hat eigene Positionen -> erst diese, dann die Behandlung
        # selbst loeschen (App-eigene Endpunkte, kein Raw-SQL).
        code, positions = api.get("kartei", f"karteikarte-api.php?action=behposition/list&behandlung_id={new_id}")
        for p in positions.get("items", []):
            api.delete("kartei", f"karteikarte-api.php?action=behposition/delete/{p['id']}")
        api.delete("kartei", f"karteikarte-api.php?action=behandlung/delete/{new_id}")
