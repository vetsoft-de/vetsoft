"""
TSE Phase 3 (TSE_ANALYSE_PLAN.md): korrigierte Belegabbildung ab tse_stichtag.

Laeuft gegen die Fiskaly-Sandbox wie test_rechnung_bezahlung.py und prueft
die signierten Belege direkt im Journal (vs_transaction) - nur lesend per
psycopg2, aufgeraeumt wird ueber rechnung_zahlung_cleanup (AUTOTEST_-Besitzer).

Voraussetzung in der Test-DB: vs_config.tse_stichtag <= heute und
versteuerung gesetzt (Ist oder Soll; sonst werden die Tests uebersprungen).
Wo sich die Belege je Versteuerungsart unterscheiden (Forderungsentstehung,
-aufloesung, Ausbuchung), wird die eingestellte Variante geprueft.
"""
import datetime
import json
import os

import psycopg2
import psycopg2.extensions
import pytest

from test_rechnung_bezahlung import _behandlung_mit_leistung

PG_HOST = os.environ.get("VETSOFT_TEST_PG_HOST", "localhost")
PG_PORT = os.environ.get("VETSOFT_TEST_PG_PORT", "5432")
PG_DB = os.environ.get("VETSOFT_TEST_PG_DB", "vetsoft")
PG_USER = os.environ.get("VETSOFT_TEST_PG_USER", "postgres")
PG_PASSWORD = os.environ.get("VETSOFT_TEST_PG_PASSWORD", "postgres")


class _Verbindung(psycopg2.extensions.connection):
    """Verbindung mit der eingestellten Versteuerungsart (pg.versteuerung)."""
    versteuerung = None


@pytest.fixture(scope="module")
def pg():
    conn = psycopg2.connect(host=PG_HOST, port=PG_PORT, dbname=PG_DB, user=PG_USER, password=PG_PASSWORD,
                            connection_factory=_Verbindung)
    conn.autocommit = True
    cur = conn.cursor()
    cur.execute("SELECT var_name, var_value FROM vs_config WHERE var_name IN ('tse_stichtag','versteuerung','tse_id')")
    cfg = dict(cur.fetchall())
    heute = datetime.date.today().isoformat()
    # Auswahl im Admin: '0' = Ist (Standard), '1' = Soll; frueher Freitext
    vst = {"0": "ist", "1": "soll", "ist": "ist", "soll": "soll"}.get((cfg.get("versteuerung") or "").strip().lower())
    if not cfg.get("tse_id") or not cfg.get("tse_stichtag") or cfg["tse_stichtag"] > heute or vst is None:
        pytest.skip(f"Test-DB nicht fuer Phase 3 konfiguriert: {cfg}")
    conn.versteuerung = vst
    yield conn
    conn.close()


def _journal(pg, where, params):
    cur = pg.cursor()
    cur.execute(
        "SELECT transaction_id::text, gv_typ, tse_rnr, ref_typ, ref_id, behandlung_id, state, json::text "
        f"FROM vs_transaction WHERE ({where}) AND gv_typ <> 'Init' ORDER BY id", params)
    return [dict(zip(["tid", "gv", "rnr", "ref_typ", "ref_id", "beh", "state", "json"], r)) for r in cur.fetchall()]


def _receipt(zeile):
    return json.loads(zeile["json"])["schema"]["standard_v1"]["receipt"]


def _meta(zeile):
    return json.loads(zeile["json"]).get("metadata") or {}


def _bezahlt(pg, rechnung_id):
    cur = pg.cursor()
    cur.execute(
        "SELECT behandlung_id, gv_typ, transaction_id::text, transaction_id_forderung::text, betrag "
        "FROM vs_bezahlt WHERE rechnung_id = %s ORDER BY bezahlt_id", (rechnung_id,))
    return cur.fetchall()


