-- reset-demo-data.sql
--
-- Leert die Test-/Übungsdaten (Besitzer, Patienten, Behandlungen,
-- Rechnungen und alle abhängigen Tabellen) und befüllt sie neu mit
-- 5 kuratierten Beispiel-Besitzern, 7 Tieren, 2 Behandlungen und
-- 3 Rechnungen. Rührt keine anderen Tabellen an (Stammdaten,
-- Benutzer, Konfiguration etc. bleiben unverändert).
--
-- Aufruf:
--   docker exec -i vs-postgres-praxis psql -U postgres -d vetsoft \
--     < reset-demo-data.sql
-- oder einfach ./reset-demo.sh

BEGIN;

-- Die Positionsnummern beginnen nach dem expliziten Demo-Reset erneut bei 1.
-- Verknüpfungen zu vorherigen Übungsfällen dürfen nicht wieder erscheinen.
DO $$
BEGIN
    IF to_regclass('vs_umwidmung') IS NOT NULL THEN
        TRUNCATE TABLE vs_umwidmung RESTART IDENTITY;
    END IF;
END $$;

TRUNCATE TABLE
    vs_besitzer, vs_patient, vs_behandlung, vs_rechnung,
    vs_bes_event, vs_behdoc, vs_behposition, vs_laborus,
    vs_roentgen, vs_patimpfung, vs_rech_bez, vs_bezahlt,
    vs_behlabor, vs_roe_worklist, vs_wartezimmer
RESTART IDENTITY CASCADE;

DO $$
DECLARE
    b_baumann   bigint;
    b_vogel     bigint;
    b_krueger   bigint;
    b_neumann   bigint;
    b_fischer   bigint;

    p_bella     bigint;
    p_minka     bigint;
    p_rocky     bigint;
    p_hoppel    bigint;
    p_findus    bigint;
    p_molly     bigint;
    p_balu      bigint;

    beh_bella   bigint;
    beh_findus  bigint;

    r_baumann   bigint;
    r_neumann   bigint;
    r_fischer   bigint;

    bez_neumann bigint;

    d_beh1 date := CURRENT_DATE - 14;
    d_beh2 date := CURRENT_DATE - 7;
    d_pay2 date := CURRENT_DATE - 5;
