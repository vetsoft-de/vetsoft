"""Berichtsentwürfe übernehmen nur dokumentierte Daten des gewählten Patienten."""
from urllib.parse import urlencode


def _entwurf(api, patient, vorlage="klinik", von="2026-01-03", bis="2026-01-05", notizen=1, **felder):
    params = urlencode(dict(patient_id=patient, vorlage=vorlage, von=von, bis=bis, notizen=notizen, **felder))
    return api.get("kartei", f"karteikarte-api.php?action=bericht/entwurf&{params}")


def test_bericht_vorlagen_zeitraum_und_patient(api, scratch_besitzer, scratch_patient, scratch_behandlung):
    halter = scratch_besitzer(name="AUTOTEST_BerichtHalter", strasse="Berichtstraße 7",
                              plz="12345", wohnort="Berichtort")
    patient = scratch_patient(halter, name="AUTOTEST_BerichtTier", geburtstag="2020-03-04")
    fremdpatient = scratch_patient(halter, name="AUTOTEST_AnderesTier")
    start = scratch_behandlung(patient, datum="2026-01-03", diagnose="AUTOTEST_ErsteDiagnose",
                               text="AUTOTEST_InterneNotiz", pat_gewicht=3.25)
    ende = scratch_behandlung(patient, datum="2026-01-05", diagnose="AUTOTEST_ZweiteDiagnose")
    frueher = scratch_behandlung(patient, datum="2026-01-02", diagnose="AUTOTEST_ZuFrueh")
    scratch_behandlung(patient, datum="2026-01-06", diagnose="AUTOTEST_ZuSpaet")
    fremdfall = scratch_behandlung(fremdpatient, datum="2026-01-04", diagnose="AUTOTEST_FremdeDiagnose")

    code, lookups = api.get("kartei", "karteikarte-api.php?action=lookups")
    assert code == 200, lookups
    laborwerte = []
    try:
        # Der Laborzeitraum folgt dem Befunddatum, auch bei älterer Behandlung.
        for fall, tier, tag, text in [
            (frueher, patient, "2026-01-05", "AUTOTEST_LaborImZeitraum"),
            (start, patient, "2026-01-02", "AUTOTEST_LaborAusserhalb"),
            (fremdfall, fremdpatient, "2026-01-04", "AUTOTEST_LaborFremd"),
        ]:
            code, wert = api.post_json("kartei", "karteikarte-api.php?action=laborus/create", {
                "patient_id": tier, "behandlung_id": fall, "datum": tag,
                "laborwert_id": lookups["laborwert"][0]["value"], "wert": 3.25,
                "ergebnistext": text, "bemerkung": "AUTOTEST_LaborNotiz", "labor": "",
            })
            assert code == 201, wert
            laborwerte.append(wert["id"])

        code, leistung = api.post_json("kartei", "karteikarte-api.php?action=behposition/create", {
            "patient_id": patient, "behandlung_id": start, "typ": "L",
            "bezeichnung": "AUTOTEST_BerichtLeistung", "menge": 1, "einzelpreis": 42.37, "mwst": 19,
        })
        assert code == 201, leistung

        vorlagen = {
            "klinik": ("Kliniküberweisung", "Überweisungsgrund", 1, 1),
            "versicherung": ("Versicherungsbericht", "Schadennummer", 0, 0),
            "labor": ("Labor-/Diagnosebericht", "Klinische Fragestellung", 1, 1),
        }
        for vorlage, (titel, feld, laboranzahl, notizen) in vorlagen.items():
            code, entwurf = _entwurf(api, patient, vorlage, notizen=notizen)
            assert code == 200, entwurf
            assert entwurf["behandlungen"] == 2
            assert entwurf["laborwerte"] == laboranzahl
            text = entwurf["text"]
            assert text.startswith(titel)
            assert feld in text
            assert "AUTOTEST_BerichtTier" in text
            assert "AUTOTEST_BerichtHalter" in text
            assert "04.03.2020" in text
            assert "3,25 kg" in text
            assert f"Behandlung #{start}" in text and f"Behandlung #{ende}" in text
            assert "AUTOTEST_ErsteDiagnose" in text and "AUTOTEST_ZweiteDiagnose" in text
            assert ("AUTOTEST_BerichtLeistung" in text) == (vorlage != "labor")
            assert ("AUTOTEST_InterneNotiz" in text) == bool(notizen)
            assert ("AUTOTEST_LaborImZeitraum" in text) == bool(laboranzahl)
            assert ("\n\nAnschrift: Berichtstraße 7, 12345 Berichtort\n\n" in text) == (vorlage != "labor")
            for ausgeschlossen in ("ZuFrueh", "ZuSpaet", "FremdeDiagnose", "LaborFremd", "LaborAusserhalb", "42,37", "42.37"):
                assert ausgeschlossen not in text

        code, auswahl = _entwurf(api, patient, besitzer=0, diagnosen=0, gewicht=0,
                                 leistungen=0, medikamente=0, labor=0, notizen=0)
        assert code == 200
        for inhalt in ("BerichtHalter", "ErsteDiagnose", "3,25 kg", "BerichtLeistung",
                       "LaborImZeitraum", "InterneNotiz"):
            assert inhalt not in auswahl["text"]
        code, auswahl = _entwurf(api, patient, "versicherung", labor=1)
        assert code == 200 and "LaborImZeitraum" in auswahl["text"]

        memo = auswahl["text"] + "Nachtrag nach Durchsicht"
        pfad = "karteikarte-api.php?action=behdoc/"
        daten = dict(patient_id=patient, behandlung_id=start, bezeichnung="Versicherungsbericht", memo=memo)
        assert api.call("kartei", pfad + "create", "POST", data={**daten, "behandlung_id": fremdfall})[0] == 422
        code, dokument = api.call("kartei", pfad + "create", "POST", data=daten)
        assert code == 201, dokument
        try:
            code, liste = api.get("kartei", pfad + f"list&behandlung_id={start}")
            assert code == 200 and any(d["id"] == dokument["id"] for d in liste)
            code, gelesen = api.get("kartei", pfad + f"get/{dokument['id']}")
            assert code == 200 and gelesen["memo"] == memo
        finally:
            api.delete("kartei", pfad + f"delete/{dokument['id']}")
    finally:
        for labor_id in laborwerte:
            api.delete("kartei", f"karteikarte-api.php?action=laborus/delete/{labor_id}")


