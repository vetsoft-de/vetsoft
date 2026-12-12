"""
Regressionstests fuer den LDT-Import (vs/tools/readldt-api.php).
Neben, nicht anstelle von tools/readldt.php (klassisch bleibt unveraendert).

Nur is_sysadmin (siehe Kopfkommentar in readldt-api.php) - verwendet
daher api_umsatz/http_session_umsatz (Login als "vetsoft", hat
is_sysadmin='1'), nicht die normale "demo"-Session.

Nutzt die im Repo bereits vorhandene Beispiel-LDT-Datei
(vs/vsdata/int_data/Befund_VCR651B.ldt) als Upload-Fixture - real genug, um
den kompletten Parse-/Verteilungspfad zu testen, ohne eine eigene LDT-Datei
von Hand bauen zu muessen.
"""
import os

import pytest

LDT_SAMPLE_PATH = os.path.join(
    os.path.dirname(__file__), "..", "vs", "vsdata", "int_data", "Befund_VCR651B.ldt"
)


@pytest.fixture
def uploaded_ldt(api_umsatz):
    """Laedt die Beispieldatei unter einem AUTOTEST-Namen hoch und raeumt sie
    danach wieder vom Server weg (kein Raw-Dateisystemzugriff - ueber den
    App-eigenen delete-Endpunkt)."""
    filename = "AUTOTEST_readldt.ldt"
    with open(LDT_SAMPLE_PATH, "rb") as fh:
        content = fh.read()

    code, data = api_umsatz.call(
        "tools", "readldt-api.php?action=ldt/upload", "POST",
        files={"ldt_file": (filename, content)},
        data={"teilbefund": "0", "ignore_error": "0"},
    )
    assert code == 200, data
    assert data["filename"] == filename

    yield data

    api_umsatz.delete("tools", f"readldt-api.php?action=ldt/delete&filename={filename}")


def test_normaler_user_bekommt_403(api):
    code, data = api.get("tools", "readldt-api.php?action=ldt/list")
    assert code == 403, data


def test_upload_parst_und_meldet_fehlenden_verteil_eintrag(uploaded_ldt):
    # Die Beispieldatei referenziert einen Ergebnistext, zu dem in der
    # Demo-DB keine vs_laborus-Zeile existiert - das Original (und damit
    # auch der Port) meldet das im Protokoll, statt still zu verwerfen.
    assert "Kein Eintrag zum Verteilen gefunden" in uploaded_ldt["protokoll"]
    assert len(uploaded_ldt["berichte"]) > 0
    assert uploaded_ldt["berichte"][0]["tests"]


def test_upload_gleicher_dateiname_wird_abgelehnt(api_umsatz, uploaded_ldt):
    with open(LDT_SAMPLE_PATH, "rb") as fh:
        content = fh.read()
    code, data = api_umsatz.call(
        "tools", "readldt-api.php?action=ldt/upload", "POST",
        files={"ldt_file": ("AUTOTEST_readldt.ldt", content)},
    )
    assert code == 422, data
    assert "existiert bereits" in data["error"]


def test_list_zeigt_hochgeladene_datei(api_umsatz, uploaded_ldt):
    code, files = api_umsatz.get("tools", "readldt-api.php?action=ldt/list")
    assert code == 200, files
    assert "AUTOTEST_readldt.ldt" in files


def test_reload_liefert_dasselbe_protokoll(api_umsatz, uploaded_ldt):
    code, data = api_umsatz.post_json("tools", "readldt-api.php?action=ldt/reload", {
        "filename": "AUTOTEST_readldt.ldt",
    })
    assert code == 200, data
    assert data["filename"] == "AUTOTEST_readldt.ldt"
    assert len(data["berichte"]) > 0


def test_reload_unbekannte_datei_liefert_404(api_umsatz):
    code, data = api_umsatz.post_json("tools", "readldt-api.php?action=ldt/reload", {
        "filename": "AUTOTEST_gibt_es_nicht.ldt",
    })
    assert code == 404, data


def test_delete_entfernt_die_datei(api_umsatz):
    filename = "AUTOTEST_readldt_delete.ldt"
    with open(LDT_SAMPLE_PATH, "rb") as fh:
        content = fh.read()
    code, up = api_umsatz.call(
        "tools", "readldt-api.php?action=ldt/upload", "POST",
        files={"ldt_file": (filename, content)},
    )
    assert code == 200, up

    code, data = api_umsatz.delete("tools", f"readldt-api.php?action=ldt/delete&filename={filename}")
    assert code == 200, data

    code, files = api_umsatz.get("tools", "readldt-api.php?action=ldt/list")
    assert filename not in files


def test_delete_verhindert_path_traversal(api_umsatz):
    # Regressionsfall: das Original haengt den Dateinamen ungeprueft an
    # ldtdir an (Path Traversal moeglich) - hier per basename() abgesichert,
    # siehe Kopfkommentar in readldt-api.php. Ein Traversal-Versuch
    # darf hoechstens (erfolglos) versuchen, eine gleichnamige Datei OHNE
    # Pfadanteil in ldtdir zu loeschen - die echte Zieldatei bleibt unberuehrt.
    code, data = api_umsatz.delete(
        "tools", "readldt-api.php?action=ldt/delete&filename=" + "..%2F..%2Fvs_office_inc%2Fconfig.inc.php"
    )
    assert code == 422, data
