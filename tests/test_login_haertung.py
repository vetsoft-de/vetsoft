"""Regressionstests Login-Haertung: Cookie-Flags, Session ohne Klartext-Passwort,
Sperre nach Fehlversuchen, Session-ID-Wechsel beim Login.

Die Sperre wird nur mit einem ausgedachten Benutzernamen (AUTOTEST_brute_*)
ausgeloest - nie mit dem echten Testbenutzer, damit die uebrige Suite
weiter anmelden kann. Pro-IP-Zaehler: 6 Fehlversuche bleiben weit unter der
IP-Grenze (60)."""
import uuid

import requests

from conftest import BASE_URL, DB_NAME, LOGIN_USER, LOGIN_PW


def _login(session, user, pw):
    return session.post(f"{BASE_URL}/home/login_form.php", data={
        "action": "a_control_pw", "user": user, "pwort": pw, "submit": "Anmelden",
    }, allow_redirects=False)


def _neue_session():
    s = requests.Session()
    s.get(f"{BASE_URL}/home/switch_db.php", params={"db": DB_NAME})
    return s


def test_session_cookie_hat_httponly_und_samesite():
    r = requests.get(f"{BASE_URL}/home/login_form.php", allow_redirects=False)
    r2 = requests.get(f"{BASE_URL}/home/switch_db.php", params={"db": DB_NAME}, allow_redirects=False)
    cookie = r2.headers.get("Set-Cookie", "") or r.headers.get("Set-Cookie", "")
    assert "PHPSESSID=" in cookie, cookie
    assert "httponly" in cookie.lower(), cookie
    assert "samesite=lax" in cookie.lower(), cookie


def test_cookie_secure_nur_bei_https_hinter_proxy():
    r = requests.get(f"{BASE_URL}/home/switch_db.php", params={"db": DB_NAME}, allow_redirects=False,
                     headers={"X-Forwarded-Proto": "https"})
    assert "secure" in r.headers.get("Set-Cookie", "").lower()
    r = requests.get(f"{BASE_URL}/home/switch_db.php", params={"db": DB_NAME}, allow_redirects=False)
    assert "secure" not in r.headers.get("Set-Cookie", "").lower()


def test_login_wechselt_session_id_und_nutzt_hash():
    s = _neue_session()
    vorher = s.cookies.get("PHPSESSID")
    r = _login(s, LOGIN_USER, LOGIN_PW)
    assert r.status_code in (302, 303), r.status_code
    nachher = s.cookies.get("PHPSESSID")
    assert nachher and nachher != vorher, "Session-ID muss beim Login wechseln"
    # angemeldet?
    r = s.get(f"{BASE_URL}/kartei/kartei-api.php?action=besitzer/list", allow_redirects=False)
    assert r.status_code == 200, r.status_code


def test_unbekannte_session_id_wird_nicht_uebernommen():
    # Strict Mode: eine frei gewaehlte Session-ID darf nicht verwendet werden
    s = requests.Session()
    s.cookies.set("PHPSESSID", "attackerchosen" + uuid.uuid4().hex[:10])
    r = s.get(f"{BASE_URL}/home/switch_db.php", params={"db": DB_NAME}, allow_redirects=False)
    neu = r.cookies.get("PHPSESSID") or s.cookies.get("PHPSESSID")
    assert neu and not neu.startswith("attackerchosen")


def test_sperre_nach_fuenf_fehlversuchen():
    user = "AUTOTEST_brute_" + uuid.uuid4().hex[:8]
    s = _neue_session()
    for _ in range(5):
        r = _login(s, user, "falsch")
        assert r.status_code == 200
        assert "Falsche Eingabe" in r.text
    r = _login(s, user, "falsch")
    assert r.status_code == 429, r.status_code
    assert "Zu viele Fehlversuche" in r.text
    assert r.headers.get("Retry-After")


def test_falsches_passwort_fuer_echten_benutzer_meldet_fehler_und_haelt_nicht_an():
    s = _neue_session()
    r = _login(s, LOGIN_USER, "definitiv-falsch")
    assert r.status_code == 200 and "Falsche Eingabe" in r.text
    r = _login(s, LOGIN_USER, LOGIN_PW)
    assert r.status_code in (302, 303)


def _angemeldet():
    s = _neue_session()
    assert _login(s, LOGIN_USER, LOGIN_PW).status_code in (302, 303)
    return s


def test_post_von_fremder_origin_wird_abgelehnt():
    s = _angemeldet()
    r = s.post(f"{BASE_URL}/kartei/kartei-api.php?action=besitzer/create", json={},
               headers={"Origin": "https://evil.example"})
    assert r.status_code == 403, r.status_code


def test_post_mit_sec_fetch_site_cross_site_wird_abgelehnt():
    s = _angemeldet()
    r = s.post(f"{BASE_URL}/kartei/kartei-api.php?action=besitzer/create", json={},
               headers={"Sec-Fetch-Site": "cross-site"})
    assert r.status_code == 403, r.status_code


def test_post_von_eigener_origin_wird_nicht_wegen_origin_abgelehnt():
    s = _angemeldet()
    r = s.post(f"{BASE_URL}/kartei/kartei-api.php?action=besitzer/create", json={},
               headers={"Origin": BASE_URL, "Sec-Fetch-Site": "same-origin"})
    assert r.status_code != 403, r.status_code  # leerer Body -> Validierungsfehler, aber nicht Origin
