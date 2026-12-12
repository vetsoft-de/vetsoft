"""
Regressionstests fuer die Seite Standardbehandlungen
(vs/stamm/standardbehandlung-api.php). Eigene Seite statt Teil des
generischen Stammdaten-Frameworks (siehe test_stamm_module.py), weil eine
Standardbehandlung eine Kopf/Positionen-Struktur (vs_standard 1:n vs_stapos)
ist, analog zu Lieferant/Bestellung.

Fuer die Positionen-Tests wird ein bekannter, stabiler Katalog-Eintrag aus
der Demo-DB verwendet (vs_medikament.kurz='panas', "Pan-Ophtal AS" - siehe
auch die Kurz-Werte in tests/test_impferinnerung.py fuer denselben Ansatz),
statt eigene Katalog-Stammdaten anzulegen (vs_leistung/vs_medikament haben
hier keinen eigenen App-Schreibendpunkt, der fuer diesen Test extra
aufgebaut werden muesste).
"""
import pytest

FIXTURE_MEDIKAMENT_KURZ = "panas"  # "Pan-Ophtal AS", verfuegbar='1'


@pytest.fixture
def scratch_standard(api):
    created_ids = []

    def _create(**overrides):
        payload = {"bezeichnung": "AUTOTEST_Standard"}
        payload.update(overrides)
        code, data = api.post_json("stamm", "standardbehandlung-api.php?action=standard/create", payload)
        assert code == 201, data
        created_ids.append(data["id"])
        return data["id"]

    yield _create

    for sid in created_ids:
        # Positionen zuerst entfernen (Loesch-Sperre auf dem Kopf).
        code, data = api.get("stamm", f"standardbehandlung-api.php?action=standard/get/{sid}")
        if code == 200:
            for p in data["positionen"]:
                api.delete("stamm", f"standardbehandlung-api.php?action=stapos/delete/{p['id']}")
        api.delete("stamm", f"standardbehandlung-api.php?action=standard/delete/{sid}")


def test_create_list_get(api, scratch_standard):
    standard_id = scratch_standard(bezeichnung="AUTOTEST_ListTest", kurz="ATLT", faktor_typ="o")

    code, liste = api.get("stamm", "standardbehandlung-api.php?action=standard/list")
    assert code == 200
    assert any(s["id"] == standard_id for s in liste)

    code, data = api.get("stamm", f"standardbehandlung-api.php?action=standard/get/{standard_id}")
    assert code == 200
    assert data["item"]["bezeichnung"] == "AUTOTEST_ListTest"
    assert data["item"]["faktor_typ"] == "o"
    assert data["positionen"] == []


def test_update_mit_optimistic_concurrency(api, scratch_standard):
    standard_id = scratch_standard()
    code, data = api.get("stamm", f"standardbehandlung-api.php?action=standard/get/{standard_id}")
    version = data["item"]["_version"]
    payload = dict(data["item"])
    payload["bezeichnung"] = "AUTOTEST_Umbenannt"

    code, result = api.put_json("stamm", f"standardbehandlung-api.php?action=standard/update/{standard_id}", payload)
    assert code == 200, result

    code, data2 = api.get("stamm", f"standardbehandlung-api.php?action=standard/get/{standard_id}")
    assert data2["item"]["bezeichnung"] == "AUTOTEST_Umbenannt"

    code, result = api.put_json("stamm", f"standardbehandlung-api.php?action=standard/update/{standard_id}", payload)
    assert code == 409


def test_fehlende_bezeichnung_wird_abgelehnt(api):
    code, data = api.post_json("stamm", "standardbehandlung-api.php?action=standard/create", {"kurz": "OhneBez"})
    assert code == 422, data


def test_delete_ohne_positionen_moeglich(api, scratch_standard):
    standard_id = scratch_standard()
    code, data = api.delete("stamm", f"standardbehandlung-api.php?action=standard/delete/{standard_id}")
    assert code == 200, data

    code, data = api.get("stamm", f"standardbehandlung-api.php?action=standard/get/{standard_id}")
    assert code == 404


def test_katalog_search_liefert_treffer(api):
    code, data = api.get("stamm", "standardbehandlung-api.php?action=katalog/search&kategorie=medikament&q=Pan-Ophtal")
    assert code == 200, data
    assert any("Pan-Ophtal" in item["bezeichnung"] for item in data)


