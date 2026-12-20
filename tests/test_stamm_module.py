"""
Regressionstests fuer die neuen "Stammdaten-Reste"-Module in
vs/stamm/zentral-api.php (stamm_modules() in stamm-config.php): die 6
trivialen Gruppentabellen + Labor-Einheiten, Textbausteine, Laborwerte,
Tierrassen, Mustertexte.

Reine Lookup-Module (kein Konzept eines AUTOTEST_-Besitzers wie bei
Karteikarte/Rechnung) - Testdaten werden direkt ueber die App-eigenen
create/delete-Endpunkte angelegt und wieder entfernt (kein Raw-SQL), mit
"AUTOTEST_"-Praefix in der Bezeichnung.
"""
import json
import re

import pytest

TRIVIAL_MODULES = [
    "futter_gruppe", "med_gruppe", "verbrauchsmaterial_gruppe",
    "waren_gruppe", "labor_einheit", "etikette",
]


@pytest.fixture
def scratch_stamm(api):
    """Legt einen Datensatz in einem beliebigen zentral-api.php-Modul an und
    entfernt ihn nach dem Test wieder ueber den App-eigenen delete-Endpunkt."""
    created = []  # [(module, id), ...]

    def _create(module, **payload):
        code, data = api.post_json("stamm", f"zentral-api.php?action={module}/create", payload)
        assert code == 201, data
        created.append((module, data["id"]))
        return data["id"]

    yield _create

    # Umgekehrte Reihenfolge: abhaengige Datensaetze (z.B. medikament ->
    # med_typ) zuerst, sonst blockiert der Fremdschluessel das Loeschen
    # und AUTOTEST_-Reste bleiben in der Demo-DB liegen.
    for module, item_id in reversed(created):
        api.delete("stamm", f"zentral-api.php?action={module}/delete/{item_id}")


@pytest.mark.parametrize("module", TRIVIAL_MODULES)
def test_triviales_modul_create_list_update_delete(api, scratch_stamm, module):
    # Kurze, generische Werte statt modulnamenbasierter Strings - die
    # kuerzeste Spalte (vs_labor_einheit.bezeichnung) ist nur varchar(20).
    item_id = scratch_stamm(module, bezeichnung="AUTOTEST_T")

    code, liste = api.get("stamm", f"zentral-api.php?action={module}/list")
    assert code == 200
    assert any(str(item["id"]) == str(item_id) for item in liste)

    code, data = api.put_json("stamm", f"zentral-api.php?action={module}/update/{item_id}", {
        "bezeichnung": "AUTOTEST_T2",
    })
    assert code == 200, data

    code, liste2 = api.get("stamm", f"zentral-api.php?action={module}/list")
    updated = next(item for item in liste2 if str(item["id"]) == str(item_id))
    assert updated["bezeichnung"] == "AUTOTEST_T2"


def test_textbaustein_typ_und_text_werden_gespeichert(api, scratch_stamm):
    item_id = scratch_stamm("textbaustein", bezeichnung="AUTOTEST_TB_Modul", typ="Behandlung", text="Testtext")

    code, liste = api.get("stamm", "zentral-api.php?action=textbaustein/list")
    item = next(i for i in liste if str(i["id"]) == str(item_id))
    assert item["typ"] == "Behandlung"
    assert item["text"] == "Testtext"


def test_textbaustein_doppelte_bezeichnung_wird_mit_422_abgelehnt(api, scratch_stamm):
    # Regressionsfall: vs_textbaustein.bezeichnung hat eine UNIQUE-
    # Constraint - die fehlgeschlagene INSERT-Query lief vorher ungeprueft
    # in fetch_array() und crashte mit "pg_fetch_row(): ... false given"
    # statt einer verstaendlichen 422 (gleiche Fehlerklasse wie der
    # con_datum-Fix in kasse-api.php).
    scratch_stamm("textbaustein", bezeichnung="AUTOTEST_TB_Unique", typ="Allgemein", text="a")

    code, data = api.post_json("stamm", "zentral-api.php?action=textbaustein/create", {
        "bezeichnung": "AUTOTEST_TB_Unique", "typ": "Allgemein", "text": "b",
    })
    assert code == 422, data
    assert "pg_fetch" not in data["error"]


def test_laborwert_select_ref_speichert_einheit_als_text(api, scratch_stamm):
    scratch_stamm("labor_einheit", bezeichnung="AT_Einheit")
    item_id = scratch_stamm(
        "laborwert", bezeichnung="AUTOTEST_Laborwert", einheit="AT_Einheit",
        untergrenze_hund=1, obergrenze_hund=2,
    )

    code, liste = api.get("stamm", "zentral-api.php?action=laborwert/list")
    item = next(i for i in liste if str(i["id"]) == str(item_id))
    assert item["einheit"] == "AT_Einheit"


def test_rasse_select_ref_speichert_tierart_als_id(api, scratch_stamm):
    code, tierarten = api.get("stamm", "zentral-api.php?action=tierart/list")
    assert code == 200
    assert len(tierarten) > 0
    tierart_id = int(tierarten[0]["id"])

    item_id = scratch_stamm("rasse", bezeichnung="AUTOTEST_Rasse", tierart_id=tierart_id, ugw=1, ogw=2)

    code, liste = api.get("stamm", "zentral-api.php?action=rasse/list")
    item = next(i for i in liste if str(i["id"]) == str(item_id))
    assert item["tierart_id"] == tierart_id


def test_mustertext_html_text_wird_gespeichert(api, scratch_stamm):
    html = "<p><strong>Test</strong></p>"
    item_id = scratch_stamm("mustertext", bezeichnung="AUTOTEST_Mustertext", typ="Brief", text=html, datapath="")

    code, liste = api.get("stamm", "zentral-api.php?action=mustertext/list")
    item = next(i for i in liste if str(i["id"]) == str(item_id))
    assert item["text"] == html


