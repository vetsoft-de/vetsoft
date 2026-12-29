"""
Regressionstests fuer die Zahlungseingänge
(vs/tools/zahlung-abgabe-api.php).

Reine Reports (Tagesliste/Detail), die Schreibaktion set_buchung (das
gebucht-Flag) und die Formatauswahl des Buchhaltungsexports.

vs_bezahlt hat keinen App-eigenen Schreib-Endpunkt fuer beliebige Testdaten
(Zahlungen entstehen nur ueber Rechnung/Kasse) - wie bei Impferinnerungen/
Offene Behandlungen daher Ausnahme von der "kein Raw-SQL"-Regel: Fixture
verbindet direkt per psycopg2 und raeumt die eigene Zeile wieder auf.

Braucht can_view_umsatz='1' (Test-User 'demo' hat das nicht, siehe
conftest.py http_session_umsatz/api_umsatz-Fixtures).
"""
import csv
import io
import os
import psycopg2
import pytest

from conftest import BASE_URL

PG_HOST = os.environ.get("VETSOFT_TEST_PG_HOST", "localhost")
PG_PORT = os.environ.get("VETSOFT_TEST_PG_PORT", "5432")
PG_DB = os.environ.get("VETSOFT_TEST_PG_DB", "vetsoft")
PG_USER = os.environ.get("VETSOFT_TEST_PG_USER", "postgres")
PG_PASSWORD = os.environ.get("VETSOFT_TEST_PG_PASSWORD", "postgres")

# Aus der Demo-Datenbank bekannt (siehe conftest.py FIXTURE_*): Patient 1
# "Bella" gehoert Besitzer 1 "Anna Baumann".
FIXTURE_PATIENT_ID = 1
FIXTURE_BESITZER_ID = 1


@pytest.fixture
def pg_conn():
    conn = psycopg2.connect(host=PG_HOST, port=PG_PORT, dbname=PG_DB, user=PG_USER, password=PG_PASSWORD)
    conn.autocommit = True
    yield conn
    conn.close()


@pytest.fixture
def scratch_bezahlt(pg_conn):
    """Legt eine Behandlung + zugehoerige vs_bezahlt-Zeile an (vs_bezahlt
    braucht behandlung_id fuer den Besitzer-Join in 'detail'), raeumt am
    Ende beides wieder auf."""
    cur = pg_conn.cursor()
    behandlung_ids = []
    bezahlt_ids = []

    def _create(datum, typ="B", betrag=50.0, gebucht="0"):
        cur.execute(
            "INSERT INTO vs_behandlung (patient_id, rechnung_id, datum, diagnose, offen) "
            "VALUES (%s, 1, %s, 'AUTOTEST_ZA', 0) RETURNING behandlung_id",
            (FIXTURE_PATIENT_ID, datum),
        )
        behandlung_id = cur.fetchone()[0]
        behandlung_ids.append(behandlung_id)

        cur.execute(
            "INSERT INTO vs_bezahlt (datum, typ, betrag, brutto_a, brutto_b, brutto_abgabemed, gebucht, behandlung_id) "
            "VALUES (%s, %s, %s, %s, 0, 0, %s, %s) RETURNING bezahlt_id",
            (datum, typ, betrag, betrag, gebucht, behandlung_id),
        )
        bezahlt_id = cur.fetchone()[0]
        bezahlt_ids.append(bezahlt_id)
        return bezahlt_id

    yield _create

    for bid in bezahlt_ids:
        cur.execute("DELETE FROM vs_bezahlt WHERE bezahlt_id = %s", (bid,))
    for beh_id in behandlung_ids:
        cur.execute("DELETE FROM vs_behandlung WHERE behandlung_id = %s", (beh_id,))
    cur.close()


def test_ohne_can_view_umsatz_wird_abgelehnt(api):
    # Test-User 'demo' (Standard-Fixture 'api') hat can_view_umsatz='0'.
    code, data = api.get("tools", "zahlung-abgabe-api.php?action=zahlung_abgabe/tagesliste")
    assert code == 403, data


def test_tagesliste_aggregiert_je_datum_und_typ(api_umsatz, scratch_bezahlt):
    scratch_bezahlt("2026-03-01", typ="B", betrag=30.0)
    scratch_bezahlt("2026-03-01", typ="B", betrag=20.0)

    code, data = api_umsatz.get("tools", "zahlung-abgabe-api.php?action=zahlung_abgabe/tagesliste&von=2026-03-01&bis=2026-03-01")
    assert code == 200, data
    eintrag = next(i for i in data["items"] if i["datum"] == "2026-03-01" and i["typ"] == "B")
    assert eintrag["anzahl"] == 2
    assert eintrag["gesamt"] == 50.0


def test_detail_liefert_besitzer_und_patient(api_umsatz, scratch_bezahlt):
    scratch_bezahlt("2026-03-02", typ="K", betrag=42.0)

    code, data = api_umsatz.get("tools", "zahlung-abgabe-api.php?action=zahlung_abgabe/detail&datum=2026-03-02&typ=K")
    assert code == 200, data
    assert len(data["items"]) == 1
    assert data["items"][0]["besitzer_name"] == "Baumann"
    assert data["items"][0]["betrag"] == 42.0


def test_set_buchung_setzt_gebucht_im_zeitraum(api_umsatz, scratch_bezahlt):
    bezahlt_id = scratch_bezahlt("2026-03-03", typ="U", betrag=15.0, gebucht="0")

    code, data = api_umsatz.post_json("tools", "zahlung-abgabe-api.php?action=zahlung_abgabe/set_buchung", {
        "von": "2026-03-03", "bis": "2026-03-03", "gebucht": True,
    })
    assert code == 200, data
    assert data["anzahl"] >= 1

    code, detail = api_umsatz.get("tools", "zahlung-abgabe-api.php?action=zahlung_abgabe/detail&datum=2026-03-03&typ=U")
    eintrag = next(i for i in detail["items"] if i["bezahlt_id"] == bezahlt_id)
    assert eintrag["gebucht"] is True


