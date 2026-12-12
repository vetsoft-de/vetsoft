"""
Regressionstests fuer die Impferinnerungen
(vs/tools/impferinnerung-api.php).

Ausnahme von der sonstigen "kein Raw-SQL"-Regel (siehe tests/README.md):
vs_patimpfung (Impfhistorie eines Patienten) hat in dieser Codebase KEINEN
App-eigenen Schreib-Endpunkt (weder alt noch neu) - das Anlegen
passiert nur ueber die Karteikarte im Rahmen einer Behandlung, die hier
nicht extra aufgebaut werden soll. Fixtures verbinden deshalb direkt per
psycopg2 (Zugangsdaten wie in vs_lib/vs_db_objects_inc.php, siehe
docker-compose.yml) und raeumen ihre eigenen Zeilen wieder auf.
"""
import os
import psycopg2
import pytest

PG_HOST = os.environ.get("VETSOFT_TEST_PG_HOST", "localhost")
PG_PORT = os.environ.get("VETSOFT_TEST_PG_PORT", "5432")
PG_DB = os.environ.get("VETSOFT_TEST_PG_DB", "vetsoft")
PG_USER = os.environ.get("VETSOFT_TEST_PG_USER", "postgres")
PG_PASSWORD = os.environ.get("VETSOFT_TEST_PG_PASSWORD", "postgres")

# Aus der Demo-Datenbank bekannt (siehe conftest.py FIXTURE_*): Besitzer 1
# "Anna Baumann" mit Patient 1 "Bella" und einer echten E-Mail-Adresse.
FIXTURE_BESITZER_ID = 1
FIXTURE_PATIENT_ID = 1


@pytest.fixture
def pg_conn():
    conn = psycopg2.connect(host=PG_HOST, port=PG_PORT, dbname=PG_DB, user=PG_USER, password=PG_PASSWORD)
    conn.autocommit = True
    yield conn
    conn.close()


@pytest.fixture
def scratch_patimpfung(pg_conn):
    """Setzt besitzer.impferinnerung='1' (Opt-in) fuer die Dauer des Tests
    und legt vs_patimpfung-/vs_impfung-Testzeilen an, die am Ende wieder
    entfernt werden (inkl. Zuruecksetzen des Opt-in-Flags)."""
    cur = pg_conn.cursor()
    cur.execute("SELECT impferinnerung FROM vs_besitzer WHERE besitzer_id = %s", (FIXTURE_BESITZER_ID,))
    urspruenglich = cur.fetchone()[0]
    cur.execute("UPDATE vs_besitzer SET impferinnerung = '1' WHERE besitzer_id = %s", (FIXTURE_BESITZER_ID,))

    patimpfung_ids = []
    impfung_ids = []

    def _create(text="AUTOTEST_Testimpfung", tage_bis_faellig=10, ietext=None):
        cur.execute(
            "INSERT INTO vs_patimpfung (patient_id, datum, text, nachimpfung, ie_sent) "
            "VALUES (%s, CURRENT_DATE, %s, CURRENT_DATE + %s, '0') RETURNING patimpfung_id",
            (FIXTURE_PATIENT_ID, text, tage_bis_faellig),
        )
        pid = cur.fetchone()[0]
        patimpfung_ids.append(pid)
        if ietext is not None:
            cur.execute("INSERT INTO vs_impfung (bezeichnung, ietext) VALUES (%s, %s) RETURNING impfung_id", (text, ietext))
            impfung_ids.append(cur.fetchone()[0])
        return pid

    yield _create

    for pid in patimpfung_ids:
        cur.execute("DELETE FROM vs_patimpfung WHERE patimpfung_id = %s", (pid,))
    for iid in impfung_ids:
        cur.execute("DELETE FROM vs_impfung WHERE impfung_id = %s", (iid,))
    cur.execute("UPDATE vs_besitzer SET impferinnerung = %s WHERE besitzer_id = %s", (urspruenglich, FIXTURE_BESITZER_ID))
    cur.close()


def test_faellige_impferinnerung_erscheint_in_liste(api, scratch_patimpfung):
    pid = scratch_patimpfung(text="AUTOTEST_Faellig")
    code, liste = api.get("tools", "impferinnerung-api.php?action=impferinnerung/list")
    assert code == 200
    assert any(ie["id"] == pid for ie in liste)


def test_nicht_faellige_impferinnerung_ausserhalb_vorlauf_fehlt(api, scratch_patimpfung):
    # Weit ausserhalb des Vorlauf-Fensters (Default 30 Tage) faellig.
    # vs_patimpfung.text ist nur varchar(20).
    pid = scratch_patimpfung(text="AUTOTEST_Spaeter", tage_bis_faellig=200)
    code, liste = api.get("tools", "impferinnerung-api.php?action=impferinnerung/list")
    assert code == 200
    assert not any(ie["id"] == pid for ie in liste)


def test_platzhalter_werden_ersetzt(api, scratch_patimpfung):
    pid = scratch_patimpfung(
        text="AUTOTEST_Tollwut",
        ietext="<p>Liebe/r {BESVORNAME} {BESNAME}, {PATNAME} braucht eine Auffrischung am {NACHIMPFUNG}.</p>",
    )
    code, item = api.get("tools", f"impferinnerung-api.php?action=impferinnerung/get/{pid}")
    assert code == 200
    assert "Anna" in item["text_html"]
    assert "Baumann" in item["text_html"]
    assert "Bella" in item["text_html"]
    assert "{BESVORNAME}" not in item["text_html"]
    assert item["email"]


def test_fallback_auf_ie_standard_ohne_passende_vs_impfung(api, scratch_patimpfung):
    pid = scratch_patimpfung(text="AUTOTEST_OhneVorlage")  # kein ietext => kein vs_impfung-Match
    code, item = api.get("tools", f"impferinnerung-api.php?action=impferinnerung/get/{pid}")
    assert code == 200
    assert item["text_plain"]  # Fallback-Text (ie_standard) vorhanden, nicht leer


def test_mark_sent_entfernt_aus_liste(api, scratch_patimpfung):
    pid = scratch_patimpfung(text="AUTOTEST_MarkSent")
    code, data = api.post_json("tools", f"impferinnerung-api.php?action=impferinnerung/mark_sent/{pid}", {})
    assert code == 200, data

    code, liste = api.get("tools", "impferinnerung-api.php?action=impferinnerung/list")
    assert not any(ie["id"] == pid for ie in liste)

    code, item = api.get("tools", f"impferinnerung-api.php?action=impferinnerung/get/{pid}")
    assert item["ie_sent"] is True
