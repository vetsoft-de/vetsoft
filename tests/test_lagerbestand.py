"""
Regressionstest fuer die Lagerbestand-Bilanz (vs/tools/lagerbestand-api.php).
Deckt nur Medikamente ab (Impfungen laufen ueber dieselbe Codepfad-Logik,
siehe lagerbestand_typ_map() - ein zweiter Typ waere reine Wiederholung).
"""
from datetime import date, timedelta



def test_zugang_create_and_bilanz_reflects_it(api):
    code, lookups = api.get("tools", "lagerbestand-api.php?action=lookups")
    assert code == 200
    assert lookups["medikament"], "Demo-Datenbank sollte mindestens ein Medikament enthalten"
    medikament_id = lookups["medikament"][0]["value"]

    code, vor_zugang = api.get(
        "tools",
        f"lagerbestand-api.php?action=bilanz&typ=medikament&item_id={medikament_id}"
        "&beginn=2026-07-22&ende=2026-07-22",
    )
    assert code == 200, vor_zugang
    bestand_vor_zugang = vor_zugang["bestand"]

    code, data = api.post_json("tools", "lagerbestand-api.php?action=zugang/create", {
        "typ": "medikament", "item_id": medikament_id, "datum": "2026-07-22",
        "menge": 7, "lieferant": "", "memo": "AUTOTEST",
    })
    assert code == 201, data
    zugang_id = data["id"]

    try:
        code, bilanz = api.get(
            "tools",
            f"lagerbestand-api.php?action=bilanz&typ=medikament&item_id={medikament_id}"
            "&beginn=2026-07-22&ende=2026-07-22",
        )
        assert code == 200
        assert bilanz["zugang_summe"] == 7
        assert bilanz["bestand"] == round(bestand_vor_zugang + 7, 2)
        assert any(b["bemerkung"].startswith("Zugang") for b in bilanz["bewegungen"])
    finally:
        api.delete("tools", f"lagerbestand-api.php?action=zugang/delete/{zugang_id}&typ=medikament")


def test_zugang_delete_removes_entry(api):
    code, lookups = api.get("tools", "lagerbestand-api.php?action=lookups")
    medikament_id = lookups["medikament"][0]["value"]

    code, data = api.post_json("tools", "lagerbestand-api.php?action=zugang/create", {
        "typ": "medikament", "item_id": medikament_id, "datum": "2026-07-22",
        "menge": 3, "lieferant": "", "memo": "AUTOTEST",
    })
    zugang_id = data["id"]

    code, data = api.delete("tools", f"lagerbestand-api.php?action=zugang/delete/{zugang_id}&typ=medikament")
    assert code == 200
    assert data["success"] is True

    code, entries = api.get("tools", f"lagerbestand-api.php?action=zugang/list&typ=medikament&item_id={medikament_id}")
    assert all(e["id"] != zugang_id for e in entries)


