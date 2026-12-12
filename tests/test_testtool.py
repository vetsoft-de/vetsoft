"""
Regressionstests fuer das Testtool (vs/admin/testtool-api.php).

Sicherheitskritisch (fuehrt einen echten Shell-Prozess/pytest-Lauf aus) -
deshalb zwei unabhaengige Gates: is_sysadmin UND die aktive Session-DB darf
nicht 'neu' (Produktiv) sein. Das Produktiv-Gate wird hier getestet, OHNE
jemals tatsaechlich mit gueltigen Zugangsdaten gegen vetsoft_neu einzuloggen
(die Testsuite kennt/darf keine echten Praxis-Zugangsdaten verwenden) - eine
eigene, kurzlebige Session ruft nur switch_db.php?db=neu auf (das laut
eigenem Code-Kommentar dort ohnehin sofort user/pw aus der Session wirft)
und prueft, dass die API schon VOR jedem Login-Versuch mit der spezifischen
Produktiv-Fehlermeldung ablehnt - nicht mit einem generischen 401.

test_zwei_parallele_laeufe_werden_serialisiert deckt einen echten,
live beobachteten Vorfall ab: mehrere ueberlappende Testlaeufe haben
zusammen mit dem urspruenglichen proc_open-Zwei-Pipes-Deadlock (stdout
komplett lesen, bevor stderr gelesen wird) einen Lauf minutenlang haengen
lassen und dabei alle php-fpm-Worker (nur wenige, geteilt mit der gesamten
App) blockiert - sah live wie ein abgestuerzter Container aus. Fix: stderr
wird nach stdout umgeleitet (eine Pipe, kein Deadlock moeglich) UND ein
flock()-Lock verhindert von vornherein ueberlappende Laeufe.
"""
import threading
import time

import requests

from conftest import BASE_URL, DB_NAME, SYSADMIN_PW, SYSADMIN_USER, Api


def test_list_ohne_sysadmin_wird_abgelehnt(api):
    code, data = api.get("admin", "testtool-api.php?action=test/list")
    assert code == 403, data


def test_list_als_sysadmin_zeigt_vorhandene_testdateien(api_umsatz):
    code, data = api_umsatz.get("admin", "testtool-api.php?action=test/list")
    assert code == 200, data
    assert "test_testtool.py" in data["files"]
    assert "test_migrationstool.py" in data["files"]


def test_run_unbekannte_datei_wird_abgelehnt(api_umsatz):
    code, data = api_umsatz.post_json("admin", "testtool-api.php?action=test/run", {
        "files": ["../../../../etc/passwd"],
    })
    assert code == 404, data


def test_run_ohne_auswahl_wird_abgelehnt(api_umsatz):
    code, data = api_umsatz.post_json("admin", "testtool-api.php?action=test/run", {"files": []})
    assert code == 422, data


def test_run_ohne_sysadmin_wird_abgelehnt(api):
    code, data = api.post_json("admin", "testtool-api.php?action=test/run", {"all": True})
    assert code == 403, data


def test_produktiv_datenbank_wird_hart_abgelehnt():
    """Eigene, kurzlebige Session - schaltet auf 'neu', OHNE sich dort
    einzuloggen (siehe Docstring oben). Erwartet die spezifische
    Produktiv-Fehlermeldung, nicht nur irgendein Fehlschlagen."""
    s = requests.Session()
    s.get(f"{BASE_URL}/home/switch_db.php", params={"db": "neu"})

    r = s.get(f"{BASE_URL}/admin/testtool-api.php?action=test/list")
    assert r.status_code == 403
    assert "Produktiv" in r.json()["error"]


def test_run_kleiner_testdatei_liefert_ergebnis(api_umsatz):
    code, data = api_umsatz.post_json("admin", "testtool-api.php?action=test/run", {
        "files": ["test_merge_placeholders.py"],
    })
    assert code == 200, data
    assert data["success"] is True
    assert data["exit_code"] == 0
    assert "passed" in data["output"]


def _neue_vetsoft_session():
    """Eigene, unabhaengige Session (eigene PHPSESSID) - wichtig fuer den
    Parallelitaets-Test unten: zwei Requests mit DERSELBEN Session werden
    durch PHPs eigenes Session-File-Locking schon automatisch serialisiert
    (session_start() blockiert, bis die vorherige Anfrage mit dieser Session
    fertig ist) - das wuerde den eigenen flock()-Lock im Testtool unsichtbar
    machen, weil nie zwei echte Anfragen gleichzeitig im Code ankaemen."""
    s = requests.Session()
    s.get(f"{BASE_URL}/home/switch_db.php", params={"db": DB_NAME})
    r = s.post(f"{BASE_URL}/home/login_form.php", data={
        "action": "a_control_pw", "user": SYSADMIN_USER, "pwort": SYSADMIN_PW, "submit": "Anmelden",
    })
    assert r.status_code == 200
    return Api(s)


def test_zwei_parallele_laeufe_werden_serialisiert():
    """Siehe Modul-Docstring - reproduziert den live beobachteten
    Ueberlappungsfall gezielt: zwei Laeufe (zwei UNABHAENGIGE Sessions)
    gleichzeitig angestossen, einer muss mit 409 abgelehnt werden, waehrend
    der andere noch laeuft."""
    api_a = _neue_vetsoft_session()
    api_b = _neue_vetsoft_session()
    results = {}

    def _run(key, api, files):
        code, data = api.post_json("admin", "testtool-api.php?action=test/run", {
            "files": files,
        })
        results[key] = (code, data)

    # t1 bekommt mehrere Dateien (laenger laufend), damit t1 seinen Lock
    # sicher noch haelt, wenn t2 kurz danach startet - sonst waere der Test
    # ein reines Timing-Rennen (beide Einzel-Laeufe sind < 1,5s schnell).
    t1 = threading.Thread(target=_run, args=("a", api_a, ["test_migrationstool.py", "test_rechnung_angaben.py"]))
    t2 = threading.Thread(target=_run, args=("b", api_b, ["test_merge_placeholders.py"]))
    t1.start()
    time.sleep(0.3)
    t2.start()
    t1.join(timeout=30)
    t2.join(timeout=30)

    codes = {results["a"][0], results["b"][0]}
    assert 200 in codes, results
    assert 409 in codes, results
