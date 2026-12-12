"""
Regressionstests fuer die DSFinV-K-cash_point_closing-Einreichung, die in
den bestehenden Kassenabrechnung-Abschluss-Flow integriert ist
(vs/tools/kasse-api.php, Phase B des DSFinV-K-Plans, siehe
Plan-Datei außerhalb des Repos).

Rufen tatsaechlich die Fiskaly-DSFinV-K-**Sandbox** auf (kein Mock, wie die
uebrigen TSE-Tests). Gleiche Test-Isolation wie test_kasse_abrechnung.py:
Kasse ist praxisweit, Testdaten ueber "AUTOTEST_"-Praefix + Zukunftsdatum
markiert, Aufraeumen ueber kasse/test_cleanup (raeumt auch die
DSFinV-K-Testeinreichung in der Sandbox mit auf, siehe dortigen Code).
Kein Parallelisieren dieser Datei mit anderen Kasse-Tests (kasse_soll()
haengt sequenziell vom jeweils letzten Tagesabschluss ab).
"""
import pytest


@pytest.fixture
def kasse_cleanup(api):
    yield
    api.delete("tools", "kasse-api.php?action=kasse/test_cleanup")


def test_tse_abschluss_erzeugt_dsfinvk_closing_id(api, api_umsatz, kasse_cleanup):
    code, data = api.post_json("tools", "kasse-api.php?action=kasse/create", {
        "datum": "2026-01-09", "ist": 25, "bemerkung": "AUTOTEST_Dsfinvk1",
    })
    assert code == 201, data
    kasse_id = data["id"]
    code, item = api_umsatz.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id}")

    code, data = api_umsatz.post_json("tools", f"kasse-api.php?action=kasse/update/{kasse_id}", {
        "ist": 25, "bemerkung": "AUTOTEST_Dsfinvk1", "_version": item["_version"], "tse": True,
    })
    assert code == 200, data
    # Best-effort: kann in seltenen Faellen (Netzwerk/Sandbox-Ausfall)
    # fehlschlagen, dann waere dsfinvk_closing_id None und dsfinvk_fehler
    # gesetzt - hier erwarten wir den Normalfall (Sandbox erreichbar).
    assert data["dsfinvk_closing_id"], data.get("dsfinvk_fehler")
    # Export wird jetzt automatisch mit erzeugt (kein manueller Klick auf
    # dsfinvk.php mehr noetig), siehe Datei-Kopfkommentar der
    # Aenderung in kasse-api.php.
    assert data["dsfinvk_export_id"], data.get("dsfinvk_export_fehler")

    code, item2 = api_umsatz.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id}")
    assert item2["dsfinvk_closing_id"] == data["dsfinvk_closing_id"]

    code, exports = api_umsatz.get("tools", "dsfinvk-api.php?action=export/list")
    assert code == 200
    assert any(e["export_id"] == data["dsfinvk_export_id"] for e in exports)


def test_zwei_abschluesse_erzeugen_unterschiedliche_closing_ids(api, api_umsatz, kasse_cleanup):
    code, data = api.post_json("tools", "kasse-api.php?action=kasse/create", {
        "datum": "2026-01-10", "ist": 30, "bemerkung": "AUTOTEST_Dsfinvk2a",
    })
    kasse_id_1 = data["id"]
    code, item = api_umsatz.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id_1}")
    code, data1 = api_umsatz.post_json("tools", f"kasse-api.php?action=kasse/update/{kasse_id_1}", {
        "ist": 30, "bemerkung": "AUTOTEST_Dsfinvk2a", "_version": item["_version"], "tse": True,
    })
    assert code == 200, data1
    assert data1["dsfinvk_closing_id"]

    code, data = api.post_json("tools", "kasse-api.php?action=kasse/create", {
        "datum": "2026-01-11", "ist": 35, "bemerkung": "AUTOTEST_Dsfinvk2b",
    })
    kasse_id_2 = data["id"]
    code, item2 = api_umsatz.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id_2}")
    code, data2 = api_umsatz.post_json("tools", f"kasse-api.php?action=kasse/update/{kasse_id_2}", {
        "ist": 35, "bemerkung": "AUTOTEST_Dsfinvk2b", "_version": item2["_version"], "tse": True,
    })
    assert code == 200, data2
    assert data2["dsfinvk_closing_id"]

    # Fenster-Berechnung: die zweite Einreichung darf nicht dieselbe
    # closing_id wie die erste tragen (jede deckt ihr eigenes Zeitfenster
    # seit dem jeweils letzten eingereichten Abschluss ab).
    assert data2["dsfinvk_closing_id"] != data1["dsfinvk_closing_id"]


def test_dsfinvk_retry_lehnt_bereits_eingereichten_abschluss_ab(api, api_umsatz, kasse_cleanup):
    code, data = api.post_json("tools", "kasse-api.php?action=kasse/create", {
        "datum": "2026-01-12", "ist": 15, "bemerkung": "AUTOTEST_Dsfinvk3",
    })
    kasse_id = data["id"]
    code, item = api_umsatz.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id}")
    code, data = api_umsatz.post_json("tools", f"kasse-api.php?action=kasse/update/{kasse_id}", {
        "ist": 15, "bemerkung": "AUTOTEST_Dsfinvk3", "_version": item["_version"], "tse": True,
    })
    assert code == 200, data
    assert data["dsfinvk_closing_id"]

    code, retry = api_umsatz.post_json("tools", f"kasse-api.php?action=kasse/dsfinvk_retry/{kasse_id}", {})
    assert code == 422, retry


def test_dsfinvk_retry_lehnt_nicht_abgeschlossenen_tagesabschluss_ab(api, api_umsatz, kasse_cleanup):
    code, data = api.post_json("tools", "kasse-api.php?action=kasse/create", {
        "datum": "2026-01-13", "ist": 5, "bemerkung": "AUTOTEST_Dsfinvk4",
    })
    kasse_id = data["id"]

    code, retry = api_umsatz.post_json("tools", f"kasse-api.php?action=kasse/dsfinvk_retry/{kasse_id}", {})
    assert code == 422, retry


def test_dsfinvk_retry_ohne_can_view_umsatz_wird_abgelehnt(api, kasse_cleanup):
    code, data = api.post_json("tools", "kasse-api.php?action=kasse/create", {
        "datum": "2026-01-14", "ist": 5, "bemerkung": "AUTOTEST_Dsfinvk5",
    })
    kasse_id = data["id"]

    code, retry = api.post_json("tools", f"kasse-api.php?action=kasse/dsfinvk_retry/{kasse_id}", {})
    assert code == 403, retry
