-- Korrektur der View vs_v_umsatz: die Definition in vetsoft (Test-/Demo-DB)
-- war veraltet (nur Behandlung + Besitzer/Patient, kein Bezug zu vs_bezahlt/
-- vs_transaction/vs_rechnung) und hat u.a. brutto_a/typ/besitzer_id/
-- transaction_id/bezahlt_id/rechnungnummer gefehlt - noetig fuer den neuen
-- Bilanzierungs-Export "ab 2026" (Soll/Haben je Zahlung/Behandlung).
--
-- vetsoft_neu (Produktiv-DB) hatte bereits die korrekte, aktuelle Definition
-- (dort vermutlich direkt/manuell gepflegt, nicht ueber eine Migration) -
-- diese wird hier 1:1 uebernommen und ist damit fuehrend fuer beide DBs.
--
-- CREATE OR REPLACE VIEW funktioniert hier nicht (Spaltenreihenfolge und
-- -anzahl aendern sich komplett, nicht nur ein Anhaengen ans Ende) - daher
-- DROP + CREATE. Unbedenklich: keine andere View haengt von vs_v_umsatz ab
-- (in beiden DBs geprueft), und alle Aufrufstellen im Code selektieren
-- Spalten ausschliesslich per Name, nie per Position.

BEGIN;

DROP VIEW IF EXISTS vs_v_umsatz;

CREATE VIEW vs_v_umsatz AS
 SELECT b.behandlung_id,
    b.datum AS datum_beh,
    z.datum,
    z.betrag AS brutto,
    z.brutto_a,
    z.brutto_a - z.brutto_abgabemed AS ta_leistung,
    z.brutto_abgabemed,
        CASE
            WHEN ((t."json" -> 'metadata'::text) -> 'Basistransaktion'::text) IS NOT NULL THEN ( SELECT (((((ti."json" -> 'schema'::text) -> 'standard_v1'::text) -> 'receipt'::text) -> 'amounts_per_vat_rate'::text) -> 0) -> 'amount'::text
               FROM vs_transaction ti
              WHERE ti.transaction_id = (((t."json" -> 'metadata'::text) ->> 'Basistransaktion'::text)::uuid) AND ti.latest_revision = 2)
            ELSE NULL::json
        END AS base_amount,
    z.brutto_b,
    z.typ,
    b.diagnose,
    p.name AS patient,
    (bes.vorname::text || ' '::text) || bes.name::text AS besitzer,
    bes.besitzer_id,
    t.transaction_id,
    z.bezahlt_id,
    r.rechnungnummer,
    (t."json" -> 'metadata'::text) -> 'Basistransaktion'::text AS basistransaktion,
    b.offen,
    ( SELECT sum(vs_bezahlt.betrag) AS sum
           FROM vs_bezahlt
          WHERE vs_bezahlt.typ::text = 'B'::text AND vs_bezahlt.behandlung_id = b.behandlung_id) AS bar,
    ( SELECT sum(vs_bezahlt.betrag) AS sum
           FROM vs_bezahlt
          WHERE vs_bezahlt.typ::text = 'K'::text AND vs_bezahlt.behandlung_id = b.behandlung_id) AS karte
   FROM vs_behandlung b
     LEFT JOIN vs_rechnung r ON b.rechnung_id = r.rechnung_id
     JOIN vs_patient p ON b.patient_id = p.patient_id
     JOIN vs_besitzer bes ON p.besitzer_id = bes.besitzer_id
     LEFT JOIN vs_bezahlt z ON b.behandlung_id = z.behandlung_id
     LEFT JOIN vs_transaction t ON z.transaction_id = t.transaction_id
  WHERE (t.latest_revision = 2 OR t.latest_revision IS NULL) AND (EXISTS ( SELECT 1
           FROM vs_behposition pos
          WHERE pos.behandlung_id = b.behandlung_id));

COMMIT;