BEGIN

    -- ============ Besitzer ============
    INSERT INTO vs_besitzer (anrede, vorname, name, strasse, plz, wohnort, telefon_1, mail, erstbesuch, letzterbesuch, e_rechnung_typ)
    VALUES ('Frau', 'Anna', 'Baumann', 'Musterstraße 1', '12345', 'Musterstadt', '06131 111111', 'anna.baumann@example.com', d_beh1, d_beh1, 0)
    RETURNING besitzer_id INTO b_baumann;

    INSERT INTO vs_besitzer (anrede, vorname, name, strasse, plz, wohnort, telefon_1, mail, erstbesuch, letzterbesuch, e_rechnung_typ)
    VALUES ('Herr', 'Peter', 'Vogel', 'Gartenweg 5', '12345', 'Musterstadt', '06131 222222', 'peter.vogel@example.com', CURRENT_DATE - 200, CURRENT_DATE - 200, 0)
    RETURNING besitzer_id INTO b_vogel;

    INSERT INTO vs_besitzer (anrede, vorname, name, strasse, plz, wohnort, telefon_1, mail, erstbesuch, letzterbesuch, e_rechnung_typ)
    VALUES ('Frau', 'Sophie', 'Krüger', 'Lindenallee 12', '54321', 'Beispielhausen', '02631 333333', 'sophie.krueger@example.com', CURRENT_DATE - 90, CURRENT_DATE - 90, 0)
    RETURNING besitzer_id INTO b_krueger;

    INSERT INTO vs_besitzer (anrede, vorname, name, strasse, plz, wohnort, telefon_1, mail, erstbesuch, letzterbesuch, e_rechnung_typ)
    VALUES ('Herr', 'Thomas', 'Neumann', 'Bergstraße 3', '54321', 'Beispielhausen', '02631 444444', 'thomas.neumann@example.com', d_beh2, d_beh2, 0)
    RETURNING besitzer_id INTO b_neumann;

    INSERT INTO vs_besitzer (anrede, vorname, name, strasse, plz, wohnort, telefon_1, mail, erstbesuch, letzterbesuch, e_rechnung_typ)
    VALUES ('Frau', 'Laura', 'Fischer', 'Seeweg 8', '67890', 'Testdorf', '07141 555555', 'laura.fischer@example.com', CURRENT_DATE, CURRENT_DATE, 0)
    RETURNING besitzer_id INTO b_fischer;

    -- ============ Patienten ============
    INSERT INTO vs_patient (besitzer_id, name, rasse, tierart, geburtstag, geschlecht, kastriert, gewicht, erstbesuch, letzterbesuch)
    VALUES (b_baumann, 'Bella', 'Labrador', 'Hund', '2021-05-10', 'weiblich', 'j', 28.5, d_beh1, d_beh1)
    RETURNING patient_id INTO p_bella;

    INSERT INTO vs_patient (besitzer_id, name, rasse, tierart, geburtstag, geschlecht, kastriert, gewicht, erstbesuch, letzterbesuch)
    VALUES (b_vogel, 'Minka', 'Europäisch Kurzhaar', 'Katze', '2020-03-15', 'weiblich', 'j', 4.2, CURRENT_DATE - 200, CURRENT_DATE - 200)
    RETURNING patient_id INTO p_minka;

    INSERT INTO vs_patient (besitzer_id, name, rasse, tierart, geburtstag, geschlecht, kastriert, gewicht, erstbesuch, letzterbesuch)
    VALUES (b_vogel, 'Rocky', 'Mischling', 'Hund', '2019-08-01', 'männlich', 'j', 22.0, CURRENT_DATE - 200, CURRENT_DATE - 200)
    RETURNING patient_id INTO p_rocky;

    INSERT INTO vs_patient (besitzer_id, name, rasse, tierart, geburtstag, geschlecht, kastriert, gewicht, erstbesuch, letzterbesuch)
    VALUES (b_krueger, 'Hoppel', 'Zwergkaninchen', 'Kaninchen', '2023-02-20', 'männlich', 'n', 1.8, CURRENT_DATE - 90, CURRENT_DATE - 90)
    RETURNING patient_id INTO p_hoppel;

    INSERT INTO vs_patient (besitzer_id, name, rasse, tierart, geburtstag, geschlecht, kastriert, gewicht, erstbesuch, letzterbesuch)
    VALUES (b_neumann, 'Findus', 'Perser', 'Katze', '2018-11-05', 'männlich', 'j', 5.0, d_beh2, d_beh2)
    RETURNING patient_id INTO p_findus;

    INSERT INTO vs_patient (besitzer_id, name, rasse, tierart, geburtstag, geschlecht, kastriert, gewicht, erstbesuch, letzterbesuch)
    VALUES (b_neumann, 'Molly', 'Perser', 'Katze', '2019-01-12', 'weiblich', 'j', 4.5, d_beh2, d_beh2)
    RETURNING patient_id INTO p_molly;

    INSERT INTO vs_patient (besitzer_id, name, rasse, tierart, geburtstag, geschlecht, kastriert, gewicht, erstbesuch, letzterbesuch)
    VALUES (b_fischer, 'Balu', 'Golden Retriever', 'Hund', '2022-06-30', 'männlich', 'n', 32.0, CURRENT_DATE, CURRENT_DATE)
    RETURNING patient_id INTO p_balu;

    -- ============ Behandlung 1: Bella, Vorsorge + Impfung ============
    INSERT INTO vs_behandlung (patient_id, datum, diagnose, text, tierarzt, netto, brutto, brutto_a, betragmwst, offen, bezahlt, abgeschlossen, pat_gewicht)
    VALUES (p_bella, d_beh1, 'Jährliche Vorsorgeuntersuchung und Impfung',
            'Allgemeine Untersuchung unauffällig. Auffrischimpfung durchgeführt (Eurican SHPLT).',
            'vs', 69.84, 83.11, 83.11, 13.27, 83.11, 0, '1', 28.5)
    RETURNING behandlung_id INTO beh_bella;

    INSERT INTO vs_behposition (patient_id, behandlung_id, typ, menge, faktor, bezeichnung, einzelpreis, mwst, netto, brutto, betragmwst)
    VALUES (p_bella, beh_bella, 'L', 1, 1.00, 'Allg.Untersuchung/Beratung Hund, Katze, Frettchen', 23.62, 19.00, 23.62, 28.11, 4.49);

    INSERT INTO vs_behposition (patient_id, behandlung_id, typ, menge, faktor, bezeichnung, einzelpreis, mwst, netto, brutto, betragmwst)
    VALUES (p_bella, beh_bella, 'I', 1, 1.00, 'Eurican SHPLT', 46.22, 19.00, 46.22, 55.00, 8.78);

    -- ============ Behandlung 2: Findus, Zahnsteinentfernung ============
    INSERT INTO vs_behandlung (patient_id, datum, diagnose, text, tierarzt, netto, brutto, brutto_a, betragmwst, offen, bezahlt, abgeschlossen, pat_gewicht)
    VALUES (p_findus, d_beh2, 'Zahnsteinentfernung',
            'Entfernung von Zahnstein und Belägen mit Scaling und Politur unter Injektionsnarkose. Patient hat den Eingriff gut toleriert.',
            'vs', 86.16, 102.53, 102.53, 16.37, 0, 102.53, '1', 5.0)
    RETURNING behandlung_id INTO beh_findus;

    INSERT INTO vs_behposition (patient_id, behandlung_id, typ, menge, faktor, bezeichnung, einzelpreis, mwst, netto, brutto, betragmwst)
    VALUES (p_findus, beh_findus, 'L', 1, 1.00, 'Entfernung von Zahnstein und Belägen, mit Scaling und Politur', 61.97, 19.00, 61.97, 73.74, 11.77);

    INSERT INTO vs_behposition (patient_id, behandlung_id, typ, menge, faktor, bezeichnung, einzelpreis, mwst, netto, brutto, betragmwst)
    VALUES (p_findus, beh_findus, 'L', 1, 1.00, 'Injektionsnarkose intravenös, Hund, Katze, Frettchen', 24.19, 19.00, 24.19, 28.79, 4.60);

    -- ============ Rechnung 1: Baumann, offen/unbezahlt ============
    INSERT INTO vs_rechnung (besitzer_id, rechnungdatum, ausgabedatum, ausgabeart, zahlfrist, rechnungnummer, int_rn)
    VALUES (b_baumann, d_beh1, d_beh1, 'd', d_beh1 + 14, 'RE-2026-20001', 20001)
    RETURNING rechnung_id INTO r_baumann;

    UPDATE vs_behandlung SET rechnung_id = r_baumann WHERE behandlung_id = beh_bella;
    UPDATE vs_besitzer SET offen = 83.11, rechnungoffen = 83.11 WHERE besitzer_id = b_baumann;

    -- ============ Rechnung 2: Neumann, vollständig bezahlt ============
    INSERT INTO vs_rechnung (besitzer_id, rechnungdatum, ausgabedatum, ausgabeart, zahlfrist, rechnungnummer, int_rn)
    VALUES (b_neumann, d_beh2, d_beh2, 'd', d_beh2 + 14, 'RE-2026-20002', 20002)
    RETURNING rechnung_id INTO r_neumann;

    UPDATE vs_behandlung SET rechnung_id = r_neumann WHERE behandlung_id = beh_findus;

    INSERT INTO vs_bezahlt (datum, typ, gebucht, betrag, brutto_a, betragmwst, behandlung_id, rechnung_id)
    VALUES (d_pay2, 'B', '1', 102.53, 102.53, 16.37, beh_findus, r_neumann)
    RETURNING bezahlt_id INTO bez_neumann;

    UPDATE vs_behposition SET bezahlt_id = bez_neumann WHERE behandlung_id = beh_findus;

    INSERT INTO vs_rech_bez (rechnung_id, datum, betrag, typ, quittung, bezahlt_id)
    VALUES (r_neumann, d_pay2, 102.53, 'B', '0', bez_neumann);

    -- ============ Rechnung 3: Fischer, offener Rechnungskopf ohne Position ============
    INSERT INTO vs_rechnung (besitzer_id, rechnungdatum, ausgabedatum, ausgabeart, zahlfrist, rechnungnummer, int_rn, memo)
    VALUES (b_fischer, CURRENT_DATE, CURRENT_DATE, 'd', CURRENT_DATE + 14, 'RE-2026-20003', 20003, 'Verkauf Flohschutzmittel – Vorabrechnung, Positionen folgen')
    RETURNING rechnung_id INTO r_fischer;

