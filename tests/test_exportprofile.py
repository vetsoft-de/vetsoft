"""Regressionstests fuer frei konfigurierbare CSV-Exportprofile."""

import csv
import io
import uuid

import pytest

from conftest import BASE_URL


@pytest.fixture
def exportprofil_cleanup(api_umsatz):
    ids = []
    yield ids
    for profil_id in ids:
        api_umsatz.delete("tools", f"exportprofile-api.php?action=profil/delete/{profil_id}")


def test_exportprofile_sind_nur_mit_umsatzberechtigung_lesbar(api, api_umsatz):
    code, _ = api.get("tools", "exportprofile-api.php?action=profil/meta")
    assert code == 403

    code, meta = api_umsatz.get("tools", "exportprofile-api.php?action=profil/meta")
    assert code == 200, meta
    assert set(meta["gruppen"]) == {"behandlungserloese", "zahlungen", "kassenbewegungen"}
    assert "betrag" in meta["felder"]
    assert meta["standard"]["spalten"]


def test_exportprofil_seite_und_navigation(http_session_umsatz):
    r = http_session_umsatz.get(f"{BASE_URL}/tools/exportprofile.php")
    assert r.status_code == 200, r.text
    assert "CSV-Exportprofile" in r.text
    assert "Datenbausteine" in r.text
    assert "Ausgabeformat" in r.text
    assert "Vorschau und Download" in r.text
    assert "const EXPORT_META" in r.text

    nav = http_session_umsatz.get(f"{BASE_URL}/tools/ustva.php").text
    assert '../tools/exportprofile.php"' in nav
    assert "CSV-Exportprofile</a>" in nav


def test_exportprofil_anlegen_aendern_und_loeschen(api_umsatz, exportprofil_cleanup):
    name = "AUTOTEST_Exportprofil_" + uuid.uuid4().hex[:8]
    konfiguration = {
        "gruppen": ["behandlungserloese"],
        "spalten": [
            {"feld": "datum", "titel": "Leistungsdatum"},
            {"feld": "betrag", "titel": "Erlös"},
            {"feld": "soll_haben", "titel": "S/H"},
        ],
        "format": {
            "trennzeichen": "semikolon",
            "kodierung": "utf-8",
            "kopfzeile": True,
            "datum": "dd.mm.jjjj",
            "dezimaltrennzeichen": ",",
            "tausendertrennzeichen": "",
            "betrag_vorzeichen": "mit_vorzeichen",
            "zeilenende": "crlf",
        },
    }

    code, data = api_umsatz.post_json("tools", "exportprofile-api.php?action=profil/create", {
        "bezeichnung": name,
        "konfiguration": konfiguration,
    })
    assert code == 201, data
    profil_id = data["id"]
    exportprofil_cleanup.append(profil_id)

    code, doppelt = api_umsatz.post_json("tools", "exportprofile-api.php?action=profil/create", {
        "bezeichnung": name.lower(),
        "konfiguration": konfiguration,
    })
    assert code == 409, doppelt

    code, liste = api_umsatz.get("tools", "exportprofile-api.php?action=profil/list")
    assert code == 200, liste
    assert any(item["id"] == profil_id and item["bezeichnung"] == name for item in liste["items"])

    code, geladen = api_umsatz.get("tools", f"exportprofile-api.php?action=profil/get/{profil_id}")
    assert code == 200, geladen
    assert geladen["konfiguration"]["spalten"][0]["titel"] == "Leistungsdatum"
    version = geladen["_version"]

    geaendert = dict(konfiguration)
    geaendert["format"] = dict(konfiguration["format"], kodierung="utf-8-bom", datum="jjjj-mm-tt")
    code, aktualisiert = api_umsatz.put_json(
        "tools", f"exportprofile-api.php?action=profil/update/{profil_id}",
        {"bezeichnung": name + "_neu", "konfiguration": geaendert, "_version": version},
    )
    assert code == 200, aktualisiert

    code, geladen = api_umsatz.get("tools", f"exportprofile-api.php?action=profil/get/{profil_id}")
    assert code == 200, geladen
    assert geladen["bezeichnung"] == name + "_neu"
    assert geladen["konfiguration"]["format"]["datum"] == "jjjj-mm-tt"

    code, geloescht = api_umsatz.delete("tools", f"exportprofile-api.php?action=profil/delete/{profil_id}")
    assert code == 200, geloescht
    exportprofil_cleanup.remove(profil_id)
    code, _ = api_umsatz.get("tools", f"exportprofile-api.php?action=profil/get/{profil_id}")
    assert code == 404