def test_buchhaltungsexport_erwartet_eine_gueltige_formatwahl(api_umsatz):
    code, data = api_umsatz.get(
        "tools", "zahlung-abgabe-api.php?action=zahlung_abgabe/export&von=2026-03-01&bis=2026-03-31"
    )
    assert code == 422, data
    assert "gültiges Buchhaltungsformat" in data["error"]

    code, data = api_umsatz.get(
        "tools",
        "zahlung-abgabe-api.php?action=zahlung_abgabe/export&von=2026-03-01&bis=2026-03-31&format=unbekannt",
    )
    assert code == 422, data
    assert "gültiges Buchhaltungsformat" in data["error"]


@pytest.mark.parametrize("format", ["1", "2", "3", "4", "5"])
def test_alte_vetsoft_exportformate_werden_nicht_mehr_angeboten(api_umsatz, format):
    code, data = api_umsatz.get(
        "tools",
        f"zahlung-abgabe-api.php?action=zahlung_abgabe/export&von=2026-03-01&bis=2026-03-31&format={format}",
    )
    assert code == 422, data


def test_datev_extf_hat_aktuellen_kopf_und_125_spalten(api_umsatz, scratch_bezahlt):
    bezahlt_id = scratch_bezahlt("2026-03-10", typ="B", betrag=50.0)
    r = api_umsatz.session.get(
        f"{BASE_URL}/tools/zahlung-abgabe-api.php",
        params={
            "action": "zahlung_abgabe/export",
            "von": "2026-03-10",
            "bis": "2026-03-10",
            "format": "datev-extf",
        },
    )
    assert r.status_code == 200, r.text
    assert r.headers["content-type"] == "text/csv; charset=windows-1252"
    assert "EXTF_Buchungsstapel.csv" in r.headers["content-disposition"]

    zeilen = list(csv.reader(io.StringIO(r.content.decode("cp1252")), delimiter=";"))
    assert len(zeilen[0]) == 31
    assert zeilen[0][:5] == ["EXTF", "700", "21", "Buchungsstapel", "13"]
    assert zeilen[0][20] == "0"
    assert len(zeilen[1]) == 125
    assert all(len(zeile) == 125 for zeile in zeilen[2:])

    buchung = next(zeile for zeile in zeilen[2:] if zeile[10] == f"VS{bezahlt_id}-L")
    assert buchung[0] == "50,00"
    assert buchung[1] == "S"
    assert buchung[6].isdigit() and buchung[7].isdigit()
    assert buchung[9] == "1003"
    assert "Kasseneingang Bar Praxis" in buchung[13]
    assert buchung[113] == "0"


def test_lexware_ascii_hat_die_dokumentierten_buchungsfelder(api_umsatz, scratch_bezahlt):
    bezahlt_id = scratch_bezahlt("2026-03-10", typ="B", betrag=50.0)
    r = api_umsatz.session.get(
        f"{BASE_URL}/tools/zahlung-abgabe-api.php",
        params={
            "action": "zahlung_abgabe/export",
            "von": "2026-03-10",
            "bis": "2026-03-10",
            "format": "lexware-ascii",
        },
    )
    assert r.status_code == 200, r.text
    assert r.headers["content-type"] == "text/plain; charset=windows-1252"
    assert "Lexware_Buchungsdaten.txt" in r.headers["content-disposition"]

    zeilen = list(csv.reader(io.StringIO(r.content.decode("cp1252")), delimiter=";"))
    assert len(zeilen[0]) == 17
    assert zeilen[0][:4] == ["Belegdatum", "Buchungsdatum", "Buchungsperiode", "Belegnummernkreis"]
    assert all(len(zeile) == 17 for zeile in zeilen)

    buchung = next(zeile for zeile in zeilen[1:] if zeile[4] == f"VS{bezahlt_id}-L")
    assert buchung[0] == "10.03.2026"
    assert buchung[1] == "10.03.2026"
    assert buchung[2] == "3"
    assert buchung[6] == "50,00"
    assert buchung[7].isdigit() and buchung[8].isdigit()
    assert "Kasseneingang Bar Praxis" in buchung[5]


@pytest.mark.parametrize("format", ["datev-extf", "lexware-ascii"])
def test_buchhaltungsexport_bleibt_innerhalb_eines_jahres(api_umsatz, format):
    code, data = api_umsatz.get(
        "tools",
        f"zahlung-abgabe-api.php?action=zahlung_abgabe/export&von=2025-12-01&bis=2026-01-31&format={format}",
    )
    assert code == 422, data
    assert "jahr" in data["error"].lower()


def test_exportseite_bietet_format_als_dropdown(http_session_umsatz):
    html = http_session_umsatz.get(f"{BASE_URL}/tools/zahlung-abgabe.php?tab=export").text
    assert 'id="buchhaltung-exportformat"' in html
    assert "DATEV EXTF – Zahlungseingänge (Buchungsstapel)" in html
    assert "Lexware ASCII/ANSI – Zahlungseingänge (Desktop)" in html
    assert "Bitte Format wählen" in html
    assert "ausschließlich tatsächliche Zahlungseingänge" in html
    assert "Unbezahlte Behandlungserlöse und Kassenbewegungen sind nicht enthalten" in html
    assert 'href="buchhaltungsjournal.php"' in html
    assert "Lexware – Split" not in html
    assert "Lexware – Einzel" not in html
    assert "DATEV – Standard" not in html
