"""
Regressionstests fuer den scil-vIP-Laborauftrag-Versand ab der Karteikarte
(vs/kartei/karteikarte-api.php?action=scilvip/..., Button "scil vIP" im
Labor-Reiter, vs/kartei/scilvip.php::scilvip_send_order()).

Mangels eigener scil-vIP-Hardware pruefen diese Tests nicht die tatsaechliche
Verarbeitung durch ein Geraet, sondern das, was diese Instanz beeinflussen
kann: dass die Endpunkte die vs_laborus-Zeile und die Auftrags-XML-Datei
korrekt anlegen, dass die Geraete-/Profil-/Parameter-Validierung aus
scilvip_order_devices() (Kap. 5.2.2 der scil vIP Interface-Doku) greift, und
dass die generierte XML-Struktur der Doku entspricht.
"""
import os
import pytest


# Testlauf passiert auf dem Host (siehe conftest.py: BASE_URL), scilrequestsdir
# zeigt im Container auf vs/vsdata/scilvip/requests - das ist per Volume-Mount
# (docker-compose.yml) identisch mit dem Host-Pfad des echten CIFS-Mounts.
REQUESTS_DIR = os.environ.get("VETSOFT_TEST_SCILVIP_REQUESTS_DIR", "/mnt/scilvip/requests")

# Elternverzeichnis von scilrequestsdir/scilresultsdir (NICHT Teil des
# CIFS-Mounts selbst) - dort legt scilvip_request_remount() die Trigger-/
# Status-Dateien fuer den Karteikarte-Remount-Button ab, siehe
# docs/scilvip-cifs-mount.md, Abschnitt 8.
SCILVIP_BASE_DIR = os.environ.get(
    "VETSOFT_TEST_SCILVIP_BASE_DIR",
    os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "vs", "vsdata", "scilvip"),
)


def _delete_laborus_by_bezeichnung_prefix(api, behandlung_id, prefix):
    code, rows = api.get("kartei", f"karteikarte-api.php?action=laborus/list&behandlung_id={behandlung_id}")
    if code != 200:
        return
    for row in rows:
        if row.get("bezeichnung", "").startswith(prefix):
            api.delete("kartei", f"karteikarte-api.php?action=laborus/delete/{row['id']}")


def _delete_laborwert_by_kurz(api, kurz):
    code, rows = api.get("stamm", "zentral-api.php?action=laborwert/list")
    if code != 200:
        return
    for row in rows:
        if row.get("kurz") == kurz:
            api.delete("stamm", f"zentral-api.php?action=laborwert/delete/{row['id']}")


def _upload_result_xml(api, filename, xml_content):
    return api.call(
        "tools", "scilvip-import-api.php?action=xml/upload", "POST",
        files={"scilvip_file": (filename, xml_content.encode("utf-8"))},
    )


def _delete_result_file(api, filename):
    api.delete("tools", f"scilvip-import-api.php?action=xml/delete&filename={filename}")


@pytest.fixture
def zielpatient(scratch_besitzer, scratch_patient):
    bid = scratch_besitzer()
    return scratch_patient(bid)  # tierart="Hund" (Default) -> scil_species_id 2


@pytest.fixture
def zielbehandlung(scratch_behandlung, zielpatient):
    return scratch_behandlung(zielpatient)


def test_devices_liefert_nur_import_faehige_geraete(api):
    # HT5 (Element HT5) nimmt laut Interface-Doku Kap. 5.2.2 keinen per XML
    # gesendeten Auftrag entgegen (nur Ergebnis-Ruecklieferung per order-no,
    # falls der Anwender die Order-No manuell am Geraet eintippt) - darf
    # deshalb hier nicht auftauchen, obwohl es ein bidirektionales Geraet ist.
    code, devices = api.get("kartei", "karteikarte-api.php?action=scilvip/devices")
    assert code == 200, devices
    names = [d["device"] for d in devices]
    assert "HT5" not in names
    assert "SamsungPT10V" in names

    samsung = next(d for d in devices if d["device"] == "SamsungPT10V")
    assert samsung["profil_pflicht"] is True
    assert samsung["parameter_erlaubt"] is False


def test_species_liefert_scil_species_id_fuer_hund(api, zielpatient):
    code, data = api.get("kartei", f"karteikarte-api.php?action=scilvip/species&patient_id={zielpatient}")
    assert code == 200, data
    assert data["tierart"] == "Hund"
    assert data["species_id"] == 2