def test_wwwlink_pflichtfelder_und_show_iframe(api, scratch_stamm):
    # wwwlink ist kein reines "nur bezeichnung"-Modul wie TRIVIAL_MODULES
    # (braucht zusaetzlich 'adresse'), deshalb eigener Testfall statt
    # Parametrisierung.
    item_id = scratch_stamm("wwwlink", bezeichnung="AUTOTEST_Link", adresse="https://example.com", gruppe="Test", show_iframe="1")

    code, liste = api.get("stamm", "zentral-api.php?action=wwwlink/list")
    item = next(i for i in liste if str(i["id"]) == str(item_id))
    assert item["adresse"] == "https://example.com"
    assert item["show_iframe"] == "1"


def test_wwwlink_ohne_adresse_wird_abgelehnt(api):
    code, data = api.post_json("stamm", "zentral-api.php?action=wwwlink/create", {"bezeichnung": "AUTOTEST_OhneAdresse"})
    assert code == 422


# Aus der Demo-Datenbank bekannt (siehe conftest.py FIXTURE_*): eine echte
# vs_med_typ-Art, gegen die med_typ_id (FK) angelegt werden kann.
FIXTURE_MED_TYP_ID = 1524  # "Abwehrlotion"


def test_medikament_abgabeeinheiten_felder_werden_gespeichert(api, scratch_stamm):
    # Regressionsfall fuer die neu ergaenzten Abgabeeinheiten-/Teilabgabe-
    # Felder (analog zum Original stamm/medikament.php, Tab
    # "Abgabeeinheiten") - vorher fehlten diese im generischen
    # Medikamente-Modul komplett.
    item_id = scratch_stamm(
        "medikament", bezeichnung="AUTOTEST_Medikament", med_typ_id=FIXTURE_MED_TYP_ID,
        op_menge_tp=20, tp_einheit="Amp", t_bezeichnung="AUTOTEST 1 Amp", t_kurz="AT1",
        t_ek=0.5, t_vk=1.2, min_menge=2, barsoi_pnr=999,
    )

    code, item = api.get("stamm", f"zentral-api.php?action=medikament/list")
    item = next(i for i in item if str(i["id"]) == str(item_id))
    assert item["op_menge_tp"] == 20
    assert item["tp_einheit"] == "Amp"
    assert item["t_bezeichnung"] == "AUTOTEST 1 Amp"
    # t_ek wird im Original (medikament.php, a_post_ins_detail) unbedingt aus
    # epreis/op_menge_tp neu berechnet, ein eingegebener Wert wird nie
    # gespeichert (siehe medikament_berechne_preise() in zentral-api.php) -
    # hier also 0, da epreis in diesem Test nicht gesetzt ist (epreis=0).
    assert item["t_ek"] == 0
    assert item["t_vk"] == 1.2
    assert item["min_menge"] == 2
    assert item["barsoi_pnr"] == 999


def test_medikament_preis_wird_nach_ampreisv_berechnet_wenn_leer(api, scratch_stamm):
    # Regressionsfall: die AMPreisV/GOT-Preisstaffel-Berechnung (vk() in
    # stamm/medikament.php, a_post_ins_detail) ging beim Portieren auf das
    # generische CRUD-Framework komplett verloren - preis/t_vk blieben beim
    # Neuanlegen einfach auf 0 stehen. med_typ_id=FIXTURE_MED_TYP_ID
    # ("Abwehrlotion") ist ein normales Vetarzneimittel (zulassung enthaelt
    # kein "Mensch").
    item_id = scratch_stamm(
        "medikament", bezeichnung="AUTOTEST_AMPreisV", med_typ_id=FIXTURE_MED_TYP_ID,
        epreis=7.00, preis=0, op_menge_tp=10, t_vk=0, t_verpackung=0,
    )
    code, liste = api.get("stamm", "zentral-api.php?action=medikament/list")
    assert code == 200
    item = next(i for i in liste if str(i["id"]) == str(item_id))
    # GOT-Preisstaffel: ek=7.00 liegt im Bereich (4.22, 7.30] -> vk = ek*1.57
    assert item["preis"] == pytest.approx(7.00 * 1.57, abs=0.01)
    assert item["t_ek"] == pytest.approx(0.70, abs=0.01)  # epreis * (1/op_menge_tp)
    assert item["t_vk"] == pytest.approx(1.40, abs=0.01)  # epreis * (1/op_menge_tp) * 2


def test_medikament_preis_humanarzneimittel_verwendet_menschen_formel(api, scratch_stamm):
    # vs_med_typ.zulassung enthaelt "Mensch" -> vk($ek, $human=true, ...)
    # nutzt die Humanarzneimittel-Formel (ek*1.03 + 8.1) statt der
    # GOT-Preisstaffel.
    med_typ_id = scratch_stamm("med_typ", bezeichnung="AUTOTEST_HumanArt", zulassung="Mensch")
    item_id = scratch_stamm(
        "medikament", bezeichnung="AUTOTEST_HumanMed", med_typ_id=med_typ_id,
        epreis=7.00, preis=0, op_menge_tp=10, t_vk=0, t_verpackung=0,
    )
    code, liste = api.get("stamm", "zentral-api.php?action=medikament/list")
    item = next(i for i in liste if str(i["id"]) == str(item_id))
    assert item["preis"] == pytest.approx((7.00 * 1.03) + 8.1, abs=0.01)
    # t_vk haengt nicht von $human ab (dieselbe Formel in beiden Zweigen von
    # vk()), bleibt also unveraendert zur Vetarzneimittel-Berechnung.
    assert item["t_vk"] == pytest.approx(1.40, abs=0.01)


