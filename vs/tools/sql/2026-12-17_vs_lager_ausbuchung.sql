-- Manuelle Lager-Ausbuchungen fuer Medikamente und Impfstoffe.
-- Die Tabelle ist absichtlich typ-/item_id-basiert, damit dieselbe API
-- sowohl Medikamente als auch Impfstoffe bedienen kann.

CREATE TABLE IF NOT EXISTS vs_lager_ausbuchung (
    lager_ausbuchung_id serial PRIMARY KEY,
    typ character varying(20) NOT NULL,
    item_id integer NOT NULL,
    datum date NOT NULL,
    menge numeric(12,3) NOT NULL,
    grund character varying(100) NOT NULL,
    memo character varying(500),
    u_kurz character varying(20),
    user_id integer,
    angelegt_am timestamp NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS si_vs_lager_ausbuchung_typ_item
    ON vs_lager_ausbuchung (typ, item_id);
