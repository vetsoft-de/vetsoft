"""
Regressionstest fuer die Lagerbestand-Bilanz (vs/tools/lagerbestand-api.php).
Deckt nur Medikamente ab (Impfungen laufen ueber dieselbe Codepfad-Logik,
siehe lagerbestand_typ_map() - ein zweiter Typ waere reine Wiederholung).
"""


def test_zugang_create_and_bilanz_reflects_it(api):
    code, lookups = api.get("tools", "lagerbestand-api.php?action=lookups")
    assert code == 200
    assert lookups["medikament"], "Demo-Datenbank sollte mindestens ein Medikament enthalten"
    medikament_id = lookups["medikament"][0]["value"]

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
        assert bilanz["bestand"] == 7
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
