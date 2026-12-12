"""
Regressionstests fuer die Aufgabenverwaltung
(vs/tools/todo-api.php).

vs_todo hat keinen Besitzerbezug - Testdaten werden ueber "AUTOTEST_" in der
Bezeichnung gekennzeichnet und ueber den App-eigenen delete-Endpunkt wieder
entfernt (kein Raw-SQL), wie tests/test_wartezimmer.py.
"""
import pytest


@pytest.fixture
def scratch_todo(api):
    created_ids = []

    def _create(**overrides):
        payload = {"bezeichnung": "AUTOTEST_Aufgabe", "ziel": "2026-08-01", "prioritaet": 2, "ort": "Praxis"}
        payload.update(overrides)
        code, data = api.post_json("tools", "todo-api.php?action=todo/create", payload)
        assert code == 201, data
        created_ids.append(data["id"])
        return data["id"]

    yield _create

    for tid in created_ids:
        api.delete("tools", f"todo-api.php?action=todo/delete/{tid}")


def test_create_ist_zunaechst_nicht_erledigt(api, scratch_todo):
    # Regressionsfall: die DB-Session laeuft mit "set datestyle to german"
    # (erledigt_am kommt als "DD.MM.YYYY" zurueck) - ein Vergleich des
    # Sentinel-Datums ('2100-12-31') gegen den rohen Rueckgabewert erkennt
    # das faelschlich nie als "nicht erledigt". Siehe Kopfkommentar in
    # todo-api.php.
    todo_id = scratch_todo()
    code, item = api.get("tools", f"todo-api.php?action=todo/get/{todo_id}")
    assert code == 200
    assert item["erledigt"] is False
    assert item["erledigt_am"] is None
    assert "Aufgabe wurde erstellt" in item["verlauf"]


def test_dashboard_widget_zeigt_offene_aufgabe(api, scratch_todo):
    # Das Start-Dashboard (home/start.php) holt die Aufgaben ueber
    # todo/list und zeigt die mit erledigt == false - dieser Test
    # verifiziert, dass eine ueber die REST-API angelegte offene Aufgabe
    # dort so ankommt.
    todo_id = scratch_todo(bezeichnung="AUTOTEST_DashboardTest")
    code, data = api.get("tools", "todo-api.php?action=todo/list")
    assert code == 200
    items = data if isinstance(data, list) else data.get("items", [])
    treffer = [t for t in items if str(t["id"]) == str(todo_id)]
    assert treffer, "neue Aufgabe fehlt in todo/list"
    assert treffer[0]["bezeichnung"] == "AUTOTEST_DashboardTest"
    assert not treffer[0]["erledigt"]


def test_erledigt_markieren_setzt_datum_und_kuerzel(api, scratch_todo):
    todo_id = scratch_todo()
    code, item = api.get("tools", f"todo-api.php?action=todo/get/{todo_id}")

    code, data = api.post_json("tools", f"todo-api.php?action=todo/update/{todo_id}", {
        "bezeichnung": item["bezeichnung"], "ziel": item["ziel"], "prioritaet": item["prioritaet"],
        "ort": item["ort"], "erledigt": True, "_version": item["_version"],
    })
    assert code == 200, data

    code, item2 = api.get("tools", f"todo-api.php?action=todo/get/{todo_id}")
    assert item2["erledigt"] is True
    assert item2["erledigt_am"] is not None
    assert item2["erledigt_durch"]
    assert "hat die Aufgabe erledigt" in item2["verlauf"]


def test_erledigt_ist_einbahnstrasse(api, scratch_todo):
    todo_id = scratch_todo()
    code, item = api.get("tools", f"todo-api.php?action=todo/get/{todo_id}")
    api.post_json("tools", f"todo-api.php?action=todo/update/{todo_id}", {
        "bezeichnung": item["bezeichnung"], "ziel": item["ziel"], "prioritaet": item["prioritaet"],
        "ort": item["ort"], "erledigt": True, "_version": item["_version"],
    })
    code, erledigt_item = api.get("tools", f"todo-api.php?action=todo/get/{todo_id}")
    erledigt_am_vorher = erledigt_item["erledigt_am"]

    # "erledigt": false auf einer bereits erledigten Aufgabe darf sie NICHT
    # zurueckstellen (wie im Original).
    code, data = api.post_json("tools", f"todo-api.php?action=todo/update/{todo_id}", {
        "bezeichnung": erledigt_item["bezeichnung"], "ziel": erledigt_item["ziel"], "prioritaet": 1,
        "ort": erledigt_item["ort"], "erledigt": False, "_version": erledigt_item["_version"],
    })
    assert code == 200, data

    code, final_item = api.get("tools", f"todo-api.php?action=todo/get/{todo_id}")
    assert final_item["erledigt"] is True
    assert final_item["erledigt_am"] == erledigt_am_vorher
    assert final_item["prioritaet"] == 1  # andere Felder wurden trotzdem uebernommen


def test_zusatz_wird_an_verlauf_angehaengt(api, scratch_todo):
    todo_id = scratch_todo()
    code, item = api.get("tools", f"todo-api.php?action=todo/get/{todo_id}")

    code, data = api.post_json("tools", f"todo-api.php?action=todo/update/{todo_id}", {
        "bezeichnung": item["bezeichnung"], "ziel": item["ziel"], "prioritaet": item["prioritaet"],
        "ort": item["ort"], "zusatz": "AUTOTEST_Zusatztext", "_version": item["_version"],
    })
    assert code == 200, data

    code, item2 = api.get("tools", f"todo-api.php?action=todo/get/{todo_id}")
    assert "AUTOTEST_Zusatztext" in item2["verlauf"]


def test_veraltete_version_wird_abgelehnt(api, scratch_todo):
    todo_id = scratch_todo()
    code, data = api.post_json("tools", f"todo-api.php?action=todo/update/{todo_id}", {
        "bezeichnung": "x", "ziel": "2026-08-01", "prioritaet": 1, "ort": "Praxis", "_version": "veraltet",
    })
    assert code == 409


def test_delete_entfernt_aufgabe(api, scratch_todo):
    todo_id = scratch_todo()
    code, _ = api.delete("tools", f"todo-api.php?action=todo/delete/{todo_id}")
    assert code == 200

    code, _ = api.get("tools", f"todo-api.php?action=todo/get/{todo_id}")
    assert code == 404


def test_fehlende_bezeichnung_wird_abgelehnt(api):
    code, data = api.post_json("tools", "todo-api.php?action=todo/create", {"ziel": "2026-08-01"})
    assert code == 422