def test_impfung_preis_wird_nach_ampreisv_berechnet_wenn_leer(api, scratch_stamm):
    # Neuerung (kein Regressionsfall wie bei Medikamenten - stamm/impfung.php
    # hatte diese Berechnung in der Klassik nie): dieselbe AMPreisV/GOT-
    # Preisstaffel (medikament_vk() in zentral-api.php) wird jetzt auch bei
    # Impfungen angewendet, wenn preis auf 0 steht. Keine Humanarzneimittel-
    # Sonderformel (vs_impfung hat kein zulassung-Feld), immer die
    # Tierarznei-Formel.
    item_id = scratch_stamm("impfung", bezeichnung="AUTOTEST_ImpfAMP", epreis=7.00, preis=0)
    code, liste = api.get("stamm", "zentral-api.php?action=impfung/list")
    assert code == 200
    item = next(i for i in liste if str(i["id"]) == str(item_id))
    # GOT-Preisstaffel: ek=7.00 liegt im Bereich (4.22, 7.30] -> vk = ek*1.57
    assert item["preis"] == pytest.approx(7.00 * 1.57, abs=0.01)


def test_impfung_preis_bleibt_bei_manuell_gesetztem_wert(api, scratch_stamm):
    item_id = scratch_stamm("impfung", bezeichnung="AUTOTEST_ImpfManuell", epreis=7.00, preis=42.00)
    code, liste = api.get("stamm", "zentral-api.php?action=impfung/list")
    item = next(i for i in liste if str(i["id"]) == str(item_id))
    assert item["preis"] == 42.00


def test_impfung_preis_wird_bei_update_neu_berechnet(api, scratch_stamm):
    item_id = scratch_stamm("impfung", bezeichnung="AUTOTEST_ImpfUpdate", epreis=7.00, preis=99.99)
    code, data = api.put_json("stamm", f"zentral-api.php?action=impfung/update/{item_id}", {
        "bezeichnung": "AUTOTEST_ImpfUpdate", "epreis": 7.00, "preis": 0,
    })
    assert code == 200, data

    code, liste = api.get("stamm", "zentral-api.php?action=impfung/list")
    item = next(i for i in liste if str(i["id"]) == str(item_id))
    assert item["preis"] == pytest.approx(7.00 * 1.57, abs=0.01)  # neu berechnet (war 0)


def test_medikament_preis_bleibt_bei_manuell_gesetztem_wert(api, scratch_stamm):
    # preis != 0 -> wird wie im Original nicht ueberschrieben.
    item_id = scratch_stamm(
        "medikament", bezeichnung="AUTOTEST_ManuellerPreis", med_typ_id=FIXTURE_MED_TYP_ID,
        epreis=7.00, preis=42.00, op_menge_tp=10, t_vk=0, t_verpackung=0,
    )
    code, liste = api.get("stamm", "zentral-api.php?action=medikament/list")
    item = next(i for i in liste if str(i["id"]) == str(item_id))
    assert item["preis"] == 42.00


def test_medikament_t_vk_bleibt_bei_manuellem_wert_und_preis_wird_bei_update_neu_berechnet(api, scratch_stamm):
    item_id = scratch_stamm(
        "medikament", bezeichnung="AUTOTEST_UpdatePreis", med_typ_id=FIXTURE_MED_TYP_ID,
        epreis=7.00, preis=0, op_menge_tp=10, t_vk=0, t_verpackung=0,
    )
    code, data = api.put_json("stamm", f"zentral-api.php?action=medikament/update/{item_id}", {
        "bezeichnung": "AUTOTEST_UpdatePreis", "med_typ_id": FIXTURE_MED_TYP_ID,
        "epreis": 7.00, "preis": 0, "op_menge_tp": 10, "t_vk": 99.99, "t_verpackung": 0,
    })
    assert code == 200, data

    code, liste = api.get("stamm", "zentral-api.php?action=medikament/list")
    item = next(i for i in liste if str(i["id"]) == str(item_id))
    assert item["preis"] == pytest.approx(7.00 * 1.57, abs=0.01)  # neu berechnet (war 0)
    assert item["t_vk"] == 99.99  # manuell gesetzt, != 0 -> unveraendert uebernommen


def test_medikament_verfalldatum_date_feld_roundtrip(api, scratch_stamm):
    # Regressionsfall: 'verfalldatum' war das erste 'date'-Feld ueberhaupt in
    # einem zentral-api.php-Modul - loeste einen Fatal Error aus
    # (changedateformat() undefiniert, da zentral-api.php bs_form_objects.php
    # bisher nicht eingebunden hatte). Ohne den fix crasht schon die
    # allererste GET-Anfrage mit HTTP 500.
    item_id = scratch_stamm("medikament", bezeichnung="AUTOTEST_Verfalldatum", med_typ_id=FIXTURE_MED_TYP_ID, verfalldatum="2027-05-01")

    code, liste = api.get("stamm", "zentral-api.php?action=medikament/list")
    assert code == 200
    item = next(i for i in liste if str(i["id"]) == str(item_id))
    assert item["verfalldatum"] == "2027-05-01"


