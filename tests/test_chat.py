"""
Regressionstests fuer den Praxis-Chat (vs/home/handlechat.php), den die
Startseite per v-html rendert: Text muss escaped ankommen, Schreiben nur per POST.
"""
import uuid

from conftest import BASE_URL

URL = f"{BASE_URL}/home/handlechat.php"


def test_chat_text_wird_escaped(http_session):
    marker = uuid.uuid4().hex[:8]
    r = http_session.post(URL, params={"action": "a_after_input"},
                          data={"text": f"AUTOTEST_{marker} <img src=x onerror=alert(1)> :-)"})
    assert r.status_code == 200, r.text
    html = r.json()["inner_html"]
    zeile = next(z for z in html.split("<br>") if f"AUTOTEST_{marker}" in z)
    assert "<img src=x" not in zeile
    assert "&lt;img src=x onerror=alert(1)&gt;" in zeile
    assert "smile.gif" in zeile  # Smileys funktionieren weiter


def test_chat_schreiben_per_get_abgelehnt(http_session):
    marker = uuid.uuid4().hex[:8]
    r = http_session.get(URL, params={"action": "a_after_input", "text": f"AUTOTEST_GET_{marker}"})
    assert r.status_code == 405, r.text
    r = http_session.get(URL, params={"action": "a_refresh"})
    assert f"AUTOTEST_GET_{marker}" not in r.json()["inner_html"]
