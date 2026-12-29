"""
Regressionstests fuer die Kassenabrechnung/Tagesabschluss
(vs/tools/kasse-api.php, Modul "kasse") - Phase 2 des
Kassenbereich-Plans (noch ohne DSFinV-K-Export, siehe Phase 3).

Kasse ist praxisweit, nicht besitzerbezogen - Testdaten werden ueber
"AUTOTEST_" in der Bemerkung gekennzeichnet und ueber kasse/test_cleanup
(hart auf dieses Muster begrenzt) wieder entfernt.

kassenstand_soll()/update haengen sequenziell vom jeweils letzten
ABGESCHLOSSENEN Tagesabschluss ab - diese Tests duerfen deshalb NICHT
parallel mit anderen Kasse-Tests laufen (keine pytest-xdist-Nutzung fuer
dieses Modul).

Tagesabschluss abschliessen und stornieren erfordern nur can_edit. Die
Session-Fixture api (Test-User 'demo') hat can_view_umsatz='0', kann die
Kassenabrechnung aber abschliessen und stornieren. api_umsatz (Systemadmin)
wird fuer die uebrigen Tests mit Umsatzberechtigung verwendet.

Mit konfigurierter Test-TSE wird die Fiskaly-Sandbox angesprochen.
Ohne TSE werden die Buchungen ohne Transaktions-ID geprüft.
"""
import pytest


@pytest.fixture
def kasse_cleanup(api):
    yield
    api.delete("tools", "kasse-api.php?action=kasse/test_cleanup")


def test_create_ohne_tse_ist_noch_nicht_abgeschlossen(api, kasse_cleanup):
    code, data = api.post_json("tools", "kasse-api.php?action=kasse/create", {
        "datum": "2026-01-01", "ist": 100, "bemerkung": "AUTOTEST_Kasse1",
    })
    assert code == 201, data
    kasse_id = data["id"]

    code, item = api.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id}")
    assert code == 200
    assert item["abgeschlossen"] is False
    assert item["ist"] == 100
    assert "soll_info" in item


def test_zweite_kassenabrechnung_am_gleichen_tag_wird_abgelehnt(api, kasse_cleanup):
    # vs_kasse hat "con_datum" (UNIQUE auf datum) - pro Tag nur eine
    # Kassenabrechnung. Regressionsfall: die fehlgeschlagene INSERT-Query
    # lief vorher ungeprueft in fetch_row() und crashte mit
    # "pg_fetch_row(): ... false given" statt einer verstaendlichen 422.
    code, data = api.post_json("tools", "kasse-api.php?action=kasse/create", {
        "datum": "2026-01-09", "ist": 10, "bemerkung": "AUTOTEST_KasseDoppelt",
    })
    assert code == 201, data

    code, data = api.post_json("tools", "kasse-api.php?action=kasse/create", {
        "datum": "2026-01-09", "ist": 20, "bemerkung": "AUTOTEST_KasseDoppelt_zweiter",
    })
    assert code == 422, data
    assert "error" in data
    assert "pg_fetch_row" not in data["error"]


def test_plain_update_ohne_can_view_umsatz_moeglich(api, kasse_cleanup):
    code, data = api.post_json("tools", "kasse-api.php?action=kasse/create", {
        "datum": "2026-01-02", "ist": 50, "bemerkung": "AUTOTEST_Kasse2",
    })
    assert code == 201, data
    kasse_id = data["id"]
    code, item = api.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id}")

    code, data = api.post_json("tools", f"kasse-api.php?action=kasse/update/{kasse_id}", {
        "ist": 55, "bemerkung": "AUTOTEST_Kasse2_geaendert", "_version": item["_version"], "tse": False,
    })
    assert code == 200, data

    code, item2 = api.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id}")
    assert item2["ist"] == 55
    assert item2["bemerkung"] == "AUTOTEST_Kasse2_geaendert"
    assert item2["abgeschlossen"] is False


def test_tse_abschluss_und_storno_ohne_can_view_umsatz_moeglich(api, kasse_cleanup):
    code, data = api.post_json("tools", "kasse-api.php?action=kasse/create", {
        "datum": "2026-01-03", "ist": 10, "bemerkung": "AUTOTEST_Kasse3",
    })
    assert code == 201, data
    kasse_id = data["id"]
    code, item = api.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id}")

    code, data = api.post_json("tools", f"kasse-api.php?action=kasse/update/{kasse_id}", {
        "ist": 10, "bemerkung": "AUTOTEST_Kasse3", "_version": item["_version"], "tse": True,
    })
    assert code == 200, data
    assert data["kasseb_id_anfangsbestand"]

    code, abgeschlossen = api.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id}")
    assert code == 200
    assert abgeschlossen["abgeschlossen"] is True
    assert abgeschlossen["kann_stornieren"] is True

    code, data = api.post_json("tools", f"kasse-api.php?action=kasse/storno/{kasse_id}", {})
    assert code == 200, data

    code, storniert = api.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id}")
    assert code == 200
    assert storniert["storno"] is True


