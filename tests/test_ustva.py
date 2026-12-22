"""
Regressionstests fuer die UStVA-Vorbereitungsseite.

Prueft API-Berechtigung, Datumsvalidierung und die JSON-Ausgabe.
Die Seite selbst uebermittelt nichts und legt keine Daten an.
"""

def test_ustva_uebersicht_liefert_zwei_steuersaetze(api_umsatz):
    code, data = api_umsatz.get(
        "tools",
        "ustva-api.php?action=ustva/uebersicht&von=2026-12-01&bis=2026-12-31",
    )
    assert code == 200, data
    assert data["grundlage"] == "ist"
    assert len(data["zeilen"]) == 2
    assert set(data["summe"]) == {"brutto", "netto", "steuer"}
    assert all(set(row) == {"satz", "label", "brutto", "netto", "steuer"} for row in data["zeilen"])


def test_ustva_lehnt_umgekehrten_zeitraum_ab(api_umsatz):
    code, data = api_umsatz.get(
        "tools",
        "ustva-api.php?action=ustva/uebersicht&von=2026-12-31&bis=2026-12-01",
    )
    assert code == 422, data
    assert "error" in data


def test_ustva_ist_durch_umsatzberechtigung_geschutzt(api):
    code, data = api.get(
        "tools",
        "ustva-api.php?action=ustva/uebersicht&von=2026-12-01&bis=2026-12-31",
    )
    assert code == 403, data
