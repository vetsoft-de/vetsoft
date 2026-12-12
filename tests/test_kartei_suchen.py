"""
Regressionstests fuer die Umstellung der Karteikarte-Suche auf 26
(vs/kartei/kartei-suchen.php) - Backend-Erweiterungen in
vs/kartei/kartei-api.php:

- besitzer/list bekommt einen optionalen feld-Parameter (name/adresse/
  telefon), Default bleibt 'name' (Klassik-Pendant: handle_kk_search.php
  krit=1/2/5).
- patient/list (Freitext-Zweig ohne besitzer_id) bekommt feld
  (name/rasse/chip/eupass), Default 'name'. Ein rein numerischer q-Wert
  loest wie in der Klassik (krit=11, is_numeric()) eine direkte
  patient_id-Suche aus - aber NUR bei feld='name' (Default), da eine
  Chip-/Taetowier-Nummer (feld='chip') ebenfalls rein numerisch sein kann
  und dann weiterhin als Chip-Suche behandelt werden muss.
- Neues Modul behandlung_suche/list (Datum/Diagnose, patientenuebergreifend
  - existierte in keiner REST-API bisher, Klassik-Pendant krit=21/22).

Kein neues API-File noetig fuer die Frontend-Seite selbst - die deckt sich
komplett aus den hier getesteten Endpunkten plus dem bereits bestehenden
wartezimmer-api.php (meta/create, dort schon getestet).
"""
from conftest import BASE_URL, FIXTURE_BESITZER_ID, FIXTURE_PATIENT_ID


def test_besitzer_list_feld_name_ist_default_und_unveraendert(api):
    """Regressionsschutz: bestehender Aufrufer (doWechselSearch() in
    karteikarte.php) schickt kein feld mit - muss weiterhin ueber
    name/vorname/wohnort suchen."""
    code, data = api.get("kartei", "kartei-api.php?action=besitzer/list&q=Baumann")
    assert code == 200, data
    assert any(b["id"] == FIXTURE_BESITZER_ID for b in data)


def test_besitzer_list_feld_adresse(api):
    code, data = api.get("kartei", "kartei-api.php?action=besitzer/list&q=Musterstra&feld=adresse")
    assert code == 200, data
    assert any(b["id"] == FIXTURE_BESITZER_ID for b in data)
    # Ueber feld=adresse darf ein reiner Namenstreffer OHNE Adressuebereinstimmung nicht durchrutschen.
    code, data = api.get("kartei", "kartei-api.php?action=besitzer/list&q=Baumann&feld=adresse")
    assert code == 200, data
    assert not any(b["id"] == FIXTURE_BESITZER_ID for b in data)


def test_besitzer_list_feld_telefon(api):
    code, data = api.get("kartei", "kartei-api.php?action=besitzer/list&q=06131&feld=telefon")
    assert code == 200, data
    assert any(b["id"] == FIXTURE_BESITZER_ID for b in data)


def test_besitzer_list_feld_name_mit_komma_schraenkt_auf_vornamen_ein(api):
    """Wie handle_kk_search.php krit=1 (Klassik): "Name,Vorname" verknuepft
    beide Teile per UND - fehlte in der ersten Fassung dieser Umstellung
    (Nutzer-Hinweis)."""
    code, data = api.get("kartei", "kartei-api.php?action=besitzer/list&q=Baumann,Anna")
    assert code == 200, data
    assert any(b["id"] == FIXTURE_BESITZER_ID for b in data)

    # Falscher Vorname nach dem Komma muss den Treffer ausschliessen.
    code, data = api.get("kartei", "kartei-api.php?action=besitzer/list&q=Baumann,Xyz")
    assert code == 200, data
    assert not any(b["id"] == FIXTURE_BESITZER_ID for b in data)

    # Leerer Vorname nach dem Komma verhaelt sich wie in der Klassik
    # permissiv (matcht jeden Vornamen), ist kein Fehlerfall.
    code, data = api.get("kartei", "kartei-api.php?action=besitzer/list&q=Baumann,")
    assert code == 200, data
    assert any(b["id"] == FIXTURE_BESITZER_ID for b in data)


