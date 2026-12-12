"""
Regressionstests fuer den "Praeparate bereinigen"-Reiter im Migrationstool
(vs/admin/migrationstool-api.php, Modul praeparat_bereinigung).

Hintergrund: vs_med_typ ("Praeparat", z.B. "Stronghold 60mg") und vs_medikament
("Abgabeeinheit", z.B. "Stronghold 60mg 3er-Pack") stehen in einer echten
1:n-Beziehung, wurden in den echten Bestandsdaten aber fast durchgaengig 1:1
angelegt (jede Abgabeeinheit bekam ihr eigenes Praeparat). Dieses Werkzeug
schlaegt Zusammenfuehrungs-Kandidaten vor (gleicher Namens-Praefix samt
fuehrender Zahl/Wirkstaerke, gleicher Lieferant, gleiche Art) und fuehrt sie
nach Bestaetigung zusammen (UPDATE vs_medikament.med_typ_id + DELETE
vs_med_typ) - admin-gated (is_sysadmin), rein additiv/reversibel nur ueber
eine DB-Ruecksicherung.

Der wichtigste Einzeltest hier ist
test_vorschlaege_trennt_unterschiedliche_wirkstaerken_und_praeparate: er
prueft direkt die Sicherheitseigenschaft, die den ganzen Umbau ueberhaupt
erst vertretbar macht (Stronghold/Stronghold-plus bzw. unterschiedliche
Wirkstaerken duerfen NIE im selben Vorschlag landen).
"""
import pytest


@pytest.fixture
def autotest_praeparate(api_umsatz):
    """Legt eine Reihe von AUTOTEST_-Praeparaten (vs_med_typ) an, die die
    Gruppierungslogik gezielt herausfordern, und raeumt sie danach wieder
    auf (inkl. etwaiger noch verbliebener Abgabeeinheiten)."""
    created_med_typ_ids = []
    created_medikament_ids = []

    def _create_med_typ(bezeichnung, **overrides):
        payload = {"bezeichnung": bezeichnung, "art": "F"}
        payload.update(overrides)
        code, data = api_umsatz.post_json("stamm", "zentral-api.php?action=med_typ/create", payload)
        assert code == 201, data
        med_typ_id = int(data["id"])
        created_med_typ_ids.append(med_typ_id)
        return med_typ_id

    def _create_medikament(bezeichnung, med_typ_id, **overrides):
        payload = {"bezeichnung": bezeichnung, "med_typ_id": med_typ_id}
        payload.update(overrides)
        code, data = api_umsatz.post_json("stamm", "zentral-api.php?action=medikament/create", payload)
        assert code == 201, data
        medikament_id = int(data["id"])
        created_medikament_ids.append(medikament_id)
        return medikament_id

    yield _create_med_typ, _create_medikament

    for mid in created_medikament_ids:
        api_umsatz.delete("stamm", f"zentral-api.php?action=medikament/delete/{mid}")
    for tid in created_med_typ_ids:
        # Kann bereits durch einen Zusammenfuehren-Testlauf geloescht worden
        # sein - Ergebnis hier bewusst ignorieren.
        api_umsatz.delete("stamm", f"zentral-api.php?action=med_typ/delete/{tid}")


def _vorschlaege(api_umsatz):
    code, data = api_umsatz.get("admin", "migrationstool-api.php?action=praeparat_bereinigung/vorschlaege")
    assert code == 200, data
    return data


def _finde_gruppe(vorschlaege, bezeichnungen):
    """Findet die Vorschlagsgruppe, deren Mitglieder-Bezeichnungen exakt der
    gegebenen Menge entsprechen."""
    gesucht = set(bezeichnungen)
    for g in vorschlaege:
        if {m["bezeichnung"] for m in g["mitglieder"]} == gesucht:
            return g
    return None


def test_normaler_user_bekommt_403_bei_vorschlaege(api):
    code, data = api.get("admin", "migrationstool-api.php?action=praeparat_bereinigung/vorschlaege")
    assert code == 403, data


def test_normaler_user_bekommt_403_bei_zusammenfuehren(api):
    code, data = api.post_json(
        "admin", "migrationstool-api.php?action=praeparat_bereinigung/zusammenfuehren",
        {"source_med_typ_id": 1, "target_med_typ_id": 2},
    )
    assert code == 403, data


def test_vorschlaege_gruppiert_gleiche_wirkstaerke_trotz_abweichender_schreibweise(api_umsatz, autotest_praeparate):
    _create_med_typ, _ = autotest_praeparate
    a = _create_med_typ("AUTOTEST_Praep 10mg")
    b = _create_med_typ("AUTOTEST_Praep 10 mg 2er Pack")

    gruppe = _finde_gruppe(_vorschlaege(api_umsatz), ["AUTOTEST_Praep 10mg", "AUTOTEST_Praep 10 mg 2er Pack"])
    assert gruppe is not None
    ids = {m["id"] for m in gruppe["mitglieder"]}
    assert ids == {a, b}


