-- TSE Phase 3 (TSE_ANALYSE_PLAN.md, Abschnitt 7): Einstellungen fuer die
-- korrigierte Belegabbildung.
--
-- versteuerung   'ist' oder 'soll' (§ 20 UStG). Bestimmt, wo bei Rechnungen
--                mit Teilzahlung die Umsatzsteuer steht:
--                  ist  -> bei der Zahlung (Forderungsaufloesung mit
--                          USt-Aufteilung, Forderungsentstehung ohne Betrag)
--                  soll -> bei der Rechnung (Forderungsentstehung mit
--                          USt-Aufteilung, Aufloesung nicht steuerbar)
--                Vorbelegt mit 'ist'; welche Art gilt, weiss die
--                Steuerberatung der Praxis.
-- tse_stichtag   Datum (JJJJ-MM-TT), ab dem die korrigierte Abbildung gilt:
--                Karte = unbar, neues Forderungsmodell, Anfangsbestand im
--                Folgeabschluss, Signatur der Karteikarten-Zahlungen,
--                Zahlart-Korrekturbeleg. LEER = alles bleibt wie bisher.
--                Bewusst leer vorbelegt: der Stichtag wird je Installation
--                gesetzt (sinnvoll: Tag nach einem Kassenabschluss) und in
--                der Verfahrensdokumentation vermerkt.
--
-- Idempotent.

INSERT INTO vs_config (var_name, var_value, var_default_value, description, var_type, allowed_values, delimiter, protected, menu_class, var_title)
SELECT 'versteuerung', 'ist', 'ist',
	'Umsatzsteuer nach vereinnahmten (ist) oder vereinbarten (soll) Entgelten, § 20 UStG. Steuert die TSE-Belege bei Teilzahlungen. Nur ist oder soll.',
	2, NULL, NULL, false, 'System:Kasse', 'Versteuerung (ist/soll):'
WHERE NOT EXISTS (SELECT 1 FROM vs_config WHERE var_name = 'versteuerung');

INSERT INTO vs_config (var_name, var_value, var_default_value, description, var_type, allowed_values, delimiter, protected, menu_class, var_title)
SELECT 'tse_stichtag', '', '',
	'Ab diesem Tag (JJJJ-MM-TT) gilt die korrigierte TSE-Abbildung (Karte unbar, Forderungen, Anfangsbestand, Karteikarten-Zahlungen). Leer = bisheriges Verhalten. In der Verfahrensdokumentation vermerken!',
	2, NULL, NULL, false, 'System:Kasse', 'TSE-Stichtag:'
WHERE NOT EXISTS (SELECT 1 FROM vs_config WHERE var_name = 'tse_stichtag');
