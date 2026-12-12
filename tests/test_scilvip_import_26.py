"""
Regressionstests fuer den scil-vIP-Ergebnis-Import
(vs/tools/scilvip-import-api.php). Neben, nicht anstelle von
tools/scilvip_import.php (klassisch bleibt unveraendert).

Nur is_sysadmin (siehe Kopfkommentar in scilvip-import-api.php) -
verwendet daher api_umsatz/http_session_umsatz (Login als "vetsoft"), nicht
die normale "demo"-Session.

Jeder Test baut sein eigenes AUTOTEST-lab-result-XML (statt einer der echten
Beispieldateien im scilresultsdir), damit Ziel-Patient/-Behandlung sowie der
neu angelegte vs_laborwert-Katalogeintrag kontrolliert ueber eigene, per
scratch_besitzer/scratch_patient/scratch_behandlung angelegte Testdaten
laufen und am Ende sauber wieder entfernt werden koennen (die eingefuegten
vs_laborus-Zeilen selbst gibt es in der generischen CRUD-API nicht als
eigenstaendiges "delete alle zu dieser Datei"-Kommando, siehe
_delete_laborus_by_bezeichnung()).
"""
import pytest


def _xml(result_id, patient_no, param_name, device="AUTOTESTDEV", datum="2026-07-27T10:00:00",
         order_no="", value="1.5", unit="mg/dl", vmin="", vmax=""):
    return f"""<?xml version="1.0" encoding="utf-8"?>
<lab-result id="{result_id}" device="{device}" version="1.0">
  <date>{datum}</date>
  <order-no>{order_no}</order-no>
  <patient-no>{patient_no}</patient-no>
  <sample-no>1</sample-no>
  <results>
    <param>
      <name>{param_name}</name>
      <value>{value}</value>
      <unit>{unit}</unit>
      <min>{vmin}</min>
      <max>{vmax}</max>
    </param>
  </results>
</lab-result>"""


def _upload(api_umsatz, filename, xml_content):
    return api_umsatz.call(
        "tools", "scilvip-import-api.php?action=xml/upload", "POST",
        files={"scilvip_file": (filename, xml_content.encode("utf-8"))},
    )


def _delete_file(api_umsatz, filename):
    api_umsatz.delete("tools", f"scilvip-import-api.php?action=xml/delete&filename={filename}")


def _delete_laborus_by_bezeichnung(api_umsatz, behandlung_id, bezeichnung):
    code, rows = api_umsatz.get("kartei", f"karteikarte-api.php?action=laborus/list&behandlung_id={behandlung_id}")
    if code != 200:
        return
    for row in rows:
        if row.get("bezeichnung") == bezeichnung:
            api_umsatz.delete("kartei", f"karteikarte-api.php?action=laborus/delete/{row['id']}")


def _delete_laborwert_by_kurz(api_umsatz, kurz):
    code, rows = api_umsatz.get("stamm", "zentral-api.php?action=laborwert/list")
    if code != 200:
        return
    for row in rows:
        if row.get("kurz") == kurz:
            api_umsatz.delete("stamm", f"zentral-api.php?action=laborwert/delete/{row['id']}")


@pytest.fixture
def zielpatient(api_umsatz, scratch_besitzer, scratch_patient):
    """Eigener Besitzer/Patient als Zuordnungsziel - unabhaengig vom Inhalt
    der demo-Daten. scratch_besitzer/scratch_patient legen ueber die normale
    "demo"-Session (api) an; da beide Sessions dieselbe DB benutzen, kann
    api_umsatz (is_sysadmin) den so angelegten Patienten trotzdem als
    scil-vIP-Zuordnungsziel verwenden."""
    bid = scratch_besitzer()
    return scratch_patient(bid)


@pytest.fixture
def zielbehandlung(api, zielpatient):
    code, data = api.post_json("kartei", "karteikarte-api.php?action=behandlung/create", {
        "patient_id": zielpatient, "datum": "2026-07-27", "diagnose": "AUTOTEST",
        "tierarzt": "", "wiederbestellt": "", "pat_gewicht": 0, "abgeschlossen": False, "text": "AUTOTEST",
    })
    assert code == 201, data
    behandlung_id = data["id"]
    yield behandlung_id
    api.delete("kartei", f"karteikarte-api.php?action=behandlung/delete/{behandlung_id}")