END $$;

-- Markiert diese Datenbank als Lernversion (steuert das
-- "Lernversion"-Banner in der App, unabhaengig vom Datenbanknamen -
-- siehe vs_office_inc/body.inc). vs_config hat kein Unique-Constraint
-- auf var_name, daher UPDATE-dann-INSERT statt ON CONFLICT.
UPDATE vs_config SET var_value = '1' WHERE var_name = 'ist_lernversion';
INSERT INTO vs_config (var_name, var_value, var_default_value, description, var_type, protected, menu_class, var_title)
SELECT 'ist_lernversion', '1', '0', 'Interner Marker: 1 = diese Datenbank enthaelt Beispieldaten (Lernversion-Banner wird angezeigt), 0 = echte Praxisdaten.', 2, false, 'System:Sonstiges', 'Ist Lernversion:'
WHERE NOT EXISTS (SELECT 1 FROM vs_config WHERE var_name = 'ist_lernversion');

COMMIT;

-- Kurze Kontrollausgabe
SELECT 'Besitzer' AS tabelle, count(*) FROM vs_besitzer
UNION ALL SELECT 'Patienten', count(*) FROM vs_patient
UNION ALL SELECT 'Behandlungen', count(*) FROM vs_behandlung
UNION ALL SELECT 'Rechnungen', count(*) FROM vs_rechnung;