def test_medikament_bestand_und_ausbuchung_regression(api, scratch_besitzer, scratch_patient, scratch_behandlung):
    code, med_typ = api.post_json("stamm", "zentral-api.php?action=med_typ/create", {
        "bezeichnung": "AUTOTEST_BestandTyp",
    })
    assert code == 201, med_typ
    code, med = api.post_json("stamm", "zentral-api.php?action=medikament/create", {
        "bezeichnung": "AUTOTEST_BestandMedikament",
        "med_typ_id": med_typ["id"],
        "verfuegbar": "1",
    })
    assert code == 201, med
    med_id = med["id"]

    code, zugang = api.post_json("tools", "lagerbestand-api.php?action=zugang/create", {
        "typ": "medikament",
        "item_id": med_id,
        "datum": "2026-12-17",
        "menge": 2,
        "lieferant": "",
        "memo": "AUTOTEST_Bestand",
    })
    assert code == 201, zugang
    zugang_id = zugang["id"]

    weitere_zugaenge = []
    korrektur_id = None

    besitzer_id = scratch_besitzer()
    patient_id = scratch_patient(besitzer_id)
    behandlung_id = scratch_behandlung(patient_id, datum="2026-12-17")

    try:
        code, data = api.post_json("kartei", "karteikarte-api.php?action=behposition/all-confirm", {
            "behandlung_id": behandlung_id,
            "patient_id": patient_id,
            "typ": "M",
            "tp": False,
            "menge": 1,
            "item_id": med_id,
        })
        assert code == 200, data

        code, bilanz = api.get(
            "tools",
            f"lagerbestand-api.php?action=bilanz&typ=medikament&item_id={med_id}"
            "&beginn=2026-12-17&ende=2026-12-17",
        )
        assert code == 200, bilanz
        assert bilanz["zugang_summe"] == 2
        assert bilanz["abgang_summe"] == 1
        assert bilanz["bestand"] == 1

        code, data = api.post_json("kartei", "karteikarte-api.php?action=behposition/all-confirm", {
            "behandlung_id": behandlung_id,
            "patient_id": patient_id,
            "typ": "M",
            "tp": False,
            "menge": 2,
            "item_id": med_id,
        })
        assert code == 200, data

        code, bilanz = api.get(
            "tools",
            f"lagerbestand-api.php?action=bilanz&typ=medikament&item_id={med_id}"
            "&beginn=2026-12-17&ende=2026-12-17",
        )
        assert code == 200, bilanz
        assert bilanz["zugang_summe"] == 2
        assert bilanz["abgang_summe"] == 3
        assert bilanz["bestand"] == -1

        code, fehler = api.post_json("tools", "lagerbestand-api.php?action=ausbuchung/create", {
            "typ": "medikament", "item_id": med_id, "datum": "2026-12-17",
            "menge": 1, "grund": "entsorgt",
        })
        assert code == 422, fehler
        assert "Bestand beträgt -1." in fehler["error"]
        code, nachher = api.get(
            "tools",
            f"lagerbestand-api.php?action=bilanz&typ=medikament&item_id={med_id}"
            "&beginn=2026-12-17&ende=2026-12-17",
        )
        assert code == 200 and nachher == bilanz, nachher

        lieferung = {
            "typ": "medikament", "item_id": med_id, "datum": "2026-12-17", "menge": 10,
            "preis_aendern": "0",
        }
        code, fehler = api.post_json("tools", "lagerbestand-api.php?action=zugang/create",
                                     dict(lieferung, minusbestand_nullsetzen=True, menge=0))
        assert code == 422, fehler
        code, normale_lieferung = api.post_json("tools", "lagerbestand-api.php?action=zugang/create",
                                                 dict(lieferung, menge=0.25))
        assert code == 201, normale_lieferung
        weitere_zugaenge.append(normale_lieferung["id"])
        assert normale_lieferung["bestandskorrektur_id"] is None

        code, korrigierte_lieferung = api.post_json("tools", "lagerbestand-api.php?action=zugang/create",
                                                     dict(lieferung, minusbestand_nullsetzen=True))
        assert code == 201, korrigierte_lieferung
        weitere_zugaenge.append(korrigierte_lieferung["id"])
        korrektur_id = korrigierte_lieferung["bestandskorrektur_id"]
        assert korrektur_id and korrigierte_lieferung["bestandskorrektur_menge"] == 0.75
        code, nachher = api.get(
            "tools",
            f"lagerbestand-api.php?action=bilanz&typ=medikament&item_id={med_id}"
            "&beginn=2026-12-17&ende=2026-12-17",
        )
        assert code == 200, nachher
        assert nachher["bestand"] == 10
        assert nachher["zugang_summe"] == 12.25
        assert nachher["bestandskorrektur_summe"] == 0.75
        korrektur, zugang = nachher["bewegungen"][-2:]
        assert korrektur["ausbuchung_id"] == korrektur_id and korrektur["bestand"] == 0
        assert korrektur["menge"] == 0.75 and "Bestandskorrektur" in korrektur["bemerkung"]
        assert zugang["zugang_id"] == korrigierte_lieferung["id"] and zugang["menge"] == 10

        code, weiterer_zugang = api.post_json("tools", "lagerbestand-api.php?action=zugang/create",
                                              dict(lieferung, minusbestand_nullsetzen=True))
        assert code == 201, weiterer_zugang
        weitere_zugaenge.append(weiterer_zugang["id"])
        assert weiterer_zugang["bestandskorrektur_id"] is None

        code, gegenbuchung = api.post_json("tools", f"lagerbestand-api.php?action=ausbuchung/rueckgaengig/{korrektur_id}", {})
        assert code == 201, gegenbuchung
        korrektur_id = None
        code, nachher = api.get(
            "tools",
            f"lagerbestand-api.php?action=bilanz&typ=medikament&item_id={med_id}"
            f"&beginn=2026-12-17&ende={max(date.today().isoformat(), '2026-12-17')}",
        )
        assert code == 200 and nachher["bestand"] == 19.25, nachher
        assert nachher["bestandskorrektur_summe"] == 0
    finally:
        if korrektur_id:
            code, gegenbuchung = api.post_json("tools", f"lagerbestand-api.php?action=ausbuchung/rueckgaengig/{korrektur_id}", {})
            assert code == 201, gegenbuchung
        for weitere_id in weitere_zugaenge:
            api.delete("tools", f"lagerbestand-api.php?action=zugang/delete/{weitere_id}&typ=medikament")
        api.delete("tools", f"lagerbestand-api.php?action=zugang/delete/{zugang_id}&typ=medikament")
        api.delete("stamm", f"zentral-api.php?action=medikament/delete/{med_id}")
        api.delete("stamm", f"zentral-api.php?action=med_typ/delete/{med_typ['id']}")