def _rechnungsnummer(pg, rechnung_id):
    cur = pg.cursor()
    cur.execute("SELECT rechnungnummer FROM vs_rechnung WHERE rechnung_id = %s", (rechnung_id,))
    return cur.fetchone()[0]


def _rechnung(api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup, anzahl):
    besitzer_id = scratch_besitzer(name="AUTOTEST_TsePhase3")
    rechnung_zahlung_cleanup(besitzer_id)
    patient_id = scratch_patient(besitzer_id)
    behs = [_behandlung_mit_leistung(scratch_behandlung, api, patient_id) for _ in range(anzahl)]  # je 11.90
    rid = scratch_rechnung(besitzer_id)
    for beh in behs:
        code, data = api.post_json("rechnung", f"rechnung-api.php?action=position/add/{beh}&rechnung_id={rid}", {})
        assert code == 200, data
    return rid, behs, besitzer_id, patient_id


def _zahlen(api, rid, betrag, typ="B"):
    code, data = api.post_json("rechnung", f"rechnung-api.php?action=bezahlung/create&rechnung_id={rid}", {
        "datum": datetime.date.today().isoformat(), "betrag": betrag, "typ": typ, "bez_bemerkung": "AUTOTEST-Phase3",
    })
    assert code == 200, data
    assert data["tse_fehler"] is None, data
    return data


def test_teilzahlung_entstehung_je_behandlung_und_richtige_verknuepfung(
        pg, api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup):
    """Befund T1/T2: Zahlung 1 beruehrt nur beh1 (teilweise) -> nur beh1
    bekommt eine Forderungsentstehung. Zahlung 2 schliesst beh1 ab
    (Aufloesung, verknuepft mit DER Entstehung von beh1) und bezahlt beh2
    komplett (Sofortzahlung = Umsatz, keine Forderung)."""
    rid, (beh1, beh2), _, _ = _rechnung(api, scratch_besitzer, scratch_patient, scratch_behandlung,
                                        scratch_rechnung, rechnung_zahlung_cleanup, 2)
    rnr = _rechnungsnummer(pg, rid)

    _zahlen(api, rid, 5.00)
    zeilen = _bezahlt(pg, rid)
    assert len(zeilen) == 1
    assert zeilen[0][0] == beh1 and zeilen[0][1] == "Forderungsentstehung"
    ent_id = zeilen[0][3]
    assert ent_id, "Entstehung muss an vs_bezahlt.transaction_id_forderung haengen"

    [ent] = _journal(pg, "transaction_id = %s AND gv_typ = 'Forderungsentstehung'", (ent_id,))
    assert (ent["ref_typ"], ent["ref_id"], ent["beh"], ent["state"]) == ("rechnung", rnr, beh1, "FINISHED")
    r = _receipt(ent)
    if pg.versteuerung == "soll":
        # Soll: USt steht in der Entstehung, dagegen die Forderung nicht steuerbar (Summe 0)
        assert r["amounts_per_vat_rate"] == [{"vat_rate": "NORMAL", "amount": "11.90"},
                                             {"vat_rate": "REDUCED_1", "amount": "0.00"},
                                             {"vat_rate": "NULL", "amount": "-11.90"}]
    else:
        # Ist: Entstehung ohne Betrag, USt erst bei der Zahlung
        assert r["amounts_per_vat_rate"] == [{"vat_rate": "NULL", "amount": "0.00"}]
    assert not r.get("amounts_per_payment_type"), "Forderungsentstehung darf keine Zahlung enthalten (T4)"
    assert _meta(ent).get("versteuerung") == pg.versteuerung
    assert _meta(ent).get("Forderung") == "11.90"

    [auf1] = _journal(pg, "transaction_id = %s", (zeilen[0][2],))
    assert auf1["gv"] == "Forderungsaufloesung"
    assert _meta(auf1)["Basistransaktion"] == ent_id
    assert _meta(auf1)["versteuerung"] == pg.versteuerung
    r = _receipt(auf1)
    if pg.versteuerung == "soll":
        assert r["amounts_per_vat_rate"] == [{"vat_rate": "NULL", "amount": "5.00"}]  # Soll: Aufloesung nicht steuerbar
    else:
        assert {"vat_rate": "NORMAL", "amount": "5.00"} in r["amounts_per_vat_rate"]  # Ist: USt bei Zahlung
    assert r["amounts_per_payment_type"][0]["amount"] == "5.00"

    _zahlen(api, rid, 18.80)
    zeilen = _bezahlt(pg, rid)
    assert len(zeilen) == 3
    z_beh1, z_beh2 = zeilen[1], zeilen[2]
    assert z_beh1[0] == beh1 and z_beh1[1] == "Forderungsaufloesung" and z_beh1[3] is None
    [auf2] = _journal(pg, "transaction_id = %s", (z_beh1[2],))
    assert _meta(auf2)["Basistransaktion"] == ent_id, "Aufloesung muss auf die Entstehung DIESER Behandlung zeigen"
    assert z_beh2[0] == beh2 and z_beh2[1] == "Umsatz" and z_beh2[3] is None
    [ums] = _journal(pg, "transaction_id = %s", (z_beh2[2],))
    assert ums["gv"] == "Umsatz" and ums["beh"] == beh2

    # Nur eine einzige Entstehung fuer die ganze Rechnung
    assert len(_journal(pg, "tse_rnr = %s AND gv_typ = 'Forderungsentstehung'", (rnr,))) == 1


