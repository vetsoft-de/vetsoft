"""
Regressionstests fuer den Abrechnung-Tab (vs/rechnung/rechnung-api.php,
Modul "bezahlung") - Phase 2 des Rechnung-Plans.

Diese Tests rufen tatsaechlich die Fiskaly-TSE-**Sandbox** auf (siehe Schritt
0 im Plan, vs_config.tse_id/client_id zeigen auf eine echte, aber
ausschliesslich zum Testen gedachte Fiskaly-Sandbox-Umgebung) - das ist
beabsichtigt, keine Mock/Stub-Verletzung des No-Raw-SQL-Prinzips. Netzwerk-
Flakiness gegenueber der Sandbox ist ein akzeptiertes Risiko dieser Tests.

Aufraeumen: rechnung_zahlung_cleanup (siehe conftest.py) muss NACH den
scratch_*-Fixtures in der Testsignatur stehen, damit sie zuerst (LIFO)
abgebaut wird - sie entfernt Zahlungs-/TSE-Spuren ueber einen serverseitig
hart an AUTOTEST_ gebundenen Test-only-Endpunkt, bevor die normalen
scratch_rechnung/scratch_behandlung/scratch_besitzer-Teardowns greifen
(die sonst an der bewusst unveraenderten, strengen kann_loeschen-Regel
scheitern wuerden, siehe "Review-Punkt" im Plan).
"""
def _behandlung_mit_leistung(scratch_behandlung, api, patient_id, einzelpreis=10):
    beh_id = scratch_behandlung(patient_id)
    code, pos = api.post_json("kartei", "karteikarte-api.php?action=behposition/create", {
        "typ": "L", "bezeichnung": "AUTOTEST-Position", "rechbezeichnung": "",
        "menge": 1, "einzelpreis": einzelpreis, "mwst": 19, "epreis": 0,
        "behandlung_id": beh_id, "patient_id": patient_id,
    })
    assert code == 201, pos
    return beh_id


def _rechnung_mit_behandlung(api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung,
                              rechnung_zahlung_cleanup, einzelpreis=10):
    besitzer_id = scratch_besitzer(name="AUTOTEST_BezBes")
    rechnung_zahlung_cleanup(besitzer_id)
    patient_id = scratch_patient(besitzer_id)
    beh_id = _behandlung_mit_leistung(scratch_behandlung, api, patient_id, einzelpreis)
    rid = scratch_rechnung(besitzer_id)
    code, data = api.post_json("rechnung", f"rechnung-api.php?action=position/add/{beh_id}&rechnung_id={rid}", {})
    assert code == 200, data
    return rid, beh_id, patient_id, besitzer_id


def test_vollzahlung_nullt_offen_und_erzeugt_tse_transaktion(
        api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup):
    rid, beh_id, patient_id, besitzer_id = _rechnung_mit_behandlung(
        api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup)

    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    offen = rechnung["offen"]
    assert offen > 0

    code, data = api.post_json("rechnung", f"rechnung-api.php?action=bezahlung/create&rechnung_id={rid}", {
        "datum": "2026-01-01", "betrag": offen, "typ": "B", "bez_bemerkung": "AUTOTEST-Vollzahlung",
    })
    assert code == 200, data
    assert data["tse_fehler"] is None, data

    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    assert rechnung["offen"] == 0

    code, zahlungen = api.get("rechnung", f"rechnung-api.php?action=bezahlung/list&rechnung_id={rid}")
    assert code == 200
    assert len(zahlungen) == 1
    assert zahlungen[0]["betrag"] == offen
    assert zahlungen[0]["gebucht"] is True
    assert zahlungen[0]["transaction_id"], "TSE-Transaktion haette angelegt werden sollen"


def test_ueberzahlung_wird_abgelehnt(
        api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup):
    rid, beh_id, patient_id, besitzer_id = _rechnung_mit_behandlung(
        api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup)
    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    offen = rechnung["offen"]

    code, data = api.post_json("rechnung", f"rechnung-api.php?action=bezahlung/create&rechnung_id={rid}", {
        "datum": "2026-01-01", "betrag": offen + 5, "typ": "B",
    })
    assert code == 422
    assert "offene Betrag" in data["error"]


