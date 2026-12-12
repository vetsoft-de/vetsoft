"""
Regressionstests fuer den Serienbrief-/Datenexport
(vs/tools/serienbrief-api.php). Neben, nicht anstelle von
tools/serienbrief.php (klassisch bleibt unveraendert).

Nur is_sysadmin (siehe Kopfkommentar in serienbrief-api.php) -
verwendet daher api_umsatz/http_session_umsatz (Login als "vetsoft", hat
is_sysadmin='1'), nicht die normale "demo"-Session.
"""
import pytest


@pytest.fixture
def scratch_serienbrief(api_umsatz):
    created = []

    def _create(**payload):
        payload.setdefault("bezeichnung", "AUTOTEST_Serienbrief")
        code, data = api_umsatz.post_json("tools", "serienbrief-api.php?action=vorlage/create", payload)
        assert code == 201, data
        created.append(data["id"])
        return data["id"]

    yield _create

    for sb_id in created:
        api_umsatz.delete("tools", f"serienbrief-api.php?action=vorlage/delete/{sb_id}")


def test_normaler_user_bekommt_403(api):
    code, data = api.get("tools", "serienbrief-api.php?action=vorlage/list")
    assert code == 403, data


def test_vorlage_create_list_update_delete(api_umsatz, scratch_serienbrief):
    sb_id = scratch_serienbrief(bezeichnung="AUTOTEST_Vorlage", sql="select 1", content="Notiz")

    code, liste = api_umsatz.get("tools", "serienbrief-api.php?action=vorlage/list")
    assert code == 200, liste
    item = next(v for v in liste if v["id"] == sb_id)
    assert item["sql"] == "select 1"

    code, data = api_umsatz.put_json("tools", f"serienbrief-api.php?action=vorlage/update/{sb_id}", {
        "bezeichnung": "AUTOTEST_Vorlage2", "sql": "select 2",
    })
    assert code == 200, data
    code, liste2 = api_umsatz.get("tools", "serienbrief-api.php?action=vorlage/list")
    item2 = next(v for v in liste2 if v["id"] == sb_id)
    assert item2["bezeichnung"] == "AUTOTEST_Vorlage2"
    assert item2["sql"] == "select 2"


def test_export_liefert_spalten_und_zeilen(api_umsatz):
    code, data = api_umsatz.post_json("tools", "serienbrief-api.php?action=export", {
        "sql": "select 1 as eins, 2 as zwei",
    })
    assert code == 200, data
    assert data["columns"] == ["eins", "zwei"]
    assert data["rows"] == [["1", "2"]]


@pytest.mark.parametrize("sql", [
    "delete from vs_besitzer",
    "update vs_besitzer set name='x'",
    "select 1; delete from vs_besitzer",
    "  ",
    "-- select 1",
])
def test_export_lehnt_unsichere_abfragen_ab(api_umsatz, sql):
    code, data = api_umsatz.post_json("tools", "serienbrief-api.php?action=export", {"sql": sql})
    assert code == 422, data


def test_export_meldet_sql_fehler_statt_absturz(api_umsatz):
    code, data = api_umsatz.post_json("tools", "serienbrief-api.php?action=export", {
        "sql": "select spalte_gibt_es_nicht from vs_besitzer",
    })
    assert code == 422, data


def test_export_select_into_legt_keine_tabelle_an(api_umsatz):
    """SELECT ... INTO besteht die Textpruefung, darf aber nichts anlegen (READ-ONLY-Transaktion)."""
    code, data = api_umsatz.post_json("tools", "serienbrief-api.php?action=export", {
        "sql": "select 1 as x into autotest_sb_select_into",
    })
    assert code == 422, data
    code, data = api_umsatz.post_json("tools", "serienbrief-api.php?action=export", {
        "sql": "select count(*) as n from pg_tables where tablename = 'autotest_sb_select_into'",
    })
    assert code == 200, data
    assert data["rows"] == [["0"]]