def test_bericht_leerer_zeitraum_und_validierung(api, scratch_besitzer, scratch_patient):
    patient = scratch_patient(scratch_besitzer())
    code, entwurf = _entwurf(api, patient)
    assert code == 200, entwurf
    assert entwurf["behandlungen"] == entwurf["laborwerte"] == 0
    assert "Keine Behandlungen" in entwurf["text"]
    assert _entwurf(api, patient, von="2026-02-30")[0] == 422
    assert _entwurf(api, patient, bis="2026-01-01")[0] == 422
    assert _entwurf(api, patient, vorlage="andere")[0] == 422
    assert _entwurf(api, 0)[0] == 422
    assert _entwurf(api, 2147483647)[0] == 404


def test_pdf_verwendet_bearbeiteten_text_und_verlangt_einen_entwurf(http_session):
    from conftest import BASE_URL

    url = f"{BASE_URL}/kartei/karteikarte-api.php?action=bericht/pdf"
    antwort = http_session.post(url, json={"text": "Labor-/Diagnosebericht\nÜberarbeiteter Befund\n" + "Befundzeile\n" * 100})
    assert antwort.status_code == 200
    assert antwort.headers["Content-Type"] == "application/pdf"
    assert antwort.headers["Cache-Control"] == "no-store"
    assert antwort.content.startswith(b"%PDF-")
    assert http_session.post(url, json={"text": " "}).status_code == 422
    assert http_session.post(url, json={"text": "a" * 500001}).status_code == 422


