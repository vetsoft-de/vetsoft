ALTER TABLE vs_med_zugang
    ADD COLUMN IF NOT EXISTS charge varchar(100),
    ADD COLUMN IF NOT EXISTS verfalldatum date;

CREATE INDEX IF NOT EXISTS si_vs_med_zugang_verfalldatum
    ON vs_med_zugang (verfalldatum) WHERE verfalldatum IS NOT NULL;