def test_karte_wird_ab_stichtag_unbar_signiert(
        pg, api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup):
    """Befund B3: Kartenzahlung = NON_CASH (DSFinV-K Anhang D)."""
    rid, _, _, _ = _rechnung(api, scratch_besitzer, scratch_patient, scratch_behandlung,
                             scratch_rechnung, rechnung_zahlung_cleanup, 1)
    _zahlen(api, rid, 11.90, typ="K")
    [z] = _bezahlt(pg, rid)
    assert z[1] == "Umsatz"
    [t] = _journal(pg, "transaction_id = %s", (z[2],))
    assert _receipt(t)["amounts_per_payment_type"][0]["payment_type"] == "NON_CASH"


def test_zahlart_umschaltung_signiert_korrekturbeleg(
        pg, api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup):
    """Befund B4: Bar -> Karte erzeugt einen Tausch-Beleg Bar -x / Unbar +x
    als Kassenbewegung 'Zahlartkorrektur' (Betrag 0)."""
    rid, _, _, _ = _rechnung(api, scratch_besitzer, scratch_patient, scratch_behandlung,
                             scratch_rechnung, rechnung_zahlung_cleanup, 1)
    data = _zahlen(api, rid, 11.90, typ="B")
    code, res = api.post_json("rechnung", f"rechnung-api.php?action=bezahlung/switch_typ/{data['rech_bez_id']}", {})
    if code == 422 and "Kassenabschluss" in res.get("error", ""):
        pytest.skip("Ein paralleler Kassenabschluss liegt zeitlich hinter der Zahlung")
    assert code == 200, res
    assert res["typ"] == "K" and res["korrektur_transaction_id"], res

    [t] = _journal(pg, "transaction_id = %s", (res["korrektur_transaction_id"],))
    assert t["gv"] == "Zahlartkorrektur" and t["ref_typ"] == "kasseb"
    zahlungen = _receipt(t)["amounts_per_payment_type"]
    assert {"payment_type": "CASH", "amount": "-11.90", "currency_code": "EUR"} in zahlungen
    assert {"payment_type": "NON_CASH", "amount": "11.90", "currency_code": "EUR"} in zahlungen

    cur = pg.cursor()
    cur.execute("SELECT betrag, transaction_id::text FROM vs_kasseb WHERE kasseb_id = %s", (int(t["rnr"]),))
    betrag, tid = cur.fetchone()
    assert float(betrag) == 0 and tid == res["korrektur_transaction_id"]


