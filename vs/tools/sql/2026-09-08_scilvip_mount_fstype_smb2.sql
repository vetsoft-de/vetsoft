-- Fehlalarm-Fix fuer scilvip_mount_ok() (vs/kartei/scilvip.php): der bisher
-- konfigurierte Wert 'cifs' fuer vs_config "scilvip_mount_fstype" traf bei der
-- echten Praxis-Freigabe nie zu. `mount`/fstab zeigen zwar Type "cifs", aber
-- `stat -f -c %T` (das scilvip_mount_ok() tatsaechlich auswertet) meldet je nach
-- ausgehandeltem SMB-Protokoll "cifs" (SMB1) oder "smb2" (SMB2/SMB3 - hier aktiv
-- wegen "vers=3.0" in der Mount-Unit) - live beobachtet 2026-09-08: intakte,
-- korrekt eingehaengte Freigabe wurde durchgehend als "nicht eingebunden"
-- gemeldet, weil "smb2" != "cifs".
--
-- scilvip_mount_ok() akzeptiert seit diesem Fix eine kommagetrennte Liste in
-- scilvip_mount_fstype; hier auf 'cifs,smb2' erweitert, damit sowohl SMB1- als
-- auch SMB2/3-Freigaben erkannt werden. Nur Installationen, die den 2026-09-07
-- eingefuehrten Wert 'cifs' bereits gesetzt hatten, werden angepasst - neue
-- Installationen ohne gesetzten Wert (Pruefung deaktiviert) bleiben unveraendert.

BEGIN;

UPDATE vs_config
SET var_value = 'cifs,smb2'
WHERE var_name = 'scilvip_mount_fstype' AND var_value = 'cifs';

UPDATE vs_config
SET var_default_value = 'cifs,smb2',
	description = 'Erwarteter Dateisystemtyp (oder kommagetrennte Liste, z.B. "cifs,smb2") von scilrequestsdir/scilresultsdir. Leer = keine Pruefung. Bei Installationen mit CIFS-Freigabe (siehe docs/scilvip-cifs-mount.md) auf "cifs,smb2" setzen (stat -f meldet je nach SMB-Protokollversion "cifs" oder "smb2"), damit ein nicht eingehaengter Mount (Docker legt sonst automatisch einen leeren lokalen Ersatzordner an) beim Auftragsversand erkannt und gemeldet wird, statt den Auftrag klaglos ins Leere zu schreiben.'
WHERE var_name = 'scilvip_mount_fstype';

COMMIT;