def test_medikament_delete_entfernt_verknuepfte_standardbehandlung_position(api, scratch_stamm):
    # Regressionsfall: das Original loescht beim Entfernen eines Medikaments
    # zugleich alle vs_stapos-Zeilen, die es referenzieren (a_del_detail,
    # typ='M' UND typ='A') - der generische zentral-api.php-Handler tat das
    # bisher nur fuer 'leistung', nicht fuer 'medikament' (verwaiste
    # Standardbehandlung-Positionen waeren zurueckgeblieben).
    medikament_id = scratch_stamm("medikament", bezeichnung="AUTOTEST_CascadeMed", med_typ_id=FIXTURE_MED_TYP_ID)

    code, standard = api.post_json("stamm", "standardbehandlung-api.php?action=standard/create", {"bezeichnung": "AUTOTEST_CascadeStandard"})
    assert code == 201, standard
    standard_id = standard["id"]

    code, pos = api.post_json("stamm", "standardbehandlung-api.php?action=stapos/create", {
        "standard_id": standard_id, "kategorie": "medikament", "item_id": medikament_id, "menge": 1,
    })
    assert code == 201, pos

    code, data = api.delete("stamm", f"zentral-api.php?action=medikament/delete/{medikament_id}")
    assert code == 200, data

    code, nach = api.get("stamm", f"standardbehandlung-api.php?action=standard/get/{standard_id}")
    assert nach["positionen"] == []

    api.delete("stamm", f"standardbehandlung-api.php?action=standard/delete/{standard_id}")


def test_medikament_delete_durch_zugang_blockiert_meldet_fehler_statt_falschem_erfolg(api, scratch_stamm):
    # Regressionsfall: die DELETE-Query wurde bisher nie auf Fehlschlag
    # geprueft - eine durch den echten DB-FK (vs_med_zugang.medikament_id,
    # ON DELETE RESTRICT) blockierte Loeschung wurde faelschlich als
    # "success: true" gemeldet, obwohl der Datensatz gar nicht geloescht
    # wurde.
    medikament_id = scratch_stamm("medikament", bezeichnung="AUTOTEST_ZugangBlockiert", med_typ_id=FIXTURE_MED_TYP_ID)

    code, zugang = api.post_json("tools", "lagerbestand-api.php?action=zugang/create", {
        "typ": "medikament", "item_id": medikament_id, "datum": "2026-01-01", "menge": 5,
    })
    assert code == 201, zugang

    code, data = api.delete("stamm", f"zentral-api.php?action=medikament/delete/{medikament_id}")
    assert code == 422, data

    code, liste = api.get("stamm", "zentral-api.php?action=medikament/list")
    assert any(str(i["id"]) == str(medikament_id) for i in liste), "Medikament haette NICHT geloescht werden duerfen"

    code, _ = api.delete("tools", f"lagerbestand-api.php?action=zugang/delete/{zugang['id']}&typ=medikament")
    assert code == 200


# Regressionsfälle fuer die Gruppe/Lieferant/Art-Luecke: klassisch haben
# Medikamente/Waren/Verbrauchsmaterial/Futter/Fremdleistungen/Impfungen alle
# einen Lieferanten (vs_lieferant-FK), und die "Medikamenten-Art" (vs_med_typ:
# Gruppe/Art/Lieferant/Wirkstoffe/Zulassung) war in der neuen UI komplett
# unerreichbar (nur ein rohes med_typ_id-Zahlenfeld). Siehe stamm-config.php.

def test_med_typ_modul_speichert_art_gruppe_und_lieferant(api, scratch_stamm):
    lieferant_id = scratch_stamm("lieferant", name="AUTOTEST_Lieferant")
    scratch_stamm("med_gruppe", bezeichnung="AUTOTEST_MedGruppe")

    item_id = scratch_stamm(
        "med_typ", bezeichnung="AUTOTEST_MedTyp", art="V", gruppe="AUTOTEST_MedGruppe",
        lieferant_id=lieferant_id, wirkstoffe="Testwirkstoff", zulassung="Hund, Katze",
    )

    code, liste = api.get("stamm", "zentral-api.php?action=med_typ/list")
    assert code == 200
    item = next(i for i in liste if str(i["id"]) == str(item_id))
    assert item["art"] == "V"
    assert item["gruppe"] == "AUTOTEST_MedGruppe"
    assert str(item["lieferant_id"]) == str(lieferant_id)
    assert item["wirkstoffe"] == "Testwirkstoff"


def test_medikament_med_typ_id_ist_jetzt_select_ref_und_pflicht(api, scratch_stamm):
    # Vorher: 'type' => 'int', kein 'required' - ein Medikament ohne
    # Medikamenten-Art liess sich anlegen, obwohl das Original diese Ebene
    # zwingend voraussetzt (siehe neuer_med_typ()/zeige_medikament()).
    code, data = api.post_json("stamm", "zentral-api.php?action=medikament/create", {
        "bezeichnung": "AUTOTEST_OhneArt",
    })
    assert code == 422, data

    item_id = scratch_stamm("medikament", bezeichnung="AUTOTEST_MitArt", med_typ_id=FIXTURE_MED_TYP_ID)
    code, liste = api.get("stamm", "zentral-api.php?action=medikament/list")
    item = next(i for i in liste if str(i["id"]) == str(item_id))
    assert item["med_typ_id"] == FIXTURE_MED_TYP_ID


@pytest.mark.parametrize("module,gruppe_modul", [
    ("waren", "waren_gruppe"),
    ("verbrauch", "verbrauchsmaterial_gruppe"),
    ("futter", "futter_gruppe"),
])
def test_gruppe_ist_jetzt_echter_select_ref_statt_freitext(api, scratch_stamm, module, gruppe_modul):
    gruppe_id = scratch_stamm(gruppe_modul, bezeichnung="AUTOTEST_Gruppe")
    lieferant_id = scratch_stamm("lieferant", name="AUTOTEST_Lieferant2")

    item_id = scratch_stamm(module, bezeichnung="AUTOTEST_Gruppenfeld", gruppe="AUTOTEST_Gruppe", lieferant_id=lieferant_id)

    code, liste = api.get("stamm", f"zentral-api.php?action={module}/list")
    assert code == 200
    item = next(i for i in liste if str(i["id"]) == str(item_id))
    assert item["gruppe"] == "AUTOTEST_Gruppe"
    assert str(item["lieferant_id"]) == str(lieferant_id)