def test_normaler_user_bekommt_403(api):
    code, data = api.get("tools", "scilvip-import-api.php?action=xml/list")
    assert code == 403, data


def test_patientensuche_verlangt_login(api):
    code, data = api.get("tools", "scilvip-import-api.php?action=patient/search&q=Bella")
    assert code == 403, data


def test_upload_direkter_treffer_per_patient_no(api_umsatz, zielpatient, zielbehandlung):
    filename = "AUTOTEST_scilvip_direkt.xml"
    xml = _xml("90001", str(zielpatient), "AUTOTEST_SCIL_DIREKT", datum="2026-07-27T09:00:00")
    try:
        code, data = _upload(api_umsatz, filename, xml)
        assert code == 200, data
        assert data["needs_assign"] is False
        assert "Ergebnis ohne Auftragsbezug (unidirektionales Geraet)" in data["protokoll"]
        assert "1 Parameter uebernommen" in data["protokoll"]
        assert "keine Behandlung am Ergebnisdatum" not in data["protokoll"]

        code, rows = api_umsatz.get("kartei", f"karteikarte-api.php?action=laborus/list&behandlung_id={zielbehandlung}")
        assert code == 200, rows
        match = [r for r in rows if r["bezeichnung"] == "AUTOTEST_SCIL_DIREKT"]
        assert len(match) == 1, rows
    finally:
        _delete_laborus_by_bezeichnung(api_umsatz, zielbehandlung, "AUTOTEST_SCIL_DIREKT")
        _delete_laborwert_by_kurz(api_umsatz, "AUTOTEST_SCIL_DIREKT_AUTOTESTDEV")
        _delete_file(api_umsatz, filename)


@pytest.mark.parametrize("trennzeichen", ["-", " ", "   "])
def test_upload_patient_no_mit_abweichendem_trennzeichen_wird_aufgeloest(api_umsatz, zielpatient, zielbehandlung, trennzeichen):
    # in der Praxis uneinheitlich eingegeben (z.B. "BELLO-12345" oder "BELLO 12345" statt
    # "BELLO_12345") - scilvip_extract_patient_id() akzeptiert "_", "-" und Leerraum
    # (auch mehrfach) gleichermassen als Trenner vor der ID-Ziffernfolge am Ende
    filename = "AUTOTEST_scilvip_trennzeichen.xml"
    bezeichnung = "AUTOTEST_SCIL_TRENNZEICHEN"
    xml = _xml("90015", "BELLO" + trennzeichen + str(zielpatient), bezeichnung, datum="2026-07-27T09:00:00")
    try:
        code, data = _upload(api_umsatz, filename, xml)
        assert code == 200, data
        assert data["needs_assign"] is False
        assert "1 Parameter uebernommen" in data["protokoll"]

        code, rows = api_umsatz.get("kartei", f"karteikarte-api.php?action=laborus/list&behandlung_id={zielbehandlung}")
        assert code == 200, rows
        match = [r for r in rows if r["bezeichnung"] == bezeichnung]
        assert len(match) == 1, rows
    finally:
        _delete_laborus_by_bezeichnung(api_umsatz, zielbehandlung, bezeichnung)
        _delete_laborwert_by_kurz(api_umsatz, bezeichnung + "_AUTOTESTDEV")
        _delete_file(api_umsatz, filename)