def test_teilzahlung_ueber_mehrere_behandlungen_verteilt(
        api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup):
    besitzer_id = scratch_besitzer(name="AUTOTEST_BezBesTeil")
    rechnung_zahlung_cleanup(besitzer_id)
    patient_id = scratch_patient(besitzer_id)
    beh1 = _behandlung_mit_leistung(scratch_behandlung, api, patient_id)  # offen = 11.90
    beh2 = _behandlung_mit_leistung(scratch_behandlung, api, patient_id)  # offen = 11.90
    rid = scratch_rechnung(besitzer_id)
    for beh_id in (beh1, beh2):
        code, data = api.post_json("rechnung", f"rechnung-api.php?action=position/add/{beh_id}&rechnung_id={rid}", {})
        assert code == 200, data

    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    assert rechnung["offen"] == 23.80

    # Teilzahlung: deckt beh1 komplett (11.90) plus die Haelfte von beh2 (5.00) ab.
    code, data = api.post_json("rechnung", f"rechnung-api.php?action=bezahlung/create&rechnung_id={rid}", {
        "datum": "2026-01-01", "betrag": 16.90, "typ": "B", "bez_bemerkung": "AUTOTEST-Teilzahlung",
    })
    assert code == 200, data

    code, beh1_data = api.get("kartei", f"karteikarte-api.php?action=behandlung/get/{beh1}")
    code, beh2_data = api.get("kartei", f"karteikarte-api.php?action=behandlung/get/{beh2}")
    assert beh1_data["offen"] == 0
    assert beh2_data["offen"] == 6.90

    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    assert rechnung["offen"] == 6.90

    # Zweite Teilzahlung schliesst den Rest ab (gv_typ jetzt Forderungsaufloesung).
    code, data = api.post_json("rechnung", f"rechnung-api.php?action=bezahlung/create&rechnung_id={rid}", {
        "datum": "2026-01-02", "betrag": 6.90, "typ": "B",
    })
    assert code == 200, data

    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    assert rechnung["offen"] == 0

    code, zahlungen = api.get("rechnung", f"rechnung-api.php?action=bezahlung/list&rechnung_id={rid}")
    assert len(zahlungen) == 2
    assert all(z["transaction_id"] for z in zahlungen), "Jede Zahlung sollte eine TSE-Transaktion haben"


def test_zahlung_sperrt_positionen_der_rechnung(
        api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup):
    rid, beh_id, patient_id, besitzer_id = _rechnung_mit_behandlung(
        api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup)

    code, positionen = api.get("rechnung", f"rechnung-api.php?action=position/list&rechnung_id={rid}")
    assert positionen["gesperrt"] is False

    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    code, data = api.post_json("rechnung", f"rechnung-api.php?action=bezahlung/create&rechnung_id={rid}", {
        "datum": "2026-01-01", "betrag": rechnung["offen"], "typ": "B",
    })
    assert code == 200, data

    code, positionen = api.get("rechnung", f"rechnung-api.php?action=position/list&rechnung_id={rid}")
    assert positionen["gesperrt"] is True
    assert "Zahlungen" in positionen["hinweis"]

    code, data = api.post_json("rechnung", f"rechnung-api.php?action=position/remove/{beh_id}&rechnung_id={rid}", {})
    assert code == 422


def test_switch_typ_wechselt_bar_zu_karte_und_zurueck(
        api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup):
    # Port von a_switch_bez (rechnung.php): nachtraeglicher Wechsel der
    # Zahlweise, falls sich der Abrechner vertan hat (Klick auf die
    # Zahlweise in der alten Karte). Regressionsfall fuer den zugehoerigen
    # Anzeige-Bug: bezahlung/list las 'typ' bisher aus vs_rech_bez.typ, das
    # switch_typ bewusst NICHT anfasst (wie das Original) - ohne den Fix
    # haette der Wechsel hier unsichtbar/falsch angezeigt gewirkt.
    rid, beh_id, patient_id, besitzer_id = _rechnung_mit_behandlung(
        api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup)
    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    code, data = api.post_json("rechnung", f"rechnung-api.php?action=bezahlung/create&rechnung_id={rid}", {
        "datum": "2026-01-01", "betrag": rechnung["offen"], "typ": "B",
    })
    assert code == 200, data
    rech_bez_id = data["rech_bez_id"]

    code, zahlungen = api.get("rechnung", f"rechnung-api.php?action=bezahlung/list&rechnung_id={rid}")
    assert zahlungen[0]["typ"] == "B"

    code, result = api.post_json("rechnung", f"rechnung-api.php?action=bezahlung/switch_typ/{rech_bez_id}", {})
    assert code == 200, result
    assert result["typ"] == "K"

    code, zahlungen = api.get("rechnung", f"rechnung-api.php?action=bezahlung/list&rechnung_id={rid}")
    assert zahlungen[0]["typ"] == "K"

    code, result = api.post_json("rechnung", f"rechnung-api.php?action=bezahlung/switch_typ/{rech_bez_id}", {})
    assert code == 200, result
    assert result["typ"] == "B"

    code, zahlungen = api.get("rechnung", f"rechnung-api.php?action=bezahlung/list&rechnung_id={rid}")
    assert zahlungen[0]["typ"] == "B"


def test_switch_typ_bei_ueberweisung_wird_abgelehnt(
        api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup):
    # Wie im Original: der automatische Wechsel deckt nur Bar<->Karte ab
    # ("Für Umbuchung auf Überweisung - STORNO nutzen").
    rid, beh_id, patient_id, besitzer_id = _rechnung_mit_behandlung(
        api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup)
    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    code, data = api.post_json("rechnung", f"rechnung-api.php?action=bezahlung/create&rechnung_id={rid}", {
        "datum": "2026-01-01", "betrag": rechnung["offen"], "typ": "U",
    })
    assert code == 200, data
    rech_bez_id = data["rech_bez_id"]

    code, result = api.post_json("rechnung", f"rechnung-api.php?action=bezahlung/switch_typ/{rech_bez_id}", {})
    assert code == 422, result

    code, zahlungen = api.get("rechnung", f"rechnung-api.php?action=bezahlung/list&rechnung_id={rid}")
    assert zahlungen[0]["typ"] == "U"


def test_switch_typ_unbekannte_rech_bez_id_liefert_404(api):
    code, data = api.post_json("rechnung", "rechnung-api.php?action=bezahlung/switch_typ/999999999", {})
    assert code == 404
