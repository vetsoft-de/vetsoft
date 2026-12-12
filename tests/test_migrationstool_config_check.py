"""
Regressionstests fuer den "Konfig pruefen"-Reiter im Migrationstool
(vs/admin/migrationstool-api.php, action=config_check/run) sowie die
gemeinsame Vergleichslogik in vs/admin/config_check_lib.php.

Vergleicht eine hochgeladene (alte, statische) config.inc.php gegen
vs_config - rein lesend. Anders als die uebrigen Tests in dieser Suite zielt
config_check/run bewusst NICHT auf die aktive Session-DB (api_umsatz laeuft
gegen "demo"/vetsoft), sondern immer auf eine explizit angegebene Ziel-DB
(--db=neu -> vetsoft_neu im selben Container, oder ein beliebiger
Connect-String) - deshalb pruefen die Tests hier feste, aus vetsoft_neu
bekannte vs_config-Werte (siehe FIXTURE_*-Konstanten), nicht die
demo-spezifischen aus conftest.py.
"""
import pytest

# Aus vetsoft_neu bekannt (siehe demo-data.sql/reset-demo-data.sql: nur die
# "demo"-DB bekommt 'ist_lernversion' gesetzt, vetsoft_neu nicht).
FIXTURE_LDTDIR = "../vsdata/ldt/"

NEU_CONSTRING = "host=postgres-praxis port=5432 dbname=vetsoft_neu user=postgres password=postgres"


def _upload(api, content, **extra_data):
    data = {"target": "neu"}
    data.update(extra_data)
    return api.call(
        "admin", "migrationstool-api.php?action=config_check/run", "POST",
        files={"config_file": ("AUTOTEST_config.inc.php", content.encode("utf-8"))},
        data=data,
    )


@pytest.fixture(scope="module")
def zeile1(api_umsatz):
    """zeile1 (Praxisname) aus vetsoft_neu, zur Laufzeit ueber die API ermittelt:
    ein nicht auswertbarer Ausdruck liefert den DB-Wert mit zurueck. So steht
    kein echter Praxisname im Repo, und der Test passt zu jeder Datenbank."""
    code, data = _upload(api_umsatz, "<?php\ndefine('zeile1', SOME_UNDEFINED_CONSTANT);\n?>")
    assert code == 200, data
    wert = data["nicht_auswertbar"][0]["db_value"]
    assert wert, "zeile1 ist in vetsoft_neu leer"
    return wert


def php_str(wert):
    return wert.replace("\\", "\\\\").replace("'", "\\'")


def test_normaler_user_bekommt_403(api):
    code, data = _upload(api, "<?php define('zeile1', 'x');")
    assert code == 403, data


def test_ohne_datei_liefert_422(api_umsatz):
    code, data = api_umsatz.call(
        "admin", "migrationstool-api.php?action=config_check/run", "POST",
        data={"target": "neu"},
    )
    assert code == 422, data


def test_unbekanntes_ziel_liefert_422(api_umsatz):
    code, data = _upload(api_umsatz, "<?php define('zeile1', 'x');", target="quatsch")
    assert code == 422, data


def test_custom_ohne_constring_liefert_422(api_umsatz):
    code, data = _upload(api_umsatz, "<?php define('zeile1', 'x');", target="custom")
    assert code == 422, data


def test_datei_ohne_define_liefert_422(api_umsatz):
    code, data = _upload(api_umsatz, "<?php // keine define()-Aufrufe hier\n")
    assert code == 422, data


def test_ungueltiger_constring_liefert_502(api_umsatz):
    code, data = _upload(
        api_umsatz, "<?php define('zeile1', 'x');",
        target="custom", constring="host=nirgendwo-existiert port=5432 dbname=x user=y password=z connect_timeout=2",
    )
    assert code == 502, data


def test_check_gegen_neu_erkennt_ok_fehlend_und_abweichend(api_umsatz, zeile1):
    content = (
        f"<?php\n"
        f"define('zeile1', '{php_str(zeile1)}');\n"
        f"define('ldtdir', '../falscher/pfad/');\n"
        f"define('ist_lernversion', '1');\n"
        f"?>"
    )
    code, data = _upload(api_umsatz, content)
    assert code == 200, data
    assert data["database"] == "vetsoft_neu"
    assert data["total_file_entries"] == 3
    assert data["ok"] == 1

    fehlend_namen = [e["name"] for e in data["fehlend"]]
    assert "ist_lernversion" in fehlend_namen

    abweichend = {e["name"]: e for e in data["abweichend"]}
    assert "ldtdir" in abweichend
    assert abweichend["ldtdir"]["file_value"] == "../falscher/pfad/"
    assert abweichend["ldtdir"]["db_value"] == FIXTURE_LDTDIR

    assert not any(e["name"] == "zeile1" for e in data["fehlend"] + data["abweichend"])


def test_check_meldet_alles_ok_wenn_werte_identisch(api_umsatz, zeile1):
    content = (
        f"<?php\n"
        f"define('zeile1', '{php_str(zeile1)}');\n"
        f"define('ldtdir', '{FIXTURE_LDTDIR}');\n"
        f"?>"
    )
    code, data = _upload(api_umsatz, content)
    assert code == 200, data
    assert data["ok"] == 2
    assert data["fehlend"] == []
    assert data["abweichend"] == []


def test_check_meldet_nicht_auswertbaren_ausdruck(api_umsatz, zeile1):
    content = "<?php\ndefine('zeile1', SOME_UNDEFINED_CONSTANT);\n?>"
    code, data = _upload(api_umsatz, content)
    assert code == 200, data
    assert len(data["nicht_auswertbar"]) == 1
    assert data["nicht_auswertbar"][0]["name"] == "zeile1"
    assert data["nicht_auswertbar"][0]["db_value"] == zeile1


def test_custom_connect_string_liefert_gleiches_ergebnis_wie_neu(api_umsatz, zeile1):
    content = f"<?php\ndefine('zeile1', '{php_str(zeile1)}');\n?>"
    code_neu, data_neu = _upload(api_umsatz, content)
    code_custom, data_custom = _upload(api_umsatz, content, target="custom", constring=NEU_CONSTRING)
    assert code_neu == 200 and code_custom == 200
    assert data_neu["database"] == data_custom["database"] == "vetsoft_neu"
    assert data_neu["ok"] == data_custom["ok"] == 1
