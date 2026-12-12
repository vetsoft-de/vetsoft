"""
Regressionstests fuer Storno (vs/rechnung/rechnung-api.php, Modul
"rechnung", Aktion "storno") - Phase 3 des Rechnung-Plans.

Storno deckt inzwischen ZWEI Faelle ab (siehe rechnung_storno_status()):
- "einfach": noch keine einzige Zahlung erfasst (unabhaengig davon, ob die
  Rechnung noch offen ist) - ersetzt das abgeschaffte Loeschen 1:1 (das
  Original kannte dieselbe Bedingung: kann_loeschen = !hatZahlung). Kein
  TSE-Beleg, keine Stornorechnung noetig.
- "gegenbuchung": genau EINE vorherige Vollzahlung - echte Stornorechnung
  mit TSE-Gegenbuchung. Ab vs_config.tse_stichtag auch mehrere
  Teilzahlungen (TSE Phase 3, Befund T6, siehe test_tse_phase3.py).

Wie test_rechnung_bezahlung.py rufen die "gegenbuchung"-Tests tatsaechlich
die Fiskaly-TSE-**Sandbox** auf (beabsichtigt, siehe dort) und nutzen
rechnung_zahlung_cleanup (siehe conftest.py), damit die normalen
scratch_*-Fixtures trotz Zahlung/Storno wieder sauber aufraeumen koennen.

Scope-Einschraenkung gegenueber der Klassik im "gegenbuchung"-Fall: Storno
ist nur bei genau EINER vorherigen Vollzahlung moeglich, nicht bei
Teilzahlungshistorie (die Klassik erlaubt das nominell, bucht die
Gegenbuchung dabei aber fachlich unsauber immer pauschal als
gv_typ='Umsatz').
"""
import os

import pytest

def _rechnung_mit_behandlung(api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung,
                              rechnung_zahlung_cleanup, einzelpreis=10):
    besitzer_id = scratch_besitzer(name="AUTOTEST_StornoBes")
    rechnung_zahlung_cleanup(besitzer_id)
    patient_id = scratch_patient(besitzer_id)
    beh_id = scratch_behandlung(patient_id)
    code, pos = api.post_json("kartei", "karteikarte-api.php?action=behposition/create", {
        "typ": "L", "bezeichnung": "AUTOTEST-Position", "rechbezeichnung": "",
        "menge": 1, "einzelpreis": einzelpreis, "mwst": 19, "epreis": 0,
        "behandlung_id": beh_id, "patient_id": patient_id,
    })
    assert code == 201, pos
    rid = scratch_rechnung(besitzer_id)
    code, data = api.post_json("rechnung", f"rechnung-api.php?action=position/add/{beh_id}&rechnung_id={rid}", {})
    assert code == 200, data
    return rid, beh_id, patient_id, besitzer_id


def test_kann_stornieren_einfach_ohne_jede_zahlung(api, scratch_besitzer, scratch_rechnung):
    """Ohne jede Zahlung ist Storno immer "einfach" moeglich (siehe
    rechnung_storno_status()) - unabhaengig davon, ob die Rechnung noch
    offen ist. Das ist die exakte 1:1-Fortsetzung der alten
    kann_loeschen-Regel (!hatZahlung), nur unter neuem Namen."""
    besitzer_id = scratch_besitzer(name="AUTOTEST_StornoBesLeer")
    rid = scratch_rechnung(besitzer_id)

    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    assert rechnung["offen"] == 0  # keine Positionen -> brutto/offen = 0
    assert rechnung["kann_stornieren"] is True
    assert rechnung["storno_typ"] == "einfach"
    assert rechnung["storno_hinweis"] is None


