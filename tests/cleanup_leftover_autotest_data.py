#!/usr/bin/env python3
"""
Sicherheitsnetz: entfernt Datensaetze mit dem Praefix "AUTOTEST_", falls ein
Testlauf abgebrochen wurde und die Teardown-Fixtures in conftest.py deshalb
nicht laufen konnten. Nutzt ausschliesslich die App-eigenen delete-Endpunkte
(kein Raw-SQL) - genau wie die Tests selbst.

Rechnung/Zahlung/Storno (tests/test_rechnung_bezahlung.py,
test_rechnung_storno.py): dafuer zuerst rechnung/test_cleanup aufrufen (siehe
rechnung-api.php - serverseitig hart an den AUTOTEST_-Namenspraefix
gekoppelter Test-only-Endpunkt), BEVOR Behandlungen/Patienten/Besitzer
geloescht werden - sonst blockiert die bewusst unveraendert strenge
kann_loeschen-Regel (siehe "Review-Punkt" im Plan) das Aufraeumen.

Aufruf: python3 cleanup_leftover_autotest_data.py
"""
import sys
from conftest import BASE_URL, Api, LOGIN_USER, LOGIN_PW, DB_NAME
import requests


def main():
    s = requests.Session()
    s.get(f"{BASE_URL}/home/switch_db.php", params={"db": DB_NAME})
    r = s.post(f"{BASE_URL}/home/login_form.php", data={
        "action": "a_control_pw", "user": LOGIN_USER, "pwort": LOGIN_PW, "submit": "Anmelden",
    })
    if r.status_code != 200:
        print("Login fehlgeschlagen - laeuft die Docker-Umgebung?")
        sys.exit(1)
    api = Api(s)

    removed = 0

    code, besitzer = api.get("kartei", "kartei-api.php?action=besitzer/list&q=AUTOTEST_")
    besitzer = besitzer if code == 200 else []

    for b in besitzer:
        code, data = api.delete("rechnung", f"rechnung-api.php?action=rechnung/test_cleanup&besitzer_id={b['id']}")
        if code == 200:
            print(f"Besitzer {b['id']} ({b['name']}): Rechnungen/Zahlungen/TSE-Spuren entfernt ({data.get('removed', 0)})")

        code, patients = api.get("kartei", f"kartei-api.php?action=patient/list&besitzer_id={b['id']}")
        for p in patients if code == 200 else []:
            code, behandlungen = api.get("kartei", f"karteikarte-api.php?action=behandlung/list&patient_id={p['id']}")
            for beh in behandlungen if code == 200 else []:
                code, positions = api.get("kartei", f"karteikarte-api.php?action=behposition/list&behandlung_id={beh['id']}")
                if code == 200 and isinstance(positions, dict):
                    for pos in positions.get("items", []):
                        api.delete("kartei", f"karteikarte-api.php?action=behposition/delete/{pos['id']}")
                code, _ = api.delete("kartei", f"karteikarte-api.php?action=behandlung/delete/{beh['id']}")
                print(f"  Behandlung {beh['id']}: {'geloescht' if code == 200 else 'FEHLGESCHLAGEN'}")
                removed += code == 200

            code, _ = api.delete("kartei", f"kartei-api.php?action=patient/delete/{p['id']}")
            print(f"  Patient {p['id']} ({p['name']}): {'geloescht' if code == 200 else 'FEHLGESCHLAGEN - hat evtl. noch Behandlungen'}")
            removed += code == 200

        code, _ = api.delete("kartei", f"kartei-api.php?action=besitzer/delete/{b['id']}")
        print(f"Besitzer {b['id']} ({b['name']}): {'geloescht' if code == 200 else 'FEHLGESCHLAGEN - hat evtl. noch Patienten'}")
        removed += code == 200

    # Patienten mit AUTOTEST_-Praefix ohne (mehr auffindbaren) Besitzer-Treffer
    # oben (z.B. falls der Besitzername selbst nicht mit AUTOTEST_ begann).
    code, patients = api.get("kartei", "kartei-api.php?action=patient/list&q=AUTOTEST_")
    for p in patients if code == 200 else []:
        code, _ = api.delete("kartei", f"kartei-api.php?action=patient/delete/{p['id']}")
        print(f"Patient {p['id']} ({p['name']}): {'geloescht' if code == 200 else 'FEHLGESCHLAGEN - hat evtl. noch Behandlungen'}")
        removed += code == 200

    print(f"\n{removed} Datensaetze entfernt.")
    print("Hinweis: Roentgenbilder/Dokumente/Laborwerte mit dem AUTOTEST-Praefix")
    print("muessen manuell geprueft werden, falls ein Test zwischen deren Anlage")
    print("und Aufraeumen abgebrochen ist (selten, da die Fixtures try/finally-")
    print("artig aufraeumen).")


if __name__ == "__main__":
    main()