def test_karteikarten_sammelzahlung_wird_signiert(
        pg, api, scratch_besitzer, scratch_patient, scratch_behandlung, rechnung_zahlung_cleanup):
    """Befund B11: Direktzahlung ohne Rechnung wird ab Stichtag signiert."""
    besitzer_id = scratch_besitzer(name="AUTOTEST_TsePhase3Kartei")
    rechnung_zahlung_cleanup(besitzer_id)
    patient_id = scratch_patient(besitzer_id)
    beh = _behandlung_mit_leistung(scratch_behandlung, api, patient_id)
    code, summen = api.get("kartei", f"karteikarte-api.php?action=sammelzahlung/summen&besitzer_id={besitzer_id}"
                                     f"&patient_id={patient_id}&behandlung_id={beh}")
    assert code == 200, summen
    code, data = api.post_json("kartei", "karteikarte-api.php?action=sammelzahlung/insert", {
        "auswahl": "beh", "besitzer_id": besitzer_id, "patient_id": patient_id, "behandlung_id": beh,
        "datum": datetime.date.today().isoformat(), "typ": "B", "quittung": False,
        "erwartete_summe": summen["beh_sum"],
    })
    assert code == 200, data
    assert data["tse_fehler"] is None, data

    cur = pg.cursor()
    cur.execute("SELECT transaction_id::text, gv_typ FROM vs_bezahlt WHERE behandlung_id = %s", (beh,))
    tid, gv = cur.fetchone()
    assert tid and gv == "Umsatz"
    [t] = _journal(pg, "transaction_id = %s", (tid,))
    assert (t["rnr"], t["ref_typ"], t["beh"]) == (f"BEH-{beh}", "behandlung", beh)
    r = _receipt(t)
    assert {"vat_rate": "NORMAL", "amount": "11.90"} in r["amounts_per_vat_rate"]
    assert r["amounts_per_payment_type"] == [{"payment_type": "CASH", "amount": "11.90", "currency_code": "EUR"}]


def test_storno_mehrerer_teilzahlungen_spiegelt_jeden_beleg(
        pg, api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup):
    """Befund T6: Rechnung mit zwei Teilzahlungen (Bar, dann Karte) ist ab
    Stichtag stornierbar; jeder signierte Beleg (Entstehung, Aufloesungen,
    Umsatz) bekommt einen Gegenbeleg mit umgekehrtem Vorzeichen und
    derselben Zahlart."""
    rid, (beh1, beh2), _, _ = _rechnung(api, scratch_besitzer, scratch_patient, scratch_behandlung,
                                        scratch_rechnung, rechnung_zahlung_cleanup, 2)
    rnr = _rechnungsnummer(pg, rid)
    _zahlen(api, rid, 5.00, typ="B")
    _zahlen(api, rid, 18.80, typ="K")

    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    assert rechnung["kann_stornieren"] is True, rechnung.get("storno_hinweis")
    original = _journal(pg, "tse_rnr = %s", (rnr,))
    assert [z["gv"] for z in original] == ["Forderungsentstehung", "Forderungsaufloesung", "Forderungsaufloesung", "Umsatz"]

    code, data = api.post_json("rechnung", f"rechnung-api.php?action=rechnung/storno/{rid}", {})
    assert code == 200, data
    assert data["tse_fehler"] is None, data
    snr = data["storno_rechnungnummer"]

    gegen = _journal(pg, "tse_rnr = %s", (snr,))
    assert len(gegen) == 4
    zu_original = {_meta(g)["Storno"]: g for g in gegen}
    assert set(zu_original) == {o["tid"] for o in original}, "jeder Originalbeleg genau ein Gegenbeleg"
    for o in original:
        g = zu_original[o["tid"]]
        assert g["gv"] == o["gv"]
        ro, rg = _receipt(o), _receipt(g)
        neg = lambda lst, key: sorted((e[key], f"{-float(e['amount']) + 0.0:.2f}") for e in lst or [])
        pos = lambda lst, key: sorted((e[key], f"{float(e['amount']):.2f}") for e in lst or [])
        assert pos(rg["amounts_per_vat_rate"], "vat_rate") == neg(ro["amounts_per_vat_rate"], "vat_rate")
        assert pos(rg.get("amounts_per_payment_type"), "payment_type") == neg(ro.get("amounts_per_payment_type"), "payment_type")

    # Zahlarten der Gegenbelege: -5 Bar, -18.80 unbar
    summe = {}
    for g in gegen:
        for p in _receipt(g).get("amounts_per_payment_type") or []:
            summe[p["payment_type"]] = round(summe.get(p["payment_type"], 0) + float(p["amount"]), 2)
    assert summe == {"CASH": -5.00, "NON_CASH": -18.80}

    # Behandlungen wieder komplett offen
    for beh in (beh1, beh2):
        code, b = api.get("kartei", f"karteikarte-api.php?action=behandlung/get/{beh}")
        assert b["offen"] == 11.90


