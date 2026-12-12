"""
Regressionstests fuer das Wartezimmer (vs/tools/wartezimmer-api.php).

Wartezimmer ist praxisweit wie Kassenbewegung (siehe test_kassenbewegung.py),
aber - anders als dort - ueber besitzer_id an vs_besitzer gebunden. Testdaten
laufen deshalb ueber die bestehende scratch_besitzer-Fixture (AUTOTEST_-
Praefix, siehe conftest.py) statt eines eigenen test_cleanup-Endpunkts.
"""
import pytest


@pytest.fixture
def scratch_wartezimmer(api):
    """Legt einen Wartezimmer-Eintrag an und entfernt ihn nach dem Test
    wieder ueber den App-eigenen delete-Endpunkt (idempotent - ein Test, der
    selbst schon loescht, macht daher nichts kaputt)."""
    created_ids = []

    def _create(besitzer_id, **overrides):
        payload = {"besitzer_id": besitzer_id, "ta": "EGAL", "status": "wartet auf Frau Walter"}
        payload.update(overrides)
        code, data = api.post_json("tools", "wartezimmer-api.php?action=wartezimmer/create", payload)
        assert code == 201, data
        created_ids.append(data["id"])
        return data["id"]

    yield _create

    for wid in created_ids:
        api.delete("tools", f"wartezimmer-api.php?action=wartezimmer/delete/{wid}")


def test_create_ankunft_und_memo_zeitstempel_stimmen_ueberein(api, scratch_besitzer, scratch_wartezimmer):
    # Regressionsfall: ankunft wurde zwischenzeitlich per SQL CURRENT_TIME
    # gesetzt, die erste Memo-Zeile per PHP date() - je nach Zeitzone der
    # DB-Session liefen beide auseinander. Beide muessen aus derselben
    # PHP-Quelle stammen.
    besitzer_id = scratch_besitzer()
    wartezimmer_id = scratch_wartezimmer(besitzer_id)

    code, item = api.get("tools", f"wartezimmer-api.php?action=wartezimmer/get/{wartezimmer_id}")
    assert code == 200
    assert item["ankunft"] in item["memo"]
    assert "hat die Praxis betreten" in item["memo"]


def test_liste_zeigt_neuen_eintrag(api, scratch_besitzer, scratch_wartezimmer):
    besitzer_id = scratch_besitzer(name="AUTOTEST_Wartend")
    wartezimmer_id = scratch_wartezimmer(besitzer_id)

    code, liste = api.get("tools", "wartezimmer-api.php?action=wartezimmer/list")
    assert code == 200
    assert any(w["id"] == wartezimmer_id for w in liste)


def test_liste_liefert_serverseitige_wartezeit(api, scratch_besitzer, scratch_wartezimmer):
    # wartezeit_min rechnet der Server (nicht der Browser), damit falsch
    # gestellte Uhren an Praxis-PCs die Anzeige nicht verfaelschen.
    besitzer_id = scratch_besitzer(name="AUTOTEST_Wartezeit")
    wartezimmer_id = scratch_wartezimmer(besitzer_id)

    code, liste = api.get("tools", "wartezimmer-api.php?action=wartezimmer/list")
    assert code == 200
    eintrag = next(w for w in liste if w["id"] == wartezimmer_id)
    assert eintrag["wartezeit_min"] in (0, 1)


def test_fehlender_besitzer_wird_abgelehnt(api):
    code, data = api.post_json("tools", "wartezimmer-api.php?action=wartezimmer/create", {
        "ta": "EGAL", "status": "wartet",
    })
    assert code == 422


def test_unbekannter_besitzer_wird_abgelehnt(api):
    code, data = api.post_json("tools", "wartezimmer-api.php?action=wartezimmer/create", {
        "besitzer_id": 999999999, "ta": "EGAL", "status": "wartet",
    })
    assert code == 422


def test_statuswechsel_haengt_memo_zeile_an(api, scratch_besitzer, scratch_wartezimmer):
    besitzer_id = scratch_besitzer()
    wartezimmer_id = scratch_wartezimmer(besitzer_id)

    code, item = api.get("tools", f"wartezimmer-api.php?action=wartezimmer/get/{wartezimmer_id}")
    memo_vorher = item["memo"]

    code, data = api.post_json("tools", f"wartezimmer-api.php?action=wartezimmer/update/{wartezimmer_id}", {
        "besitzer_id": besitzer_id, "ta": "EGAL", "status": "im OP", "_version": item["_version"],
    })
    assert code == 200, data

    code, item2 = api.get("tools", f"wartezimmer-api.php?action=wartezimmer/get/{wartezimmer_id}")
    assert item2["status"] == "im OP"
    assert item2["memo"].startswith(memo_vorher)
    assert "im OP" in item2["memo"][len(memo_vorher):]