def test_katalog_search_unbekannte_kategorie_wird_abgelehnt(api):
    code, data = api.get("stamm", "standardbehandlung-api.php?action=katalog/search&kategorie=unbekannt&q=x")
    assert code == 400, data


def test_stapos_create_und_delete_sperre(api, scratch_standard):
    standard_id = scratch_standard()
    code, treffer = api.get("stamm", "standardbehandlung-api.php?action=katalog/search&kategorie=medikament&q=Pan-Ophtal")
    item_id = treffer[0]["id"]

    code, pos = api.post_json("stamm", "standardbehandlung-api.php?action=stapos/create", {
        "standard_id": standard_id, "kategorie": "medikament", "item_id": item_id, "menge": 3,
    })
    assert code == 201, pos
    assert pos["typ"] == "M"
    assert pos["menge"] == 3

    code, data = api.get("stamm", f"standardbehandlung-api.php?action=standard/get/{standard_id}")
    assert len(data["positionen"]) == 1

    # Kopf kann jetzt nicht geloescht werden.
    code, result = api.delete("stamm", f"standardbehandlung-api.php?action=standard/delete/{standard_id}")
    assert code == 422, result
    assert "Position" in result["error"]

    # Position entfernen -> Kopf-Loeschung im Fixture-Teardown funktioniert wieder.
    code, result = api.delete("stamm", f"standardbehandlung-api.php?action=stapos/delete/{pos['id']}")
    assert code == 200, result

    code, data2 = api.get("stamm", f"standardbehandlung-api.php?action=standard/get/{standard_id}")
    assert data2["positionen"] == []


def test_kurz_search_liefert_treffer_mit_typ_und_menge(api):
    # Praefix-Suche (nicht exakt) - Grundlage der AJAX-Vorschlagsliste mit
    # Tastaturauswahl im Frontend (kurz_search).
    code, data = api.get("stamm", f"standardbehandlung-api.php?action=stapos/kurz_search&q=M2{FIXTURE_MEDIKAMENT_KURZ[:4]}")
    assert code == 200, data
    assert data["typ"] == "M"
    assert data["kategorie"] == "medikament"
    assert data["menge"] == 2
    assert any(t["kurz"] == FIXTURE_MEDIKAMENT_KURZ for t in data["treffer"])


def test_kurz_search_mit_unbekanntem_typ_liefert_keine_treffer(api):
    # Waehrend der Eingabe gibt es keinen 422 (stoerender Fehler-Toast bei
    # jedem Tastendruck) - nur eine leere Trefferliste.
    code, data = api.get("stamm", "standardbehandlung-api.php?action=stapos/kurz_search&q=Xfoobar")
    assert code == 200, data
    assert data["typ"] is None
    assert data["treffer"] == []


def test_kurz_search_ohne_praefix_liefert_keine_treffer(api):
    code, data = api.get("stamm", "standardbehandlung-api.php?action=stapos/kurz_search&q=M")
    assert code == 200, data
    assert data["treffer"] == []


def test_kurz_search_treffer_kann_ueber_stapos_create_uebernommen_werden(api, scratch_standard):
    # Simuliert die Frontend-Auswahl per Enter: erst kurz_search, dann den
    # markierten Treffer ganz normal per stapos/create anlegen.
    standard_id = scratch_standard()
    code, such = api.get("stamm", f"standardbehandlung-api.php?action=stapos/kurz_search&q=M2{FIXTURE_MEDIKAMENT_KURZ[:4]}")
    treffer = such["treffer"][0]

    code, pos = api.post_json("stamm", "standardbehandlung-api.php?action=stapos/create", {
        "standard_id": standard_id, "kategorie": such["kategorie"],
        "item_id": treffer["item_id"], "menge": such["menge"], "tp": treffer["tp"],
    })
    assert code == 201, pos
    assert pos["typ"] == "M"
    assert pos["menge"] == 2


def test_stapos_create_mit_unbekanntem_artikel_wird_abgelehnt(api, scratch_standard):
    standard_id = scratch_standard()
    code, data = api.post_json("stamm", "standardbehandlung-api.php?action=stapos/create", {
        "standard_id": standard_id, "kategorie": "medikament", "item_id": 99999999,
    })
    assert code == 422, data
