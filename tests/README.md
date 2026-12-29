# Regressionstests

Schwarzkasten-Tests gegen die laufenden REST-APIs der `*.php`-Seiten
(`vs/kartei/karteikarte-api.php`, `vs/kartei/kartei-api.php`,
`vs/tools/lagerbestand-api.php`). Ziel: Business-Regeln der
früheren Oberfläche, die beim Neubau entdeckt und
übernommen wurden (z.B. "Loeschen nur ohne Rechnung"), als feste Testfaelle
festhalten, damit sie bei zukuenftigen Aenderungen nicht wieder verloren
gehen.

## Voraussetzungen

- Die Docker-Umgebung muss laufen (`docker compose up`, siehe
  `docker-compose.yml` im Repo-Root) mit der "demo"-Datenbank.
- Die Tests verlassen sich auf den festen demo-data.sql-Datenbestand (siehe
  `FIXTURE_*`-Konstanten in `conftest.py`, z.B. "Patient 1 = Bella hat eine
  Behandlung mit bereits erstellter Rechnung"). Wurde die Demo-DB stark
  veraendert, muessen diese Konstanten angepasst werden.

## Setup

```bash
cd tests
python3 -m venv .venv
.venv/bin/pip install -r requirements.txt
```

## Ausfuehren

```bash
cd tests
.venv/bin/pytest -v
```

Optional ueber Umgebungsvariablen konfigurierbar (Defaults siehe
`conftest.py`): `VETSOFT_TEST_BASE_URL`, `VETSOFT_TEST_DB`,
`VETSOFT_TEST_USER`, `VETSOFT_TEST_PW`.

## Prinzipien (bitte beim Erweitern beibehalten)

- **Kein Raw-SQL.** Tests legen Daten ausschliesslich ueber die App-eigenen
  Endpunkte an und loeschen sie ueber die App-eigenen delete-Endpunkte
  wieder (siehe `scratch_besitzer`/`scratch_patient`/`scratch_behandlung` in
  `conftest.py`). Die Röntgen-Worklist verwendet dafür
  `roe_worklist-api.php?action=roe_worklist/delete/{id}`.
- **Praefix `AUTOTEST_`** fuer alle selbst angelegten Besitzer/Patienten, für
  den Fall, dass ein Testlauf abbricht. `cleanup_leftover_autotest_data.py`
  raeumt das nach so einem Abbruch nachtraeglich auf (ebenfalls nur ueber
  App-Endpunkte).
- **Jede neue Business-Regel bekommt hier einen Testfall** - das
  ist der eigentliche Zweck dieses Ordners.

## Umfang

Deckt aktuell ab: Behandlung loeschen/kopieren (inkl. Rechnung-/
Abhaengigkeits-Sperre), Leistungen loeschen (Rechnung-Sperre), Besitzer/
Patient loeschen (Abhaengigkeits-Sperre), Besitzerwechsel, Foto-Upload,
Textbaustein-/Mustertext-Mail-Merge, Roentgen-Worklist, Lagerbestand-Bilanz,
Medikament-Ausbuchung und Verfügbarkeit, Rückrufe aus Behandlungen sowie die geschützte
Lager-/Verfügbarkeitsbereinigung im Migrationstool.

Nicht abgedeckt: Abrechnung/Rechnung (noch nicht auf 26 umgestellt, siehe
Projekt-Roadmap), GDT-Geraeteanbindung (nur pruefbar mit aktivierter
"digital"-Konfiguration und existierendem GDT-Verzeichnis, in dieser
Umgebung nicht gegeben).

## Geräte ohne angeschlossene Hardware prüfen

Im Projektordner bei laufendem Docker-Compose-System `bash ci/geraete.sh`
starten. Der Test verwendet die Demo-Datenbank und einen temporären
PHP-Container mit eigenem Webserver auf der internen Loopback-Adresse.
Die Dateien unter `vsdata` liegen nur für diesen Lauf im Arbeitsspeicher.
Damit erreichen XML-Aufträge und Röntgen-Trigger keine Gerätefreigabe.
Die Rechte und Modulschalter in der Demo gelten weiter. Während des Tests
keine anderen Tests mit denselben Demo-Daten ausführen.

Die Tests prüfen den Dateiaustausch, die API-Rechte, die Worklist und
DICOM-Pfade. Für die Abnahme der Host-Dienste sind die beiden
systemd-Tests in `test_roentgen_import_26.py` auf einem entsprechend
eingerichteten Testrechner vorgesehen.
