"""
Verfahrensdokumentation Kassensystem (vs/fisk_cli_v2/verfahrensdoku.php):
füllt die Vorlage aus der Test-DB (--db=demo) und einer Angaben-Datei.
Ohne Fiskaly-Abfrage (--ohne-fiskaly), schreibt nur in ein Temp-Verzeichnis.
"""
import os
import re
import shutil
import subprocess

import pytest

SKRIPT = os.path.join(os.path.dirname(__file__), "..", "vs", "fisk_cli_v2", "verfahrensdoku.php")

im_container = pytest.mark.skipif(
    shutil.which("php") is None or not os.path.isdir("/var/www/html/vs"),
    reason="nur im PHP-Container (Skript braucht dessen DB-Zugang)")


def _cli(*args):
    r = subprocess.run(["php", SKRIPT, *args], capture_output=True, text=True, timeout=120)
    return r.returncode, r.stdout + r.stderr


@pytest.mark.skipif(shutil.which("php") is None, reason="php nicht installiert")
def test_ohne_datenbankangabe_abgelehnt():
    code, out = _cli("--ohne-fiskaly")
    assert code == 2
    assert "--db=neu" in out


@im_container
def test_legt_angaben_vorlage_an_und_markiert_luecken(tmp_path):
    code, out = _cli("--db=demo", "--ohne-fiskaly", f"--ausgabe={tmp_path}")
    assert code == 0, out
    assert (tmp_path / "verfahrensdoku-angaben.ini").is_file()
    md = next(tmp_path.glob("verfahrensdoku_*.md")).read_text(encoding="utf-8")
    html = next(tmp_path.glob("verfahrensdoku_*.html")).read_text(encoding="utf-8")
    assert "{{" not in md and "}}" not in md, "Platzhalter nicht ersetzt"
    assert "[bitte ergänzen]" in md
    assert "<mark>[bitte ergänzen]</mark>" in html
    assert "Noch zu ergänzen" in out and "steuernummer" in out
    # Zahlenabschnitte sind Tabellen mit Jahreszeilen oder „(keine)“
    assert re.search(r"^\| (\d{4}|\(keine\)) \|", md, re.M)


@im_container
def test_angaben_werden_eingesetzt(tmp_path):
    angaben = tmp_path / "angaben.ini"
    angaben.write_text(
        'praxis_name = "AUTOTEST Praxis"\n'
        'steuernummer = "11/222/33333"\n'
        'chronik[] = "2026-12-11: Umzug | neuer Server"\n'
        'kontrollen = "Zeile eins\nZeile zwei"\n'
        'altlasten = nein\n', encoding="utf-8")
    code, out = _cli("--db=demo", "--ohne-fiskaly", f"--ausgabe={tmp_path}", f"--angaben={angaben}", "--stand=abc123")
    assert code == 0, out
    md = next(tmp_path.glob("verfahrensdoku_*.md")).read_text(encoding="utf-8")
    html = next(tmp_path.glob("verfahrensdoku_*.html")).read_text(encoding="utf-8")
    assert "**AUTOTEST Praxis**" in md
    assert "| Steuernummer | 11/222/33333 |" in md
    assert "| 11.12.2026 | Umzug \\| neuer Server |" in md
    assert "Zeile eins<br>\nZeile zwei" in md
    assert "Vetsoft-Stand abc123" in md
    assert "4.1 Erläuterung" not in md, "altlasten = nein blendet den Abschnitt aus"
    assert "<td>Umzug | neuer Server</td>" in html
    fehlend = out.split("Noch zu ergänzen", 1)[1]
    assert "steuernummer" not in fehlend and "inhaber" in fehlend


@im_container
def test_fehlende_angaben_datei_ist_fehler(tmp_path):
    code, out = _cli("--db=demo", "--ohne-fiskaly", f"--ausgabe={tmp_path}", f"--angaben={tmp_path}/fehlt.ini")
    assert code == 1
    assert "nicht gefunden" in out
