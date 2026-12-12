"""
Regressionstests fuer die Wissensdatenbank
(vs/tools/wissen-api.php). Neben, nicht anstelle von tools/wissen.php
(klassisch bleibt unveraendert).

Reine Lookup-Tabelle (kein Besitzer-/Patientenkontext) - Testdaten werden
direkt ueber die App-eigenen create/delete-Endpunkte angelegt und wieder
entfernt, mit "AUTOTEST_"-Praefix in der Bezeichnung.
"""
import pytest


@pytest.fixture
def scratch_wissen(api):
    created = []

    def _create(**payload):
        payload.setdefault("caption", "AUTOTEST_Wissen")
        code, data = api.post_json("tools", "wissen-api.php?action=wissen/create", payload)
        assert code == 201, data
        created.append(data["id"])
        return data["id"]

    yield _create

    for wissen_id in created:
        api.delete("tools", f"wissen-api.php?action=wissen/delete/{wissen_id}")


def test_create_list_get_update(api, scratch_wissen):
    wissen_id = scratch_wissen(
        caption="AUTOTEST_Thema", quelle="Fachbuch", ausgabe="2026", spezies="Hund",
        keywords="testschlagwort", inhalt="<p>Testinhalt</p>",
    )

    code, liste = api.get("tools", "wissen-api.php?action=wissen/list&q=AUTOTEST_Thema&felder=titel")
    assert code == 200, liste
    assert any(w["id"] == wissen_id for w in liste)

    code, detail = api.get("tools", f"wissen-api.php?action=wissen/get/{wissen_id}")
    assert code == 200, detail
    assert detail["caption"] == "AUTOTEST_Thema"
    assert detail["inhalt"] == "<p>Testinhalt</p>"

    code, data = api.put_json("tools", f"wissen-api.php?action=wissen/update/{wissen_id}", {
        "caption": "AUTOTEST_Thema2", "inhalt": "<p>Geänderter Inhalt</p>",
    })
    assert code == 200, data
    code, detail2 = api.get("tools", f"wissen-api.php?action=wissen/get/{wissen_id}")
    assert detail2["caption"] == "AUTOTEST_Thema2"
    assert detail2["inhalt"] == "<p>Geänderter Inhalt</p>"


def test_ohne_caption_wird_abgelehnt(api):
    code, data = api.post_json("tools", "wissen-api.php?action=wissen/create", {"caption": ""})
    assert code == 422, data


def test_get_unbekannte_id_liefert_404(api):
    code, data = api.get("tools", "wissen-api.php?action=wissen/get/999999999")
    assert code == 404, data


def test_suche_findet_nur_ueber_ausgewaehlte_felder(api, scratch_wissen):
    wissen_id = scratch_wissen(caption="AUTOTEST_SuchbarNurUeberInhalt", inhalt="AUTOTEST_NurImInhalt")

    # Standard-Suche (nur Titel/Keywords) darf NICHT ueber den Inhalt finden.
    code, liste = api.get("tools", "wissen-api.php?action=wissen/list&q=AUTOTEST_NurImInhalt&felder=titel,keywords")
    assert not any(w["id"] == wissen_id for w in liste)

    # Mit explizit aktiviertem Inhalt-Feld schon.
    code, liste2 = api.get("tools", "wissen-api.php?action=wissen/list&q=AUTOTEST_NurImInhalt&felder=inhalt")
    assert any(w["id"] == wissen_id for w in liste2)


def test_resolved_inhalt_ersetzt_platzhalter(api, scratch_wissen):
    wissen_id = scratch_wissen(caption="AUTOTEST_Platzhalter", inhalt="<p>{DATAPATH}bild.jpg via {LINKURL}1</p>")

    code, detail = api.get("tools", f"wissen-api.php?action=wissen/get/{wissen_id}")
    assert code == 200, detail
    # Roh-Inhalt behaelt die Platzhalter (fuers Bearbeiten)...
    assert "{DATAPATH}" in detail["inhalt"]
    # ...die aufgeloeste Fassung (fuers Anzeigen) nicht mehr.
    assert "{DATAPATH}" not in detail["resolved_inhalt"]
    assert "{LINKURL}" not in detail["resolved_inhalt"]


def test_delete_blockiert_bei_interner_verlinkung(api, scratch_wissen):
    ziel_id = scratch_wissen(caption="AUTOTEST_Verlinktes_Ziel")
    scratch_wissen(caption="AUTOTEST_Verlinkendes_Thema", inhalt=f'<p><a href="{{LINKURL}}{ziel_id}">Ziel</a></p>')

    code, data = api.delete("tools", f"wissen-api.php?action=wissen/delete/{ziel_id}")
    assert code == 422, data


def test_delete_ohne_substring_falschtreffer(api, scratch_wissen):
    # Regressionsfall: das Original prueft per reinem LIKE-Substring
    # ("%{LINKURL}$wissen_id%"), was bei id=4 faelschlich auch auf einen
    # Verweis auf id=42 anspringen wuerde. Hier per Wortgrenze (Regex)
    # vermieden - siehe Kommentar in wissen-api.php.
    ziel_id = scratch_wissen(caption="AUTOTEST_KeinFalschtreffer")
    andere_id = scratch_wissen(caption="AUTOTEST_VerweistAufAndereId", inhalt=f"<p>{{LINKURL}}{ziel_id}9</p>")

    code, data = api.delete("tools", f"wissen-api.php?action=wissen/delete/{ziel_id}")
    assert code == 200, data
