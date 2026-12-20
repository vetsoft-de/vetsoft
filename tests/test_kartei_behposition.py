"""
Regressionstests fuer vs/kartei/karteikarte-api.php (Modul
"behposition", manueller Eintragspfad).

Deckt den am 2026-07-23 auf Nutzerwunsch ("ganz wichtig") behobenen
GOT-Faktor-Fix ab: der manuelle Eintragspfad ignorierte den Faktor bisher
komplett (fest auf 0 in der DB, "1.0" in der Preisberechnung, unabhaengig
von der Eingabe) - jetzt wird er gespeichert, in der Liste zurueckgegeben
und tatsaechlich in Netto/Brutto eingerechnet (nur bei typ='L', siehe
berechne_position() in position_functions.php).

netto/brutto/betragmwst sind reine Anzeige-Werte und werden nur von
behposition/list mitgeliefert (nicht von behposition/get - siehe Kommentar
dort), deshalb hier ueber die Liste geprueft.
"""


def _netto_aus_liste(api, behandlung_id, pos_id):
    code, liste = api.get("kartei", f"karteikarte-api.php?action=behposition/list&behandlung_id={behandlung_id}")
    assert code == 200, liste
    eintrag = next(p for p in liste["items"] if p["id"] == pos_id)
    return eintrag


def test_bestandswarnung_bei_nullbestand_erlaubt_eingabe(api, scratch_besitzer, scratch_patient, scratch_behandlung):
    code, med = api.post_json("stamm", "zentral-api.php?action=medikament/create", {
        "bezeichnung": "AUTOTEST_LagerWarnung", "med_typ_id": 1524, "verfuegbar": "1",
    })
    assert code == 201, med
    med_id = med["id"]
    besitzer_id = scratch_besitzer()
    patient_id = scratch_patient(besitzer_id)
    behandlung_id = scratch_behandlung(patient_id)
    code, result = api.get("kartei", f"karteikarte-api.php?action=behposition/all-search&text=MAUTOTEST_LagerWarnung")
    assert code == 200, result
    assert any(item["bezeichnung"] == "AUTOTEST_LagerWarnung" and item["lagerhinweis"] for item in result["items"]), result

    code, preview = api.get("kartei", f"karteikarte-api.php?action=behposition/all-preview&typ=M&tp=0&id={med_id}&menge=1")
    assert code == 200, preview
    assert preview["lagerhinweis"]
    assert preview["lager_link"] == f"../tools/lagerbestand.php?typ=medikament&item_id={med_id}"

    code, data = api.post_json("kartei", "karteikarte-api.php?action=behposition/all-confirm", {
        "behandlung_id": behandlung_id, "patient_id": patient_id,
        "typ": "M", "tp": False, "menge": 1, "item_id": med_id,
    })
    assert code == 200, data
    assert data["warnung"]
    assert data["lager_links"] == [preview["lager_link"]]
    api.delete("stamm", f"zentral-api.php?action=medikament/delete/{med_id}")


def test_verfuegbarkeitsflag_blockiert_eingabe_nicht(api, scratch_besitzer, scratch_patient, scratch_behandlung):
    code, med = api.post_json("stamm", "zentral-api.php?action=medikament/create", {
        "bezeichnung": "AUTOTEST_NichtVerfuegbar",
        "med_typ_id": 1524,
        "verfuegbar": "0",
    })
    assert code == 201, med
    med_id = med["id"]
    try:
        code, treffer = api.get(
            "kartei",
            "karteikarte-api.php?action=behposition/all-search&text=MAUTOTEST_NichtVerfuegbar",
        )
        assert code == 200, treffer
        assert str(med_id) in [str(item["id"]) for item in treffer["items"]]

        besitzer_id = scratch_besitzer()
        patient_id = scratch_patient(besitzer_id)
        behandlung_id = scratch_behandlung(patient_id)

        code, preview = api.get(
            "kartei",
            f"karteikarte-api.php?action=behposition/all-preview&typ=M&tp=0&id={med_id}&menge=1",
        )
        assert code == 200

        code, data = api.post_json("kartei", "karteikarte-api.php?action=behposition/all-confirm", {
            "behandlung_id": behandlung_id,
            "patient_id": patient_id,
            "typ": "M",
            "tp": False,
            "menge": 1,
            "item_id": med_id,
        })
        assert code == 200, data
    finally:
        api.delete("stamm", f"zentral-api.php?action=medikament/delete/{med_id}")