def test_fremdleistung_gruppe_ist_festes_select_und_lieferant_vorhanden(api, scratch_stamm):
    lieferant_id = scratch_stamm("lieferant", name="AUTOTEST_Lieferant3")
    item_id = scratch_stamm("fremdleistung", bezeichnung="AUTOTEST_Fremdleistung", gruppe="Pathologie", lieferant_id=lieferant_id)

    code, liste = api.get("stamm", "zentral-api.php?action=fremdleistung/list")
    item = next(i for i in liste if str(i["id"]) == str(item_id))
    assert item["gruppe"] == "Pathologie"
    assert str(item["lieferant_id"]) == str(lieferant_id)


def test_impfung_lieferant_wird_gespeichert(api, scratch_stamm):
    lieferant_id = scratch_stamm("lieferant", name="AUTOTEST_Lieferant4")
    item_id = scratch_stamm("impfung", bezeichnung="AUTOTEST_Impfung", lieferant_id=lieferant_id)

    code, liste = api.get("stamm", "zentral-api.php?action=impfung/list")
    item = next(i for i in liste if str(i["id"]) == str(item_id))
    assert str(item["lieferant_id"]) == str(lieferant_id)


def test_lieferant_und_med_typ_sind_nicht_ueber_stamm_26_php_als_tab_erreichbar(api):
    # 'lieferant' und 'med_typ' existieren in stamm_modules() nur als
    # select_ref-Ziele (siehe stamm-config.php) - die eigentliche
    # Lieferantenverwaltung bleibt bei lieferant.php, und Gruppe/Art/
    # Lieferant der Medikamenten-Art werden direkt im 'medikament'-Formular
    # angezeigt (kein eigener Tab, siehe stamm.php-Kommentare bei
    # unset($modules[...])). Die eingebettete MODULES-Konstante ist die
    # verlaessliche Quelle dafuer, welche Module tatsaechlich als Tab
    # gerendert werden - ein reiner Text-Grep waere hier zu unpraezise (das
    # Wort "Präparat" taucht z.B. weiterhin als Feld-Label auf).
    code, html = api.get("stamm", "stamm.php")
    assert code == 200
    match = re.search(r"const MODULES = (\{.*?\});", html)
    assert match, "MODULES-Konstante nicht gefunden"
    modules = json.loads(match.group(1))
    assert "lieferant" not in modules
    assert "med_typ" not in modules
    assert "medikament" in modules


def test_medikament_virtuelle_felder_landen_nicht_in_vs_medikament(api, scratch_stamm):
    # Regressionsfall: 'art'/'gruppe'/'lieferant_id' im 'medikament'-Formular
    # sind als 'virtual_table' => 'med_typ' markiert (siehe stamm-config.php)
    # - sie duerfen beim Anlegen/Aendern eines Medikaments nicht in die
    # generische vs_medikament-SQL einfliessen (dort existieren diese Spalten
    # gar nicht), sondern werden ignoriert (das eigentliche Zurueckschreiben
    # auf vs_med_typ passiert im Frontend, siehe stamm.php).
    lieferant_id = scratch_stamm("lieferant", name="AUTOTEST_Lieferant5")
    item_id = scratch_stamm(
        "medikament", bezeichnung="AUTOTEST_VirtuelleFelder", med_typ_id=FIXTURE_MED_TYP_ID,
        art="V", gruppe="Sollte ignoriert werden", lieferant_id=lieferant_id,
    )

    code, liste = api.get("stamm", "zentral-api.php?action=medikament/list")
    assert code == 200
    item = next(i for i in liste if str(i["id"]) == str(item_id))
    # Die virtuellen Felder werden von der generischen medikament/list-Antwort
    # gar nicht erst zurueckgegeben (kein "art"/"gruppe" in den Feldern von
    # vs_medikament) - das reine Nichtabstuerzen ist hier der eigentliche Test.
    assert "art" not in item
    assert "gruppe" not in item


def test_medikament_referenzen_zaehlt_med_zugang_und_behposition(api, scratch_stamm):
    # Regressionstest fuer den neuen medikament/referenzen-Endpunkt (siehe
    # zentral-api.php) - im Zuge des Medikamente-Master-Detail-Umbaus
    # entstanden, weil die "Nicht zugeordnet"-Abgabeeinheiten wie Datenmuell
    # aussehen, aber auf der Produktiv-DB zehntausende echte Referenzen
    # hatten. Legt eine Abgabeeinheit mit einem echten vs_med_zugang an und
    # prueft, dass der Endpunkt das korrekt zaehlt.
    item_id = scratch_stamm("medikament", bezeichnung="AUTOTEST_Referenzen", med_typ_id=FIXTURE_MED_TYP_ID)

    code, data = api.post_json("tools", "lagerbestand-api.php?action=zugang/create", {
        "typ": "medikament", "item_id": item_id, "datum": "2026-07-22",
        "menge": 3, "lieferant": "", "memo": "AUTOTEST",
    })
    assert code == 201, data
    zugang_id = data["id"]

    try:
        code, referenzen = api.post_json("stamm", "zentral-api.php?action=medikament/referenzen", {"ids": [item_id]})
        assert code == 200, referenzen
        eintrag = referenzen[str(item_id)]
        assert eintrag["vs_med_zugang"] == 1
        assert eintrag["vs_behposition"] == 0
        assert eintrag["vs_stapos"] == 0
        # letzte_verwendung wird aus dem Zugangsdatum abgeleitet (kommt
        # lokalisiert als DD.MM.YYYY zurueck, siehe Kommentar im Endpunkt).
        assert eintrag["letzte_verwendung"] == "22.07.2026"
        # Keine vs_behposition-Referenz -> keine Beispiel-Behandlung.
        assert eintrag["beispiele"] == []
    finally:
        api.delete("tools", f"lagerbestand-api.php?action=zugang/delete/{zugang_id}&typ=medikament")