def test_upload_patient_no_nur_tiername_bei_eindeutigem_treffer(api_umsatz, api, scratch_besitzer, scratch_patient):
    # Wenn am Geraet aus Platzgruenden nur der Tiername ohne ID eingegeben
    # wurde (patient-no ohne trennbare Ziffernfolge), soll bei GENAU EINEM
    # gleichnamigen Patienten trotzdem automatisch zugeordnet werden
    # (scilvip_resolve_patient_by_name() als Fallback).
    name = "AUTOTEST_SCIL_NAMEONLY_UNIQUE"
    bid = scratch_besitzer()
    patient_id = scratch_patient(bid, name=name)
    code, data = api.post_json("kartei", "karteikarte-api.php?action=behandlung/create", {
        "patient_id": patient_id, "datum": "2026-07-27", "diagnose": "AUTOTEST",
        "tierarzt": "", "wiederbestellt": "", "pat_gewicht": 0, "abgeschlossen": False, "text": "AUTOTEST",
    })
    assert code == 201, data
    behandlung_id = data["id"]
    try:
        filename = "AUTOTEST_scilvip_nameonly.xml"
        bezeichnung = "AUTOTEST_SCIL_NAMEONLY"
        xml = _xml("90020", name, bezeichnung, datum="2026-07-27T09:00:00")
        try:
            code, data = _upload(api_umsatz, filename, xml)
            assert code == 200, data
            assert data["needs_assign"] is False
            assert "1 Parameter uebernommen" in data["protokoll"]

            code, rows = api_umsatz.get("kartei", f"karteikarte-api.php?action=laborus/list&behandlung_id={behandlung_id}")
            assert code == 200, rows
            match = [r for r in rows if r["bezeichnung"] == bezeichnung]
            assert len(match) == 1, rows
        finally:
            _delete_laborus_by_bezeichnung(api_umsatz, behandlung_id, bezeichnung)
            _delete_laborwert_by_kurz(api_umsatz, bezeichnung + "_AUTOTESTDEV")
            _delete_file(api_umsatz, filename)
    finally:
        api.delete("kartei", f"karteikarte-api.php?action=behandlung/delete/{behandlung_id}")


def test_upload_patient_no_nur_tiername_bei_mehrdeutigkeit_liefert_needs_assign(api_umsatz, scratch_besitzer, scratch_patient):
    # Zwei gleichnamige Patienten -> nicht eindeutig, muss manuelle
    # Zuordnung verlangen statt zufaellig einen der beiden zu waehlen.
    name = "AUTOTEST_SCIL_NAMEONLY_DUP"
    bid = scratch_besitzer()
    scratch_patient(bid, name=name)
    scratch_patient(bid, name=name)

    filename = "AUTOTEST_scilvip_nameonly_dup.xml"
    xml = _xml("90021", name, "AUTOTEST_SCIL_NAMEONLY_DUP_PARAM")
    try:
        code, data = _upload(api_umsatz, filename, xml)
        assert code == 200, data
        assert data["needs_assign"] is True
        assert "mehrere Tiere" in data["protokoll"]
        assert "nicht eindeutig" in data["protokoll"]
        assert "<input" not in data["protokoll"]
    finally:
        _delete_file(api_umsatz, filename)


def test_upload_ohne_datumstreffer_faellt_auf_letzte_behandlung_zurueck(api_umsatz, zielpatient, zielbehandlung):
    filename = "AUTOTEST_scilvip_kein_datum.xml"
    xml = _xml("90002", str(zielpatient), "AUTOTEST_SCIL_FALLBACK", datum="2020-01-01T09:00:00")
    try:
        code, data = _upload(api_umsatz, filename, xml)
        assert code == 200, data
        assert data["needs_assign"] is False
        assert "keine Behandlung am Ergebnisdatum 2020-01-01 gefunden" in data["protokoll"]
        assert "1 Parameter uebernommen" in data["protokoll"]
    finally:
        _delete_laborus_by_bezeichnung(api_umsatz, zielbehandlung, "AUTOTEST_SCIL_FALLBACK")
        _delete_laborwert_by_kurz(api_umsatz, "AUTOTEST_SCIL_FALLBACK_AUTOTESTDEV")
        _delete_file(api_umsatz, filename)


def test_upload_ungueltige_patient_no_liefert_needs_assign(api_umsatz):
    filename = "AUTOTEST_scilvip_ungueltig.xml"
    xml = _xml("90003", "keine_zahl_am_ende", "AUTOTEST_SCIL_UNGUELTIG")
    try:
        code, data = _upload(api_umsatz, filename, xml)
        assert code == 200, data
        assert data["needs_assign"] is True
        assert "hat keine gueltige patient-no" in data["protokoll"]
        # das Zuordnungs-Widget-HTML des Originals darf nicht roh im
        # JSON-Protokoll auftauchen (siehe Kopfkommentar in
        # scilvip-import-api.php: wird herausgeloest, nicht mitgeschickt).
        assert "<input" not in data["protokoll"]
    finally:
        _delete_file(api_umsatz, filename)


def test_upload_unbekannte_patient_id_liefert_needs_assign(api_umsatz):
    filename = "AUTOTEST_scilvip_unbekannt.xml"
    xml = _xml("90004", "999999999", "AUTOTEST_SCIL_UNBEKANNT")
    try:
        code, data = _upload(api_umsatz, filename, xml)
        assert code == 200, data
        assert data["needs_assign"] is True
        assert "nicht gefunden" in data["protokoll"]
        assert "<input" not in data["protokoll"]
    finally:
        _delete_file(api_umsatz, filename)


