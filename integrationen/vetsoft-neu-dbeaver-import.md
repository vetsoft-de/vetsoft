# Vetsoft-Neu-Datenbank nach manuellem DBeaver-Import wiederherstellen

## Problem

Nach `DROP DATABASE vetsoft_neu`, `CREATE DATABASE vetsoft_neu` und einem Import mit DBeaver können PHP und SQL-Abfragen einen Fehler wie `Relation "vs_config" existiert nicht` oder `Relation "vs_user" existiert nicht` liefern.

Der Fehler liegt nicht am Dump selbst. Beim Neuaufbau einer Datenbank gehen Datenbankweite Einstellungen verloren. Insbesondere fehlt danach der PostgreSQL-Suchpfad zum Schema `vetsoft`.

## Tabelle prüfen

Auf der Datenbank `vetsoft_neu` ausführen:

```sql
SHOW search_path;

SELECT table_schema, table_name
FROM information_schema.tables
WHERE table_name IN ('vs_user', 'vs_config')
ORDER BY table_name, table_schema;
```

Erwartet wird:

```text
search_path: vetsoft, public

vetsoft | vs_config
vetsoft | vs_user
```

## Datenbank-Suchpfad setzen

Diese Abfrage muss in der Verwaltungsdatenbank `postgres` ausgeführt werden:

```sql
ALTER DATABASE vetsoft_neu SET search_path = vetsoft, public;
```

Danach die Verbindung in DBeaver neu verbinden oder trennen und wieder öffnen.

Danach in `vetsoft_neu` testen:

```sql
SELECT count(*) FROM vs_user;
SELECT count(*) FROM vs_config;
SELECT current_database(), current_setting('search_path');
```

## Wenn die Tabellen noch in public liegen

Das ist bei einem alten Dump oder bei einem Altlayout möglich:

```sql
SELECT table_schema, table_name
FROM information_schema.tables
WHERE table_name IN ('vs_user', 'vs_config');
```

Falls `public.vs_user` und `public.vs_config` vorhanden sind, genügt der Suchpfad nicht immer. Für das aktuelle gehärtete Vetsoft-Layout müssen die öffentlichen Objekte ins Schema `vetsoft` verschoben und die App-Rolle eingerichtet werden.

Mit dem Repository-Skript:

```bash
bash integrationen/haertung/db-umbau.sh --db vetsoft_neu
```

Alternativ nur die Datenbank umbauen, ohne `.env` und PHP-Container anzufassen:

```bash
bash integrationen/haertung/db-umbau.sh --nur-db --db vetsoft_neu
```

Die betreffende Datenbank sollte vorher gesichert sein.

## Import über DBeaver

Für einen manuellen Import ist die Reihenfolge:

1. Datenbank oder Datenbankinhalt sichern.
2. Bestehende Datenbank entfernen oder eine neue Datenbank anlegen.
3. Dump in die neue Datenbank importieren.
4. Prüfen, ob Tabellen in `public` oder `vetsoft` liegen.
5. `ALTER DATABASE vetsoft_neu SET search_path = vetsoft, public;` ausführen.
6. Bei gehärteten Datenbanken Rechte, Rollenbesitzer und ggf. das Schema `vetsoft` setzen.
7. DBeaver-Verbindung neu verbinden.
8. Vetsoft-Umschaltung von `demo` nach `neu` testen.

## Empfohlener Restore

Für einen vollständigen Restore von `vetsoft_neu` ist der lokale Restore-Wrapper zu verwenden:

```bash
bash integrationen/haertung/restore.sh \
  --db vetsoft_neu \
  ~/vetsoft-backups/<Zeitstempel>/vetsoft_neu.dump \
  --stop
```

Das Skript erstellt eine wiederhergestellte Kopie, setzt anschließend das Vetsoft-Schema und die Rechte um und tauscht die Datenbank unter dem Namen `vetsoft_neu` ein.
