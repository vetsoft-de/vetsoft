"""Regressionstests fuer das vollstaendige ADDISON-Buchhaltungsjournal."""

import csv
import io

from conftest import BASE_URL


def test_buchhaltungsjournal_ist_ein_eigener_menuepunkt(http_session_umsatz):
    html = http_session_umsatz.get(f"{BASE_URL}/tools/ustva.php").text
    assert "../tools/buchhaltungsjournal.php" in html
    assert "Buchhaltungsjournal (ADDISON, Standard)" in html
    assert "../tools/umsatzbilanz.php" not in html


def test_seite_beschreibt_das_individuelle_addison_profil(http_session_umsatz):
    r = http_session_umsatz.get(f"{BASE_URL}/tools/buchhaltungsjournal.php")
    assert r.status_code == 200, r.text
    assert "selbst konfigurierte ADDISON-Importprofil" in r.text
    assert "Vetsoft-eigenes CSV" in r.text
    assert "Addison-Standardformat" in r.text
    assert "Behandlungserlöse: bezahlt und unbezahlt" in r.text
    assert "Kassenbewegungen: Privatentnahme, Privateinlage, Auszahlung und Geldtransit" in r.text
    assert "keine separate Zahlungszeile für Überweisungen" in r.text
    assert 'action="umsatzbilanz-api.php"' in r.text


def test_exportcsv_hat_das_unveraenderte_importprofil(http_session_umsatz):
    r = http_session_umsatz.get(
        f"{BASE_URL}/tools/umsatzbilanz-api.php",
        params={"action": "umsatzbilanz/export", "von": "2026-01-01", "bis": "2026-01-31"},
    )
    assert r.status_code == 200, r.text
    assert r.headers["content-type"] == "text/csv; charset=utf-8"
    assert "Bilanz" in r.headers["content-disposition"]
    zeilen = list(csv.reader(io.StringIO(r.content.decode("utf-8")), delimiter=";"))
    assert zeilen[0] == [
        "Umsatz", "Soll/Haben", "Konto", "Gegenkonto", "Behandlung_Id",
        "Datum", "Transaction", "Bezahlt_Id", "ReNr", "Besitzer",
    ]