def test_assign_ordnet_patient_manuell_zu(api_umsatz, zielpatient, zielbehandlung):
    filename = "AUTOTEST_scilvip_assign.xml"
    xml = _xml("90005", "nicht_aufloesbar", "AUTOTEST_SCIL_ASSIGN", datum="2026-07-27T09:00:00")
    try:
        code, data = _upload(api_umsatz, filename, xml)
        assert code == 200, data
        assert data["needs_assign"] is True

        code, data = api_umsatz.post_json("tools", "scilvip-import-api.php?action=xml/assign", {
            "filename": filename, "patient_id": zielpatient,
        })
        assert code == 200, data
        assert data["needs_assign"] is False
        # "ok" fehlte hier urspruenglich (nur needs_assign/protokoll) - wird vom
        # Frontend-Filter "Nur Fehler & offene Zuordnungen anzeigen" gebraucht.
        assert data["ok"] is True
        assert "Patient manuell zugeordnet." in data["protokoll"]
        assert "1 Parameter uebernommen" in data["protokoll"]
    finally:
        _delete_laborus_by_bezeichnung(api_umsatz, zielbehandlung, "AUTOTEST_SCIL_ASSIGN")
        _delete_laborwert_by_kurz(api_umsatz, "AUTOTEST_SCIL_ASSIGN_AUTOTESTDEV")
        _delete_file(api_umsatz, filename)


def test_assign_mit_ungueltiger_patient_id_liefert_422(api_umsatz):
    filename = "AUTOTEST_scilvip_assign_invalid.xml"
    xml = _xml("90006", "auch_nicht_aufloesbar", "AUTOTEST_SCIL_ASSIGN_INVALID")
    try:
        code, data = _upload(api_umsatz, filename, xml)
        assert code == 200, data

        code, data = api_umsatz.post_json("tools", "scilvip-import-api.php?action=xml/assign", {
            "filename": filename, "patient_id": "nicht-numerisch",
        })
        assert code == 422, data
    finally:
        _delete_file(api_umsatz, filename)


def test_dedup_ergebnis_wird_nur_einmal_verteilt(api_umsatz, zielpatient, zielbehandlung):
    filename = "AUTOTEST_scilvip_dedup.xml"
    xml = _xml("90007", str(zielpatient), "AUTOTEST_SCIL_DEDUP", datum="2026-07-27T09:00:00")
    try:
        code, data = _upload(api_umsatz, filename, xml)
        assert code == 200, data
        assert "1 Parameter uebernommen" in data["protokoll"]

        code, data = api_umsatz.post_json("tools", "scilvip-import-api.php?action=xml/reload", {
            "filename": filename,
        })
        assert code == 200, data
        assert data["needs_assign"] is False
        assert "wurde bereits eingelesen" in data["protokoll"]
        assert "wird uebersprungen" in data["protokoll"]

        code, rows = api_umsatz.get("kartei", f"karteikarte-api.php?action=laborus/list&behandlung_id={zielbehandlung}")
        assert code == 200, rows
        match = [r for r in rows if r["bezeichnung"] == "AUTOTEST_SCIL_DEDUP"]
        assert len(match) == 1, rows  # kein zweiter Eintrag durch das erneute Einlesen
    finally:
        _delete_laborus_by_bezeichnung(api_umsatz, zielbehandlung, "AUTOTEST_SCIL_DEDUP")
        _delete_laborwert_by_kurz(api_umsatz, "AUTOTEST_SCIL_DEDUP_AUTOTESTDEV")
        _delete_file(api_umsatz, filename)


def test_upload_gleicher_dateiname_wird_abgelehnt(api_umsatz):
    filename = "AUTOTEST_scilvip_doppelt.xml"
    xml = _xml("90008", "unbekannt", "AUTOTEST_SCIL_DOPPELT")
    try:
        code, data = _upload(api_umsatz, filename, xml)
        assert code == 200, data
        code, data = _upload(api_umsatz, filename, xml)
        assert code == 422, data
        assert "existiert bereits" in data["error"]
    finally:
        _delete_file(api_umsatz, filename)


