"""
Gemeinsame Fixtures fuer die Regressionstests der Karteikarte/
Besitzerkarte/Patientenkarte (vs/kartei/*-api.php, vs/tools/
lagerbestand-api.php).

Diese Tests laufen als Schwarzkasten-Tests direkt gegen die laufende
Docker-Umgebung (nginx+php-fpm+postgres, siehe docker-compose.yml) und die
vorhandene "demo"-Datenbank - NICHT gegen eine isolierte Test-DB. Deshalb:

- Niemals rohe SQL-DELETE/UPDATE-Befehle gegen die DB absetzen. Jeder Test,
  der Daten anlegt, muss sie am Ende ueber die App-eigenen delete-Endpunkte
  wieder entfernen (siehe die *_scratch-Fixtures unten, die das automatisch
  im Teardown erledigen).
- Alle selbst angelegten Datensaetze bekommen den Namens-Praefix
  "AUTOTEST_", damit sie im Zweifel leicht wiederzufinden/aufzuraeumen sind
  (siehe cleanup_leftover_autotest_data.py im selben Verzeichnis fuer den
  Fall, dass ein Testlauf abgebrochen wurde und Reste hinterlassen hat).
- Tests, die sich auf vorhandene demo-data.sql-Datensaetze verlassen (z.B.
  "Behandlung 1 hat bereits eine Rechnung"), sind bewusst so geschrieben,
  weil die demo-DB ein fester, reproduzierbarer Datensatz ist - siehe die
  FIXTURE_*-Konstanten unten fuer die Stellen, an denen das passiert.
"""
import os
import pytest
import requests

BASE_URL = os.environ.get("VETSOFT_TEST_BASE_URL", "http://localhost:8080")
DB_NAME = os.environ.get("VETSOFT_TEST_DB", "demo")
LOGIN_USER = os.environ.get("VETSOFT_TEST_USER", "demo")
LOGIN_PW = os.environ.get("VETSOFT_TEST_PW", "demo")
SYSADMIN_USER = os.environ.get("VETSOFT_TEST_SYSADMIN_USER", "vetsoft")
SYSADMIN_PW = os.environ.get("VETSOFT_TEST_SYSADMIN_PW", "vetsoft")

# Feste, aus demo-data.sql bekannte Datensaetze (siehe Kommentar oben) -
# falls sich der Demo-Datenbestand aendert, muessen diese IDs hier
# nachgezogen werden.
FIXTURE_PATIENT_ID = 1  # "Bella", hat mehrere Behandlungen
FIXTURE_BESITZER_ID = 1  # "Anna Baumann"
FIXTURE_BEHANDLUNG_MIT_RECHNUNG = 1  # rechnung_id=1
FIXTURE_BEHANDLUNG_OHNE_RECHNUNG = 3  # laut demo-data.sql rechnung_id=0; in benutzten Demo-DBs nicht garantiert,
                                      # fuer "ohne Rechnung"-Pruefungen scratch_behandlung nehmen


@pytest.fixture(scope="session")
def http_session():
    s = requests.Session()
    s.get(f"{BASE_URL}/home/switch_db.php", params={"db": DB_NAME})
    r = s.post(f"{BASE_URL}/home/login_form.php", data={
        "action": "a_control_pw", "user": LOGIN_USER, "pwort": LOGIN_PW, "submit": "Anmelden",
    })
    assert r.status_code == 200, "Login fehlgeschlagen - laeuft die Docker-Umgebung? (docker compose up)"
    return s


class Api:
    """Duenner Wrapper um requests fuer die *-api.php-Endpunkte."""

    def __init__(self, session):
        self.session = session

    def call(self, base, path, method="GET", **kw):
        r = self.session.request(method, f"{BASE_URL}/{base}/{path}", **kw)
        try:
            return r.status_code, r.json()
        except ValueError:
            return r.status_code, r.text

    def get(self, base, path, **kw):
        return self.call(base, path, "GET", **kw)

    def post_json(self, base, path, payload, **kw):
        return self.call(base, path, "POST", headers={"Content-Type": "application/json"}, data=__import__("json").dumps(payload), **kw)

    def put_json(self, base, path, payload, **kw):
        return self.call(base, path, "PUT", headers={"Content-Type": "application/json"}, data=__import__("json").dumps(payload), **kw)

    def delete(self, base, path, **kw):
        return self.call(base, path, "DELETE", **kw)


@pytest.fixture(scope="session")
def api(http_session):
    return Api(http_session)