def test_kann_stornieren_false_wenn_teilzahlung_noch_offen(
        api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup):
    """Sobald mindestens eine (Teil-)Zahlung erfasst ist, greift der
    "gegenbuchung"-Zweig - und der blockiert, solange die Rechnung noch
    nicht vollstaendig bezahlt ist."""
    if _tse_stichtag_aktiv():
        pytest.skip("Ab TSE-Stichtag erlaubt - siehe test_tse_phase3.py::test_storno_teilbezahlter_offener_rechnung_erstattet_und_hebt_forderung_auf")
    rid, beh_id, patient_id, besitzer_id = _rechnung_mit_behandlung(
        api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup,
        einzelpreis=20)
    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    offen = rechnung["offen"]
    code, data = api.post_json("rechnung", f"rechnung-api.php?action=bezahlung/create&rechnung_id={rid}", {
        "datum": "2026-01-01", "betrag": round(offen / 2, 2), "typ": "B",
    })
    assert code == 200, data

    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    assert code == 200
    assert rechnung["offen"] > 0
    assert rechnung["kann_stornieren"] is False
    assert "bezahlt" in rechnung["storno_hinweis"]


def test_storno_einfach_ohne_zahlung_gibt_behandlung_frei(
        api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup):
    """Ersetzt das abgeschaffte rechnung/delete: eine Rechnung mit
    zugeordneter (aber unbezahlter) Behandlung laesst sich "einfach"
    stornieren - keine TSE-Buchung, keine Stornorechnung, aber
    vs_behandlung.rechnung_id wird (wie beim frueheren Loeschen, siehe
    Kommentar bei "storno" in rechnung-api.php) kaskadierend
    zurueckgesetzt."""
    besitzer_id = scratch_besitzer(name="AUTOTEST_StornoEinfachBes")
    rechnung_zahlung_cleanup(besitzer_id)
    patient_id = scratch_patient(besitzer_id)
    beh_id = scratch_behandlung(patient_id)
    code, pos = api.post_json("kartei", "karteikarte-api.php?action=behposition/create", {
        "typ": "L", "bezeichnung": "AUTOTEST-Position", "rechbezeichnung": "",
        "menge": 1, "einzelpreis": 15, "mwst": 19, "epreis": 0,
        "behandlung_id": beh_id, "patient_id": patient_id,
    })
    assert code == 201, pos
    rid = scratch_rechnung(besitzer_id)
    code, data = api.post_json("rechnung", f"rechnung-api.php?action=position/add/{beh_id}&rechnung_id={rid}", {})
    assert code == 200, data

    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    assert rechnung["offen"] > 0
    assert rechnung["kann_stornieren"] is True
    assert rechnung["storno_typ"] == "einfach"

    code, data = api.post_json("rechnung", f"rechnung-api.php?action=rechnung/storno/{rid}", {})
    assert code == 200, data
    assert data["einfach"] is True
    assert "storno_rechnung_id" not in data

    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    assert rechnung["storno_aktiv"] is True
    assert rechnung["kann_stornieren"] is False
    assert "bereits storniert" in rechnung["storno_hinweis"]

    # Keine Stornorechnung angelegt - weiterhin genau eine Rechnung fuer
    # diesen Besitzer.
    code, liste = api.get("rechnung", f"rechnung-api.php?action=rechnung/list&filter=alle&besitzer_id={besitzer_id}")
    assert code == 200
    assert len(liste) == 1

    # Die Behandlung ist wieder frei (kaskadierendes Zuruecksetzen) - siehe
    # karteikarte-api.php: rechnung_id wird nur als int>0 oder null
    # zurueckgegeben, nie als 0.
    code, beh = api.get("kartei", f"karteikarte-api.php?action=behandlung/get/{beh_id}")
    assert code == 200
    assert beh["rechnung_id"] is None