@pytest.mark.scilvip_live_share
def test_order_mit_profil_legt_laborus_und_xml_an(api, zielpatient, zielbehandlung):
    # ACHTUNG: scilrequestsdir ist per CIFS auf die echte scil-vIP-Freigabe
    # der Praxis gemountet (siehe docs/scilvip-cifs-mount.md) - dieser Test
    # legt dort kurzzeitig eine echte AUTOTEST-Auftrags-XML ab (wird im
    # finally-Block wieder geloescht). Nur mit ausdruecklichem Okay laufen
    # lassen, siehe README.
    bezeichnung_marker = "AUTOTEST_SCIL_ORDER_PROFIL"
    order_no = None
    try:
        code, data = api.post_json("kartei", "karteikarte-api.php?action=scilvip/order", {
            "behandlung_id": zielbehandlung, "patient_id": zielpatient,
            "device": "SamsungPT10V", "species_id": 2,
            "description": bezeichnung_marker, "profile_name": "Kidney", "params": [],
        })
        assert code == 200, data
        assert "order_no" in data
        order_no = data["order_no"]

        code, rows = api.get("kartei", f"karteikarte-api.php?action=laborus/list&behandlung_id={zielbehandlung}")
        assert code == 200, rows
        match = [r for r in rows if bezeichnung_marker in r["bezeichnung"]]
        assert len(match) == 1, rows

        xml_path = os.path.join(REQUESTS_DIR, f"SamsungPT10V_{order_no}.xml")
        assert os.path.isfile(xml_path), f"Auftrags-XML fehlt: {xml_path}"
        with open(xml_path, encoding="utf-8") as f:
            xml = f.read()
        assert '<lab-request device="SamsungPT10V" version="1.0">' in xml
        assert f"<order-no>{order_no}</order-no>" in xml
        assert "<species-id>2</species-id>" in xml
        assert "<profile-name>Kidney</profile-name>" in xml
        assert "<params>" not in xml  # kein Parameter fuer Samsung PT10V gesendet
    finally:
        _delete_laborus_by_bezeichnung_prefix(api, zielbehandlung, bezeichnung_marker)
        if order_no:
            xml_path = os.path.join(REQUESTS_DIR, f"SamsungPT10V_{order_no}.xml")
            if os.path.isfile(xml_path):
                os.remove(xml_path)


@pytest.mark.scilvip_live_share
def test_order_ergebnis_ohne_order_no_wird_ueber_patient_no_zugeordnet(api, api_umsatz, zielpatient, zielbehandlung):
    # Live am Element DC (SamsungPT10V) beobachtet 2026-08-21 (Ergebnis
    # 2547/VS12466): das Geraet liefert im Ergebnis-XML kein <order-no>,
    # sondern schreibt unsere selbst vergebene order-no unveraendert in
    # <patient-no> (und <sample-no>). scilvip_result_verteilen() muss das
    # trotzdem ueber den offenen Auftrag zuordnen statt in die (fuer echte
    # Patienten-Kennungen gedachte) patient-no-Aufloesung zu fallen.
    bezeichnung_marker = "AUTOTEST_SCIL_ORDER_PATIENTNO_FALLBACK"
    order_no = None
    result_filename = "AUTOTEST_scilvip_patientno_fallback.xml"
    try:
        code, data = api.post_json("kartei", "karteikarte-api.php?action=scilvip/order", {
            "behandlung_id": zielbehandlung, "patient_id": zielpatient,
            "device": "SamsungPT10V", "species_id": 2,
            "description": bezeichnung_marker, "profile_name": "Kidney", "params": [],
        })
        assert code == 200, data
        order_no = data["order_no"]

        # Ergebnis-XML wie vom echten Geraet: <order-no> leer, unsere order-no
        # steckt stattdessen in <patient-no>. Parametername traegt denselben
        # Praefix wie die Auftragszeile, damit ein einziger
        # _delete_laborus_by_bezeichnung_prefix()-Aufruf im finally-Block
        # beide betroffenen vs_laborus-Zeilen erfasst.
        xml = f"""<?xml version="1.0" encoding="utf-8"?>
<lab-result id="90099" device="SamsungPT10V" version="1.0">
  <date>2026-07-27T09:00:00</date>
  <patient-no>{order_no}</patient-no>
  <sample-no>{order_no}</sample-no>
  <results>
    <param>
      <name>{bezeichnung_marker}</name>
      <value>1.5</value>
      <unit>mg/dl</unit>
    </param>
  </results>
</lab-result>"""
        code, data = _upload_result_xml(api_umsatz, result_filename, xml)
        assert code == 200, data
        assert data["needs_assign"] is False
        assert f"order-no {order_no} aus patient-no/sample-no uebernommen" in data["protokoll"]
        assert "Ergebnis ohne Auftragsbezug" not in data["protokoll"]
        assert "1 Parameter uebernommen" in data["protokoll"]

        code, rows = api.get("kartei", f"karteikarte-api.php?action=laborus/list&behandlung_id={zielbehandlung}")
        assert code == 200, rows
        match = [r for r in rows if r["bezeichnung"] == bezeichnung_marker]
        assert len(match) == 1, rows
    finally:
        _delete_laborus_by_bezeichnung_prefix(api, zielbehandlung, bezeichnung_marker)
        _delete_laborwert_by_kurz(api_umsatz, bezeichnung_marker + "_SamsungPT10V")
        _delete_result_file(api_umsatz, result_filename)
        if order_no:
            xml_path = os.path.join(REQUESTS_DIR, f"SamsungPT10V_{order_no}.xml")
            if os.path.isfile(xml_path):
                os.remove(xml_path)


