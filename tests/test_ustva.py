"""Regressionstests fuer die vorbereitende Umsatzsteueruebersicht."""

import csv
import io
import re

import pytest

from conftest import BASE_URL


@pytest.fixture
def versteuerung(api_umsatz):
    """Setzt die Praxis-Versteuerung fuer einen Test und stellt sie danach wieder her."""
    code, rows = api_umsatz.get("admin", "admin-api.php?action=config/list&menu_class=System:Kasse")
    assert code == 200, rows
    config = next(row for row in rows if row["var_name"] == "versteuerung")

    def setzen(wert):
        code, data = api_umsatz.put_json(
            "admin", f"admin-api.php?action=config/update/{config['id']}", {"value": wert}
        )
        assert code == 200, data

    yield setzen
    setzen(config["var_value"])


def test_ustva_folgt_ist_und_soll_aus_der_praxis_konfiguration(api_umsatz, versteuerung):
    bereich = "von=2026-08-01&bis=2026-08-31"

    versteuerung("ist")
    code, ist = api_umsatz.get("tools", f"ustva-api.php?action=ustva/uebersicht&{bereich}")
    assert code == 200, ist
    assert ist["modus"] == "ist"
    assert ist["modus_label"] == "Ist-Versteuerung"
    assert ist["grundlage"] == "vereinnahmte_entgelte"
    assert "tatsächliche Zahlungseingänge" in ist["hinweis"]
    assert "Kassenbewegungen" in ist["hinweis"]

    versteuerung("soll")
    code, soll = api_umsatz.get("tools", f"ustva-api.php?action=ustva/uebersicht&{bereich}")
    assert code == 200, soll
    assert soll["modus"] == "soll"
    assert soll["modus_label"] == "Soll-Versteuerung"
    assert soll["grundlage"] == "vereinbarte_entgelte"
    assert "Behandlungsumsätze" in soll["hinweis"]
    assert "Zahlungen und Kassenbewegungen werden nicht zusätzlich angesetzt" in soll["hinweis"]

    # Die Soll-Auswertung muss dieselben erzeugten Umsatzzeilen verwenden wie
    # der Steuerberater-Export. Transaktionen einschliesslich Zahlungen und
    # Kassenbewegungen werden dabei ausdruecklich nicht mitgezaehlt.
    code, bilanz = api_umsatz.get("tools", f"umsatzbilanz-api.php?action=umsatzbilanz/bilanz&{bereich}")
    assert code == 200, bilanz
    erwartet_a = round(sum(
        row["umsatz"] for row in bilanz["items"] if row["transaction"] == "generiert_19"
    ), 2)
    erwartet_b = round(sum(
        row["umsatz"] for row in bilanz["items"] if row["transaction"] == "generiert_7"
    ), 2)
    assert soll["zeilen"][0]["brutto"] == erwartet_a
    assert soll["zeilen"][1]["brutto"] == erwartet_b

    for antwort in (ist, soll):
        assert round(sum(z["brutto"] for z in antwort["zeilen"]), 2) == antwort["summe"]["brutto"]
        assert round(sum(z["netto"] for z in antwort["zeilen"]), 2) == antwort["summe"]["netto"]
        assert round(sum(z["steuer"] for z in antwort["zeilen"]), 2) == antwort["summe"]["steuer"]
        assert round(antwort["summe"]["netto"] + antwort["summe"]["steuer"], 2) == antwort["summe"]["brutto"]


def test_ustva_csv_nennt_die_versteuerungsart(api_umsatz, http_session_umsatz, versteuerung):
    versteuerung("soll")
    r = http_session_umsatz.get(
        f"{BASE_URL}/tools/ustva-api.php",
        params={"action": "ustva/export", "von": "2026-09-01", "bis": "2026-09-30"},
    )
    assert r.status_code == 200
    assert r.headers["content-type"].startswith("text/csv")
    text = r.content.decode("utf-8-sig")
    zeilen = list(csv.reader(io.StringIO(text), delimiter=";"))
    assert "Versteuerungsart" in zeilen[0]
    assert "Grundlage" in zeilen[0]
    assert zeilen[1][2:4] == ["Soll-Versteuerung", "Vereinbarte steuerpflichtige Entgelte brutto"]


def test_ustva_lehnt_umgekehrten_zeitraum_ab(api_umsatz):
    code, data = api_umsatz.get(
        "tools",
        "ustva-api.php?action=ustva/uebersicht&von=2026-12-31&bis=2026-12-01",
    )
    assert code == 422, data
    assert "error" in data


def test_ustva_ist_durch_umsatzberechtigung_geschuetzt(api):
    code, data = api.get(
        "tools",
        "ustva-api.php?action=ustva/uebersicht&von=2026-12-01&bis=2026-12-31",
    )
    assert code == 403, data


def test_steuern_sind_unter_einem_hauptpunkt_gruppiert(http_session_umsatz):
    html = http_session_umsatz.get(f"{BASE_URL}/tools/ustva.php").text
    treffer = re.search(
        r"<a class=\"nav-link dropdown-toggle\"[^>]*>\s*Steuern &amp; Buchhaltung\s*</a>.*?<ul class=\"dropdown-menu\">(.*?)</ul>",
        html,
        flags=re.S,
    )
    assert treffer, "Menuegruppe Steuern & Buchhaltung fehlt"
    gruppe = treffer.group(1)
    assert "../tools/steuern-uebersicht.php" in gruppe
    assert "../tools/buchhaltungsjournal.php" in gruppe
    assert "../tools/ustva.php" in gruppe
    assert "../tools/zahlung-abgabe.php?tab=export" in gruppe
    assert "../tools/exportprofile.php" in gruppe
    assert "../tools/kasse-tse-uebersicht.php" in gruppe


def test_uebersicht_zeigt_steuerrahmen_und_direkte_einstiege(http_session_umsatz, versteuerung):
    versteuerung("soll")
    r = http_session_umsatz.get(f"{BASE_URL}/tools/steuern-uebersicht.php")
    assert r.status_code == 200
    html = r.text
    assert "Aktueller Rahmen der Praxis" in html
    assert "Soll-Versteuerung" in html
    assert "TSE-Stichtag" in html
    assert "Journal (ADDISON) oder Zahlungseingänge (DATEV/Lexware)" in html
    assert "../tools/buchhaltungsjournal.php" in html
    assert "../tools/exportprofile.php" in html
    assert "../tools/zahlung-abgabe.php?tab=export" in html
    assert "../tools/kasse-tse-uebersicht.php" in html
    assert "Kassenbewegungen sind keine steuerpflichtigen Praxisumsätze" in html
    assert "Teilausgabe: keine unbezahlten Behandlungserlöse und keine Kassenbewegungen" in html


def test_ustva_seite_erklaert_die_datenbasis_je_versteuerungsart(http_session_umsatz):
    html = http_session_umsatz.get(f"{BASE_URL}/tools/ustva.php").text
    assert "v-if=\"hinweis\"" in html
    assert "{{ hinweis }}" in html


def test_kasse_und_tse_buendelt_die_vorhandenen_aufgaben(http_session_umsatz):
    html = http_session_umsatz.get(f"{BASE_URL}/tools/kasse-tse-uebersicht.php").text
    assert "Kassenabrechnungen" in html
    assert "Kassenbewegungen" in html
    assert "DSFinV-K-Export" in html