def test_uebersicht_signiert_aber_nicht_gebucht(pg, api, api_umsatz):
    """Journal-Waisen-Uebersicht (Folge von Befund B1): nur mit
    Umsatz-Berechtigung, liefert eine Liste."""
    code, data = api.get("tools", "dsfinvk-api.php?action=journal/waisen")
    assert code == 403, data
    code, data = api_umsatz.get("tools", "dsfinvk-api.php?action=journal/waisen")
    assert code == 200, data
    assert isinstance(data, list)
    for w in data:
        assert w["gv_typ"] not in ("Init", "Abbruch")


def test_storno_teilbezahlter_offener_rechnung_erstattet_und_hebt_forderung_auf(
        pg, api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup):
    """Teilbezahlte, noch offene Rechnung: ab Stichtag stornierbar. Der
    Dialog bekommt die Erstattung je Zahlweise; Entstehung und Aufloesung
    werden gespiegelt."""
    rid, (beh1, beh2), _, _ = _rechnung(api, scratch_besitzer, scratch_patient, scratch_behandlung,
                                        scratch_rechnung, rechnung_zahlung_cleanup, 2)
    rnr = _rechnungsnummer(pg, rid)
    _zahlen(api, rid, 5.00, typ="B")

    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    assert rechnung["kann_stornieren"] is True, rechnung.get("storno_hinweis")
    assert rechnung["offen_rest"] == 18.80
    assert [(e["typ"], e["betrag"]) for e in rechnung["erstattung"]] == [("B", 5.00)]

    code, data = api.post_json("rechnung", f"rechnung-api.php?action=rechnung/storno/{rid}", {})
    assert code == 200, data
    gegen = _journal(pg, "tse_rnr = %s", (data["storno_rechnungnummer"],))
    original = _journal(pg, "tse_rnr = %s", (rnr,))
    assert sorted(g["gv"] for g in gegen) == sorted(o["gv"] for o in original) == ["Forderungsaufloesung", "Forderungsentstehung"]
    for beh in (beh1, beh2):
        code, b = api.get("kartei", f"karteikarte-api.php?action=behandlung/get/{beh}")
        assert b["offen"] == 11.90


