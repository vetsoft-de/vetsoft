"""
Regressionstests fuer den Rechnung-Kern (vs/rechnung/rechnung-api.php,
Modul "rechnung") - Phase 1 des Rechnung-Plans.

Deckt ab: Anlegen (inkl. automatischer Zahlfrist +14 Tage und fortlaufender,
kollisionsfreier Rechnungsnummer-Vergabe), Lesen, Aendern mit
Optimistic-Concurrency (_version). Ein eigenes "Loeschen" gibt es nicht mehr
(auf Nutzerwunsch abgeschafft - GoBD-Risiko einer Luecke in der fortlaufenden
Rechnungsnummer); die neue, gleichwertige Ersatzfunktion ("einfaches" Storno
ohne jede Zahlung) wird in test_rechnung_storno.py getestet, zusammen mit dem
Storno-Zweig fuer bereits bezahlte Rechnungen (siehe rechnung_storno_status()
in rechnung-api.php).
"""
import re

from conftest import FIXTURE_BESITZER_ID


def _nummer_suffix(rechnungnummer):
    """Extrahiert den laufenden Zaehler (sr_nr_offset + int_rn) am Ende der
    Rechnungsnummer, um zwei Rechnungsnummern der Groesse nach vergleichen zu
    koennen - NICHT die erste Zahl in der Nummer, die z.B. bei einem Praefix
    wie "RE-2026-..." bereits eine Jahreszahl enthalten kann."""
    m = re.search(r"(\d+)\D*$", rechnungnummer)
    assert m, f"Keine Zahl in Rechnungsnummer gefunden: {rechnungnummer}"
    return int(m.group(1))


def test_create_rechnung_minimal_payload(api, scratch_rechnung):
    rid = scratch_rechnung(FIXTURE_BESITZER_ID)
    code, data = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    assert code == 200, data
    assert data["besitzer_id"] == FIXTURE_BESITZER_ID
    assert data["rechnungnummer"] != ""
    assert data["ausgabeart"] == "d"
    assert data["storno_aktiv"] is False
    assert data["brutto"] == 0
    assert data["offen"] == 0
    assert data["kann_stornieren"] is True
    assert data["storno_typ"] == "einfach"
    assert data["positionen_gesperrt"] is False


def test_create_ohne_besitzer_id_schlaegt_fehl(api):
    code, data = api.post_json("rechnung", "rechnung-api.php?action=rechnung/create", {
        "rechnungdatum": "2026-01-01", "ausgabeart": "d",
    })
    assert code == 422
    assert "besitzer_id" in data["error"]


def test_zahlfrist_defaults_to_rechnungdatum_plus_14_tage(api, scratch_rechnung):
    rid = scratch_rechnung(FIXTURE_BESITZER_ID, rechnungdatum="2026-03-01", zahlfrist=None)
    code, data = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    assert code == 200
    assert data["zahlfrist"] == "2026-03-15"


def test_rechnungnummer_ist_fortlaufend_bei_schnellem_doppel_anlegen(api, scratch_rechnung):
    rid1 = scratch_rechnung(FIXTURE_BESITZER_ID)
    rid2 = scratch_rechnung(FIXTURE_BESITZER_ID)
    code, data1 = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid1}")
    code, data2 = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid2}")
    assert data1["rechnungnummer"] != data2["rechnungnummer"]
    assert _nummer_suffix(data2["rechnungnummer"]) > _nummer_suffix(data1["rechnungnummer"])


def test_update_rechnung_mit_korrekter_version(api, scratch_rechnung):
    rid = scratch_rechnung(FIXTURE_BESITZER_ID)
    code, current = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")

    payload = {k: current[k] for k in (
        "rechnungdatum", "ausgabedatum", "ausgabeart", "zahlfrist", "memo", "zusatztext",
        "mahnung_1_datum", "mahnung_1_gebuehr", "mahnung_2_datum", "mahnung_2_gebuehr",
        "mahnung_3_datum", "mahnung_3_gebuehr",
    )}
    payload["memo"] = "AUTOTEST-Geaendert"
    payload["_version"] = current["_version"]

    code, data = api.put_json("rechnung", f"rechnung-api.php?action=rechnung/update/{rid}", payload)
    assert code == 200, data

    code, updated = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    assert updated["memo"] == "AUTOTEST-Geaendert"


def test_update_rechnung_mit_veralteter_version_schlaegt_fehl(api, scratch_rechnung):
    rid = scratch_rechnung(FIXTURE_BESITZER_ID)
    code, current = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")

    payload = {k: current[k] for k in (
        "rechnungdatum", "ausgabedatum", "ausgabeart", "zahlfrist", "memo", "zusatztext",
        "mahnung_1_datum", "mahnung_1_gebuehr", "mahnung_2_datum", "mahnung_2_gebuehr",
        "mahnung_3_datum", "mahnung_3_gebuehr",
    )}
    payload["_version"] = "veraltete-version"

    code, data = api.put_json("rechnung", f"rechnung-api.php?action=rechnung/update/{rid}", payload)
    assert code == 409


def test_rechnungszeitraum(api, scratch_besitzer, scratch_rechnung):
    bid = scratch_besitzer()
    rid = scratch_rechnung(bid, rechnungdatum="2026-01-03")
    url = f"rechnung-api.php?action=rechnung/list&besitzer_id={bid}&seite=1"
    for grenzen, erwartet in [
        ("von=2026-01-03&bis=2026-01-03", [rid]),
        ("von=2026-01-04", []),
        ("bis=2026-01-02", []),
    ]:
        code, rows = api.get("rechnung", f"{url}&{grenzen}")
        assert code == 200, rows
        assert [r["id"] for r in rows] == erwartet
    for grenzen in ["von=2026-02-30", "von=2026-01-04&bis=2026-01-03"]:
        code, _ = api.get("rechnung", f"{url}&{grenzen}")
        assert code == 400