def test_besitzer_list_feld_adresse_mit_komma_schraenkt_auf_wohnort_ein(api):
    """Wie handle_kk_search.php krit=2 (Klassik): "Strasse,Wohnort"."""
    code, data = api.get("kartei", "kartei-api.php?action=besitzer/list&q=Musterstra,Musterstadt&feld=adresse")
    assert code == 200, data
    assert any(b["id"] == FIXTURE_BESITZER_ID for b in data)

    code, data = api.get("kartei", "kartei-api.php?action=besitzer/list&q=Musterstra,Nirgendwo&feld=adresse")
    assert code == 200, data
    assert not any(b["id"] == FIXTURE_BESITZER_ID for b in data)


def test_patient_list_feld_rasse(api):
    code, data = api.get("kartei", "kartei-api.php?action=patient/list&q=Labrador&feld=rasse")
    assert code == 200, data
    assert any(p["id"] == FIXTURE_PATIENT_ID for p in data)


def test_patient_list_numerischer_wert_loest_direkte_id_suche_aus(api):
    """Wie handle_kk_search.php case 11 (is_numeric -> direkte patient_id-
    Suche) - gilt nur fuer feld='name' (Default). Bei feld='chip' waere ein
    numerischer Wert eine legitime Chip-/Taetowier-Nummer und darf NICHT
    als patient_id fehlinterpretiert werden (siehe
    test_patient_list_feld_chip_und_eupass)."""
    code, data = api.get("kartei", f"kartei-api.php?action=patient/list&q={FIXTURE_PATIENT_ID}")
    assert code == 200, data
    assert len(data) == 1
    assert data[0]["id"] == FIXTURE_PATIENT_ID


def test_patient_list_feld_chip_und_eupass(api, scratch_besitzer, scratch_patient):
    besitzer_id = scratch_besitzer()
    patient_id = scratch_patient(besitzer_id, chip="AUTOTEST-CHIP-998877", eupass="AUTOTEST-EU-12345")

    code, data = api.get("kartei", "kartei-api.php?action=patient/list&q=998877&feld=chip")
    assert code == 200, data
    assert any(p["id"] == patient_id for p in data)

    code, data = api.get("kartei", "kartei-api.php?action=patient/list&q=EU-12345&feld=eupass")
    assert code == 200, data
    assert any(p["id"] == patient_id for p in data)


def test_list_endpunkte_liefern_leeres_ergebnis_unter_mindestlaenge(api):
    code, data = api.get("kartei", "kartei-api.php?action=besitzer/list&q=a")
    assert code == 200
    assert data == []
    code, data = api.get("kartei", "kartei-api.php?action=patient/list&q=a")
    assert code == 200
    assert data == []


def test_behandlung_suche_nach_datum(api):
    code, data = api.get("kartei", "kartei-api.php?action=behandlung_suche/list&datum=2026-06-28")
    assert code == 200, data
    assert any(b["patient_id"] == FIXTURE_PATIENT_ID for b in data)
    assert data[0]["diagnose"] != ""


def test_behandlung_suche_nach_diagnose_patientenuebergreifend(api):
    """Diagnose-Suche darf Treffer bei VERSCHIEDENEN Patienten liefern -
    genau der Fall, den es in keiner patienten-skalierten API bisher gab.
    Suchbegriff bewusst in der in demo-data.sql tatsaechlich vorkommenden
    Schreibung ("Zahnsteinentfernung") - die Suche ist seit dem
    Nutzer-Hinweis vom 2026-08-06 case-sensitiv (siehe
    test_behandlung_suche_nach_diagnose_ist_case_sensitiv)."""
    code, data = api.get("kartei", "kartei-api.php?action=behandlung_suche/list&diagnose=Zahnstein")
    assert code == 200, data
    assert len(data) >= 1
    assert any("zahnstein" in b["diagnose"].lower() for b in data)


def test_behandlung_suche_nach_diagnose_ist_case_sensitiv(api):
    code, data = api.get("kartei", "kartei-api.php?action=behandlung_suche/list&diagnose=zahnstein")
    assert code == 200, data
    assert data == []


def test_behandlung_suche_ohne_kriterium_liefert_leer(api):
    code, data = api.get("kartei", "kartei-api.php?action=behandlung_suche/list")
    assert code == 200
    assert data == []


