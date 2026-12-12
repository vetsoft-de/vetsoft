-- TSE Phase 3: Verknuepfung Zahlung -> Forderungsentstehung.
--
-- Beim neuen Forderungsmodell (ab tse_stichtag, siehe
-- 2026-11-20_tse_versteuerung_stichtag.sql) erzeugt die erste Teilzahlung
-- einer Behandlung zwei TSE-Belege: die Forderungsentstehung und die erste
-- Forderungsaufloesung. vs_bezahlt.transaction_id zeigt wie bisher auf die
-- Aufloesung, die neue Spalte auf die Entstehung. Darueber
--   - findet jede weitere Teilzahlung die Entstehung GENAU DIESER Behandlung
--     (Befund T1/T2), und zwar nur, wenn die Zahlung wirklich gespeichert
--     wurde (ein zurueckgerollter Versuch steht zwar im Journal, aber nie
--     in vs_bezahlt),
--   - nimmt der DSFinV-K-Abschluss die Entstehung mit auf (Befund T3).
-- Altdaten bleiben NULL und damit unveraendert.
--
-- Rein additiv, idempotent.

ALTER TABLE vs_bezahlt ADD COLUMN IF NOT EXISTS transaction_id_forderung uuid;
