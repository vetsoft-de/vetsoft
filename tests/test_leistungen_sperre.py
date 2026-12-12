"""
Regressionstests fuer die Positions-Sperre bei Leistungen
(vs/kartei/karteikarte-api.php, Modul "behposition").

Bildet die Bedingung aus der klassischen Karteikarte 1:1 nach
(show_behposition() in position_functions.php, Zeile ~150-164): sobald die
zugehoerige Behandlung eine Rechnung/Quittung hat ODER bereits gebuchte
Zahlungen (vs_bezahlt.gebucht='1') zu ihr vorliegen, duerfen Positionen
weder hinzugefuegt noch geaendert noch geloescht werden - der klassische Text
("Diese Behandlung ist Bestandteil einer Rechnung / Quittung...") wird 1:1
uebernommen.

Das ist die Luecke, die den Anstoss fuer den ganzen Testsatz gegeben hat: das
Original hat diese Pruefung ueberhaupt nur in der Positions-ANZEIGE
(show_behposition()), nicht mehr in a_karte_del_behposition selbst - beim
Nachbau war das Hinzufuegen (behposition/create) zunaechst komplett ungeprueft.
"""
from conftest import FIXTURE_PATIENT_ID, FIXTURE_BEHANDLUNG_MIT_RECHNUNG

# behandlung_id=2 (siehe demo-data.sql) hat sowohl rechnung_id=2 ALS AUCH
# eine bereits gebuchte Zahlung (vs_bezahlt.gebucht='1') - fuer eine wirklich
# isolierte "nur gebuchte Zahlung, keine Rechnung"-Testfixture muesste der
# Buchungszeitraum ueber tools/zahlung_abgabe.php global fuer ein Datum
# geschlossen werden (setzt gebucht='1' fuer ALLE vs_bezahlt-Zeilen in einem
# Datumsbereich) - das ist eine praxisweite Abrechnungs-Aktion und wird
# deshalb bewusst NICHT automatisiert aus einem Test heraus ausgeloest.
FIXTURE_BEHANDLUNG_MIT_GEBUCHTER_ZAHLUNG = 2

_POSITION_PAYLOAD = {
    "typ": "L", "bezeichnung": "AUTOTEST-Position", "rechbezeichnung": "",
    "menge": 1, "einzelpreis": 10, "mwst": 19, "epreis": 0,
}


def test_get_reports_positionen_gesperrt_when_rechnung_exists(api):
    code, data = api.get("kartei", f"karteikarte-api.php?action=behandlung/get/{FIXTURE_BEHANDLUNG_MIT_RECHNUNG}")
    assert code == 200
    assert data["positionen_gesperrt"] is True
    assert "Rechnung" in data["positionen_hinweis"]
    assert "zugefügt" in data["positionen_hinweis"]  # Hinzufuegen wird explizit genannt


def test_get_reports_positionen_gesperrt_when_gebuchte_zahlung_exists(api):
    code, data = api.get(
        "kartei", f"karteikarte-api.php?action=behandlung/get/{FIXTURE_BEHANDLUNG_MIT_GEBUCHTER_ZAHLUNG}"
    )
    assert code == 200
    assert data["positionen_gesperrt"] is True


def test_get_reports_positionen_nicht_gesperrt_when_clean(api, scratch_behandlung):
    # Frische Behandlung, siehe test_behandlung_delete_copy.py.
    beh_id = scratch_behandlung(FIXTURE_PATIENT_ID)
    code, data = api.get("kartei", f"karteikarte-api.php?action=behandlung/get/{beh_id}")
    assert code == 200
    assert data["positionen_gesperrt"] is False
    assert data["positionen_hinweis"] is None


def test_create_blocked_when_rechnung_exists(api):
    code, data = api.post_json("kartei", "karteikarte-api.php?action=behposition/create", {
        **_POSITION_PAYLOAD, "behandlung_id": FIXTURE_BEHANDLUNG_MIT_RECHNUNG, "patient_id": FIXTURE_PATIENT_ID,
    })
    assert code == 422
    assert "Bestandteil einer Rechnung" in data["error"]


def test_create_succeeds_when_clean(api, scratch_behandlung):
    beh_id = scratch_behandlung(FIXTURE_PATIENT_ID)
    code, data = api.post_json("kartei", "karteikarte-api.php?action=behposition/create", {
        **_POSITION_PAYLOAD, "behandlung_id": beh_id, "patient_id": FIXTURE_PATIENT_ID,
    })
    assert code == 201, data


def test_update_blocked_when_rechnung_exists(api):
    code, positions = api.get(
        "kartei", f"karteikarte-api.php?action=behposition/list&behandlung_id={FIXTURE_BEHANDLUNG_MIT_RECHNUNG}"
    )
    assert positions["items"], "Fixture-Behandlung sollte mindestens eine Position haben"
    position = positions["items"][0]

    code, data = api.put_json("kartei", f"karteikarte-api.php?action=behposition/update/{position['id']}", {
        **_POSITION_PAYLOAD, "_version": position["_version"],
    })
    assert code == 422
    assert "Bestandteil einer Rechnung" in data["error"]


def test_update_succeeds_when_clean(api, scratch_behandlung):
    beh_id = scratch_behandlung(FIXTURE_PATIENT_ID)
    code, pos = api.post_json("kartei", "karteikarte-api.php?action=behposition/create", {
        **_POSITION_PAYLOAD, "behandlung_id": beh_id, "patient_id": FIXTURE_PATIENT_ID,
    })
    code, current = api.get("kartei", f"karteikarte-api.php?action=behposition/get/{pos['id']}")

    code, data = api.put_json("kartei", f"karteikarte-api.php?action=behposition/update/{pos['id']}", {
        **_POSITION_PAYLOAD, "bezeichnung": "AUTOTEST-Geaendert", "_version": current["_version"],
    })
    assert code == 200, data


def test_delete_blocked_when_gebuchte_zahlung_exists_even_without_new_rechnung(api):
    """behandlung_id=2 hat zwar auch eine Rechnung, aber diese Pruefung soll
    unabhaengig ueber die gebuchte Zahlung greifen - siehe Kommentar oben zur
    Fixture-Einschraenkung."""
    code, positions = api.get(
        "kartei", f"karteikarte-api.php?action=behposition/list&behandlung_id={FIXTURE_BEHANDLUNG_MIT_GEBUCHTER_ZAHLUNG}"
    )
    assert positions["items"], "Fixture-Behandlung sollte mindestens eine Position haben"
    position_id = positions["items"][0]["id"]

    code, data = api.delete("kartei", f"karteikarte-api.php?action=behposition/delete/{position_id}")
    assert code == 422
    assert "Bestandteil einer Rechnung" in data["error"]
