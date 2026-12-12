"""
Kurze Regressionstests fuer zwei reine Info-Anzeigen der Karteikarte,
die aus der klassischen Ansicht uebernommen wurden:

- Browser-Tab-Titel "Karte [Titel Name, Vorname, Strasse, Wohnort, Tel.]"
  (make_title() in besitzer_functions.php) - wird client-seitig aus
  besitzer.titel/name/vorname/strasse/wohnort/telefon_1 gebaut, deshalb wird
  hier nur geprueft, dass diese Felder in den API-Antworten ankommen.
- Behandlungsleiste unter den Tabs (behandlungleiste() in
  position_functions.php) - brutto/offen muessen in behandlung/get stehen.
- Besitzer-/Patienten-Infokarten im Kopf der Karteikarte (bes_area()/
  patient_area() in besitzer_functions.php/patient_functions.php) -
  Kunden-Nr. (=besitzer_id, bereits vorhanden), Telefon 2/Mobil sowie
  Geschlecht/Farbe/Gewicht/TOT/Vorsicht/Warnhinweis beim Patienten.
- "Weitere Infos"-Panel (Memo, Krankengeschichte, Impfungen, Umsatz letztes
  Jahr) wie patient_info.php - alles aus derselben patient/get-Antwort.
"""
from conftest import FIXTURE_PATIENT_ID, FIXTURE_BESITZER_ID, FIXTURE_BEHANDLUNG_MIT_RECHNUNG


def test_patient_get_liefert_besitzer_felder_fuer_tab_titel_und_kopfkarte(api):
    code, data = api.get("kartei", f"kartei-api.php?action=patient/get/{FIXTURE_PATIENT_ID}")
    assert code == 200
    for feld in ("titel", "name", "vorname", "strasse", "wohnort", "telefon_1", "telefon_2", "telefon_mobil"):
        assert feld in data["besitzer"], f"Feld '{feld}' fehlt im besitzer-Objekt"


def test_patient_get_liefert_felder_fuer_kopfkarte(api):
    code, data = api.get("kartei", f"kartei-api.php?action=patient/get/{FIXTURE_PATIENT_ID}")
    assert code == 200
    for feld in ("geschlecht", "farbe", "gewicht", "tot", "vorsicht", "anzeigetext"):
        assert feld in data["item"], f"Feld '{feld}' fehlt im Patienten-item"


def test_besitzer_get_liefert_titel_feld(api):
    code, data = api.get("kartei", f"kartei-api.php?action=besitzer/get/{FIXTURE_BESITZER_ID}")
    assert code == 200
    assert "titel" in data["item"]


def test_behandlung_get_liefert_brutto_und_offen(api):
    code, data = api.get("kartei", f"karteikarte-api.php?action=behandlung/get/{FIXTURE_BEHANDLUNG_MIT_RECHNUNG}")
    assert code == 200
    assert isinstance(data["brutto"], (int, float))
    assert isinstance(data["offen"], (int, float))
    assert data["brutto"] > 0  # Fixture-Behandlung hat Leistungen


def test_patient_get_liefert_weitere_infos_panel_daten(api):
    code, data = api.get("kartei", f"kartei-api.php?action=patient/get/{FIXTURE_PATIENT_ID}")
    assert code == 200
    assert "memo" in data["item"]
    assert "geschichte" in data["item"]
    assert isinstance(data["impfungen"], list)
    assert "umsatz_letztes_jahr" in data["stats"]
    if data["impfungen"]:
        assert {"id", "datum", "text", "charge"} <= data["impfungen"][0].keys()