@pytest.fixture(scope="session")
def http_session_umsatz():
    """Eigene Session als 'vetsoft'-User (can_view_umsatz='1') - der normale
    Test-User 'demo' hat can_view_umsatz='0' und kann daher keine
    Umsatzauswertungen oder Buchhaltungsexporte abrufen. Kassenabschluss und
    Storno verlangen nur can_edit (siehe kasse-api.php)."""
    s = requests.Session()
    s.get(f"{BASE_URL}/home/switch_db.php", params={"db": DB_NAME})
    r = s.post(f"{BASE_URL}/home/login_form.php", data={
        "action": "a_control_pw", "user": SYSADMIN_USER, "pwort": SYSADMIN_PW, "submit": "Anmelden",
    })
    assert r.status_code == 200, f"Login als '{SYSADMIN_USER}' fehlgeschlagen"
    return s


@pytest.fixture(scope="session")
def api_umsatz(http_session_umsatz):
    return Api(http_session_umsatz)


@pytest.fixture(scope="session")
def pruefe_tse_id(api_umsatz):
    """Prüft Signaturen gegen die Konfiguration, unabhängig vom Buchungsergebnis."""
    code, eintraege = api_umsatz.get("admin", "admin-api.php?action=config/list&menu_class=System:Allgemein")
    assert code == 200
    ids = {v["var_name"]: bool(v["var_value"]) for v in eintraege
           if v["var_name"] in ("tse_id", "client_id")}
    assert len(ids) == 2, "TSE-Konfiguration unvollständig"
    assert ids["tse_id"] == ids["client_id"], "TSE nur teilweise eingerichtet"

    def pruefen(transaction_id):
        if ids["tse_id"]:
            assert transaction_id, "TSE-Transaktion fehlt"
        else:
            assert transaction_id is None, "Unerwartete Transaktion ohne TSE"

    return pruefen


@pytest.fixture
def scratch_besitzer(api):
    """Legt einen Test-Besitzer an (kartei-api.php) und loescht ihn
    nach dem Test wieder - ueber die App-API, nie per Raw-SQL."""
    created_ids = []

    def _create(**overrides):
        payload = {
            "name": "AUTOTEST_Besitzer", "vorname": "Test", "strasse": "Teststr. 1",
            "plz": "00000", "wohnort": "Testort",
        }
        payload.update(overrides)
        code, data = api.post_json("kartei", "kartei-api.php?action=besitzer/create", payload)
        assert code == 201, data
        created_ids.append(data["id"])
        return data["id"]

    yield _create

    for bid in created_ids:
        api.delete("kartei", f"kartei-api.php?action=besitzer/delete/{bid}")


@pytest.fixture
def scratch_patient(api):
    """Legt einen Test-Patienten an und loescht ihn nach dem Test wieder."""
    created_ids = []

    def _create(besitzer_id, **overrides):
        payload = {
            "besitzer_id": besitzer_id, "name": "AUTOTEST_Tier", "tierart": "Hund",
            "rasse": "", "farbe": "", "geschlecht": "", "geburtstag": "", "gewicht": 0,
        }
        payload.update(overrides)
        code, data = api.post_json("kartei", "kartei-api.php?action=patient/create", payload)
        assert code == 201, data
        created_ids.append(data["id"])
        return data["id"]

    yield _create

    for pid in created_ids:
        api.delete("kartei", f"kartei-api.php?action=patient/delete/{pid}")


@pytest.fixture
def scratch_behandlung(api):
    """Legt eine Test-Behandlung fuer einen bestehenden Patienten an und
    loescht sie nach dem Test wieder (falls sie dann noch loeschbar ist -
    Tests, die die Behandlung bewusst behalten/aendern, kuemmern sich selbst
    um Positionen etc., bevor der Teardown greift)."""
    created_ids = []

    def _create(patient_id, **overrides):
        payload = {
            "patient_id": patient_id, "datum": "2026-01-01", "diagnose": "AUTOTEST",
            "tierarzt": "", "wiederbestellt": "", "pat_gewicht": 0, "abgeschlossen": False,
            "text": "AUTOTEST",
        }
        payload.update(overrides)
        code, data = api.post_json("kartei", "karteikarte-api.php?action=behandlung/create", payload)
        assert code == 201, data
        created_ids.append(data["id"])
        return data["id"]

    yield _create

    for bid in created_ids:
        # Positionen (falls vorhanden) zuerst entfernen, sonst blockiert die
        # Abhaengigkeits-Pruefung das Aufraeumen selbst.
        code, positions = api.get("kartei", f"karteikarte-api.php?action=behposition/list&behandlung_id={bid}")
        if code == 200 and isinstance(positions, dict):
            for p in positions.get("items", []):
                api.delete("kartei", f"karteikarte-api.php?action=behposition/delete/{p['id']}")
        api.delete("kartei", f"karteikarte-api.php?action=behandlung/delete/{bid}")