def test_besitzer_get_default_patient_id_ist_der_zuletzt_behandelte(
        api, scratch_besitzer, scratch_patient, scratch_behandlung):
    """Nutzer-Hinweis: bei der Klassik (kartei.php::a_karte_show_behandlung)
    oeffnet ein Besitzer-Suchtreffer die Karteikarte direkt - welcher
    Patient dabei gewaehlt wird, ist dort aber technisch zufaellig (erste
    Zeile einer unsortierten Abfrage). besitzer/get liefert jetzt
    stattdessen deterministisch den Patienten mit der zuletzt datierten
    Behandlung (karteikarte.php springt darauf direkt, ohne
    Auswahlbildschirm)."""
    besitzer_id = scratch_besitzer()
    aelter_id = scratch_patient(besitzer_id, name="AUTOTEST_Aelter")
    neuer_id = scratch_patient(besitzer_id, name="AUTOTEST_Neuer")
    scratch_behandlung(aelter_id, datum="2020-01-01")
    scratch_behandlung(neuer_id, datum="2026-01-01")

    code, data = api.get("kartei", f"kartei-api.php?action=besitzer/get/{besitzer_id}")
    assert code == 200, data
    assert data["default_patient_id"] == neuer_id


def test_besitzer_get_default_patient_id_ohne_behandlung_faellt_auf_kleinste_id_zurueck(
        api, scratch_besitzer, scratch_patient):
    """Kein Patient hat je eine Behandlung - es gibt kein "zuletzt
    behandelt"-Signal. Fallback ist deterministisch (kleinste patient_id),
    nicht "irgendeine" DB-Reihenfolge."""
    besitzer_id = scratch_besitzer()
    erster_id = scratch_patient(besitzer_id, name="AUTOTEST_Erster")
    zweiter_id = scratch_patient(besitzer_id, name="AUTOTEST_Zweiter")

    code, data = api.get("kartei", f"kartei-api.php?action=besitzer/get/{besitzer_id}")
    assert code == 200, data
    assert data["default_patient_id"] == min(erster_id, zweiter_id)


def test_besitzer_list_ist_case_sensitiv(api, scratch_besitzer):
    # Nutzer-Hinweis (2026-08-06): die klassische Suche
    # (handle_kk_search.php, LIKE) war schon immer case-sensitiv, die neue
    # Suche (ILIKE) dagegen nicht - auf Wunsch angeglichen (ILIKE -> LIKE).
    besitzer_id = scratch_besitzer(name="AUTOTEST_Grossschreibung")

    code, data = api.get("kartei", "kartei-api.php?action=besitzer/list&q=AUTOTEST_Grossschreibung")
    assert code == 200, data
    assert any(b["id"] == besitzer_id for b in data)

    code, data = api.get("kartei", "kartei-api.php?action=besitzer/list&q=autotest_grossschreibung")
    assert code == 200, data
    assert not any(b["id"] == besitzer_id for b in data)


def test_besitzer_list_liefert_x_total_count_header(api):
    # X-Total-Count traegt die Gesamttrefferzahl VOR dem LIMIT 50 - bewusst
    # als Header statt im JSON-Body, damit andere Aufrufer (Terminkalender,
    # Wartezimmer, Besitzer-/Patientenkarte, siehe Datei-Kopfkommentar in
    # kartei-api.php) unveraendert ein reines Array bekommen. Nur
    # kartei-suchen.php liest den Header, um bei mehr als 50 Treffern
    # "Zeige 50 von X Treffern" anzuzeigen (siehe Nutzer-Hinweis: bei einer
    # breiten Suche wie "mann" schnitt die alte Fassung nach 50 Treffern
    # STILL ab, ohne dass ersichtlich war, dass ueberhaupt mehr existierten).
    res = api.session.get(f"{BASE_URL}/kartei/kartei-api.php?action=besitzer/list&q=Baumann")
    assert res.status_code == 200, res.text
    data = res.json()
    total = int(res.headers["X-Total-Count"])
    assert total >= len(data)
    assert any(b["id"] == FIXTURE_BESITZER_ID for b in data)