def test_exportprofil_weist_unbekannte_bausteine_und_spalten_ab(api_umsatz):
    basis = {
        "bezeichnung": "AUTOTEST_Exportprofil_ungueltig_" + uuid.uuid4().hex[:8],
        "konfiguration": {
            "gruppen": ["nicht_vorhanden"],
            "spalten": [{"feld": "datum", "titel": "Datum"}],
        },
    }
    code, data = api_umsatz.post_json("tools", "exportprofile-api.php?action=profil/create", basis)
    assert code == 422, data

    basis["konfiguration"] = {
        "gruppen": ["zahlungen"],
        "spalten": [{"feld": "steuersatz", "titel": "Steuersatz"}],
    }
    code, data = api_umsatz.post_json("tools", "exportprofile-api.php?action=profil/create", basis)
    assert code == 422, data
    assert "gehört nicht" in data["error"]


def test_vorschau_und_csv_mit_allen_gruppen(api_umsatz, http_session_umsatz, exportprofil_cleanup):
    name = "AUTOTEST_Exportprofil_voll_" + uuid.uuid4().hex[:8]
    konfiguration = {
        "gruppen": ["behandlungserloese", "zahlungen", "kassenbewegungen"],
        "spalten": [
            {"feld": "quelle", "titel": "Quelle"},
            {"feld": "datum", "titel": "Datum"},
            {"feld": "betrag", "titel": "Betrag"},
            {"feld": "soll_haben", "titel": "S/H"},
            {"feld": "konto", "titel": "Konto"},
            {"feld": "gegenkonto", "titel": "Gegenkonto"},
            {"feld": "beleg", "titel": "Beleg"},
            {"feld": "buchungstext", "titel": "Buchungstext"},
            {"feld": "zahlweise", "titel": "Zahlweise"},
            {"feld": "bewegungsart", "titel": "Bewegungsart"},
        ],
        "format": {
            "trennzeichen": "semikolon",
            "kodierung": "utf-8-bom",
            "kopfzeile": True,
            "datum": "jjjj-mm-tt",
            "dezimaltrennzeichen": ",",
            "tausendertrennzeichen": ".",
            "betrag_vorzeichen": "mit_vorzeichen",
            "zeilenende": "crlf",
        },
    }

    code, data = api_umsatz.post_json("tools", "exportprofile-api.php?action=profil/create", {
        "bezeichnung": name,
        "konfiguration": konfiguration,
    })
    assert code == 201, data
    profil_id = data["id"]
    exportprofil_cleanup.append(profil_id)

    code, vorschau = api_umsatz.post_json("tools", "exportprofile-api.php?action=profil/preview", {
        "konfiguration": konfiguration,
        "von": "2026-01-01",
        "bis": "2026-12-31",
        "limit": 100,
    })
    assert code == 200, vorschau
    assert vorschau["spalten"][:3] == ["Quelle", "Datum", "Betrag"]
    assert vorschau["gesamt"] > 0, vorschau
    assert any(w.startswith("Behandlungserlöse und Zahlungen") for w in vorschau["warnungen"])
    quellen = {row[0] for row in vorschau["zeilen"]}
    assert {"Behandlungserlös", "Zahlung", "Kassenbewegung"} <= quellen

    r = http_session_umsatz.get(
        f"{BASE_URL}/tools/exportprofile-api.php",
        params={"action": f"profil/export/{profil_id}", "von": "2026-01-01", "bis": "2026-12-31"},
    )
    assert r.status_code == 200, r.text
    assert r.headers["content-type"] == "text/csv; charset=utf-8"
    assert name in r.headers["content-disposition"]
    assert r.content.startswith(b"\xef\xbb\xbf")
    zeilen = list(csv.reader(io.StringIO(r.content.decode("utf-8-sig")), delimiter=";"))
    assert zeilen[0] == ["Quelle", "Datum", "Betrag", "S/H", "Konto", "Gegenkonto", "Beleg", "Buchungstext", "Zahlweise", "Bewegungsart"]
    assert len(zeilen) == vorschau["gesamt"] + 1
    datums_spalte = zeilen[0].index("Datum")
    assert all(len(z[datums_spalte]) == 10 and z[datums_spalte][4] == "-" for z in zeilen[1:])