def test_medikament_referenzen_ohne_referenzen_liefert_nullen(api, scratch_stamm):
    item_id = scratch_stamm("medikament", bezeichnung="AUTOTEST_KeineReferenzen", med_typ_id=FIXTURE_MED_TYP_ID)
    code, referenzen = api.post_json("stamm", "zentral-api.php?action=medikament/referenzen", {"ids": [item_id]})
    assert code == 200, referenzen
    eintrag = referenzen[str(item_id)]
    assert eintrag == {
        "vs_behposition": 0, "vs_med_zugang": 0, "vs_stapos": 0,
        "letzte_verwendung": None, "beispiele": [],
    }


def test_medikament_referenzen_kombiniert_behandlung_und_zugang_chronologisch(
    api, scratch_stamm, scratch_besitzer, scratch_patient, scratch_behandlung,
):
    # Regressionstest fuer einen echten Bug beim Bauen des Endpunkts: die
    # erste Fassung kombinierte "letzte_verwendung" aus Behandlung/Zugang
    # per PHP max() auf den bereits zu "DD.MM.YYYY"-Text formatierten Werten -
    # das ist KEIN chronologischer Vergleich (z.B. waere "29.02.2016"
    # faelschlich "groesser" als "07.06.2027" gewesen, weil "2" > "0" als
    # erstes Zeichen). Der Fix kombiniert per SQL MAX() auf dem echten
    # date-Typ. Dieser Test legt eine Behandlungsposition mit einem frueheren
    # Datum UND einen Zugang mit einem chronologisch spaeteren, aber
    # "kleiner" aussehenden Datum an und prueft, dass trotzdem das
    # tatsaechlich spaetere Zugangsdatum gewinnt. Prueft nebenbei auch die
    # Beispiel-Liste (Patient/Behandlung fuer die Stichprobe).
    med_typ_id = scratch_stamm("med_typ", bezeichnung="AUTOTEST_ReferenzenPraeparat")
    item_id = scratch_stamm("medikament", bezeichnung="AUTOTEST_ReferenzenMed", med_typ_id=med_typ_id)

    besitzer_id = scratch_besitzer()
    patient_id = scratch_patient(besitzer_id)
    behandlung_id = scratch_behandlung(patient_id, datum="2016-02-29")

    code, treffer = api.get(
        "kartei", "karteikarte-api.php?action=behposition/all-search&text=AAUTOTEST_ReferenzenMed"
    )
    assert code == 200, treffer
    assert treffer["typ"] == "A"
    assert any(str(i["id"]) == str(item_id) for i in treffer["items"])

    code, data = api.post_json("kartei", "karteikarte-api.php?action=behposition/all-confirm", {
        "behandlung_id": behandlung_id, "patient_id": patient_id,
        "typ": "A", "tp": False, "menge": 1, "item_id": item_id, "faktor": 1,
    })
    assert code == 200, data

    code, zugang = api.post_json("tools", "lagerbestand-api.php?action=zugang/create", {
        "typ": "medikament", "item_id": item_id, "datum": "2027-06-07",
        "menge": 1, "lieferant": "", "memo": "AUTOTEST",
    })
    assert code == 201, zugang
    zugang_id = zugang["id"]

    try:
        code, referenzen = api.post_json("stamm", "zentral-api.php?action=medikament/referenzen", {"ids": [item_id]})
        assert code == 200, referenzen
        eintrag = referenzen[str(item_id)]
        assert eintrag["vs_behposition"] == 1
        assert eintrag["vs_med_zugang"] == 1
        assert eintrag["letzte_verwendung"] == "07.06.2027"
        assert len(eintrag["beispiele"]) == 1
        beispiel = eintrag["beispiele"][0]
        assert str(beispiel["patient_id"]) == str(patient_id)
        assert str(beispiel["behandlung_id"]) == str(behandlung_id)
        assert beispiel["datum"] == "29.02.2016"
    finally:
        api.delete("tools", f"lagerbestand-api.php?action=zugang/delete/{zugang_id}&typ=medikament")


