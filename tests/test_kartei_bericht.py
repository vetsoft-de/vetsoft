"""Berichtsentwürfe übernehmen nur dokumentierte Daten des gewählten Patienten."""
from urllib.parse import urlencode


def _entwurf(api, patient, vorlage="klinik", von="2026-01-03", bis="2026-01-05", notizen=1):
    params = urlencode(dict(patient_id=patient, vorlage=vorlage, von=von, bis=bis, notizen=notizen))
    return api.get("kartei", f"karteikarte-api.php?action=bericht/entwurf&{params}")


def test_bericht_vorlagen_zeitraum_und_patient(api, scratch_besitzer, scratch_patient, scratch_behandlung):
    halter = scratch_besitzer(name="AUTOTEST_BerichtHalter")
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
            for ausgeschlossen in ("ZuFrueh", "ZuSpaet", "FremdeDiagnose", "LaborFremd", "LaborAusserhalb", "42,37", "42.37"):
                assert ausgeschlossen not in text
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
