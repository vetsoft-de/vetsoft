"""
Rechnungsdruck (rech_ausdruck*.php) bei Sonderfaellen: Statt HTTP 500
(TypeError in ZUGFeRD bzw. TCPDF) kommt eine verstaendliche Meldung.
"""
import pytest

DRUCKE = ["rech_ausdruck.php", "rech_ausdruck_ai.php", "rech_ausdruck_aag.php"]


@pytest.fixture
def leere_rechnung(scratch_besitzer, scratch_rechnung):
    """Rechnung ohne Behandlungen - vs_v_rechnung liefert dann brutto NULL."""
    return scratch_rechnung(scratch_besitzer())


@pytest.mark.parametrize("skript", ["rech_ausdruck.php", "rech_ausdruck_ai.php"])
def test_e_rechnung_ohne_positionen_meldet_fehler(api, leere_rechnung, skript):
    code, text = api.get("rechnung", f"{skript}?rechnung_id={leere_rechnung}&e_rechnung_typ=1")
    assert code == 200, text
    assert "keine Positionen" in text


def test_aag_ohne_positionen_meldet_fehler(api, leere_rechnung):
    code, text = api.get("rechnung", f"rech_ausdruck_aag.php?rechnung_id={leere_rechnung}")
    assert code == 200, text
    assert "keine Positionen" in text


@pytest.mark.parametrize("skript", DRUCKE)
def test_unbekannte_rechnung_meldet_fehler(api, skript):
    code, text = api.get("rechnung", f"{skript}?rechnung_id=999999999")
    assert code == 200, text
    assert "Rechnung nicht gefunden" in text


@pytest.mark.parametrize("skript", DRUCKE)
def test_ohne_rechnung_id_meldet_fehler(api, skript):
    code, text = api.get("rechnung", skript)
    assert code == 200, text
    assert "Keine g&uuml;ltige Rechnung" in text


@pytest.mark.parametrize("skript", DRUCKE[:2])
def test_vorschau_aendert_ausgabedatum_nicht(api, skript, leere_rechnung):
    pfad = f"rechnung-api.php?action=rechnung/get/{leere_rechnung}"
    code, vorher = api.get("rechnung", pfad)
    assert code == 200
    code, pdf = api.get("rechnung", f"{skript}?rechnung_id={leere_rechnung}&vorschau=1")
    assert code == 200 and pdf.startswith("%PDF"), pdf[:150]
    code, nachher = api.get("rechnung", pfad)
    assert code == 200
    assert nachher["ausgabedatum"] == vorher["ausgabedatum"]
