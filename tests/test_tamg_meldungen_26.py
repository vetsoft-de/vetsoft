"""
Regressionstests fuer die Antibiotika-Meldung an HI-Tier
(vs/kartei/tamg-meldungen-api.php).

Bewusst OHNE echten Versand: getestet wird alles bis zum fertigen Meldesatz
("vorschau" liefert genau den JSON-Koerper, der an HI-Tier ginge) - welche
Positionen erscheinen, wie Menge/Halbjahr/Nutzungsart berechnet werden, was
als meldepflichtig gilt. Der Sendeweg selbst wird nur daraufhin geprueft,
dass er ohne hinterlegte Zugangsdaten sauber ablehnt; steht in der Test-DB
ein HI-Tier-Zugang, wird dieser Test uebersprungen statt etwas zu senden.

Voraussetzung: Migration vs/tools/sql/2026-10-01_hit_tam.sql ist auf der
Test-DB angewendet.
"""
import pytest

API = "tamg-meldungen-api.php?action="
# Hund ist erst wieder fuer Daten ab 2029 meldepflichtig (TAMG-Aenderung zum
# 01.01.2026) - ein Datum im 1. Halbjahr 2029 gibt also eine pflichtige
# Position, eines in 2026 eine nicht pflichtige.
DATUM_PFLICHT = "2029-02-01"
ZEITRAUM_PFLICHT = "von=2029-01-01&bis=2029-06-30"
DATUM_FREI = "2026-03-01"
ZEITRAUM_FREI = "von=2026-01-01&bis=2026-06-30"


@pytest.fixture
def antibiotikum(api):
    """Ein Medikament aus der Antibiotika-Gruppe der Demo-Daten. Eine evtl.
    vorhandene Zuordnung wird gemerkt und nach dem Test wiederhergestellt."""
    code, treffer = api.get("kartei", "karteikarte-api.php?action=behposition/all-search&text=ADuphamox")
    assert code == 200, treffer
    assert treffer["items"], "Demo-Daten enthalten kein 'Duphamox' mehr"
    med_id = treffer["items"][0]["id"]

    code, liste = api.get("kartei", API + "zuordnung/list&q=Duphamox")
    assert code == 200, liste
    med = next(m for m in liste["items"] if m["id"] == med_id)
    vorher = {k: med[k] for k in ("znr", "enr", "pid", "einheit", "menge_je_tp")} if med["znr"] else None
    api.delete("kartei", API + f"zuordnung/delete/{med_id}")

    yield med

    if vorher:
        api.put_json("kartei", API + f"zuordnung/set/{med_id}", vorher)
    else:
        api.delete("kartei", API + f"zuordnung/delete/{med_id}")


@pytest.fixture
def position(api, scratch_besitzer, scratch_patient, scratch_behandlung, antibiotikum):
    """Legt Besitzer/Patient/Behandlung samt einer Medikament-Position ueber
    die Schnellerfassung an (nur die setzt faktor = medikament_id)."""

    def _create(datum=DATUM_PFLICHT, typ="A", tp=False, menge=1, tierart="Hund"):
        besitzer_id = scratch_besitzer()
        patient_id = scratch_patient(besitzer_id, tierart=tierart)
        behandlung_id = scratch_behandlung(patient_id, datum=datum)
        code, data = api.post_json("kartei", "karteikarte-api.php?action=behposition/all-confirm", {
            "behandlung_id": behandlung_id, "patient_id": patient_id,
            "typ": typ, "item_id": antibiotikum["id"], "tp": tp, "menge": menge,
        })
        assert code == 200, data
        code, liste = api.get("kartei", f"karteikarte-api.php?action=behposition/list&behandlung_id={behandlung_id}")
        assert code == 200, liste
        return liste["items"][0]["id"]

    return _create


def _zuordnen(api, med_id, **overrides):
    payload = {"znr": "AUTOTEST.00.00", "enr": 2999999, "pid": 2, "einheit": 20, "menge_je_tp": 1.5}
    payload.update(overrides)
    return api.put_json("kartei", API + f"zuordnung/set/{med_id}", payload)


def _eintrag(api, zeitraum, pos_id):
    code, data = api.get("kartei", API + f"meldung/list&{zeitraum}")
    assert code == 200, data
    return next(i for i in data["items"] if i["id"] == pos_id)


def _vorschau(api, pos_id, **extra):
    code, data = api.post_json("kartei", API + "meldung/vorschau", {"ids": [pos_id], **extra})
    assert code == 200, data
    return data["ergebnisse"][0]