def test_order_samsung_ohne_profil_wird_abgelehnt(api, zielpatient, zielbehandlung):
    # Profil ist fuer Samsung PT10V laut Doku zwingend (Fussnote 1, Kap.
    # 5.2.2) - freie Parameter werden dort gar nicht unterstuetzt.
    code, data = api.post_json("kartei", "karteikarte-api.php?action=scilvip/order", {
        "behandlung_id": zielbehandlung, "patient_id": zielpatient,
        "device": "SamsungPT10V", "species_id": 2,
        "description": "AUTOTEST_SCIL_ORDER_OHNE_PROFIL", "profile_name": "", "params": [],
    })
    assert code == 500, data
    assert "Profil" in data["error"]


def test_order_unbekanntes_geraet_wird_abgelehnt(api, zielpatient, zielbehandlung):
    code, data = api.post_json("kartei", "karteikarte-api.php?action=scilvip/order", {
        "behandlung_id": zielbehandlung, "patient_id": zielpatient,
        "device": "HT5", "species_id": 2,
        "description": "AUTOTEST_SCIL_ORDER_HT5", "profile_name": "", "params": [],
    })
    assert code == 500, data
    assert "unterstuetzt" in data["error"]


def test_order_behandlung_gehoert_nicht_zum_patienten(api, zielpatient, zielbehandlung, scratch_besitzer, scratch_patient):
    fremder_patient = scratch_patient(scratch_besitzer())
    code, data = api.post_json("kartei", "karteikarte-api.php?action=scilvip/order", {
        "behandlung_id": zielbehandlung, "patient_id": fremder_patient,
        "device": "SamsungPT10V", "species_id": 2,
        "description": "AUTOTEST_SCIL_ORDER_MISMATCH", "profile_name": "Kidney", "params": [],
    })
    assert code == 422, data


def test_remount_request_and_status_roundtrip(api):
    # Prueft nur den PHP-seitigen Trigger-/Status-Dateimechanismus
    # (scilvip_request_remount()/scilvip_remount_status() in scilvip.php) -
    # ohne den Host-Watcher (scilvip-remount.path/.service, siehe
    # docs/scilvip-cifs-mount.md Abschnitt 8.3) bleibt der Request auf
    # "pending" haengen, das reicht hier aber, um Anlegen/Auslesen der Dateien
    # zu verifizieren. Setzt voraus, dass vs/vsdata/scilvip/ fuer www-data
    # beschreibbar ist (Abschnitt 8.1) - sonst status == "error".
    trigger_file = os.path.join(SCILVIP_BASE_DIR, ".remount-request")
    try:
        code, data = api.post_json("kartei", "karteikarte-api.php?action=scilvip/remount_request", {})
        assert code == 200, data
        assert data["status"] in ("pending", "cooldown"), data

        code, status = api.get("kartei", "karteikarte-api.php?action=scilvip/remount_status")
        assert code == 200, status
        assert status["status"] in ("pending", "ok", "error", "unknown"), status
    finally:
        if os.path.isfile(trigger_file):
            os.remove(trigger_file)


def test_remount_request_zweiter_versuch_liefert_pending_statt_neue_datei(api):
    # Solange ein Request noch nicht vom Host-Watcher abgeholt wurde
    # (Trigger-Datei existiert noch), soll ein zweiter Klick auf den Button
    # keinen neuen Versuch anstossen, sondern nur den bestehenden melden.
    trigger_file = os.path.join(SCILVIP_BASE_DIR, ".remount-request")
    try:
        code, first = api.post_json("kartei", "karteikarte-api.php?action=scilvip/remount_request", {})
        assert code == 200, first
        if first["status"] != "pending":
            pytest.skip(f"vs/vsdata/scilvip/ vermutlich nicht beschreibbar fuer www-data: {first}")

        code, second = api.post_json("kartei", "karteikarte-api.php?action=scilvip/remount_request", {})
        assert code == 200, second
        assert second["status"] == "pending", second
    finally:
        if os.path.isfile(trigger_file):
            os.remove(trigger_file)