@pytest.mark.parametrize("art,typ,tp", [
    ({"humanarzneimittel": "1"}, "M", False),
    ({"zulassung": "Mensch"}, "A", True),
])
def test_umwidmung_pro_position_ohne_lagerzugang(
    api, scratch_stamm, scratch_besitzer, scratch_patient, scratch_behandlung, art, typ, tp
):
    mid = scratch_stamm("med_typ", bezeichnung="AUTOTEST_Umwidmung",
                        apothekenliste_text="Interne Vorlage", **art)
    med = scratch_stamm("medikament", bezeichnung="AUTOTEST_UmwidmungOP",
                        t_bezeichnung="AUTOTEST_UmwidmungTeil", med_typ_id=mid,
                        verfuegbar="1", preis=10, t_vk=2)
    pat = scratch_patient(scratch_besitzer())
    beh = scratch_behandlung(pat)
    base = "karteikarte-api.php?action=behposition/"
    text = "aAUTOTEST_UmwidmungTeil" if tp else "MAUTOTEST_UmwidmungOP"
    code, result = api.get("kartei", base + "all-search&text=" + text)
    assert code == 200, result
    assert next(r for r in result["items"] if int(r["id"]) == int(med))["humanarzneimittel"]
    code, preview = api.get("kartei", base + f"all-preview&typ={typ}&id={med}&tp={int(tp)}")
    assert code == 200 and preview["apothekenliste_text"] == "Interne Vorlage", preview
    payload = dict(behandlung_id=beh, patient_id=pat, typ=typ, tp=tp, menge=1, item_id=med)
    doc = dict(indikation="Test", begruendung="Testfall", grundlage="Testgrundlage",
               pruefdatum="2026-01-01", rechnung_text="Rechnung", beleg_text="Beleg")
    for invalid in [None, dict(doc, pruefdatum="2026-02-31"),
                    dict(doc, gewicht=-1), dict(doc, beleg_text="x"*1001)]:
        code, result = api.post_json("kartei", base+"all-confirm", dict(payload, umwidmung=invalid))
        assert code == 422, result
    code, result = api.get("kartei", base + f"list&behandlung_id={beh}")
    assert code == 200 and result["items"] == [], result
    # Die Dokumentation wird auch mit leeren optionalen Feldern gespeichert.
    code, result = api.post_json("kartei", base + "all-confirm", dict(payload, umwidmung={}))
    assert code == 200, result
    code, result = api.get("kartei", base + f"list&behandlung_id={beh}")
    assert code == 200 and len(result["items"]) == 1, result
    optional = result["items"][0]
    assert not optional["umwidmung"]["begruendung"]
    code, result = api.delete("kartei", base + f"delete/{optional['id']}")
    assert code == 200, result
    # Zwei Buchungen ohne Zugang, auch bei bereits negativem Bestand.
    for grund in ["erster Fall", "zweiter Fall"]:
        code, result = api.post_json("kartei", base+"all-confirm",
                                     dict(payload, umwidmung=dict(doc, begruendung=grund)))
        assert code == 200, result
    code, result = api.get("kartei", base+f"list&behandlung_id={beh}")
    assert code == 200, result
    pos = result["items"]
    assert [p["umwidmung"]["begruendung"] for p in pos] == ["erster Fall", "zweiter Fall"]
    for p in pos:
        assert p["umwidmung"]["behposition_id"] == int(p["id"])
        assert p["umwidmung"]["rechnung_text"] == "Rechnung"
        assert p["umwidmung"]["beleg_text"] == "Beleg"
        assert "Rechnung" not in (p.get("rechbezeichnung") or "")
    code, result = api.post_json("kartei", f"karteikarte-api.php?action=behandlung/copy/{beh}", {})
    assert code == 422 and "Humanarzneimittel" in result["error"], result
    # Über den Positionseditor darf die Dokumentation nicht umgangen werden.
    pid = pos[1]["id"]
    code, item = api.get("kartei", base + f"get/{pid}")
    assert code == 200, item
    code, result = api.put_json("kartei", base + f"update/{pid}", dict(item, typ="L"))
    assert code == 422 and "dokumentierten Position" in result["error"], result
    code, result = api.delete("kartei", base+f"delete/{pos[0]['id']}")
    assert code == 200, result
    _, result = api.get("kartei", base+f"list&behandlung_id={beh}")
    assert [p["umwidmung"]["begruendung"] for p in result["items"]] == ["zweiter Fall"]


def test_umwidmung_ausgaben_und_storno(
    api, scratch_stamm, scratch_besitzer, scratch_patient, scratch_behandlung, scratch_rechnung
):
    from conftest import BASE_URL
    import shutil
    import subprocess

    mid = scratch_stamm("med_typ", bezeichnung="AUTOTEST_Druck", humanarzneimittel="1")
    med = scratch_stamm("medikament", bezeichnung="AUTOTEST_Druckmittel", med_typ_id=mid,
                        verfuegbar="1", preis=10)
    bes = scratch_besitzer()
    pat = scratch_patient(bes)
    beh = scratch_behandlung(pat)
    base = "karteikarte-api.php?action=behposition/"
    doc = dict(indikation="internIndikation", begruendung="internGrund", grundlage="Testgrundlage",
               pruefdatum="2026-01-01", rechnung_text="NurRechnung", beleg_text="NurBeleg <Test>")
    code, data = api.post_json("kartei", base+"all-confirm",
                              dict(behandlung_id=beh, patient_id=pat, typ="A", item_id=med, umwidmung=doc))
    assert code == 200, data
    _, data = api.get("kartei", base+f"list&behandlung_id={beh}")
    pid = data["items"][0]["id"]
    code, html = api.get("kartei", base+f"rezeptzusatz/{pid}")
    assert code == 200 and "NurBeleg &lt;Test&gt;" in html
    assert "internGrund" not in html and "NurRechnung" not in html
    pdf = api.session.get(f"{BASE_URL}/kartei/beh_quittung.php?behandlung_id={beh}&nur_anzeige=1").content
    assert pdf.startswith(b"%PDF"), pdf[:200]
    if shutil.which("pdftotext"):
        text = subprocess.check_output(["pdftotext", "-", "-"], input=pdf).decode()
        assert "NurRechnung" in text and "NurBeleg" not in text and "internGrund" not in text
    rid = scratch_rechnung(bes)
    code, data = api.post_json("rechnung", f"rechnung-api.php?action=position/add/{beh}&rechnung_id={rid}", {})
    assert code == 200, data
    assert api.delete("kartei", base+f"delete/{pid}")[0] == 422
    for script in ["rech_ausdruck.php", "rech_ausdruck_ai.php", "rech_ausdruck_aag.php"]:
        pdf = api.session.get(f"{BASE_URL}/rechnung/{script}?rechnung_id={rid}").content
        assert pdf.startswith(b"%PDF"), pdf[:200]
        if shutil.which("pdftotext"):
            text = subprocess.check_output(["pdftotext", "-", "-"], input=pdf).decode()
            assert "NurRechnung" in text and "NurBeleg" not in text and "internGrund" not in text
    code, data = api.post_json("rechnung", f"rechnung-api.php?action=rechnung/storno/{rid}", {})
    assert code == 200, data
    _, data = api.get("kartei", base+f"list&behandlung_id={beh}")
    assert data["items"][0]["umwidmung"]["begruendung"] == "internGrund"
    # Ohne offenen Betrag liefert dasselbe Skript eine Quittung.
    _, item = api.get("kartei", base+f"get/{pid}")
    item.update(einzelpreis=0, brutto=0)
    code, data = api.put_json("kartei", base+f"update/{pid}", item)
    assert code == 200, data
    pdf = api.session.get(f"{BASE_URL}/kartei/beh_quittung.php?behandlung_id={beh}&nur_anzeige=1").content
    assert pdf.startswith(b"%PDF"), pdf[:200]
    if shutil.which("pdftotext"):
        text = subprocess.check_output(["pdftotext", "-", "-"], input=pdf).decode()
        assert "NurBeleg" in text and "NurRechnung" not in text and "internGrund" not in text


