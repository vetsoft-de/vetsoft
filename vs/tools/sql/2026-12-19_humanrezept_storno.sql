ALTER TABLE vs_humanrezept
    ADD COLUMN IF NOT EXISTS storniert_am timestamptz,
    ADD COLUMN IF NOT EXISTS storniert_von integer,
    ADD COLUMN IF NOT EXISTS stornogrund text,
    ADD COLUMN IF NOT EXISTS storno_behposition_id bigint;