def test_manuelle_ausbuchung_und_verfuegbarkeit(api, api_umsatz):
    from concurrent.futures import ThreadPoolExecutor
    from threading import Barrier

    code, med_typ = api.post_json("stamm", "zentral-api.php?action=med_typ/create", {
        "bezeichnung": "AUTOTEST_AusbuchungTyp",
    })
    assert code == 201, med_typ
    med_typ_id = med_typ["id"]
    code, med = api.post_json("stamm", "zentral-api.php?action=medikament/create", {
        "bezeichnung": "AUTOTEST_AusbuchungMed",
        "med_typ_id": med_typ_id,
        "verfuegbar": "1",
    })
    assert code == 201, med
    med_id = med["id"]
    med_id = int(med_id)

    buchungstag = (date.today() - timedelta(days=2)).isoformat()
    verfall = (date.today() - timedelta(days=1)).isoformat()
    code, zugang = api.post_json("tools", "lagerbestand-api.php?action=zugang/create", {
        "typ": "medikament",
        "item_id": med_id,
        "datum": buchungstag,
        "charge": "AUTOTEST_VERFALL",
        "verfalldatum": verfall,
        "menge": 2,
        "lieferant": "",
        "memo": "AUTOTEST_Ausbuchung",
    })
    assert code == 201, zugang

    ausbuchungs_ids = set()
    try:
        code, hinweise = api.get("tools", "lagerbestand-api.php?action=verfall/alle")
        assert code == 200, hinweise
        verfallhinweis = next(v for v in hinweise if v["typ"] == "medikament" and v["item_id"] == med_id)
        assert verfallhinweis["verfalldatum"] == verfall
        assert verfallhinweis["charge"] == "AUTOTEST_VERFALL"
        assert verfallhinweis["abgelaufen"] is True
        code, fehler = api.post_json("tools", "lagerbestand-api.php?action=ausbuchung/create", {
            "typ": "medikament", "item_id": med_id, "menge": 3, "grund": "entsorgt",
        })
        assert code == 422, fehler

        code, teil = api.post_json("tools", "lagerbestand-api.php?action=ausbuchung/create", {
            "typ": "medikament",
            "item_id": med_id,
            "datum": buchungstag,
            "menge": 1,
            "grund": "verfallen",
            "charge": verfallhinweis["charge"],
            "verfalldatum": verfallhinweis["verfalldatum"],
            "memo": "AUTOTEST_Teil",
        })
        assert code == 201, teil
        ausbuchungs_ids.add(teil["id"])
        assert teil["bestand_nachher"] == 1
        assert teil["verfuegbarkeit_nein"] is False

        code, bilanz = api.get(
            "tools",
            f"lagerbestand-api.php?action=bilanz&typ=medikament&item_id={med_id}"
            f"&beginn={buchungstag}&ende={buchungstag}",
        )
        assert code == 200, bilanz
        assert bilanz["bestand"] == 1
        assert any("Ausbuchung" in b["bemerkung"] for b in bilanz["bewegungen"])

        payload = dict(typ="medikament", item_id=med_id, datum=buchungstag, menge=1, grund="verfallen",
                       charge=verfallhinweis["charge"], verfalldatum=verfall, memo="AUTOTEST_Voll")
        url = "lagerbestand-api.php?action=ausbuchung/create"
        for tage, meldung in [(-3, "Buchungstag"), (1, "Zukunft")]:
            datum = (date.today() + timedelta(days=tage)).isoformat()
            code, fehler = api.post_json("tools", url, {**payload, "datum": datum})
            assert code == 422 and meldung in fehler["error"]

        start = Barrier(2, timeout=5)

        def letzte_packung_buchen(client):
            start.wait()
            return client.post_json("tools", url, payload, timeout=10)

        with ThreadPoolExecutor(max_workers=2) as pool:
            antworten = list(pool.map(letzte_packung_buchen, [api, api_umsatz]))
        ausbuchungs_ids.update(daten["id"] for status, daten in antworten if status == 201)
        assert sorted(status for status, _ in antworten) == [201, 422], antworten
        code, voll = next(antwort for antwort in antworten if antwort[0] == 201)
        assert code == 201, voll
        ausbuchungs_ids.add(voll["id"])
        assert voll["bestand_nachher"] == 0
        assert voll["verfuegbarkeit_nein"] is False

        code, hinweise = api.get("tools", "lagerbestand-api.php?action=verfall/alle")
        assert code == 200, hinweise
        assert verfallhinweis not in hinweise

        code, _ = api.post_json("tools", "medikament-verfuegbarkeit-api.php?action=medikament/save",
                                {"items": [{"id": med_id, "verfuegbar": "0"}]})
        assert code == 200
        code, lookups = api.get("tools", "lagerbestand-api.php?action=lookups")
        assert code == 200
        assert next(opt for opt in lookups["medikament"] if opt["value"] == med_id)["verfuegbar"] is False
        code, _ = api.post_json("tools", "medikament-verfuegbarkeit-api.php?action=medikament/save",
                                {"items": [{"id": med_id, "verfuegbar": "1"}]})
        assert code == 200

        code, korrektur = api.post_json(
            "tools", f"lagerbestand-api.php?action=ausbuchung/rueckgaengig/{voll['id']}", {},
        )
        assert code == 201, korrektur
        ausbuchungs_ids.remove(voll["id"])
        code, hinweise = api.get("tools", "lagerbestand-api.php?action=verfall/alle")
        assert code == 200, hinweise
        assert verfallhinweis in hinweise

        for buchung_id in (voll["id"], korrektur["id"]):
            code, fehler = api.post_json(
                "tools", f"lagerbestand-api.php?action=ausbuchung/rueckgaengig/{buchung_id}", {},
            )
            assert code == 409, fehler
        code, _ = api.delete("tools", f"lagerbestand-api.php?action=ausbuchung/delete/{voll['id']}")
        assert code == 400
        heute = date.today().isoformat()
        code, bilanz = api.get(
            "tools",
            f"lagerbestand-api.php?action=bilanz&typ=medikament&item_id={med_id}"
            f"&beginn={buchungstag}&ende={heute}",
        )
        assert code == 200, bilanz
        assert bilanz["bestand"] == 1
        assert any(b["menge"] == 1 and "Gegenbuchung" in b["bemerkung"] for b in bilanz["bewegungen"])
        code, protokoll = api.get("tools", f"lagerbestand-api.php?action=ausbuchung/list&typ=medikament&item_id={med_id}")
        assert code == 200, protokoll
        nach_id = {a["id"]: a for a in protokoll}
        assert nach_id[voll["id"]]["gegenbuchung_id"] == korrektur["id"]
        assert nach_id[korrektur["id"]]["gegenbuchung_fuer"] == voll["id"]
        assert nach_id[korrektur["id"]]["user_kurz"]
        assert nach_id[korrektur["id"]]["angelegt_am"]

        code, liste = api.get(
            "tools",
            f"medikament-verfuegbarkeit-api.php?action=medikament/list"
            f"&q=AUTOTEST_Ausbuchung&per_page=20&page=1",
        )
        assert code == 200, liste
        item = next(i for i in liste["items"] if i["id"] == med_id)
        assert item["verfuegbar"] == "1"
    finally:
        for ausbuchung_id in ausbuchungs_ids:
            api.post_json("tools", f"lagerbestand-api.php?action=ausbuchung/rueckgaengig/{ausbuchung_id}", {})
        api.delete("tools", f"lagerbestand-api.php?action=zugang/delete/{zugang['id']}&typ=medikament")
        api.delete("stamm", f"zentral-api.php?action=medikament/delete/{med_id}")
        api.delete("stamm", f"zentral-api.php?action=med_typ/delete/{med_typ_id}")
