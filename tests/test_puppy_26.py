"""
Smoke-Test fuer die Welpen-Wachstumskurve (vs/tools/welpenrechner.php).
Neben, nicht anstelle von tools/f_puppy.php (klassisch bleibt unveraendert).

Die eigentliche Berechnung (Gewichtsklassen-Tabelle, siehe Kopfkommentar in
welpenrechner.php) laeuft komplett clientseitig in JavaScript - kein eigenes
API-File, daher kein per-HTTP testbares Backend-Verhalten. Nur ein
Lade-Smoke-Test (faengt z.B. PHP-Syntaxfehler/fehlende Includes ab); die
Kurvenberechnung selbst wurde manuell per CDP gegen mehrere Gewichtsklassen
verifiziert (inkl. zweier dabei gefundener Fehler: ein 0.83/0.84-Verwechsler
und ein "max=4"-Tippfehler im Original, beide nur im Port korrigiert).
"""


def test_seite_laedt_erfolgreich(api):
    code, html = api.get("tools", "welpenrechner.php")
    assert code == 200, html
    assert "Welpen-Wachstumskurve" in html
