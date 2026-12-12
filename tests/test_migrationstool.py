"""
Regressionstests fuer das Migrationstool (vs/admin/migrationstool-api.php).

Sicherheitskritisch (fuehrt Roh-SQL-Dateien aus vs/tools/sql/ aus) - deshalb
hart auf is_sysadmin gegated. Testet auf der echten Test-DB ("demo" -> DB
"vetsoft") gegen die tatsaechlich vorhandenen Migrationsdateien; Anwenden
selbst wird hier NICHT getestet (die Dateien sind idempotent, ein
versehentlicher Doppel-Testlauf waere zwar harmlos, aber es gibt kein
eigenes Test-only-Cleanup fuer vs_migration_log - deshalb bewusst nur
Lese-/Berechtigungs-/Validierungspfade abgedeckt).
"""


def test_list_ohne_sysadmin_wird_abgelehnt(api):
    code, data = api.get("admin", "migrationstool-api.php?action=migration/list")
    assert code == 403, data


def test_list_als_sysadmin_zeigt_vorhandene_dateien(api_umsatz):
    code, data = api_umsatz.get("admin", "migrationstool-api.php?action=migration/list")
    assert code == 200, data
    assert "database" in data
    names = [m["filename"] for m in data["migrations"]]
    assert "2026-07-20_scilvip_anbindung.sql" in names
    assert "2026-07-23_dsfinvk_export.sql" in names
    for m in data["migrations"]:
        assert "sql" in m and len(m["sql"]) > 0


def test_apply_unbekannte_datei_wird_abgelehnt(api_umsatz):
    code, data = api_umsatz.post_json("admin", "migrationstool-api.php?action=migration/apply/../../../../etc/passwd", {})
    assert code == 404, data


def test_apply_ohne_sysadmin_wird_abgelehnt(api):
    code, data = api.post_json("admin", "migrationstool-api.php?action=migration/apply/2026-07-20_scilvip_anbindung.sql", {})
    assert code == 403, data