def test_storno_erzeugt_gegenbuchung_und_oeffnet_behandlung_wieder(
        api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup):
    rid, beh_id, patient_id, besitzer_id = _rechnung_mit_behandlung(
        api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup)

    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    offen = rechnung["offen"]
    code, data = api.post_json("rechnung", f"rechnung-api.php?action=bezahlung/create&rechnung_id={rid}", {
        "datum": "2026-01-01", "betrag": offen, "typ": "B",
    })
    assert code == 200, data

    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    assert rechnung["kann_stornieren"] is True

    code, data = api.post_json("rechnung", f"rechnung-api.php?action=rechnung/storno/{rid}", {})
    assert code == 200, data
    assert data["storno_rechnungnummer"].endswith("S")
    assert data["tse_fehler"] is None, data
    storno_rid = data["storno_rechnung_id"]

    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    assert rechnung["storno_aktiv"] is True
    assert rechnung["kann_stornieren"] is False
    assert "storniert" in rechnung["storno_hinweis"]

    # Die Behandlung ist durch die Gegenbuchung wieder offen.
    code, beh = api.get("kartei", f"karteikarte-api.php?action=behandlung/get/{beh_id}")
    assert beh["offen"] == offen

    # Die Stornorechnung selbst hat eine TSE-Gegenbuchung erhalten.
    code, zahlungen = api.get("rechnung", f"rechnung-api.php?action=bezahlung/list&rechnung_id={storno_rid}")
    assert code == 200
    assert len(zahlungen) == 1
    assert zahlungen[0]["betrag"] == -offen
    assert zahlungen[0]["transaction_id"], "TSE-Gegenbuchung haette angelegt werden sollen"

    # Taucht im storno-Filter der Liste auf.
    code, liste = api.get("rechnung", f"rechnung-api.php?action=rechnung/list&filter=storno&besitzer_id={besitzer_id}")
    assert code == 200
    assert any(r["id"] == rid for r in liste)


def test_zweites_storno_wird_abgelehnt(
        api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup):
    rid, beh_id, patient_id, besitzer_id = _rechnung_mit_behandlung(
        api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup)
    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    code, data = api.post_json("rechnung", f"rechnung-api.php?action=bezahlung/create&rechnung_id={rid}", {
        "datum": "2026-01-01", "betrag": rechnung["offen"], "typ": "B",
    })
    assert code == 200, data

    code, data = api.post_json("rechnung", f"rechnung-api.php?action=rechnung/storno/{rid}", {})
    assert code == 200, data

    code, data = api.post_json("rechnung", f"rechnung-api.php?action=rechnung/storno/{rid}", {})
    assert code == 422
    assert "bereits storniert" in data["error"]


def _tse_stichtag_aktiv():
    """Ab vs_config.tse_stichtag ist Storno bei Teilzahlungen erlaubt (TSE
    Phase 3, Befund T6) - getestet in test_tse_phase3.py."""
    import datetime
    import psycopg2
    conn = psycopg2.connect(host=os.environ.get("VETSOFT_TEST_PG_HOST", "localhost"),
                            port=os.environ.get("VETSOFT_TEST_PG_PORT", "5432"),
                            dbname=os.environ.get("VETSOFT_TEST_PG_DB", "vetsoft"),
                            user=os.environ.get("VETSOFT_TEST_PG_USER", "postgres"),
                            password=os.environ.get("VETSOFT_TEST_PG_PASSWORD", "postgres"))
    try:
        cur = conn.cursor()
        cur.execute("SELECT var_value FROM vs_config WHERE var_name = 'tse_stichtag'")
        row = cur.fetchone()
    finally:
        conn.close()
    tag = (row[0] or "").strip() if row else ""
    return bool(tag) and tag <= datetime.date.today().isoformat()


def test_storno_bei_teilzahlungen_wird_abgelehnt(
        api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup):
    if _tse_stichtag_aktiv():
        pytest.skip("Ab TSE-Stichtag erlaubt - siehe test_tse_phase3.py::test_storno_mehrerer_teilzahlungen_spiegelt_jeden_beleg")
    rid, beh_id, patient_id, besitzer_id = _rechnung_mit_behandlung(
        api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup,
        einzelpreis=20)
    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    offen = rechnung["offen"]
    halb = round(offen / 2, 2)

    code, data = api.post_json("rechnung", f"rechnung-api.php?action=bezahlung/create&rechnung_id={rid}", {
        "datum": "2026-01-01", "betrag": halb, "typ": "B",
    })
    assert code == 200, data
    code, data = api.post_json("rechnung", f"rechnung-api.php?action=bezahlung/create&rechnung_id={rid}", {
        "datum": "2026-01-02", "betrag": round(offen - halb, 2), "typ": "B",
    })
    assert code == 200, data

    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    assert rechnung["offen"] == 0
    assert rechnung["kann_stornieren"] is False
    assert "Teilzahlungen" in rechnung["storno_hinweis"]

    code, data = api.post_json("rechnung", f"rechnung-api.php?action=rechnung/storno/{rid}", {})
    assert code == 422