def test_vorschlaege_trennt_unterschiedliche_wirkstaerken_und_praeparate(api_umsatz, autotest_praeparate):
    """Der wichtigste Einzeltest im ganzen Vorhaben: unterschiedliche
    Wirkstaerken (10mg vs. 20mg) UND unterschiedliche Formulierungen
    ("AUTOTEST_Praep" vs. "AUTOTEST_Praep plus") duerfen NIE im selben
    Vorschlag landen - genau das waere bei "Stronghold"/"Stronghold plus"
    bzw. "Stronghold 60mg"/"Stronghold 120mg" in den echten Daten der
    Fall."""
    _create_med_typ, _ = autotest_praeparate
    _create_med_typ("AUTOTEST_Praep 10mg")
    _create_med_typ("AUTOTEST_Praep 20mg")
    _create_med_typ("AUTOTEST_Praep plus 10mg")

    vorschlaege = _vorschlaege(api_umsatz)

    # Keine Gruppe darf sowohl "10mg" als auch "20mg" enthalten.
    for g in vorschlaege:
        bezeichnungen = {m["bezeichnung"] for m in g["mitglieder"]}
        if "AUTOTEST_Praep 10mg" in bezeichnungen:
            assert "AUTOTEST_Praep 20mg" not in bezeichnungen, g
            assert "AUTOTEST_Praep plus 10mg" not in bezeichnungen, g

    # Jede der drei Bezeichnungen darf hoechstens zusammen mit sich selbst
    # (keine weitere Zusammenfuehrungs-Kandidatur) auftauchen, da hier fuer
    # jede genau ein einzelnes, unverwechselbares Praeparat angelegt wurde.
    assert _finde_gruppe(vorschlaege, ["AUTOTEST_Praep 10mg", "AUTOTEST_Praep 20mg"]) is None
    assert _finde_gruppe(vorschlaege, ["AUTOTEST_Praep 10mg", "AUTOTEST_Praep plus 10mg"]) is None


def test_vorschlaege_trennt_unterschiedliche_lieferanten(api_umsatz, autotest_praeparate):
    _create_med_typ, _ = autotest_praeparate
    _create_med_typ("AUTOTEST_Praep 30mg", lieferant_id=None)
    code, lieferant = api_umsatz.post_json("stamm", "lieferant-api.php?action=lieferant/create", {
        "name": "AUTOTEST_PraepLieferant",
    })
    assert code == 201, lieferant
    med_typ_mit_lieferant = None
    try:
        med_typ_mit_lieferant = _create_med_typ("AUTOTEST_Praep 30mg 10er Pack", lieferant_id=lieferant["id"])
        gruppe = _finde_gruppe(_vorschlaege(api_umsatz), ["AUTOTEST_Praep 30mg", "AUTOTEST_Praep 30mg 10er Pack"])
        assert gruppe is None
    finally:
        # Praeparat vor dem Lieferanten loeschen - sonst blockiert die
        # Verknuepfung das Loeschen und der Lieferant bleibt liegen.
        if med_typ_mit_lieferant:
            api_umsatz.delete("stamm", f"zentral-api.php?action=med_typ/delete/{med_typ_mit_lieferant}")
        api_umsatz.delete("stamm", f"lieferant-api.php?action=lieferant/delete/{lieferant['id']}")


def test_zusammenfuehren_haengt_abgabeeinheiten_um_und_loescht_quelle(api_umsatz, autotest_praeparate):
    _create_med_typ, _create_medikament = autotest_praeparate
    quelle_id = _create_med_typ("AUTOTEST_Praep 40mg")
    ziel_id = _create_med_typ("AUTOTEST_Praep 40 mg 5er Pack")
    med_id = _create_medikament("AUTOTEST_Praep Abgabe", quelle_id)

    code, data = api_umsatz.post_json(
        "admin", "migrationstool-api.php?action=praeparat_bereinigung/zusammenfuehren",
        {"source_med_typ_id": quelle_id, "target_med_typ_id": ziel_id},
    )
    assert code == 200, data
    assert data["success"] is True

    code, med = api_umsatz.get("stamm", "zentral-api.php?action=medikament/list")
    assert code == 200, med
    verschoben = next(m for m in med if int(m["id"]) == med_id)
    assert int(verschoben["med_typ_id"]) == ziel_id
    # Bezeichnung darf sich nicht aendern - TAMG/HIT-Meldungen matchten bis
    # 2026-10 ueber exakten Textabgleich (seitdem ueber die medikament_id,
    # siehe kartei/tamg-meldungen-api.php).
    assert verschoben["bezeichnung"] == "AUTOTEST_Praep Abgabe"

    code, med_typ_liste = api_umsatz.get("stamm", "zentral-api.php?action=med_typ/list")
    assert code == 200, med_typ_liste
    verbleibende_ids = {int(t["id"]) for t in med_typ_liste}
    assert quelle_id not in verbleibende_ids
    assert ziel_id in verbleibende_ids
    # Ohne neue_bezeichnung im Request bleibt die Bezeichnung des Ziels
    # unveraendert.
    ziel = next(t for t in med_typ_liste if int(t["id"]) == ziel_id)
    assert ziel["bezeichnung"] == "AUTOTEST_Praep 40 mg 5er Pack"