def test_ausbuchen_des_rests_ist_kein_geldeingang(
        pg, api, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung, rechnung_zahlung_cleanup):
    """Rest ausbuchen: offen -> 0, Zahlungen unveraendert, eigene Tabelle
    vs_ausbuchung. TSE: bei Ist-Versteuerung kein Beleg; bei Soll ein
    Gegenbeleg zur Entstehung ueber den Rest (USt-Korrektur, § 17 UStG), nur
    fuer Behandlungen mit Entstehung. Danach weder Zahlung noch Storno."""
    rid, (beh1, beh2), _, _ = _rechnung(api, scratch_besitzer, scratch_patient, scratch_behandlung,
                                        scratch_rechnung, rechnung_zahlung_cleanup, 2)
    rnr = _rechnungsnummer(pg, rid)
    _zahlen(api, rid, 5.00, typ="B")
    belege_vorher = len(_journal(pg, "tse_rnr = %s", (rnr,)))

    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    assert rechnung["kann_ausbuchen"] is True, rechnung.get("ausbuch_hinweis")

    code, data = api.post_json("rechnung", f"rechnung-api.php?action=rechnung/ausbuchen/{rid}", {"grund": ""})
    assert code == 422, data

    code, data = api.post_json("rechnung", f"rechnung-api.php?action=rechnung/ausbuchen/{rid}", {"grund": "AUTOTEST uneinbringlich"})
    assert code == 200, data
    assert data["ausgebucht"] == 18.80 and data["tse_fehler"] is None

    cur = pg.cursor()
    cur.execute("SELECT behandlung_id, betrag::float, brutto_a::float, brutto_b::float, transaction_id::text FROM vs_ausbuchung "
                "WHERE rechnung_id = %s ORDER BY behandlung_id", (rid,))
    ausbuchungen = cur.fetchall()
    assert [a[:4] for a in ausbuchungen] == [(beh1, 6.90, 6.90, 0.0), (beh2, 11.90, 11.90, 0.0)]
    belege = _journal(pg, "tse_rnr = %s", (rnr,))
    if pg.versteuerung == "soll":
        # nur beh1 hat eine Entstehung (mit USt) -> genau ein Korrekturbeleg ueber deren Rest
        assert ausbuchungen[1][4] is None
        assert len(belege) == belege_vorher + 1
        [korr] = _journal(pg, "transaction_id = %s", (ausbuchungen[0][4],))
        assert korr["gv"] == "Forderungsentstehung" and korr["beh"] == beh1
        assert _meta(korr)["Ausbuchung"] == "j" and _meta(korr)["versteuerung"] == "soll"
        [ent] = _journal(pg, "tse_rnr = %s AND gv_typ = 'Forderungsentstehung' AND transaction_id <> %s", (rnr, korr["tid"]))
        assert _meta(korr)["Basistransaktion"] == ent["tid"]
        assert _receipt(korr)["amounts_per_vat_rate"] == [{"vat_rate": "NORMAL", "amount": "-6.90"},
                                                          {"vat_rate": "REDUCED_1", "amount": "0.00"},
                                                          {"vat_rate": "NULL", "amount": "6.90"}]
        assert not _receipt(korr).get("amounts_per_payment_type")
    else:
        assert [a[4] for a in ausbuchungen] == [None, None]
        assert len(belege) == belege_vorher, "Ist-Versteuerung: kein TSE-Beleg"
    assert len(_bezahlt(pg, rid)) == 1, "Ausbuchung darf keine Zahlung sein"

    cur.execute("SELECT offen::float, bezahlt::float FROM vs_behandlung WHERE behandlung_id = %s", (beh1,))
    assert cur.fetchone() == (0.0, 5.0), "offen 0, bezahlt bleibt die echte Zahlung"
    code, rechnung = api.get("rechnung", f"rechnung-api.php?action=rechnung/get/{rid}")
    assert rechnung["offen"] == 0 and rechnung["ausgebucht"] == 18.80
    assert rechnung["ausbuchungen"][0]["grund"] == "AUTOTEST uneinbringlich"
    assert rechnung["kann_stornieren"] is False and rechnung["kann_ausbuchen"] is False

    code, data = api.post_json("rechnung", f"rechnung-api.php?action=bezahlung/create&rechnung_id={rid}", {
        "datum": datetime.date.today().isoformat(), "betrag": 1, "typ": "B"})
    assert code == 422
