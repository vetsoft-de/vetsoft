"""Regressionstest: Patienten-/Praxisdaten und Abhaengigkeiten duerfen nie
direkt per HTTP abrufbar sein (nginx-Sperren in default.conf). Dokumente,
Fotos und Roentgenbilder laufen ausschliesslich ueber die angemeldeten APIs.

Prueft ohne Login und ohne vorhandene Dateien: nginx antwortet bei gesperrten
Pfaden immer 403 - auch wenn die Datei gar nicht existiert (404 waere ein
Hinweis, dass die Sperre fehlt)."""
import pytest
import requests

from conftest import BASE_URL

GESPERRT = [
    "vsdata/int_data/roentgen_ip1.jpg",
    "vsdata/ldt/EuroLyserAstm_1.xml",
    "int_data/online_users.txt",
    "Roentgen-Export_2026-11-14/protokoll.csv",
    "fisk_cli_v2/fisk_cli_lib_v2.php",
    "tse/fiskaly_dsfinvk_actions.php",
    "vendor/autoload.php",
    "templates/template_getrennte_rechnung_gesamt.html",
    "composer.json",
    "composer.lock",
    "package.json",
    "package-lock.json",
    "node_modules/.package-lock.json",
    "node_modules/postcss/package.json",
    "node_modules/irgendwas/test.php",
]

ERLAUBT = [
    "node_modules/vue/dist/vue.global.js",
    "node_modules/bootstrap/dist/css/bootstrap.min.css",
    "node_modules/bootstrap-icons/font/bootstrap-icons.css",
    "node_modules/vanillajs-datepicker/dist/css/datepicker-bs5.min.css",
    "node_modules/jquery/dist/jquery.min.js",
    "node_modules/@fontsource-variable/newsreader/wght.css",
    "vs_office_inc/app.css",
]


@pytest.mark.parametrize("pfad", GESPERRT)
def test_pfad_ist_gesperrt(pfad):
    r = requests.get(f"{BASE_URL}/{pfad}", allow_redirects=False)
    assert r.status_code == 403, f"/{pfad} liefert {r.status_code}"


@pytest.mark.parametrize("pfad", ERLAUBT)
def test_frontend_asset_bleibt_erreichbar(pfad):
    r = requests.get(f"{BASE_URL}/{pfad}", allow_redirects=False)
    assert r.status_code == 200, f"/{pfad} liefert {r.status_code}"