def test_faktor_wird_gespeichert_und_in_preis_eingerechnet(api, scratch_besitzer, scratch_patient, scratch_behandlung):
    besitzer_id = scratch_besitzer()
    patient_id = scratch_patient(besitzer_id)
    behandlung_id = scratch_behandlung(patient_id)

    code, data = api.post_json("kartei", "karteikarte-api.php?action=behposition/create", {
        "behandlung_id": behandlung_id, "patient_id": patient_id,
        "typ": "L", "bezeichnung": "AUTOTEST_Leistung", "menge": 1,
        "einzelpreis": 10, "mwst": 19, "epreis": 0, "faktor": 2,
    })
    assert code == 201, data
    pos_id = data["id"]

    code, item = api.get("kartei", f"karteikarte-api.php?action=behposition/get/{pos_id}")
    assert code == 200, item
    assert item["faktor"] == 2

    # 10€ Einzelpreis * Faktor 2 * Menge 1 = 20€ netto.
    eintrag = _netto_aus_liste(api, behandlung_id, pos_id)
    assert eintrag["faktor"] == 2
    assert round(eintrag["netto"], 2) == 20.0


def test_faktor_wird_bei_nicht_leistung_ignoriert(api, scratch_besitzer, scratch_patient, scratch_behandlung):
    besitzer_id = scratch_besitzer()
    patient_id = scratch_patient(besitzer_id)
    behandlung_id = scratch_behandlung(patient_id)

    code, data = api.post_json("kartei", "karteikarte-api.php?action=behposition/create", {
        "behandlung_id": behandlung_id, "patient_id": patient_id,
        "typ": "W", "bezeichnung": "AUTOTEST_Ware", "menge": 1,
        "einzelpreis": 10, "mwst": 19, "epreis": 0, "faktor": 3,
    })
    assert code == 201, data
    # berechne_position() ignoriert den Faktor fuer alles ausser 'L'.
    eintrag = _netto_aus_liste(api, behandlung_id, data["id"])
    assert round(eintrag["netto"], 2) == 10.0


def test_faktor_ausserhalb_1_bis_3_wird_auf_1_zurueckgesetzt(api, scratch_besitzer, scratch_patient, scratch_behandlung):
    besitzer_id = scratch_besitzer()
    patient_id = scratch_patient(besitzer_id)
    behandlung_id = scratch_behandlung(patient_id)

    code, data = api.post_json("kartei", "karteikarte-api.php?action=behposition/create", {
        "behandlung_id": behandlung_id, "patient_id": patient_id,
        "typ": "L", "bezeichnung": "AUTOTEST_UngueltigerFaktor", "menge": 1,
        "einzelpreis": 10, "mwst": 19, "epreis": 0, "faktor": 5,
    })
    assert code == 201, data
    code, item = api.get("kartei", f"karteikarte-api.php?action=behposition/get/{data['id']}")
    assert item["faktor"] == 1
    eintrag = _netto_aus_liste(api, behandlung_id, data["id"])
    assert round(eintrag["netto"], 2) == 10.0