def test_antibiotikum_ohne_zuordnung_erscheint_mit_hinweis(api, position):
    # Der Prototyp liess nicht abgeglichene Medikamente stillschweigend aus
    # der Liste fallen - hier muss die Position sichtbar und als nicht
    # meldbar markiert sein.
    pos_id = position()
    eintrag = _eintrag(api, ZEITRAUM_PFLICHT, pos_id)
    assert eintrag["status"] == "offen"
    assert eintrag["pflicht"] is True
    assert any("zugeordnet" in p for p in eintrag["probleme"])

    ergebnis = _vorschau(api, pos_id)
    assert ergebnis["ok"] is False
    assert ergebnis["payload"] is None


def test_meldesatz_ganze_packung_abgabe(api, position, antibiotikum):
    code, data = _zuordnen(api, antibiotikum["id"])
    assert code == 200, data
    pos_id = position(typ="A", tp=False, menge=2)

    ergebnis = _vorschau(api, pos_id)
    assert ergebnis["ok"] is True, ergebnis
    p = ergebnis["payload"]
    assert p["TAM_PERIOD"] == "291"
    assert p["TAMX_AWDAT"] == "01.02.2029"
    assert p["TAMA_ZNR"] == "AUTOTEST.00.00"
    assert p["TAMA_ENR"] == "2999999"
    assert p["TAMA_PID"] == "2"
    assert p["TAMB_FORM"] == "111"
    assert p["TAMX_ABAW"] == "1"  # Typ A = abgegeben
    assert p["TAMX_LFNR"] == "1"
    assert p["TAMX_AW_ME"] == "20"
    assert p["BNR15_HA"] == "0"
    assert p["TAMX_BEHAT"] == "1"  # Hund/Katze: Behandlungstage sind Pflicht
    # 2 ganze Packungen = 2 x op_menge_tp Teilpackungs-Einheiten zu je 1,5.
    assert p["TAMX_AWMEN"] == pytest.approx(2 * max(1, antibiotikum["op_menge_tp"]) * 1.5)


def test_meldesatz_teilpackung_anwendung(api, position, antibiotikum):
    _zuordnen(api, antibiotikum["id"])
    pos_id = position(typ="M", tp=True, menge=3)

    ergebnis = _vorschau(api, pos_id, behat={str(pos_id): 5})
    p = ergebnis["payload"]
    assert p["TAMX_ABAW"] == "2"  # Typ M = in der Praxis angewendet
    assert p["TAMX_AWMEN"] == pytest.approx(4.5)  # Teilpackung: op_menge_tp bleibt aussen vor
    assert p["TAMX_BEHAT"] == "5"


def test_hund_vor_2029_ist_nicht_meldepflichtig(api, position, antibiotikum):
    _zuordnen(api, antibiotikum["id"])
    pos_id = position(datum=DATUM_FREI)
    eintrag = _eintrag(api, ZEITRAUM_FREI, pos_id)
    assert eintrag["pflicht"] is False
    assert eintrag["stufe"] == 3
    assert eintrag["probleme"] == []


def test_tierart_ohne_nutzungsart_ist_nicht_meldbar(api, position, antibiotikum):
    # "Kaninchen" ist in der Migration absichtlich nicht vorbelegt (HI-Tier-
    # Code 124 gilt nur fuer Mastkaninchen).
    _zuordnen(api, antibiotikum["id"])
    pos_id = position(tierart="Kaninchen")
    eintrag = _eintrag(api, ZEITRAUM_PFLICHT, pos_id)
    if eintrag["form"] is not None:
        pytest.skip("In dieser DB ist fuer Kaninchen eine Nutzungsart hinterlegt")
    assert eintrag["pflicht"] is False
    assert any("Nutzungsart" in p for p in eintrag["probleme"])


def test_ignorieren_und_zuruecknehmen(api, position, antibiotikum):
    _zuordnen(api, antibiotikum["id"])
    pos_id = position()

    code, data = api.post_json("kartei", API + "meldung/ignorieren", {"ids": [pos_id], "ignorieren": True})
    assert code == 200, data
    assert _eintrag(api, ZEITRAUM_PFLICHT, pos_id)["status"] == "ignoriert"

    code, data = api.post_json("kartei", API + "meldung/ignorieren", {"ids": [pos_id], "ignorieren": False})
    assert code == 200, data
    assert _eintrag(api, ZEITRAUM_PFLICHT, pos_id)["status"] == "offen"


def test_senden_ohne_zugangsdaten_wird_abgelehnt(api, position, antibiotikum):
    code, data = api.get("kartei", API + f"meldung/list&{ZEITRAUM_PFLICHT}")
    assert code == 200, data
    if data["zugang"]:
        pytest.skip("Test-DB hat HI-Tier-Zugangsdaten - es wird nichts gesendet")
    _zuordnen(api, antibiotikum["id"])
    pos_id = position()

    code, data = api.post_json("kartei", API + "meldung/senden", {"ids": [pos_id]})
    assert code == 409, data
    assert _eintrag(api, ZEITRAUM_PFLICHT, pos_id)["status"] == "offen"