def test_tse_abschluss_bucht_anfangsbestand_und_erzeugt_tse_transaktion(api, pruefe_tse_id, api_umsatz, kasse_cleanup):
    code, data = api.post_json("tools", "kasse-api.php?action=kasse/create", {
        "datum": "2026-01-04", "ist": 20, "bemerkung": "AUTOTEST_Kasse4",
    })
    assert code == 201, data
    kasse_id = data["id"]
    code, item = api_umsatz.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id}")
    assert code == 200

    code, data = api_umsatz.post_json("tools", f"kasse-api.php?action=kasse/update/{kasse_id}", {
        "ist": 20, "bemerkung": "AUTOTEST_Kasse4", "_version": item["_version"], "tse": True,
    })
    assert code == 200, data
    assert data["kasseb_id_anfangsbestand"]

    code, item2 = api_umsatz.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id}")
    assert item2["abgeschlossen"] is True
    pruefe_tse_id(item2["anfangsbestand_transaction_id"])

    # Erneutes Abschliessen wird abgelehnt.
    code, data = api_umsatz.post_json("tools", f"kasse-api.php?action=kasse/update/{kasse_id}", {
        "ist": 20, "bemerkung": "AUTOTEST_Kasse4", "_version": item2["_version"], "tse": True,
    })
    assert code == 422


def test_zweiter_abschluss_bucht_zusaetzlich_differenzsollist(api, pruefe_tse_id, api_umsatz, kasse_cleanup):
    # Erster Abschluss dieses Tests (etabliert eine Vortag-Basis fuer den
    # zweiten). Ob es GLOBAL der allererste Abschluss ueberhaupt ist, haengt
    # vom DB-Zustand ab (andere Tests raeumen zwar auf, aber das hier bewusst
    # nicht vorausgesetzt) - deshalb wird unten nur relativ (kasse_id_2
    # gegenueber kasse_id_1) geprueft, nicht auf differenz-is-None.
    code, data = api.post_json("tools", "kasse-api.php?action=kasse/create", {
        "datum": "2026-01-05", "ist": 30, "bemerkung": "AUTOTEST_Kasse5a",
    })
    assert code == 201, data
    kasse_id_1 = data["id"]
    code, item = api_umsatz.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id_1}")
    code, data = api_umsatz.post_json("tools", f"kasse-api.php?action=kasse/update/{kasse_id_1}", {
        "ist": 30, "bemerkung": "AUTOTEST_Kasse5a", "_version": item["_version"], "tse": True,
    })
    assert code == 200, data

    # Zweiter Abschluss: Soll sollte jetzt vom ersten (ist=30) ausgehen.
    code, soll = api.get("tools", "kasse-api.php?action=kasse/soll")
    assert soll["ist_erster_abschluss"] is False
    assert soll["vortag"] == 30

    code, data = api.post_json("tools", "kasse-api.php?action=kasse/create", {
        "datum": "2026-01-06", "ist": 35, "bemerkung": "AUTOTEST_Kasse5b",
    })
    assert code == 201, data
    kasse_id_2 = data["id"]
    code, item2 = api_umsatz.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id_2}")
    code, data = api_umsatz.post_json("tools", f"kasse-api.php?action=kasse/update/{kasse_id_2}", {
        "ist": 35, "bemerkung": "AUTOTEST_Kasse5b", "_version": item2["_version"], "tse": True,
    })
    assert code == 200, data
    assert data["differenz"] == 5.0  # 35 (ist) - 30 (soll, da keine Bewegungen/Einnahmen dazwischen)

    code, item2_final = api_umsatz.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id_2}")
    pruefe_tse_id(item2_final["sollist_transaction_id"])
    pruefe_tse_id(item2_final["anfangsbestand_transaction_id"])


def test_storno_nur_fuer_letzten_abschluss_moeglich(api, api_umsatz, kasse_cleanup):
    # Zwei Abschluesse nacheinander.
    code, data = api.post_json("tools", "kasse-api.php?action=kasse/create", {
        "datum": "2026-01-07", "ist": 40, "bemerkung": "AUTOTEST_Kasse6a",
    })
    assert code == 201, data
    kasse_id_1 = data["id"]
    code, item = api_umsatz.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id_1}")
    code, data = api_umsatz.post_json("tools", f"kasse-api.php?action=kasse/update/{kasse_id_1}", {
        "ist": 40, "bemerkung": "AUTOTEST_Kasse6a", "_version": item["_version"], "tse": True,
    })
    assert code == 200, data

    code, data = api.post_json("tools", "kasse-api.php?action=kasse/create", {
        "datum": "2026-01-08", "ist": 45, "bemerkung": "AUTOTEST_Kasse6b",
    })
    assert code == 201, data
    kasse_id_2 = data["id"]
    code, item2 = api_umsatz.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id_2}")
    code, data = api_umsatz.post_json("tools", f"kasse-api.php?action=kasse/update/{kasse_id_2}", {
        "ist": 45, "bemerkung": "AUTOTEST_Kasse6b", "_version": item2["_version"], "tse": True,
    })
    assert code == 200, data

    # Auch bei identischer Sekunde muss der zweite Abschluss den Sollwert liefern.
    code, soll = api.get("tools", "kasse-api.php?action=kasse/soll")
    assert code == 200 and soll["vortag"] == 45, soll

    # Der AELTERE der beiden darf nicht storniert werden (neuerer existiert).
    code, item1_final = api_umsatz.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id_1}")
    assert item1_final["kann_stornieren"] is False

    code, data = api_umsatz.post_json("tools", f"kasse-api.php?action=kasse/storno/{kasse_id_1}", {})
    assert code == 422

    # Der NEUERE darf storniert werden.
    code, item2_final = api_umsatz.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id_2}")
    assert item2_final["kann_stornieren"] is True

    code, data = api_umsatz.post_json("tools", f"kasse-api.php?action=kasse/storno/{kasse_id_2}", {})
    assert code == 200, data

    code, item2_storniert = api.get("tools", f"kasse-api.php?action=kasse/get/{kasse_id_2}")
    assert item2_storniert["storno"] is True
    code, soll = api.get("tools", "kasse-api.php?action=kasse/soll")
    assert code == 200 and soll["vortag"] == 40, soll
