-- TSE Phase 2 (TSE_ANALYSE_PLAN.md): Bezug und Zustand der TSE-Belege.
--
-- vs_transaction.tse_rnr ist mehrdeutig - bei Rechnungen die
-- Rechnungsnummer, bei Kassenbewegungen die kasseb_id (Befund B10) - und
-- kennt keine Behandlung. Neue Belege bekommen deshalb zusaetzlich:
--   ref_typ        'rechnung' oder 'kasseb'
--   ref_id         Rechnungsnummer bzw. kasseb_id
--   behandlung_id  bei Rechnungszahlungen die bezahlte Behandlung
--                  (Grundlage fuer die richtige Verknuepfung von
--                  Forderungsentstehung und -aufloesung, Befund T1/T2)
--   state          Fiskaly-Zustand (ACTIVE bei 'Init', sonst FINISHED/CANCELLED)
--
-- Rein additiv, alle Spalten NULL-faehig, KEIN Backfill: die Altdaten
-- bleiben unveraendert (Zuordnung aus tse_rnr ist nicht eindeutig).
-- Der Code (Vetsoft\Tse\TransactionJournal) laeuft auch ohne diese
-- Migration weiter und fuellt die Spalten erst, wenn sie vorhanden sind.
--
-- Dazu zwei Indizes: der DSFinV-K-Abschluss sucht per transaction_id, die
-- Teilzahlung sucht die Forderungsentstehung per tse_rnr + gv_typ - beides
-- ohne Index ein kompletter Tabellendurchlauf (Echtbestand ~48.000 Zeilen).
--
-- Idempotent (IF NOT EXISTS).

ALTER TABLE vs_transaction ADD COLUMN IF NOT EXISTS ref_typ character varying(20);
ALTER TABLE vs_transaction ADD COLUMN IF NOT EXISTS ref_id character varying(50);
ALTER TABLE vs_transaction ADD COLUMN IF NOT EXISTS behandlung_id integer;
ALTER TABLE vs_transaction ADD COLUMN IF NOT EXISTS state character varying(20);

CREATE INDEX IF NOT EXISTS si_vs_transaction_transaction_id ON vs_transaction (transaction_id);
CREATE INDEX IF NOT EXISTS si_vs_transaction_tse_rnr_gv_typ ON vs_transaction (tse_rnr, gv_typ);