def test_unveraenderter_status_haengt_keine_memo_zeile_an(api, scratch_besitzer, scratch_wartezimmer):
    besitzer_id = scratch_besitzer()
    wartezimmer_id = scratch_wartezimmer(besitzer_id, status="im OP")

    code, item = api.get("tools", f"wartezimmer-api.php?action=wartezimmer/get/{wartezimmer_id}")
    memo_vorher = item["memo"]

    code, data = api.post_json("tools", f"wartezimmer-api.php?action=wartezimmer/update/{wartezimmer_id}", {
        "besitzer_id": besitzer_id, "ta": "NOTFALL", "status": "im OP", "_version": item["_version"],
    })
    assert code == 200, data

    code, item2 = api.get("tools", f"wartezimmer-api.php?action=wartezimmer/get/{wartezimmer_id}")
    assert item2["ta"] == "NOTFALL"
    assert item2["memo"] == memo_vorher


def test_zusatztext_wird_an_memo_angehaengt(api, scratch_besitzer, scratch_wartezimmer):
    besitzer_id = scratch_besitzer()
    wartezimmer_id = scratch_wartezimmer(besitzer_id)

    code, item = api.get("tools", f"wartezimmer-api.php?action=wartezimmer/get/{wartezimmer_id}")

    code, data = api.post_json("tools", f"wartezimmer-api.php?action=wartezimmer/update/{wartezimmer_id}", {
        "besitzer_id": besitzer_id, "ta": "EGAL", "status": item["status"],
        "zusatz": "AUTOTEST_Zusatztext", "_version": item["_version"],
    })
    assert code == 200, data

    code, item2 = api.get("tools", f"wartezimmer-api.php?action=wartezimmer/get/{wartezimmer_id}")
    assert "AUTOTEST_Zusatztext" in item2["memo"]


def test_veraltete_version_wird_abgelehnt(api, scratch_besitzer, scratch_wartezimmer):
    besitzer_id = scratch_besitzer()
    wartezimmer_id = scratch_wartezimmer(besitzer_id)

    code, data = api.post_json("tools", f"wartezimmer-api.php?action=wartezimmer/update/{wartezimmer_id}", {
        "besitzer_id": besitzer_id, "ta": "EGAL", "status": "im OP", "_version": "veraltet",
    })
    assert code == 409


def test_status_exit_entfernt_eintrag_aus_der_liste_aber_nicht_aus_der_db(api, scratch_besitzer, scratch_wartezimmer):
    besitzer_id = scratch_besitzer()
    wartezimmer_id = scratch_wartezimmer(besitzer_id)

    code, item = api.get("tools", f"wartezimmer-api.php?action=wartezimmer/get/{wartezimmer_id}")
    code, data = api.post_json("tools", f"wartezimmer-api.php?action=wartezimmer/update/{wartezimmer_id}", {
        "besitzer_id": besitzer_id, "ta": "EGAL", "status": "exit", "_version": item["_version"],
    })
    assert code == 200, data

    code, liste = api.get("tools", "wartezimmer-api.php?action=wartezimmer/list")
    assert not any(w["id"] == wartezimmer_id for w in liste)

    # Kein Loeschen, nur Statuswechsel - einzeln weiterhin abrufbar.
    code, item2 = api.get("tools", f"wartezimmer-api.php?action=wartezimmer/get/{wartezimmer_id}")
    assert code == 200
    assert item2["status"] == "exit"


def test_delete_entfernt_eintrag(api, scratch_besitzer, scratch_wartezimmer):
    besitzer_id = scratch_besitzer()
    wartezimmer_id = scratch_wartezimmer(besitzer_id)

    code, _ = api.delete("tools", f"wartezimmer-api.php?action=wartezimmer/delete/{wartezimmer_id}")
    assert code == 200

    code, _ = api.get("tools", f"wartezimmer-api.php?action=wartezimmer/get/{wartezimmer_id}")
    assert code == 404


def test_meta_liefert_ta_und_status_optionen(api):
    code, data = api.get("tools", "wartezimmer-api.php?action=wartezimmer/meta")
    assert code == 200
    assert "EGAL" in data["ta_options"]
    assert "NOTFALL" in data["ta_options"]
    assert len(data["status_options"]) > 0


def test_seite_verlinkt_zur_karteikarte(api):
    # Regressionsfall (Nutzer-Hinweis 2026-08-06): "Verlinkung der
    # Karteikarte aus dem Wartezimmer fehlt, gab es im alten" - die Klassik
    # (wartezimmer.php) hatte pro Zeile ein Icon zu kartei.php?action=
    # a_karte_show_behandlung&besitzer_id=..., das fehlte in der neuen
    # Fassung komplett. Reiner Smoke-Test auf den serverseitig gerenderten
    # Vue-Template-Quelltext (wie test_puppy_26.py) - die eigentliche
    # Verlinkung/Navigation wurde per CDP im Browser gegen die demo-DB
    # verifiziert, das ist hier nicht nachstellbar (kein JS-Interpreter).
    code, html = api.get("tools", "wartezimmer.php")
    assert code == 200, html
    assert "../kartei/karteikarte.php?besitzer_id=" in html
    assert "Zur Karteikarte" in html