def test_faktor_kann_per_update_geaendert_werden(api, scratch_besitzer, scratch_patient, scratch_behandlung):
    besitzer_id = scratch_besitzer()
    patient_id = scratch_patient(besitzer_id)
    behandlung_id = scratch_behandlung(patient_id)

    code, data = api.post_json("kartei", "karteikarte-api.php?action=behposition/create", {
        "behandlung_id": behandlung_id, "patient_id": patient_id,
        "typ": "L", "bezeichnung": "AUTOTEST_UpdateFaktor", "menge": 1,
        "einzelpreis": 10, "mwst": 19, "epreis": 0, "faktor": 1,
    })
    pos_id = data["id"]

    code, item = api.get("kartei", f"karteikarte-api.php?action=behposition/get/{pos_id}")
    item["faktor"] = 3
    code, data = api.put_json("kartei", f"karteikarte-api.php?action=behposition/update/{pos_id}", item)
    assert code == 200, data

    code, item2 = api.get("kartei", f"karteikarte-api.php?action=behposition/get/{pos_id}")
    assert item2["faktor"] == 3
    eintrag = _netto_aus_liste(api, behandlung_id, pos_id)
    assert round(eintrag["netto"], 2) == 30.0


def test_faktor_aenderung_bei_bestehendem_faktor_kumuliert_nicht(api, scratch_besitzer, scratch_patient, scratch_behandlung):
    # Regressionsfall (Nutzer-Hinweis 2026-08-06, ueber eine Kundin: "Wenn
    # ich den Leistungsfaktor aendere an einer Leistung, die schon
    # eingegeben ist, aendert das Programm den Preis nicht mit"):
    # berechne_position() ueberschreibt einzelpreis mit einzelpreis*faktor -
    # gespeichert (und vom Bearbeiten-Formular wieder geladen) ist also
    # immer schon der MIT dem alten Faktor verrechnete Preis. Ohne Fix
    # kumuliert eine erneute Aenderung: 10€ Basis * Faktor 2 = 20€
    # gespeichert; Faktor 2->3 ergaebe dann 20*3=60€ statt korrekt 30€.
    # Besonders beim Zuruecksetzen auf den Standardfaktor 1.0 blieb der
    # Preis dadurch unveraendert stehen (60*1.0=60), was sich fuer
    # Nutzer:innen wie "Faktor-Aenderung wirkt sich nicht aus" darstellte -
    # test_faktor_kann_per_update_geaendert_werden oben startet bei
    # faktor=1 und deckt genau diesen Fall deshalb nicht ab (1 als alter
    # Faktor macht keinen Unterschied).
    besitzer_id = scratch_besitzer()
    patient_id = scratch_patient(besitzer_id)
    behandlung_id = scratch_behandlung(patient_id)

    code, data = api.post_json("kartei", "karteikarte-api.php?action=behposition/create", {
        "behandlung_id": behandlung_id, "patient_id": patient_id,
        "typ": "L", "bezeichnung": "AUTOTEST_FaktorKumulation", "menge": 1,
        "einzelpreis": 10, "mwst": 19, "epreis": 0, "faktor": 2,
    })
    assert code == 201, data
    pos_id = data["id"]

    code, item = api.get("kartei", f"karteikarte-api.php?action=behposition/get/{pos_id}")
    assert code == 200, item
    assert item["einzelpreis"] == 20  # 10 Basis * Faktor 2, wie gespeichert

    # Formular laedt den gespeicherten (schon faktorierten) Preis
    # unveraendert - nur der Faktor wird geaendert, wie beim tatsaechlichen
    # Bearbeiten einer bestehenden Position ueblich.
    item["faktor"] = 3
    code, data = api.put_json("kartei", f"karteikarte-api.php?action=behposition/update/{pos_id}", item)
    assert code == 200, data

    code, item2 = api.get("kartei", f"karteikarte-api.php?action=behposition/get/{pos_id}")
    assert code == 200, item2
    assert item2["einzelpreis"] == 30  # 10 Basis * Faktor 3, NICHT 20*3=60

    # Zuruecksetzen auf den Standardfaktor 1.0 - der eigentlich gemeldete
    # Fall: ohne Fix bliebe einzelpreis bei 30 stehen (30*1.0=30 sieht wie
    # "keine Aenderung" aus, obwohl korrekt 10 haette herauskommen muessen).
    item2["faktor"] = 1
    code, data = api.put_json("kartei", f"karteikarte-api.php?action=behposition/update/{pos_id}", item2)
    assert code == 200, data

    code, item3 = api.get("kartei", f"karteikarte-api.php?action=behposition/get/{pos_id}")
    assert code == 200, item3
    assert item3["einzelpreis"] == 10  # zurueck auf den Basispreis

    eintrag = _netto_aus_liste(api, behandlung_id, pos_id)
    assert round(eintrag["netto"], 2) == 10.0