def test_zuordnung_wird_validiert(api, antibiotikum):
    code, data = _zuordnen(api, antibiotikum["id"], einheit=99)
    assert code == 422, data
    code, data = _zuordnen(api, antibiotikum["id"], menge_je_tp=0)
    assert code == 422, data
    code, data = _zuordnen(api, antibiotikum["id"], znr="")
    assert code == 422, data


def test_ids_muessen_zahlen_sein(api):
    code, data = api.post_json("kartei", API + "meldung/vorschau", {"ids": ["1); DROP TABLE vs_tam_meldung; --"]})
    assert code == 422, data
    code, data = api.get("kartei", API + "meldung/list&von=2026-01-01&bis=x")
    assert code == 422, data


def test_arzneimittelliste_wird_gelesen_ohne_zu_importieren(api):
    # Format der amtlichen TAM_ARZNX.CSV: Semikolon, cp1252, Dezimalkomma,
    # deutsches Datum. dry_run schreibt nichts in die DB.
    csv = (
        "TAMA_ZNR;TAMA_VON;TAMA_BIS;TAMA_AME;TAMA_NAME;TAMA_PNAME;TAMA_ENR;TAMA_KAT;TAMA_HUND;TAMA_PFERD;TAMA_PID;TAMA_PG;TAMA_PGE;TAMA_UPD;TAMA_PBE\r\n"
        '"AUTOTEST.00.00";02.06.1989;31.12.2100;20;"Prüfpräparat 50 mg/ml";"Hersteller";2999999;1;1;0;2;50,00000;20;"002d432a";"(ID2) 50 Milliliter"\r\n'
    ).encode("cp1252")
    code, data = api.call("kartei", API + "katalog/import&dry_run=1", "POST", files={"datei": ("TAM_ARZNX.CSV", csv, "text/csv")})
    assert code == 200, data
    assert data["importiert"] is False
    assert data["anzahl"] == 1
    zeile = data["beispiel"][0]
    assert zeile["name"] == "Prüfpräparat 50 mg/ml"
    assert zeile["pid"] == 2
    assert zeile["packungsmenge"] == 50.0
    assert zeile["gueltig_von"] == "1989-06-02"
    assert zeile["tierarten"] == "Hund"

    code, data = api.call("kartei", API + "katalog/import&dry_run=1", "POST", files={"datei": ("falsch.csv", b"a;b\r\n1;2\r\n", "text/csv")})
    assert code == 422, data


def _vorschlaege(api):
    code, data = api.get("kartei", API + f"meldung/list&{ZEITRAUM_FREI}")
    assert code == 200, data
    if not data["katalog_anzahl"]:
        pytest.skip("Amtliche Arzneimittelliste ist in dieser DB nicht eingelesen")
    code, data = api.get("kartei", API + "zuordnung/vorschlaege")
    assert code == 200, data
    return data["items"]


def test_vorschlag_nennt_packung_und_mengenfaktor(api, antibiotikum):
    # Die Demo-Abgabeeinheit "Cefalexin 600, cp-pharma 100 Tabl." hat keine
    # Teilpackung (1 Einheit = ganze Packung) - der Vorschlag muss deshalb
    # die 100er-Packung waehlen und 100 Stueck je Einheit ansetzen.
    items = _vorschlaege(api)
    cefa = next((i for i in items if i["bezeichnung"].startswith("Cefalexin 600")), None)
    if cefa is None:
        pytest.skip("Demo-Daten enthalten 'Cefalexin 600' nicht (mehr) unzugeordnet")
    assert cefa["sicher"] is True, cefa
    assert len(cefa["kandidaten"]) == 1
    k = cefa["kandidaten"][0]
    assert "Cefalexin" in k["name"] and "600" in k["name"]
    assert k["einheit"] == 31
    assert k["menge_je_tp"] == 100

    # Eindeutig heisst immer: genau ein Kandidat, nichts zu pruefen.
    for i in items:
        if i["sicher"]:
            assert len(i["kandidaten"]) == 1 and i["kandidaten"][0]["pruefen"] is None, i


def test_vorschlag_nur_fuer_noch_nicht_zugeordnete(api, antibiotikum):
    assert any(i["id"] == antibiotikum["id"] for i in _vorschlaege(api))
    _zuordnen(api, antibiotikum["id"])
    assert not any(i["id"] == antibiotikum["id"] for i in _vorschlaege(api))


def test_vorschlag_unbekannte_marke_bleibt_ohne_kandidat(api):
    # Kein Antibiotikum im Sinne der Liste (z.B. Bisolvon) darf nicht auf
    # irgendeine aehnlich klingende Zulassung fallen.
    items = _vorschlaege(api)
    for i in items:
        if i["bezeichnung"].startswith("Bisolvon"):
            assert i["kandidaten"] == [] and i["sicher"] is False
            assert any("nicht in der amtlichen Liste" in h for h in i["hinweise"])
