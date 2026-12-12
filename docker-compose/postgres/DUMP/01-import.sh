# --damit der error beim Anlegen von public vermieden wird: 
createdb vetsoft -U postgres
echo "Datenbank vetsoft angelegt"
if test -f /vs/beispiele.dmp
then
echo "beispiele.dmp existiert, wird importiert"
pg_restore -d vetsoft --clean --if-exists /vs/beispiele.dmp -U postgres --no-owner 1>&2 > /tmp/restore.log
else
echo "beispiele.dmp fehlt, Platzhalter-Demo (Max Mustermann) wird importiert"
pg_restore -d vetsoft --clean --if-exists /docker-entrypoint-initdb.d/vsdemo-aktuell-MusterFritz.dmp -U postgres --no-owner 1>&2 > /tmp/restore.log
fi

# Beide Dumps koennen eine (mittlerweile tote) Fiskaly-Sandbox-TSS als
# tse_id/client_id mitbringen. Bezahlung ist ohne TSE-Konfiguration bewusst
# autark moeglich (siehe vs_lib/tse_lib.php::tse_aktiv()) - deshalb hier
# leeren, statt jede Zahlung gegen die tote TSS laufen und mit einem
# Fiskaly-Fehler scheitern zu lassen. TSE-Nutzung: vs/fisk_cli_v2/setup_new_tss.php.
psql -U postgres -d vetsoft -q -c "UPDATE vs_config SET var_value = '', var_default_value = '' WHERE var_name IN ('tse_id','client_id');"