def test_all_search_ist_case_sensitiv(api):
    # Nutzer-Hinweis (2026-08-06): analog zur Kartei-Suche (kartei-
    # api.php) auch die Schnellerfassungs-Suche (behposition/all-search) auf
    # case-sensitiv umgestellt (ILIKE -> LIKE). "Injektion" (GOT-Katalog,
    # demo-data.sql) ist durchgaengig grossgeschrieben.
    code, data = api.get("kartei", "karteikarte-api.php?action=behposition/all-search&text=lInjektion")
    assert code == 200, data
    assert any("Injektion" in i["bezeichnung"] for i in data["items"])

    # Kleingeschrieben darf NICHT dieselben Treffer liefern (waere vorher
    # ueber ILIKE der Fall gewesen).
    code, data_klein = api.get("kartei", "karteikarte-api.php?action=behposition/all-search&text=linjektion")
    assert code == 200, data_klein
    grosse_treffer_ids = {i["id"] for i in data["items"]}
    kleine_treffer_ids = {i["id"] for i in data_klein["items"]}
    assert grosse_treffer_ids.isdisjoint(kleine_treffer_ids)


def test_all_search_zweites_suchwort_grenzt_ein(api):
    # Nutzer-Hinweis (2026-08-06): "die GOT hat z.B. über 50 Injektionen" -
    # das LIMIT 30 schnitt eine breite Suche wie "Injektion" bisher ohne
    # Moeglichkeit zum Verfeinern still ab. Mehrere durch Leerzeichen
    # getrennte Suchworte werden jetzt UND-verknuepft.
    code, breit = api.get("kartei", "karteikarte-api.php?action=behposition/all-search&text=lInjektion")
    assert code == 200, breit
    assert len(breit["items"]) == 30  # LIMIT greift bei der breiten Suche weiterhin

    code, eng = api.get("kartei", "karteikarte-api.php?action=behposition/all-search&text=lInjektion Rind")
    assert code == 200, eng
    assert 0 < len(eng["items"]) < len(breit["items"])
    assert all("Injektion" in i["bezeichnung"] and "Rind" in i["bezeichnung"] for i in eng["items"])


def test_lookups_typ_enthaelt_medikament_impfung_und_abgabe(api):
    # Regressionsfall: die Art-Auswahl beim Bearbeiten einer bestehenden
    # Position bot bisher nur L/F/R/V/W an (aus behposition_typ_options(),
    # 1:1 aus position_functions.php::neue_behposition() fuer NEUE
    # Positionen) - eine bestehende Position vom Typ Medikament/Medikament
    # (Abgabe)/Impfung (die z.B. ueber den klassischen Katalog-Dialog oder
    # den Lagerbestand entstanden ist) zeigte beim Bearbeiten in der Art
    # keinen passenden Eintrag mehr an. Siehe zeige_behposition() in
    # position_functions.php: die dortige (immer deaktivierte) Listbox
    # kennt alle 8 Werte (L,A,M,I,F,R,V,W).
    code, data = api.get("kartei", "karteikarte-api.php?action=lookups")
    assert code == 200, data
    werte = {o["value"]: o["label"] for o in data["typ"]}
    assert werte["M"] == "Medikament"
    assert werte["A"] == "Medikament (Abgabe)"
    assert werte["I"] == "Impfung"
    assert set(werte.keys()) == {"L", "A", "M", "I", "F", "R", "V", "W"}

    # Beim manuellen NEU-Anlegen bleiben M/A/I bewusst aussen vor (entstehen
    # im Original nur ueber den Katalog-Dialog, siehe Kopfkommentar in
    # karteikarte-config.php).
    neu_werte = {o["value"] for o in data["typ_neu"]}
    assert neu_werte == {"L", "F", "R", "V", "W"}