@pytest.fixture
def scratch_rechnung(api):
    """Legt eine Test-Rechnung an (rechnung-api.php) und raeumt sie nach
    dem Test wieder auf. Ohne dieses Aufraeumen wuerde jede Test-Rechnung
    dauerhaft eine echte fortlaufende Rechnungsnummer verbrauchen. Rechnung
    hat kein "Loeschen" mehr (auf Nutzerwunsch abgeschafft - siehe Plan,
    GoBD-Luecken-Risiko in der fortlaufenden Rechnungsnummer): Aufraeumen
    laeuft deshalb ueber denselben AUTOTEST_-gehaerteten Testendpunkt wie
    rechnung_zahlung_cleanup (rechnung/test_cleanup), nicht mehr ueber
    rechnung/delete."""
    created_ids = []
    besitzer_ids = set()

    def _create(besitzer_id, **overrides):
        payload = {
            "besitzer_id": besitzer_id, "rechnungdatum": "2026-01-01",
            "ausgabeart": "d", "zahlfrist": "2026-01-15",
        }
        payload.update(overrides)
        code, data = api.post_json("rechnung", "rechnung-api.php?action=rechnung/create", payload)
        assert code == 201, data
        created_ids.append(data["id"])
        besitzer_ids.add(besitzer_id)
        return data["id"]

    yield _create

    for bid in besitzer_ids:
        api.delete("rechnung", f"rechnung-api.php?action=rechnung/test_cleanup&besitzer_id={bid}")


@pytest.fixture
def rechnung_zahlung_cleanup(api):
    """Fuer Tests, die zusaetzlich zu einer Rechnung auch Zahlungen/Storno
    erzeugen (test_rechnung_bezahlung.py, test_rechnung_storno.py): die
    kann_loeschen-Regel blockiert rechnung/delete bewusst dauerhaft, sobald
    irgendeine Zahlung existiert (siehe "Review-Punkt" im Plan - das bleibt
    Absicht, keine zukuenftige Lockerung). Diese Fixture ruft deshalb VOR den
    normalen scratch_rechnung/scratch_behandlung/scratch_besitzer-Teardowns
    einen Test-only-Endpunkt auf (rechnung/test_cleanup, serverseitig hart an
    den AUTOTEST_-Namenspraefix gekoppelt), der Zahlungs-/Storno-/TSE-Spuren
    fuer den Besitzer entfernt - danach greifen die normalen scratch_*-
    Fixtures wieder unveraendert. In der Testfunktion NACH scratch_rechnung
    (und den anderen scratch_*-Fixtures) im Signaturaufruf anfordern, damit
    pytest sie zuerst (LIFO) abbaut: register(besitzer_id) direkt nach dem
    Anlegen des Besitzers aufrufen."""
    besitzer_ids = []

    def _register(besitzer_id):
        besitzer_ids.append(besitzer_id)
        return besitzer_id

    yield _register

    for bid in besitzer_ids:
        api.delete("rechnung", f"rechnung-api.php?action=rechnung/test_cleanup&besitzer_id={bid}")


def pytest_configure(config):
    # siehe test_scilvip_order_26.py: markiert Tests, die kurzzeitig eine
    # echte Datei auf der per CIFS gemounteten scil-vIP-Praxisfreigabe
    # anlegen (nicht Teil des normalen Laufs, bewusst nicht per Default-Filter
    # ausgeschlossen - siehe README, wie/wann diese Tests laufen sollen).
    config.addinivalue_line("markers", "scilvip_live_share: schreibt kurzzeitig auf die echte scil-vIP-Netzwerkfreigabe")


@pytest.fixture
def dsfinvk_kasse(api):
    """Der Anfangsbestand gehört zum Folgetag. Der erste Tag braucht einen eigenen Beleg."""
    assert DB_NAME == "demo"
    try:
        code, data = api.post_json("tools", "kassenbewegung-api.php?action=bewegung/create", {
            "datum": "2026-01-01", "bewegungsart": "Privateinlage",
            "betrag": 1, "beschreibung": "AUTOTEST_DSFinVK",
        })
        assert code == 201, data
        yield
    finally:
        api.delete("tools", "kasse-api.php?action=kasse/test_cleanup")
        api.delete("tools", "kassenbewegung-api.php?action=bewegung/test_cleanup")