def test_vorschlaege_liefert_generischen_namensvorschlag_bei_erkennbarer_einheit(api_umsatz, autotest_praeparate):
    _create_med_typ, _ = autotest_praeparate
    _create_med_typ("AUTOTEST_Praep 70mg")
    _create_med_typ("AUTOTEST_Praep 70 mg 2er Pack")

    gruppe = _finde_gruppe(_vorschlaege(api_umsatz), ["AUTOTEST_Praep 70mg", "AUTOTEST_Praep 70 mg 2er Pack"])
    assert gruppe is not None
    assert gruppe["vorschlag_bezeichnung"] == "AUTOTEST_Praep 70mg"


def test_vorschlaege_liefert_keinen_namensvorschlag_bei_gewichtsbereich(api_umsatz, autotest_praeparate):
    """Bei Gewichtsbereichen wie '2,5-5 kg' folgt keine erkennbare Einheit
    direkt auf die erste Zahl - hier soll kein (potenziell falscher)
    Vorschlag gemacht werden, siehe Kommentar bei
    praeparat_bereinigung_generischer_name()."""
    _create_med_typ, _ = autotest_praeparate
    _create_med_typ("AUTOTEST_Praep 2,5-5 kg")
    _create_med_typ("AUTOTEST_Praep 2,5-5kg 6 Stück")

    gruppe = _finde_gruppe(_vorschlaege(api_umsatz), ["AUTOTEST_Praep 2,5-5 kg", "AUTOTEST_Praep 2,5-5kg 6 Stück"])
    assert gruppe is not None
    assert gruppe["vorschlag_bezeichnung"] is None


def test_zusammenfuehren_mit_neuer_bezeichnung_benennt_nur_das_ziel_um(api_umsatz, autotest_praeparate):
    _create_med_typ, _create_medikament = autotest_praeparate
    quelle_id = _create_med_typ("AUTOTEST_Praep 80mg 3er Pack")
    ziel_id = _create_med_typ("AUTOTEST_Praep 80 mg 6er Pack")
    med_id = _create_medikament("AUTOTEST_Praep Umbenannt Abgabe", quelle_id)

    code, data = api_umsatz.post_json(
        "admin", "migrationstool-api.php?action=praeparat_bereinigung/zusammenfuehren",
        {"source_med_typ_id": quelle_id, "target_med_typ_id": ziel_id, "neue_bezeichnung": "AUTOTEST_Praep 80mg"},
    )
    assert code == 200, data

    code, med_typ_liste = api_umsatz.get("stamm", "zentral-api.php?action=med_typ/list")
    assert code == 200, med_typ_liste
    ziel = next(t for t in med_typ_liste if int(t["id"]) == ziel_id)
    assert ziel["bezeichnung"] == "AUTOTEST_Praep 80mg"

    # Die Bezeichnung der verschobenen Abgabeeinheit bleibt unangetastet -
    # nur vs_med_typ.bezeichnung des Ziels wird geaendert.
    code, med = api_umsatz.get("stamm", "zentral-api.php?action=medikament/list")
    assert code == 200, med
    verschoben = next(m for m in med if int(m["id"]) == med_id)
    assert verschoben["bezeichnung"] == "AUTOTEST_Praep Umbenannt Abgabe"
    assert int(verschoben["med_typ_id"]) == ziel_id


def test_zusammenfuehren_ohne_ziel_liefert_422(api_umsatz, autotest_praeparate):
    _create_med_typ, _ = autotest_praeparate
    quelle_id = _create_med_typ("AUTOTEST_Praep 50mg")
    code, data = api_umsatz.post_json(
        "admin", "migrationstool-api.php?action=praeparat_bereinigung/zusammenfuehren",
        {"source_med_typ_id": quelle_id},
    )
    assert code == 422, data


def test_zusammenfuehren_identische_ids_liefert_422(api_umsatz, autotest_praeparate):
    _create_med_typ, _ = autotest_praeparate
    quelle_id = _create_med_typ("AUTOTEST_Praep 60mg")
    code, data = api_umsatz.post_json(
        "admin", "migrationstool-api.php?action=praeparat_bereinigung/zusammenfuehren",
        {"source_med_typ_id": quelle_id, "target_med_typ_id": quelle_id},
    )
    assert code == 422, data


def test_zusammenfuehren_unbekanntes_ziel_liefert_404(api_umsatz, autotest_praeparate):
    _create_med_typ, _ = autotest_praeparate
    quelle_id = _create_med_typ("AUTOTEST_Praep 70mg")
    code, data = api_umsatz.post_json(
        "admin", "migrationstool-api.php?action=praeparat_bereinigung/zusammenfuehren",
        {"source_med_typ_id": quelle_id, "target_med_typ_id": 999999999},
    )
    assert code == 404, data
