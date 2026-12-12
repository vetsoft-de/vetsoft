"""
Regressionstests fuer die Positionszuordnung einer Rechnung
(vs/rechnung/rechnung-api.php, Modul "position") - Phase 1 des
Rechnung-Plans.

Bildet rechnung_position()/a_add_position/a_del_position/a_add_all_positions/
a_del_all_positions aus rechnung.php nach: setzt/loescht
vs_behandlung.rechnung_id und haengt denselben Protokolltext an. Das ist
genau das Signal, das die bereits bestehende Karteikarte-Sperre
(behandlung_hat_rechnung()/behposition_sperr_status() in
karteikarte-api.php, siehe test_leistungen_sperre.py) auswertet -
deshalb hier zusaetzlich ein Cross-Modul-Test, der beide Seiten gemeinsam
prueft.

Fixture-Reihenfolge wichtig fuer den Teardown: scratch_rechnung wird NACH
scratch_behandlung angefordert, damit beim Aufraeumen zuerst die Rechnung
geloescht wird (setzt rechnung_id kaskadierend zurueck, siehe
rechnung-api.php-Kommentar zu Phase 1b) und die Behandlung danach
ungehindert geloescht werden kann - unabhaengig davon, ob der Test selbst die
Position schon wieder entfernt hat.
"""
from conftest import FIXTURE_BESITZER_ID, FIXTURE_PATIENT_ID


def _behandlung_mit_leistung(scratch_behandlung, api, patient_id=FIXTURE_PATIENT_ID):
    """Legt eine Behandlung MIT einer Leistung an, damit offen > 0 ist -
    ohne Leistung waere die Behandlung fuer die Positionszuordnung nicht
    relevant (die "offene Behandlungen"-Liste filtert auf offen > 0, wie im
    Original rechnung_position())."""
    beh_id = scratch_behandlung(patient_id)
    code, pos = api.post_json("kartei", "karteikarte-api.php?action=behposition/create", {
        "typ": "L", "bezeichnung": "AUTOTEST-Position", "rechbezeichnung": "",
        "menge": 1, "einzelpreis": 10, "mwst": 19, "epreis": 0,
        "behandlung_id": beh_id, "patient_id": patient_id,
    })
    assert code == 201, pos
    return beh_id


def test_add_position_setzt_rechnung_id_und_sperrt_leistungen(api, scratch_behandlung, scratch_rechnung):
    beh_id = _behandlung_mit_leistung(scratch_behandlung, api)
    rid = scratch_rechnung(FIXTURE_BESITZER_ID)

    code, data = api.post_json("rechnung", f"rechnung-api.php?action=position/add/{beh_id}&rechnung_id={rid}", {})
    assert code == 200, data

    code, beh = api.get("kartei", f"karteikarte-api.php?action=behandlung/get/{beh_id}")
    assert beh["positionen_gesperrt"] is True

    code, positionen = api.get("rechnung", f"rechnung-api.php?action=position/list&rechnung_id={rid}")
    assert code == 200
    assert any(b["id"] == beh_id for b in positionen["zugewiesen"])
    assert not any(b["id"] == beh_id for b in positionen["offen"])


def test_remove_position_setzt_rechnung_id_zurueck(api, scratch_behandlung, scratch_rechnung):
    beh_id = _behandlung_mit_leistung(scratch_behandlung, api)
    rid = scratch_rechnung(FIXTURE_BESITZER_ID)
    code, data = api.post_json("rechnung", f"rechnung-api.php?action=position/add/{beh_id}&rechnung_id={rid}", {})
    assert code == 200, data

    code, data = api.post_json("rechnung", f"rechnung-api.php?action=position/remove/{beh_id}&rechnung_id={rid}", {})
    assert code == 200, data

    code, beh = api.get("kartei", f"karteikarte-api.php?action=behandlung/get/{beh_id}")
    assert beh["positionen_gesperrt"] is False

    code, positionen = api.get("rechnung", f"rechnung-api.php?action=position/list&rechnung_id={rid}")
    assert not any(b["id"] == beh_id for b in positionen["zugewiesen"])
    assert any(b["id"] == beh_id for b in positionen["offen"])


def test_add_all_und_remove_all(api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung):
    besitzer_id = scratch_besitzer()
    patient_id = scratch_patient(besitzer_id)
    beh1 = _behandlung_mit_leistung(scratch_behandlung, api, patient_id)
    beh2 = _behandlung_mit_leistung(scratch_behandlung, api, patient_id)
    rid = scratch_rechnung(besitzer_id)

    code, data = api.post_json("rechnung", f"rechnung-api.php?action=position/add_all&rechnung_id={rid}", {})
    assert code == 200, data

    code, positionen = api.get("rechnung", f"rechnung-api.php?action=position/list&rechnung_id={rid}")
    zugewiesen_ids = {b["id"] for b in positionen["zugewiesen"]}
    assert {beh1, beh2} <= zugewiesen_ids

    code, data = api.post_json("rechnung", f"rechnung-api.php?action=position/remove_all&rechnung_id={rid}", {})
    assert code == 200, data

    code, positionen = api.get("rechnung", f"rechnung-api.php?action=position/list&rechnung_id={rid}")
    zugewiesen_ids = {b["id"] for b in positionen["zugewiesen"]}
    assert beh1 not in zugewiesen_ids
    assert beh2 not in zugewiesen_ids


def test_position_list_fuer_unbekannte_rechnung_liefert_404(api):
    code, data = api.get("rechnung", "rechnung-api.php?action=position/list&rechnung_id=999999999")
    assert code == 404