def test_umwidmung_standard_nicht_ohne_pruefung(api, scratch_stamm, scratch_besitzer,
                                               scratch_patient, scratch_behandlung):
    mid = scratch_stamm("med_typ", bezeichnung="AUTOTEST_UwStandard", humanarzneimittel="1")
    med = scratch_stamm("medikament", bezeichnung="AUTOTEST_UwStandard", med_typ_id=mid, verfuegbar="1")
    pat = scratch_patient(scratch_besitzer())
    beh = scratch_behandlung(pat)
    base = "standardbehandlung-api.php?action="
    code, standard = api.post_json("stamm", base+"standard/create", {"bezeichnung": "AUTOTEST_UwPaket"})
    assert code == 201, standard
    sid = standard["id"]
    try:
        code, pos = api.post_json("stamm", base+"stapos/create", {
            "standard_id": sid, "kategorie": "medikament", "item_id": med, "menge": 1})
        assert code == 201, pos
        code, result = api.post_json("kartei", "karteikarte-api.php?action=behposition/all-confirm",
                                     dict(behandlung_id=beh, patient_id=pat, typ="S", item_id=sid))
        assert code == 422 and "Humanarzneimittel" in result["error"], result
        _, data = api.get("kartei", f"karteikarte-api.php?action=behposition/list&behandlung_id={beh}")
        assert not data["items"]
    finally:
        if "id" in pos:
            api.delete("stamm", base+f"stapos/delete/{pos['id']}")
        api.delete("stamm", base+f"standard/delete/{sid}")


def test_umwidmung_stammdaten_messdatum_und_entfernung(
    api, api_umsatz, scratch_stamm, scratch_besitzer, scratch_patient, scratch_behandlung
):
    from datetime import date
    from test_impferinnerung import PG_HOST, PG_PORT, PG_DB, PG_USER, PG_PASSWORD
    from conftest import SYSADMIN_USER
    import psycopg2

    typ = scratch_stamm("med_typ", bezeichnung="AUTOTEST_SnapshotTyp", humanarzneimittel="1",
                        wirkstoffe="Originalwirkstoff")
    med = scratch_stamm("medikament", bezeichnung="AUTOTEST_Original", med_typ_id=typ,
                        verfuegbar="1", preis=1)
    patient = scratch_patient(scratch_besitzer())
    messung = scratch_behandlung(patient, datum="2026-01-03", pat_gewicht=7, tierarzt="vs")
    ohne_messung = scratch_behandlung(patient, datum="2026-01-05", pat_gewicht=0)
    kopie = scratch_behandlung(patient, datum="2026-01-06", pat_gewicht=7, text="Fall --Kopie!")
    base = "karteikarte-api.php?action=behposition/"
    positionen = []
    for fall, eingabe, erwartet in [(ohne_messung, 7, None), (kopie, 7, None),
                                    (messung, 8, None), (messung, 7, "2026-01-03")]:
        code, result = api.post_json("kartei", base + "all-confirm", dict(
            behandlung_id=fall, patient_id=patient, typ="M", item_id=med, menge=1, umwidmung={"gewicht": eingabe}))
        assert code == 200, result
        _, result = api.get("kartei", base + f"list&behandlung_id={fall}")
        position = result["items"][-1]
        assert position["umwidmung"]["gewicht_datum"] == erwartet
        positionen.append(position["id"])

    conn = psycopg2.connect(host=PG_HOST, port=PG_PORT, dbname=PG_DB, user=PG_USER, password=PG_PASSWORD)
    conn.autocommit = True
    try:
        with conn.cursor() as cur:
            cur.execute("UPDATE vs_medikament SET bezeichnung='Geändert' WHERE medikament_id=%s", (med,))
            cur.execute("UPDATE vs_med_typ SET wirkstoffe='Geändert' WHERE med_typ_id=%s", (typ,))
            _, result = api.get("kartei", base + f"list&behandlung_id={messung}")
            doc = result["items"][-1]["umwidmung"]
            assert (doc["medikament"], doc["wirkstoff"], doc["tierarzt"]) == ("AUTOTEST_Original", "Originalwirkstoff", "vs")
            cur.execute("SELECT clock_timestamp()")
            beginn, = cur.fetchone()
            pid = positionen[-1]
            code, result = api_umsatz.delete("kartei", base + f"delete/{pid}")
            assert code == 200, result
            _, result = api.get("kartei", base + f"list&behandlung_id={messung}")
            assert all(p["id"] != pid for p in result["items"])
            cur.execute("""SELECT behposition_id, medikament, wirkstoff, gewicht_datum, u.db_user,
                                  entfernt_am BETWEEN %s AND clock_timestamp()
                           FROM vs_umwidmung d JOIN vs_user u ON u.user_id=d.entfernt_von
                           WHERE entfernte_position_id=%s""", (beginn, pid))
            assert cur.fetchone() == (None, "AUTOTEST_Original", "Originalwirkstoff", date(2026, 1, 3), SYSADMIN_USER, True)
    finally:
        with conn.cursor() as cur:
            cur.execute("DELETE FROM vs_umwidmung WHERE patient_id=%s AND medikament_id=%s", (patient, med))
        conn.close()
