"""
Regressionstests fuer den "Offene Behandlungen"-Report
(vs/kartei/offene-behandlungen-api.php).

Reiner Lese-Report (kein Anlegen/Bearbeiten/Loeschen in dieser API). Wie bei
Impferinnerungen (siehe test_impferinnerung.py) gibt es fuer vs_behandlung
keinen App-eigenen Endpunkt, der eine offene Behandlung mit frei waehlbarem
"offen"-Betrag anlegt (kartei-api.php bucht Behandlungen ueber
Positionen/Leistungen, nicht direkt) - deshalb Ausnahme von der
"kein Raw-SQL"-Regel, Fixture verbindet direkt per psycopg2 und raeumt die
eigene Zeile wieder auf.
"""
import os
import psycopg2
import pytest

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
def scratch_offene_behandlung(pg_conn):
    cur = pg_conn.cursor()
    ids = []

    def _create(offen, rechnung_id=0, diagnose="AUTOTEST_OffeneBeh"):
        cur.execute(
            "INSERT INTO vs_behandlung (patient_id, rechnung_id, datum, diagnose, offen) "
            "VALUES (%s, %s, CURRENT_DATE, %s, %s) RETURNING behandlung_id",
            (FIXTURE_PATIENT_ID, rechnung_id, diagnose, offen),
        )
        bid = cur.fetchone()[0]
        ids.append(bid)
        return bid

    yield _create

    for bid in ids:
        cur.execute("DELETE FROM vs_behandlung WHERE behandlung_id = %s", (bid,))
    cur.close()


def test_offene_behandlung_wird_je_besitzer_aggregiert(api, scratch_offene_behandlung):
    scratch_offene_behandlung(25.50)
    scratch_offene_behandlung(10.00)

    code, data = api.get("kartei", "offene-behandlungen-api.php?action=offene_behandlungen/list")
    assert code == 200, data
    eintrag = next(i for i in data["items"] if i["besitzer_id"] == FIXTURE_BESITZER_ID)
    assert eintrag["anzahl"] >= 2
    assert eintrag["offen_summe"] >= 35.5
    assert eintrag["name"] == "Baumann"


def test_bereits_abgerechnete_behandlung_erscheint_nicht(api, scratch_offene_behandlung):
    scratch_offene_behandlung(99.00, rechnung_id=1)

    code, data = api.get("kartei", "offene-behandlungen-api.php?action=offene_behandlungen/list")
    assert code == 200, data
    for item in data["items"]:
        assert item["offen_summe"] != 99.0


def test_quittungs_sentinel_erscheint_nicht(api, scratch_offene_behandlung):
    # Regressionsfall: das Original prueft nur "rechnung_id < 1" und wuerde
    # das Quittungs-Sentinel (-1000 und kleiner) faelschlich mitzaehlen -
    # die neue Query ergaenzt "rechnung_id > -1000".
    scratch_offene_behandlung(77.00, rechnung_id=-1000)

    code, data = api.get("kartei", "offene-behandlungen-api.php?action=offene_behandlungen/list")
    assert code == 200, data
    for item in data["items"]:
        assert item["offen_summe"] != 77.0


def test_minimal_offene_behandlung_wird_nicht_mitgezaehlt(api, scratch_offene_behandlung):
    # offen <= 0.02 gilt als beglichen (Rundungsdifferenzen), wie im Original.
    scratch_offene_behandlung(0.01)

    code, data = api.get("kartei", "offene-behandlungen-api.php?action=offene_behandlungen/list")
    assert code == 200, data
    for item in data["items"]:
        assert item["offen_summe"] != 0.01