def test_list_zeigt_hochgeladene_datei(api_umsatz):
    filename = "AUTOTEST_scilvip_list.xml"
    xml = _xml("90009", "unbekannt", "AUTOTEST_SCIL_LIST")
    try:
        code, data = _upload(api_umsatz, filename, xml)
        assert code == 200, data
        code, files = api_umsatz.get("tools", "scilvip-import-api.php?action=xml/list")
        assert code == 200, files
        assert filename in files
    finally:
        _delete_file(api_umsatz, filename)


def test_delete_entfernt_die_datei(api_umsatz):
    filename = "AUTOTEST_scilvip_delete.xml"
    xml = _xml("90010", "unbekannt", "AUTOTEST_SCIL_DELETE")
    code, data = _upload(api_umsatz, filename, xml)
    assert code == 200, data

    code, data = api_umsatz.delete("tools", f"scilvip-import-api.php?action=xml/delete&filename={filename}")
    assert code == 200, data

    code, files = api_umsatz.get("tools", "scilvip-import-api.php?action=xml/list")
    assert filename not in files


def test_delete_verhindert_path_traversal(api_umsatz):
    # Regressionsfall analog zu readldt-api.php: das Original
    # (a_delete) haengt den Dateinamen ungeprueft an scilresultsdir an - hier
    # per basename() abgesichert (siehe Kopfkommentar in
    # scilvip-import-api.php).
    code, data = api_umsatz.delete(
        "tools", "scilvip-import-api.php?action=xml/delete&filename=" + "..%2F..%2Fvs_office_inc%2Fconfig.inc.php"
    )
    assert code == 422, data


def test_reload_unbekannte_datei_liefert_404(api_umsatz):
    code, data = api_umsatz.post_json("tools", "scilvip-import-api.php?action=xml/reload", {
        "filename": "AUTOTEST_gibt_es_nicht.xml",
    })
    assert code == 404, data


def test_reload_all_liefert_gesamtergebnis_ok_und_fehler(api_umsatz, zielpatient, zielbehandlung):
    # "Alle einlesen" verarbeitet das gesamte scilresultsdir (nicht nur die hier
    # hochgeladenen Dateien) - deshalb werden nur die eigenen Dateien im Ergebnis
    # gezielt geprueft, nicht die Gesamtsummen (koennten durch andere Dateien
    # im Verzeichnis mitbeeinflusst sein).
    filename_ok = "AUTOTEST_scilvip_reload_all_ok.xml"
    filename_fehler = "AUTOTEST_scilvip_reload_all_fehler.xml"
    bezeichnung_ok = "AUTOTEST_SCIL_RELOAD_ALL_OK"
    xml_ok = _xml("90016", str(zielpatient), bezeichnung_ok, datum="2026-07-27T09:00:00")
    xml_fehler = _xml("90017", "keine_zahl_am_ende", "AUTOTEST_SCIL_RELOAD_ALL_FEHLER")
    try:
        code, data = _upload(api_umsatz, filename_ok, xml_ok)
        assert code == 200, data
        code, data = _upload(api_umsatz, filename_fehler, xml_fehler)
        assert code == 200, data

        code, data = api_umsatz.post_json("tools", "scilvip-import-api.php?action=xml/reload_all", {})
        assert code == 200, data
        assert "results" in data and "summary" in data

        summary = data["summary"]
        assert summary["ok"] + summary["fehler"] == summary["gesamt"]
        assert summary["ok"] >= 1
        assert summary["fehler"] >= 1

        by_filename = {r["filename"]: r for r in data["results"]}
        assert by_filename[filename_ok]["ok"] is True
        assert by_filename[filename_fehler]["ok"] is False
    finally:
        _delete_laborus_by_bezeichnung(api_umsatz, zielbehandlung, bezeichnung_ok)
        _delete_laborwert_by_kurz(api_umsatz, bezeichnung_ok + "_AUTOTESTDEV")
        _delete_file(api_umsatz, filename_ok)
        _delete_file(api_umsatz, filename_fehler)


def test_patientensuche_findet_zielpatient(api_umsatz, zielpatient):
    code, hits = api_umsatz.get("tools", "scilvip-import-api.php?action=patient/search&q=AUTOTEST_Tier")
    assert code == 200, hits
    assert any(int(h["patient_id"]) == zielpatient for h in hits), hits
