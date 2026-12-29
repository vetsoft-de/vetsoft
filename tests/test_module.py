"""
Erweiterungsmodule (vs_lib/module.php): Schalter vs_config.modul_<name>
(0 = automatisch, 1 = an, 2 = aus) blenden Menüpunkte, Startseiten-Kacheln
und die Geräte-Knöpfe der Karteikarte ein bzw. aus. Setzt die Schalter über
die Admin-API und stellt sie danach wieder her.
"""
import json
import re

import pytest

from conftest import BASE_URL

# Modul -> Merkmal im Navbar-HTML
MENUE = {
    "tse": "../tools/dsfinvk.php",
    "ldt": "../tools/readldt.php",
    "scilvip": "../tools/scilvip-import.php",
    "roentgen_worklist": "../kartei/roe_worklist.php",
    "hit_tam": "../kartei/tamg-meldungen.php",
    "tablet": "../kartei/aufnahme-eingang.php",
}
ALLE = ["tse", "labor_geraete", "scilvip", "ldt", "roentgen", "roentgen_worklist", "hit_tam", "tablet"]


@pytest.fixture
def modul_schalter(api_umsatz):
    code, rows = api_umsatz.get("admin", "admin-api.php?action=config/list&menu_class=System:Module")
    assert code == 200, rows
    schalter = {r["var_name"][len("modul_"):]: r for r in rows if r["var_name"].startswith("modul_")}
    assert set(schalter) == set(ALLE), schalter.keys()

    def setzen(wert):
        for r in schalter.values():
            c, d = api_umsatz.put_json("admin", f"admin-api.php?action=config/update/{r['id']}", {"value": wert})
            assert c == 200, d

    yield setzen

    for r in schalter.values():
        api_umsatz.put_json("admin", f"admin-api.php?action=config/update/{r['id']}", {"value": r["var_value"]})


def seiten(session):
    navbar = session.get(f"{BASE_URL}/kartei/kartei-suchen.php").text
    # Der DSFinV-K-Export gehoert seit der Neuordnung zu "Kasse und TSE".
    # Die dortige Sichtbarkeit entscheidet deshalb zusaetzlich zur Navbar.
    kasse_tse = session.get(f"{BASE_URL}/tools/kasse-tse-uebersicht.php").text
    kartei = session.get(f"{BASE_URL}/kartei/karteikarte.php").text
    start = session.get(f"{BASE_URL}/home/start.php").text
    m = re.search(r"const VS_MODULE = (\{.*?\});", kartei)
    assert m, "VS_MODULE fehlt in karteikarte.php"
    return navbar + kasse_tse, json.loads(m.group(1)), start


def test_alle_module_aus(http_session_umsatz, modul_schalter):
    modul_schalter("2")
    navbar, status, start = seiten(http_session_umsatz)
    for modul, link in MENUE.items():
        assert f'href="{link}"' not in navbar, modul
    assert "vs-aufnahme-badge" not in navbar.split("<script>")[0]
    assert "roentgen-import.php" not in navbar
    assert status == {m: False for m in ALLE}
    # Kacheln werden im Browser gefiltert; der Filter muss auf VS_MODULE zeigen
    assert ".filter(t => !t.modul || VS_MODULE[t.modul])" in start


def test_alle_module_an(http_session_umsatz, modul_schalter):
    modul_schalter("1")
    navbar, status, _ = seiten(http_session_umsatz)
    for modul, link in MENUE.items():
        assert f'href="{link}"' in navbar, modul
    assert "roentgen-import.php" in navbar
    assert status == {m: True for m in ALLE}


def test_basis_seiten_bleiben_erreichbar(http_session_umsatz, modul_schalter):
    """Abschalten blendet nur aus: die Modulseiten selbst liefern weiter 200."""
    modul_schalter("2")
    for link in MENUE.values():
        r = http_session_umsatz.get(f"{BASE_URL}/{link[3:]}")
        assert r.status_code == 200, link


def test_ausgeblendete_geraete_apis_behalten_berechtigungen(api_umsatz, api, modul_schalter):
    modul_schalter("2")
    for bereich, pfad in [
        ("kartei", "karteikarte-api.php?action=scilvip/devices"),
        ("kartei", "roe_worklist-api.php?action=roe_worklist/list"),
        ("tools", "roentgen-import-api.php?action=status"),
    ]:
        code, daten = api_umsatz.get(bereich, pfad)
        assert code == 200, daten
    code, _ = api.get("tools", "roentgen-import-api.php?action=status")
    assert code == 403
