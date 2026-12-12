"""
Regressionstests fuer die Textbaustein-/Mustertext-Mail-Merge
(merge_placeholders() in vs/kartei/karteikarte-api.php), genutzt von
behandlung/merge-textbaustein und behdoc/merge-mustertext.

Legt einen eigenen Textbaustein ueber die Stammdaten-API
(stamm/zentral-api.php, Modul "textbaustein") an, damit der Test nicht von
zufaellig vorhandenen/fehlenden Eintraegen abhaengt.
"""
from conftest import FIXTURE_PATIENT_ID, FIXTURE_BEHANDLUNG_OHNE_RECHNUNG, FIXTURE_BESITZER_ID


def _create_textbaustein(api, text):
    code, data = api.post_json("stamm", "zentral-api.php?action=textbaustein/create", {
        "bezeichnung": "AUTOTEST_Baustein", "typ": "Behandlung", "text": text,
    })
    assert code == 201, data
    return data["id"]


def test_merge_textbaustein_replaces_all_known_placeholders(api):
    text = "Termin am {HEUTE} fuer {PATNAME}, Besitzer {BESVORNAME} {BESNAME}."
    textbaustein_id = _create_textbaustein(api, text)
    try:
        code, lookups = api.get("kartei", "karteikarte-api.php?action=lookups")
        assert code == 200
        assert any(str(t["value"]) == str(textbaustein_id) for t in lookups["textbaustein"]), \
            "Textbaustein ist nicht im Lookup sichtbar"
        code, data = api.get(
            "kartei",
            f"karteikarte-api.php?action=behandlung/merge-textbaustein&textbaustein_id={textbaustein_id}"
            f"&besitzer_id={FIXTURE_BESITZER_ID}&patient_id={FIXTURE_PATIENT_ID}&behandlung_id={FIXTURE_BEHANDLUNG_OHNE_RECHNUNG}",
        )
        assert code == 200
        merged = data["text"]
        assert "{HEUTE}" not in merged
        assert "{PATNAME}" not in merged
        assert "{BESVORNAME}" not in merged
        assert "{BESNAME}" not in merged
        assert "Bella" in merged  # FIXTURE_PATIENT_ID's Name
    finally:
        api.delete("stamm", f"zentral-api.php?action=textbaustein/delete/{textbaustein_id}")
