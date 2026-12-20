-- Rezeptakten dürfen manuell für die Behandlung angelegt werden, auch wenn
-- das Arzneimittel nicht als Behandlungsposition oder Praxisbestand existiert.
ALTER TABLE vs_humanrezept
    ALTER COLUMN behposition_id DROP NOT NULL;
