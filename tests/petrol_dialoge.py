"""Direkt mit Python und Playwright (Chromium) ausführen. Keine Datenbank nötig."""
from pathlib import Path

from playwright.sync_api import sync_playwright

VS = Path(__file__).resolve().parents[1] / "vs"


def pruefen(page, breite, hoehe):
    page.set_viewport_size({"width": breite, "height": hoehe})
    for aktion in ("Escape", "Enter", "Löschen", "Eingabe", "Abbruch"):
        eingabe = aktion in ("Eingabe", "Abbruch")
        page.focus("#start")
        page.evaluate("""eingabe => {
            const vm = app26Mixin.methods;
            window.result = eingabe ? vm.promptText('Neue Terminart')
                : vm.confirmText('<img src=x>\\n' + 'Name'.repeat(800), 'Löschen');
        }""", eingabe)
        page.wait_for_selector(".modal input:focus" if eingabe else ".modal-footer button:focus")
        assert page.evaluate("""() => [...document.querySelectorAll('.modal, .modal-body, .modal-footer')]
            .every(el => el.scrollWidth <= el.clientWidth && el.getBoundingClientRect().bottom <= innerHeight)""")
        if eingabe:
            erwartet = None
            if aktion == "Abbruch":
                page.keyboard.press("Escape")
            else:
                page.fill(".modal input", "  ")
                page.keyboard.press("Enter")
                assert page.locator(".modal input:invalid").count() == 1
                page.fill(".modal input", "  Untersuchung  ")
                page.keyboard.press("Enter")
                erwartet = "Untersuchung"
        else:
            assert page.locator(".modal img").count() == 0
            assert page.locator(":focus").inner_text() == "Abbrechen"
            erwartet = aktion == "Löschen"
            if erwartet:
                page.click(".modal .btn-danger")
            else:
                page.keyboard.press(aktion)
        page.wait_for_selector(".modal", state="detached")
        assert page.evaluate("window.result") == erwartet
        assert page.locator("#start:focus").count() == 1


if __name__ == "__main__":
    with sync_playwright() as pw:
        browser = pw.chromium.launch()
        page = browser.new_page(has_touch=True)
        page.set_default_timeout(4000)
        page.set_content('<!doctype html><button id="start">Start</button>')
        for datei in ("node_modules/bootstrap/dist/css/bootstrap.min.css", "vs_office_inc/app.css"):
            page.add_style_tag(path=VS / datei)
        for datei in ("node_modules/bootstrap/dist/js/bootstrap.bundle.min.js", "vs_office_inc/app.js"):
            page.add_script_tag(path=VS / datei)
        for groesse in [(390, 844), (768, 1024), (1024, 768), (1440, 900)]:
            pruefen(page, *groesse)
        browser.close()
