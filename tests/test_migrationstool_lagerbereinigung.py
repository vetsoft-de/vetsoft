"""
Regressionstests fuer die Lager-/Verfuegbarkeitsbereinigung im Migrationstool.
"""

import pytest


@pytest.fixture
def scratch_medikamente(api):
    created = []

    def _create(bezeichnung, verfuegbar="1"):
        code, med_typ = api.post_json(
            "stamm",
            "zentral-api.php?action=med_typ/create",
            {"bezeichnung": "AUTOTEST_LagerBereinigungTyp"},
        )
        assert code == 201, med_typ
        med_typ_id = med_typ["id"]
        created.append(("med_typ", med_typ_id))
        code, med = api.post_json(
            "stamm",
            "zentral-api.php?action=medikament/create",
            {
                "bezeichnung": bezeichnung,
                "med_typ_id": med_typ_id,
                "verfuegbar": verfuegbar,
            },
        )
        assert code == 201, med
        created.append(("medikament", med["id"]))
        return med["id"]

    yield _create

    for module, item_id in reversed(created):
        api.delete("stamm", f"zentral-api.php?action={module}/delete/{item_id}")


def test_lagerbereinigung_ohne_sysadmin_wird_abgelehnt(api):
    code, data = api.get(
        "admin",
        "migrationstool-api.php?action=lager_verfuegbarkeit_bereinigung/vorschau",
    )
    assert code == 403, data


def test_lagerbereinigung_vorschau_kennzeichnet_und_csv_export(api_umsatz, scratch_medikamente):
    named_id = scratch_medikamente("AUTOTEST_LagerBereinigungBenannt")

    code, data = api_umsatz.get(
        "admin",
        "migrationstool-api.php?action=lager_verfuegbarkeit_bereinigung/vorschau",
    )
    assert code == 200, data
    items = {int(row["id"]): row for row in data["items"]}
    assert int(named_id) in items, (named_id, items)
    assert "benannt" in items[int(named_id)]["kennzeichnungen"]
    assert "bestand_null" in items[int(named_id)]["kennzeichnungen"]

    code, csv_data = api_umsatz.get(
        "admin",
        "migrationstool-api.php?action=lager_verfuegbarkeit_bereinigung/csv",
    )
    assert code == 200
    assert "Bestand" in csv_data
    assert "Kennzeichnungen" in csv_data


def test_lagerbereinigung_bereinigt_nur_unbenannte_altlasten(api_umsatz, scratch_medikamente):
    named_id = scratch_medikamente("AUTOTEST_LagerBereinigungGeschuetzt")

    code, data = api_umsatz.post_json(
        "admin",
        "migrationstool-api.php?action=lager_verfuegbarkeit_bereinigung/bereinigen",
        {"medikament_ids": [named_id]},
    )
    assert code == 422, data

    code, data = api_umsatz.post_json(
        "admin",
        "migrationstool-api.php?action=lager_verfuegbarkeit_bereinigung/bereinigen",
        {},
    )
    assert code == 200, data
    assert data["success"] is True

    code, medikamente = api_umsatz.get("stamm", "zentral-api.php?action=medikament/list")
    assert code == 200, medikamente
    by_id = {int(row["id"]): row for row in medikamente}
    assert str(by_id[int(named_id)]["verfuegbar"]) == "1"
