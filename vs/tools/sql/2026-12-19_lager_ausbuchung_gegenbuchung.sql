ALTER TABLE vs_lager_ausbuchung
    ADD COLUMN IF NOT EXISTS charge varchar(100),
    ADD COLUMN IF NOT EXISTS verfalldatum date,
    ADD COLUMN IF NOT EXISTS gegenbuchung_fuer integer REFERENCES vs_lager_ausbuchung (lager_ausbuchung_id);

CREATE UNIQUE INDEX IF NOT EXISTS ui_lager_ausbuchung_gegenbuchung
    ON vs_lager_ausbuchung (gegenbuchung_fuer);