def test_faktor_bleibt_bei_medikament_position_durch_update_unveraendert(api, scratch_besitzer, scratch_patient, scratch_behandlung):
    # Regressionsfall: behposition/update klemmte 'faktor' bisher unbedingt
    # auf den Bereich [1,3] (Grenzen fuer den echten GOT-Faktor bei
    # typ='L'). Bei typ='M'/'A'/'I' steht in 'faktor' aber die
    # zweckentfremdete medikament_id/impfung_id ("wegen Bilanzierung", siehe
    # insert_medikament()/insert_impfung() in position_functions.php) - die
    # ist immer > 3 und wurde bei JEDER Bearbeitung einer bestehenden
    # Medikament-/Impfung-Position (z.B. nur die Bezeichnung korrigieren)
    # stillschweigend auf 1.0 zurueckgesetzt, was die Bilanz-
    # Rueckverfolgbarkeit dieser Position dauerhaft zerstoerte (siehe
    # tools/med_bilanz.php: "select ... where p.faktor=$medikament_id").
    #
    # Eine typ='M'-Position mit einer echten medikament_id in 'faktor' laesst
    # sich nur ueber den Schnellerfassungs-Pfad (all-search/all-confirm)
    # erzeugen, der intern insert_medikament() aufruft - behposition/create
    # selbst setzt bei M/A/I bewusst immer 1.0 (siehe dortiger Kommentar),
    # da dieser generische Pfad M/A/I im Original ohnehin nie anlegt.
    besitzer_id = scratch_besitzer()
    patient_id = scratch_patient(besitzer_id)
    behandlung_id = scratch_behandlung(patient_id)

    code, treffer = api.get("kartei", "karteikarte-api.php?action=behposition/all-search&text=AAbwehrlotion")
    assert code == 200, treffer
    assert treffer["typ"] == "A"
    medikament_id = treffer["items"][0]["id"]

    code, data = api.post_json("kartei", "karteikarte-api.php?action=behposition/all-confirm", {
        "behandlung_id": behandlung_id, "patient_id": patient_id,
        "typ": "A", "item_id": medikament_id, "tp": False, "menge": 1,
    })
    assert code == 200, data

    code, liste = api.get("kartei", f"karteikarte-api.php?action=behposition/list&behandlung_id={behandlung_id}")
    assert code == 200, liste
    pos = next(p for p in liste["items"] if p["typ"] == "A")
    assert pos["faktor"] == medikament_id  # bestaetigt: faktor = medikament_id, wie im Original vorgesehen

    code, item = api.get("kartei", f"karteikarte-api.php?action=behposition/get/{pos['id']}")
    assert code == 200, item
    item["bezeichnung"] = "AUTOTEST_UmbenannteMedikamentPosition"
    code, data = api.put_json("kartei", f"karteikarte-api.php?action=behposition/update/{pos['id']}", item)
    assert code == 200, data

    code, item2 = api.get("kartei", f"karteikarte-api.php?action=behposition/get/{pos['id']}")
    assert code == 200, item2
    assert item2["bezeichnung"] == "AUTOTEST_UmbenannteMedikamentPosition"
    assert item2["faktor"] == medikament_id  # darf sich durch das Update NICHT auf 1 aendern


def test_bestehende_medikament_position_bleibt_beim_abrufen_korrekt(api, scratch_besitzer, scratch_patient, scratch_behandlung):
    # Der Server selbst validiert 'typ' nicht gegen eine feste Liste (siehe
    # behposition/create) - eine bestehende typ='M'-Position (z.B. ueber den
    # klassischen Katalog-Dialog angelegt) muss beim Abrufen/Bearbeiten
    # unveraendert 'M' bleiben, nicht stillschweigend auf einen der 5
    # "Neu"-Werte zurueckfallen.
    besitzer_id = scratch_besitzer()
    patient_id = scratch_patient(besitzer_id)
    behandlung_id = scratch_behandlung(patient_id)

    code, data = api.post_json("kartei", "karteikarte-api.php?action=behposition/create", {
        "behandlung_id": behandlung_id, "patient_id": patient_id,
        "typ": "M", "bezeichnung": "AUTOTEST_MedikamentPosition", "menge": 1,
        "einzelpreis": 10, "mwst": 19, "epreis": 0, "faktor": 1,
    })
    assert code == 201, data
    pos_id = data["id"]

    code, item = api.get("kartei", f"karteikarte-api.php?action=behposition/get/{pos_id}")
    assert code == 200, item
    assert item["typ"] == "M"


