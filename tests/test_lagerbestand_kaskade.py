"""
Regressionstests fuer die Preisstaffel-Kaskade (Medikament-Zugang) und die
Chargenpflege-Kaskade (Impfstoff-Zugang) in
vs/tools/lagerbestand-api.php - Nachbau der beiden Nebenfunktionen aus
tools/med_zugang.php bzw. tools/impfung_zugang.php, die beim urspruenglichen
Lagerbestand-Report bewusst weggelassen worden waren (siehe Kopfkommentar in
lagerbestand-api.php).

Nutzt eigene AUTOTEST_-Medikamente/-Impfungen (ueber stamm/zentral-api.php
angelegt) statt echter Demo-Datensaetze, damit die Kaskade (die absichtlich
den Katalogeintrag selbst veraendert) keine gemeinsam genutzten Demo-Daten
mutiert.
"""
import pytest


def _zugaenge_loeschen(api, typ, item_id):
    # vs_*_zugang verweist per FK (ON DELETE RESTRICT) auf den Katalogeintrag -
    # ohne das hier blieb jeder AUTOTEST_-Eintrag nach dem Lauf liegen.
    code, entries = api.get("tools", f"lagerbestand-api.php?action=zugang/list&typ={typ}&item_id={item_id}")
    if code == 200:
        for e in entries:
            api.delete("tools", f"lagerbestand-api.php?action=zugang/delete/{e['id']}&typ={typ}")


@pytest.fixture
def autotest_medikament(api):
    # med_typ_id ist Pflichtfeld bei medikament (siehe stamm-config.php).
    code, med_typ = api.post_json("stamm", "zentral-api.php?action=med_typ/create", {
        "bezeichnung": "AUTOTEST_KaskadeArt",
    })
    assert code == 201, med_typ
    # t_anteil/t_verpackung sind ueber die generische Medikament-API bewusst
    # nicht setzbar (siehe stamm-config.php-Kommentar "im Original nie direkt
    # editierbar") - bleiben also bei ihrem DB-Default (NULL), die Kaskade
    # rechnet dann mit 0 fuer die Teilabgabe-Anteile (t_ek/t_vk), betrifft
    # aber nicht die hier getestete GOT-Preisstaffel (epreis/preis).
    code, med = api.post_json("stamm", "zentral-api.php?action=medikament/create", {
        "bezeichnung": "AUTOTEST_KaskadeMedikament", "med_typ_id": med_typ["id"],
        "epreis": 5.90, "preis": 9.26,
    })
    assert code == 201, med
    yield med["id"]
    _zugaenge_loeschen(api, "medikament", med["id"])
    api.delete("stamm", f"zentral-api.php?action=medikament/delete/{med['id']}")
    api.delete("stamm", f"zentral-api.php?action=med_typ/delete/{med_typ['id']}")


@pytest.fixture
def autotest_impfung(api):
    # bezeichnung ist auf 20 Zeichen begrenzt (siehe stamm-config.php).
    code, imp = api.post_json("stamm", "zentral-api.php?action=impfung/create", {
        "bezeichnung": "AUTOTEST_Kaskade", "epreis": 0,
    })
    assert code == 201, imp
    yield imp["id"]
    _zugaenge_loeschen(api, "impfung", imp["id"])
    api.delete("stamm", f"zentral-api.php?action=impfung/delete/{imp['id']}")


def _create_zugang(api, payload):
    code, data = api.post_json("tools", "lagerbestand-api.php?action=zugang/create", payload)
    assert code == 201, data
    return data


def test_medikament_preis_wird_bei_preissteigerung_angepasst(api, autotest_medikament):
    data = _create_zugang(api, {
        "typ": "medikament", "item_id": autotest_medikament, "datum": "2026-07-27",
        "menge": 10, "preis": 7.00, "preis_aendern": "2", "memo": "AUTOTEST",
    })
    assert data["kaskade_hinweis"]

    code, liste = api.get("stamm", "zentral-api.php?action=medikament/list")
    item = next(m for m in liste if m["id"] == autotest_medikament)
    assert item["epreis"] == 7.00
    # GOT-Preisstaffel: ek=7.00 liegt im Bereich (4.22, 7.30] -> vk = ek*1.57
    assert item["preis"] == pytest.approx(7.00 * 1.57, abs=0.01)


def test_medikament_preis_bleibt_bei_senkung_und_nur_bei_steigerung(api, autotest_medikament):
    data = _create_zugang(api, {
        "typ": "medikament", "item_id": autotest_medikament, "datum": "2026-07-27",
        "menge": 10, "preis": 3.00, "preis_aendern": "2", "memo": "AUTOTEST",
    })
    assert data["kaskade_hinweis"] is None

    code, liste = api.get("stamm", "zentral-api.php?action=medikament/list")
    item = next(m for m in liste if m["id"] == autotest_medikament)
    assert item["epreis"] == 5.90  # unveraendert


def test_medikament_preis_immer_anpassen_auch_bei_senkung(api, autotest_medikament):
    data = _create_zugang(api, {
        "typ": "medikament", "item_id": autotest_medikament, "datum": "2026-07-27",
        "menge": 10, "preis": 3.00, "preis_aendern": "1", "memo": "AUTOTEST",
    })
    assert data["kaskade_hinweis"]
    code, liste = api.get("stamm", "zentral-api.php?action=medikament/list")
    item = next(m for m in liste if m["id"] == autotest_medikament)
    assert item["epreis"] == 3.00


def test_medikament_preis_nicht_anpassen(api, autotest_medikament):
    data = _create_zugang(api, {
        "typ": "medikament", "item_id": autotest_medikament, "datum": "2026-07-27",
        "menge": 10, "preis": 99.00, "preis_aendern": "0", "memo": "AUTOTEST",
    })
    assert data["kaskade_hinweis"] is None
    code, liste = api.get("stamm", "zentral-api.php?action=medikament/list")
    item = next(m for m in liste if m["id"] == autotest_medikament)
    assert item["epreis"] == 5.90  # unveraendert


def test_impfung_charge_verfalldatum_preis_werden_aktualisiert(api, autotest_impfung):
    data = _create_zugang(api, {
        "typ": "impfung", "item_id": autotest_impfung, "datum": "2026-07-27",
        "menge": 5, "preis": 12.50, "charge": "AUTOTEST_CH1", "verfalldatum": "2027-12-31",
        "charge_aendern": "1", "memo": "AUTOTEST",
    })
    assert data["kaskade_hinweis"]

    code, liste = api.get("stamm", "zentral-api.php?action=impfung/list")
    item = next(i for i in liste if i["id"] == autotest_impfung)
    assert item["charge"] == "AUTOTEST_CH1"
    assert item["verfalldatum"] == "2027-12-31"
    assert item["epreis"] == 12.50


def test_impfung_nicht_aktualisieren(api, autotest_impfung):
    data = _create_zugang(api, {
        "typ": "impfung", "item_id": autotest_impfung, "datum": "2026-07-27",
        "menge": 5, "preis": 12.50, "charge": "AUTOTEST_CH2", "verfalldatum": "2027-12-31",
        "charge_aendern": "0", "memo": "AUTOTEST",
    })
    assert data["kaskade_hinweis"] is None

    code, liste = api.get("stamm", "zentral-api.php?action=impfung/list")
    item = next(i for i in liste if i["id"] == autotest_impfung)
    assert item["charge"] == ""  # unveraendert