def test_docx_ist_strukturiert_bearbeitbar_und_verlangt_einen_entwurf(http_session):
    import io
    import zipfile
    import xml.etree.ElementTree as ET
    from conftest import BASE_URL

    url = f"{BASE_URL}/kartei/karteikarte-api.php?action=bericht/docx"
    entwurf = (
        "Labor-/Diagnosebericht\n\n"
        "Berichtsdatum: 12.04.2026\n"
        "Anschrift: Musterweg 12, 12345 Musterort\n"
        "Anlass: <Befund & Verlauf>\n\n"
        "Behandlungen und Diagnosen\n\n"
        "03.01.2026 · Behandlung #17\n"
        "Diagnose: <Befund & Verlauf>\n\n"
        "Behandlungsnotiz aus der Karteikarte\n"
        "Vom Tierhalter ergänzter Text.\n\n"
        "Dokumentierte Laborbefunde\n"
    )
    antwort = http_session.post(url, json={"text": entwurf})
    assert antwort.status_code == 200
    assert antwort.headers["Content-Type"] == "application/vnd.openxmlformats-officedocument.wordprocessingml.document"
    assert antwort.headers["Content-Disposition"] == 'attachment; filename="Bericht.docx"'
    assert antwort.headers["Cache-Control"] == "no-store"
    assert antwort.content.startswith(b"PK\x03\x04")

    with zipfile.ZipFile(io.BytesIO(antwort.content)) as paket:
        assert paket.testzip() is None
        assert set(paket.namelist()) == {
            "[Content_Types].xml", "_rels/.rels", "word/_rels/document.xml.rels",
            "word/document.xml", "word/styles.xml",
        }
        for name in paket.namelist():
            ET.fromstring(paket.read(name))
        dokument = ET.fromstring(paket.read("word/document.xml"))

    w = "{http://schemas.openxmlformats.org/wordprocessingml/2006/main}"
    absaetze = dokument.findall(f".//{w}body/{w}p")

    def text(absatz):
        return "".join(t.text or "" for t in absatz.findall(f".//{w}t"))

    def stil(absatz):
        element = absatz.find(f"./{w}pPr/{w}pStyle")
        return element.get(f"{w}val") if element is not None else ""

    assert [text(p) for p in absaetze] == [
        "Labor-/Diagnosebericht", "Berichtsdatum: 12.04.2026",
        "Anschrift: Musterweg 12, 12345 Musterort", "Anlass: <Befund & Verlauf>",
        "Behandlungen und Diagnosen", "03.01.2026 · Behandlung #17", "Diagnose: <Befund & Verlauf>",
        "Behandlungsnotiz aus der Karteikarte", "Vom Tierhalter ergänzter Text.",
        "Dokumentierte Laborbefunde",
    ]
    assert [stil(p) for p in absaetze] == [
        "Title", "", "Address", "", "Heading1", "Heading2", "", "Heading3", "", "Heading1",
    ]
    # Feldbezeichnungen sind ein eigener, fett formatierter Textlauf; der vom
    # Anwender ergänzte Wert bleibt normaler Text.
    feld = next(p for p in absaetze if text(p) == "Diagnose: <Befund & Verlauf>")
    laeufe = feld.findall(f"./{w}r")
    assert [text(r) for r in laeufe] == ["Diagnose:", " <Befund & Verlauf>"]
    assert laeufe[0].find(f"./{w}rPr/{w}b") is not None
    assert laeufe[1].find(f"./{w}rPr/{w}b") is None

    assert http_session.post(url, json={"text": " "}).status_code == 422
    assert http_session.post(url, json={"text": "a" * 500001}).status_code == 422


def test_berichtsdatum_und_anschrift_in_beiden_druckwegen(api, scratch_besitzer, scratch_patient, scratch_behandlung):
    import html
    import shutil
    import subprocess
    import pytest
    from conftest import BASE_URL

    if not shutil.which("pdftotext"):
        pytest.skip("PDF-Inhaltsprüfung benötigt pdftotext")

    def pdf_text(response):
        assert response.status_code == 200 and response.content.startswith(b"%PDF-")
        return subprocess.check_output(["pdftotext", "-", "-"], input=response.content).decode()

    halter = scratch_besitzer(name="Drucktesthalter", strasse="Drucktestweg 17")
    patient = scratch_patient(halter)
    fall = scratch_behandlung(patient, datum="2026-01-03")
    pdf_url = f"{BASE_URL}/kartei/behdoc_ausdruck.php"
    pfad = "karteikarte-api.php?action=behdoc/"
    zuordnung = dict(patient_id=patient, behandlung_id=fall)

    for modus in ("mit Anschrift", "ohne Anschrift", "Standarddokument"):
        daten = dict(**zuordnung, bezeichnung="Drucktest", memo="Standardtext")
        if modus != "Standarddokument":
            mit_anschrift = modus == "mit Anschrift"
            code, entwurf = _entwurf(api, patient, bericht_datum="2026-04-12", besitzer=int(mit_anschrift))
            assert code == 200
            direkt = api.session.post(f"{BASE_URL}/kartei/karteikarte-api.php?action=bericht/pdf",
                                      json={"text": entwurf["text"]})
            text = pdf_text(direkt)
            assert "12.04.2026" in text
            for angabe in ("Drucktesthalter", "Drucktestweg 17"):
                assert (angabe in text) == mit_anschrift
            daten.update(bericht_datum="2026-04-12", memo="<p>" + html.escape(entwurf["text"]).replace("\n", "<br>") + "</p>")
        code, dokument = api.call("kartei", pfad + "create", "POST", data=daten)
        assert code == 201, dokument
        try:
            pdf = api.session.get(pdf_url, params=dict(**zuordnung, besitzer_id=halter, behdoc_id=dokument["id"]))
            text = pdf_text(pdf)
            for angabe in ("Drucktesthalter", "Drucktestweg 17"):
                assert text.count(angabe) == int(modus != "ohne Anschrift")
            assert ("Kunden-Nr." in text) == (modus == "Standarddokument")
            if modus != "Standarddokument":
                assert "12.04.2026" in text
                assert "Drucktesthalter" not in pdf.headers["Content-Disposition"]
        finally:
            api.delete("kartei", pfad + f"delete/{dokument['id']}")