def test_brutto_override_wird_als_endpreis_uebernommen(api, scratch_besitzer, scratch_patient, scratch_behandlung):
    # Kundenwunsch 2026-08-25: Verkauf des Rests einer Medikamentenpackung
    # (z.B. 18 statt 30 Stk) zu einem frei ausgehandelten Endpreis, der nicht
    # mehr menge*Einzelpreis entspricht (AVP-Packungszuschlag soll "draussen"
    # bleiben). Wie im Original (zeige_behposition() in
    # position_functions.php) rechnet berechne_position() bei vorgegebenem
    # Brutto rueckwaerts (Netto/Einzelpreis werden abgeleitet) - hier ueber
    # behposition/create/update geprueft.
    besitzer_id = scratch_besitzer()
    patient_id = scratch_patient(besitzer_id)
    behandlung_id = scratch_behandlung(patient_id)

    code, data = api.post_json("kartei", "karteikarte-api.php?action=behposition/create", {
        "behandlung_id": behandlung_id, "patient_id": patient_id,
        "typ": "M", "bezeichnung": "AUTOTEST_BruttoOverride", "menge": 18,
        "einzelpreis": 5, "mwst": 19, "epreis": 0, "faktor": 1,
        "brutto": 45,
    })
    assert code == 201, data
    pos_id = data["id"]

    eintrag = _netto_aus_liste(api, behandlung_id, pos_id)
    assert round(eintrag["brutto"], 2) == 45.0
    # 45€ brutto / 1.19 = 37.82€ netto (nicht 18*5=90€, das waere ohne Override).
    assert round(eintrag["netto"], 2) == round(45 / 1.19, 2)

    code, item = api.get("kartei", f"karteikarte-api.php?action=behposition/get/{pos_id}")
    assert code == 200, item
    item["brutto"] = 30
    code, data = api.put_json("kartei", f"karteikarte-api.php?action=behposition/update/{pos_id}", item)
    assert code == 200, data

    eintrag2 = _netto_aus_liste(api, behandlung_id, pos_id)
    assert round(eintrag2["brutto"], 2) == 30.0


def test_ohne_brutto_bleibt_es_bei_menge_mal_einzelpreis(api, scratch_besitzer, scratch_patient, scratch_behandlung):
    # Regressionsschutz: kein/leeres brutto im Request darf nicht ploetzlich
    # als "Endpreis 0€" interpretiert werden, sondern muss weiterhin die
    # normale Vorwaertsrechnung aus Menge*Einzelpreis auslösen (bisheriges
    # Verhalten, siehe test_faktor_wird_gespeichert_und_in_preis_eingerechnet).
    besitzer_id = scratch_besitzer()
    patient_id = scratch_patient(besitzer_id)
    behandlung_id = scratch_behandlung(patient_id)

    code, data = api.post_json("kartei", "karteikarte-api.php?action=behposition/create", {
        "behandlung_id": behandlung_id, "patient_id": patient_id,
        "typ": "W", "bezeichnung": "AUTOTEST_OhneBruttoOverride", "menge": 2,
        "einzelpreis": 10, "mwst": 19, "epreis": 0, "faktor": 1,
    })
    assert code == 201, data
    eintrag = _netto_aus_liste(api, behandlung_id, data["id"])
    assert round(eintrag["netto"], 2) == 20.0
    assert round(eintrag["brutto"], 2) == round(20 * 1.19, 2)
