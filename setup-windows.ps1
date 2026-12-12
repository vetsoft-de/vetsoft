#Requires -Version 5.1
<#
  setup-windows.ps1

  Leichtgewichtiges Windows-Setup OHNE Docker und OHNE WSL: laedt PHP,
  PostgreSQL und nginx als portable ZIPs in einen Unterordner, richtet
  eine lokale Datenbank mit den Beispieldaten ein und startet die
  Anwendung hinter nginx. Am Ende wird die Aufruf-URL ausgegeben. Auf
  echtem Windows verifiziert.

  PHP-FPM gibt es fuer Windows nicht (nur Linux/Unix) - stattdessen
  laufen mehrere unabhaengige php-cgi.exe-Prozesse (FastCGI-Bindmodus,
  je ein eigener TCP-Port), nginx verteilt Anfragen per Upstream-Block
  darauf. Anfragen werden dadurch parallel statt nacheinander bearbeitet.

  PostgreSQL, php-cgi und nginx laufen alle als einfache Prozesse (kein
  Windows-Dienst - das braeuchte Administratorrechte, siehe Test-IsAdmin
  unten). Damit die Anwendung trotzdem einen Reboot ueberlebt, richtet
  das Skript einen Scheduled Task ein, der sich selbst bei der naechsten
  Anmeldung dieses Benutzers erneut aufruft (kein Admin noetig) - siehe
  Register-AutoStart weiter unten und WINDOWS.md.

  Verwendung (normale PowerShell, NICHT als Administrator):

      .\setup-windows.ps1              # einrichten und starten
      .\setup-windows.ps1 -Stop        # laufende Dienste beenden
      .\setup-windows.ps1 -Reset       # Datenbank auf Beispieldaten zuruecksetzen
      .\setup-windows.ps1 -Clean       # alles Erzeugte wieder entfernen
      .\setup-windows.ps1 -Port 8090   # anderer Web-Port

  Zu -Clean:
      -KeepDownloads   die geladenen ZIPs behalten (spart beim naechsten Mal
                       den Download von PHP/PostgreSQL/Node)
      -Force           ohne Rueckfrage loeschen

  Alles Heruntergeladene landet in .\windows-runtime\ - dieser Ordner
  kann jederzeit geloescht werden, dann faengt das Setup von vorn an.
#>

param(
    [int]$Port = 8080,
    [int]$PgPort = 55432,
    [switch]$Stop,
    [switch]$Reset,
    [switch]$Clean,
    [switch]$KeepDownloads,
    [switch]$Force,
    [switch]$NoBrowser
)

$ErrorActionPreference = "Stop"
$ProgressPreference = "SilentlyContinue"   # sonst bremst die Fortschrittsanzeige Invoke-WebRequest massiv aus

# PostgreSQL gibt seine deutschen Meldungen im ANSI-Codepage (1252) aus, die
# Konsole dekodiert sie als CP850 -> "f³hre ... ╗trust½". Statt an der
# Konsole zu drehen, die Meldungen auf Englisch stellen: die sind reines
# ASCII und damit in jeder Codepage lesbar. Die Daten aus psql bleiben UTF-8.
$env:LC_MESSAGES = "C"
try { [Console]::OutputEncoding = New-Object System.Text.UTF8Encoding $false } catch { }
$env:PGCLIENTENCODING = "UTF8"

# ---------------------------------------------------------------------------
# Versionen/Download-Quellen. PostgreSQL MUSS >= 18 sein: vs\beispiele.dmp
# wurde mit pg_dump 18 erzeugt, aeltere pg_restore-Versionen lehnen das
# Dateiformat ab ("unsupported version in file header").
# Falls ein Download 404 liefert, hier die aktuelle Version eintragen -
# die Seiten dazu stehen in der Fehlermeldung.
# ---------------------------------------------------------------------------
$PhpZipUrl   = "https://windows.php.net/downloads/releases/latest/php-8.4-nts-Win32-vs17-x64-latest.zip"
$PgZipUrl    = "https://get.enterprisedb.com/postgresql/postgresql-18.0-1-windows-x64-binaries.zip"
$NodeZipUrl  = "https://nodejs.org/dist/v22.20.0/node-v22.20.0-win-x64.zip"
$NginxZipUrl = "https://nginx.org/download/nginx-1.30.4.zip"
$ComposerUrl = "https://getcomposer.org/composer-stable.phar"

$Root       = Split-Path -Parent $MyInvocation.MyCommand.Path
$Runtime    = Join-Path $Root "windows-runtime"
$Downloads  = Join-Path $Runtime "downloads"
$PhpDir     = Join-Path $Runtime "php"
$PgDir      = Join-Path $Runtime "pgsql"
$NodeDir    = Join-Path $Runtime "node"
$NginxDir   = Join-Path $Runtime "nginx"
$PgData     = Join-Path $Runtime "pgdata"
$LogDir     = Join-Path $Runtime "logs"
$PidFile    = Join-Path $Runtime "php-server.pid"
$NginxConf     = Join-Path $Runtime "nginx.conf"
$NginxPidFile  = Join-Path $Runtime "nginx.pid"
$PhpCgiPidsFile = Join-Path $Runtime "php-cgi.pids"
# Anzahl unabhaengiger php-cgi.exe-Prozesse (siehe Kopfkommentar - PHP-FPMs
# PHP_FCGI_CHILDREN-Kindprozess-Pool gilt auf Windows als unzuverlaessig,
# da Windows kein fork() kennt; mehrere eigenstaendige php-cgi-Prozesse auf
# je einem eigenen Port, per nginx-Upstream verteilt, ist das dokumentierte
# robustere Muster fuer "nginx + PHP ohne FPM" unter Windows).
$PhpCgiChildren = 4
$PhpCgiBasePort = 9200

$VsDir      = Join-Path $Root "vs"
$DbName     = "vetsoft"
$TaskName   = "VetsoftOfficeAutoStart"

function Write-Step($text)  { Write-Host "==> $text" -ForegroundColor Cyan }
function Write-Info($text)  { Write-Host "    $text" -ForegroundColor DarkGray }
function Write-Ok($text)    { Write-Host "    $text" -ForegroundColor Green }
function Write-Warn2($text) { Write-Host "    $text" -ForegroundColor Yellow }

# ---------------------------------------------------------------------------
# Externe Programme (initdb, pg_ctl, psql, composer, npm) schreiben Hinweise
# und Warnungen nach stderr. Sobald diese mit "2>&1 |" in die Pipeline
# geleitet werden, macht PowerShell daraus ErrorRecords - und
# $ErrorActionPreference = "Stop" bricht das Skript dann ab, obwohl das
# Programm mit Exitcode 0 erfolgreich war (NativeCommandError). Deshalb
# laufen alle externen Aufrufe ueber diese beiden Helfer, die stderr als
# normalen Text behandeln und stattdessen den Exitcode auswerten.
#
# ACHTUNG: nicht fuer Programme verwenden, die einen Hintergrundprozess
# hinterlassen (z.B. "pg_ctl start"). Der Enkelprozess erbt die Pipe und
# haelt sie offen -> die Pipeline und damit das Skript haengt. Solche
# Programme mit Start-Process starten.
# ---------------------------------------------------------------------------
function Invoke-Native {
    param(
        [Parameter(Mandatory)][string]$FilePath,
        [string[]]$Arguments = @(),
        [scriptblock]$OnLine          # bekommt jede Ausgabezeile in $args[0]
    )
    $ErrorActionPreference = "Continue"   # nur lokal in dieser Funktion
    & $FilePath @Arguments 2>&1 | ForEach-Object {
        $line = if ($_ -is [Management.Automation.ErrorRecord]) { $_.ToString() } else { [string]$_ }
        if ($OnLine -and $line.Trim()) { & $OnLine $line }
    }
    return $LASTEXITCODE
}

function Invoke-NativeCapture {
    param(
        [Parameter(Mandatory)][string]$FilePath,
        [string[]]$Arguments = @()
    )
    $ErrorActionPreference = "Continue"
    $out = & $FilePath @Arguments 2>&1 |
        Where-Object { $_ -isnot [Management.Automation.ErrorRecord] }
    return ($out | Out-String).Trim()
}

function Test-IsAdmin {
    $id = [Security.Principal.WindowsIdentity]::GetCurrent()
    return (New-Object Security.Principal.WindowsPrincipal($id)).IsInRole(
        [Security.Principal.WindowsBuiltInRole]::Administrator)
}

# PostgreSQL verweigert initdb/pg_ctl bewusst unter einem Administrator-Konto.
# Deshalb hier - anders als beim frueheren WSL-Skript - KEINE Selbst-Elevation.
if (Test-IsAdmin) {
    Write-Error @"
Dieses Skript darf NICHT als Administrator laufen.
PostgreSQL weigert sich, seine Datenbank unter einem Administrator-Konto
anzulegen. Bitte ein normales PowerShell-Fenster oeffnen (ohne
'Als Administrator ausfuehren') und das Skript dort erneut starten.
"@
    exit 1
}

$PhpExe   = Join-Path $PhpDir "php.exe"
$PhpCgiExe = Join-Path $PhpDir "php-cgi.exe"
$PgBin    = Join-Path $PgDir "bin"
$NginxExe = Join-Path $NginxDir "nginx.exe"

# ---------------------------------------------------------------------------
# -Stop: laufende Prozesse beenden und aussteigen
# ---------------------------------------------------------------------------
function Stop-ByPath {
    # Beendet alle laufenden Prozesse mit passendem Namen UND Pfad - nur
    # Prozesse aus DIESEM Setup, fremde gleichnamige Installationen auf dem
    # Rechner bleiben unangetastet. Faengt sowohl per PID-Datei bekannte als
    # auch verwaiste Prozesse (z.B. von einem abgebrochenen vorherigen Lauf)
    # in einem Rutsch, da Windows kein fork() kennt - jeder nginx-Worker und
    # jeder php-cgi-Prozess ist ein eigener, per Pfad wiedererkennbarer
    # Prozess, keine Kindprozess-Gruppe wie unter Linux.
    param([string]$ProcessName, [string]$ExePath, [string]$Label)
    $treffer = @(Get-Process -Name $ProcessName -ErrorAction SilentlyContinue |
        Where-Object { try { $_.Path -and ($_.Path -ieq $ExePath) } catch { $false } })
    foreach ($p in $treffer) {
        Stop-Process -Id $p.Id -Force -ErrorAction SilentlyContinue
        Write-Ok "$Label (PID $($p.Id)) beendet."
    }
}

function Stop-Services {
    # -SkipPostgres: nur nginx/php-cgi beenden, PostgreSQL unangetastet
    # lassen. Wird beim Start des Webservers gebraucht (siehe dort) - dort
    # laeuft PostgreSQL bereits aus dem vorherigen "Datenbank vorbereiten"-
    # Schritt dieses selben Laufs und MUSS fuer die Anwendung weiterlaufen;
    # ein Stop-Services ohne diesen Schalter wuerde es faelschlich mit
    # abschiessen, ohne es je wieder zu starten.
    param([switch]$SkipPostgres)

    Write-Step "Beende laufende Dienste"

    # Alte PID-Datei aus einer Version vor nginx/php-cgi (falls windows-
    # runtime\ von einem frueheren Lauf noch existiert) - reiner Aufraeum-
    # Rest, harmlos falls nicht vorhanden.
    if (Test-Path $PidFile) {
        $webPid = Get-Content $PidFile -ErrorAction SilentlyContinue
        if ($webPid) {
            $proc = Get-Process -Id $webPid -ErrorAction SilentlyContinue
            if ($proc) { Stop-Process -Id $webPid -Force }
        }
        Remove-Item $PidFile -Force -ErrorAction SilentlyContinue
    }

    Stop-ByPath -ProcessName "nginx" -ExePath $NginxExe -Label "nginx"
    Remove-Item $NginxPidFile -Force -ErrorAction SilentlyContinue
    Stop-ByPath -ProcessName "php-cgi" -ExePath $PhpCgiExe -Label "php-cgi"
    Remove-Item $PhpCgiPidsFile -Force -ErrorAction SilentlyContinue

    if (-not $SkipPostgres -and (Test-Path (Join-Path $PgBin "pg_ctl.exe")) -and (Test-Path $PgData)) {
        Invoke-Native (Join-Path $PgBin "pg_ctl.exe") @("-D", $PgData, "-m", "fast", "stop") | Out-Null
        Write-Ok "PostgreSQL beendet."
    }
}

if ($Stop) {
    Stop-Services
    Write-Host ""
    Write-Host "Fertig. Zum erneuten Starten: .\setup-windows.ps1" -ForegroundColor Green
    exit 0
}

# ---------------------------------------------------------------------------
# Autostart bei Login: PostgreSQL, php-cgi und nginx laufen alle nur als
# einfache Start-Process-Prozesse (siehe Stop-Services oben), keiner davon
# als echter Windows-Dienst - ein Reboot beendet alle drei, ohne dass sie
# von selbst wiederkommen. Ein echter Dienst (egal ob PostgreSQLs eigenes
# "pg_ctl register" oder ein Wrapper wie NSSM fuer nginx/php-cgi) wuerde
# Administratorrechte zur Einrichtung brauchen - das widerspricht der oben
# erzwungenen "niemals als Administrator"-Regel. Deshalb stattdessen ein
# Scheduled Task mit "Bei Anmeldung"-Trigger fuer den AKTUELLEN Benutzer
# (kein "Highest privileges"-Runlevel, kein SYSTEM-Kontext) - das darf ein
# Standardbenutzer ohne UAC-Prompt selbst anlegen. Deckt damit den
# realistischen Praxis-Alltag ab (PC startet neu, jemand meldet sich morgens
# an), NICHT aber einen komplett unbeaufsichtigten Reboot ganz ohne Login -
# das waere nur mit einem "Beim Start"-Trigger unter einem admin-verwalteten
# Konto moeglich.
function Register-AutoStart {
    $scriptPath = Join-Path $Root "setup-windows.ps1"
    try {
        $action = New-ScheduledTaskAction -Execute "powershell.exe" `
            -Argument "-NoProfile -ExecutionPolicy Bypass -File `"$scriptPath`" -Port $Port -NoBrowser" `
            -WorkingDirectory $Root
        $trigger = New-ScheduledTaskTrigger -AtLogOn
        $settings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable
        Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $trigger -Settings $settings `
            -Description "Startet Vetsoft Office automatisch bei Anmeldung dieses Benutzers (kein Admin noetig, siehe WINDOWS.md)." `
            -Force | Out-Null
        Write-Ok "Autostart bei Anmeldung eingerichtet (Task '$TaskName')."
    } catch {
        Write-Warn2 "Autostart-Task konnte nicht eingerichtet werden: $($_.Exception.Message)"
        Write-Warn2 "Die Anwendung laeuft trotzdem - nur der automatische Neustart nach einem Reboot fehlt."
    }
}

function Unregister-AutoStart {
    Unregister-ScheduledTask -TaskName $TaskName -Confirm:$false -ErrorAction SilentlyContinue
}

# ---------------------------------------------------------------------------
# -Clean: alles wieder entfernen, was dieses Skript angelegt hat.
# Angefasst wird ausschliesslich windows-runtime\ sowie die vom Setup
# erzeugten bzw. installierten Dateien unter vs\ - eigene Aenderungen an
# config.inc.php bleiben stehen (siehe unten).
# ---------------------------------------------------------------------------
function Remove-Tree {
    param([string]$Path, [string]$Label)
    if (-not (Test-Path -LiteralPath $Path)) { return }
    for ($try = 1; $try -le 3; $try++) {
        try {
            Remove-Item -LiteralPath $Path -Recurse -Force -ErrorAction Stop
            Write-Ok "entfernt: $Label"
            return
        } catch {
            if ($try -lt 3) { Start-Sleep -Seconds 2; continue }
            Write-Warn2 "konnte nicht entfernt werden: $Label"
            Write-Warn2 "  $($_.Exception.Message)"
            Write-Warn2 "  (laeuft noch ein Prozess darin? Fenster schliessen und erneut versuchen)"
        }
    }
}

function Get-TreeSizeMb([string]$Path) {
    if (-not (Test-Path -LiteralPath $Path)) { return $null }
    $bytes = (Get-ChildItem -LiteralPath $Path -Recurse -Force -File -ErrorAction SilentlyContinue |
        Measure-Object -Property Length -Sum).Sum
    return [math]::Round(($bytes / 1MB), 1)
}

if ($Clean) {
    Write-Step "Aufraeumen"

    $targets = @()
    if ($KeepDownloads) {
        # alles ausser downloads\ - dort liegen die geladenen ZIPs
        $kids = @(Get-ChildItem -LiteralPath $Runtime -Force -ErrorAction SilentlyContinue |
                  Where-Object { $_.Name -ne "downloads" })
        foreach ($k in $kids) { $targets += ,@($k.FullName, "windows-runtime\$($k.Name)") }
    } elseif (Test-Path $Runtime) {
        $targets += ,@($Runtime, "windows-runtime\")
    }
    foreach ($p in @("vendor", "node_modules")) {
        $full = Join-Path $VsDir $p
        if (Test-Path $full) { $targets += ,@($full, "vs\$p\") }
    }

    $DbIncPath     = Join-Path $VsDir "vs_lib\vs_db_objects_inc.php"
    $DbIncDefault  = "$DbIncPath.default"
    $ConfigIncPath = Join-Path $VsDir "vs_office_inc\config.inc.php"
    $ConfigDefault = "$ConfigIncPath.default"

    if ($targets.Count -eq 0 -and -not (Test-Path $DbIncPath)) {
        Write-Info "Es gibt nichts aufzuraeumen."
        exit 0
    }

    Write-Host ""
    Write-Host "  Folgendes wird geloescht:" -ForegroundColor Yellow
    foreach ($t in $targets) {
        $mb = Get-TreeSizeMb $t[0]
        $sz = if ($null -ne $mb) { " ($mb MB)" } else { "" }
        Write-Host "    - $($t[1])$sz" -ForegroundColor Yellow
    }
    if (Test-Path $DbIncPath) {
        Write-Host "    - vs\vs_lib\vs_db_objects_inc.php (wird vom Setup neu erzeugt)" -ForegroundColor Yellow
    }
    if ($KeepDownloads -and (Test-Path $Downloads)) {
        $mb = Get-TreeSizeMb $Downloads
        Write-Host "  Behalten wird: windows-runtime\downloads\ ($mb MB)" -ForegroundColor DarkGray
    }
    Write-Host ""

    if (-not $Force) {
        $answer = Read-Host "  Wirklich loeschen? [j/N]"
        if ($answer -notmatch '^(j|ja|y|yes)$') {
            Write-Info "Abgebrochen, es wurde nichts geloescht."
            exit 0
        }
    }

    Stop-Services
    Unregister-AutoStart
    Start-Sleep -Seconds 2   # PostgreSQL gibt seine Dateien nicht sofort frei

    Write-Step "Loesche"
    foreach ($t in $targets) { Remove-Tree $t[0] $t[1] }

    # Die Verbindungsdatei schreibt das Setup bei jedem Lauf neu. Falls eine
    # Vorlage existiert, diese zuruecksichern, sonst schlicht loeschen - in
    # einem Git-Arbeitsverzeichnis holt "git checkout --" sie wieder zurueck.
    if (Test-Path $DbIncPath) {
        if (Test-Path $DbIncDefault) {
            Copy-Item $DbIncDefault $DbIncPath -Force
            Write-Ok "zurueckgesetzt: vs\vs_lib\vs_db_objects_inc.php (aus .default)"
        } else {
            Remove-Item $DbIncPath -Force -ErrorAction SilentlyContinue
            Write-Ok "entfernt: vs\vs_lib\vs_db_objects_inc.php"
        }
    }

    # config.inc.php nur anfassen, wenn sie unveraendert der Vorlage
    # entspricht - eigene Anpassungen sollen einen -Clean ueberleben.
    if ((Test-Path $ConfigIncPath) -and (Test-Path $ConfigDefault)) {
        $h1 = (Get-FileHash $ConfigIncPath).Hash
        $h2 = (Get-FileHash $ConfigDefault).Hash
        if ($h1 -eq $h2) {
            Remove-Item $ConfigIncPath -Force -ErrorAction SilentlyContinue
            Write-Ok "entfernt: vs\vs_office_inc\config.inc.php (war unveraendert)"
        } else {
            Write-Warn2 "behalten: vs\vs_office_inc\config.inc.php (enthaelt eigene Aenderungen)"
        }
    }

    Write-Ok "Autostart-Task entfernt (falls vorhanden)."
    Write-Host ""
    Write-Host "Aufgeraeumt. Neu aufsetzen: .\setup-windows.ps1" -ForegroundColor Green
    Write-Host ""
    Write-Host "Nicht angetastet wurden .env sowie alles uebrige unter vs\." -ForegroundColor DarkGray
    Write-Host ""
    exit 0
}

# ---------------------------------------------------------------------------
# Hilfsfunktionen: Download + Entpacken (mit Cache, damit ein zweiter Lauf
# nichts erneut zieht)
# ---------------------------------------------------------------------------
function Get-AndExpand {
    param(
        [string]$Url,
        [string]$ZipName,
        [string]$TargetDir,
        [string]$MarkerFile,   # existiert diese Datei, ist schon alles da
        [string]$Hint,         # Hinweis fuer den Fehlerfall
        [string[]]$ExcludeTopLevel = @()   # Ordnernamen, die im Archiv uebersprungen werden (fuer unbenutzten Ballast mit sehr tiefen Pfaden)
    )

    if (Test-Path $MarkerFile) {
        Write-Info "bereits vorhanden: $TargetDir"
        return
    }

    $zip = Join-Path $Downloads $ZipName
    if (-not (Test-Path $zip)) {
        Write-Info "lade $ZipName ..."
        try {
            Invoke-WebRequest -Uri $Url -OutFile $zip -UseBasicParsing
        } catch {
            Remove-Item $zip -Force -ErrorAction SilentlyContinue
            Write-Error @"
Download fehlgeschlagen: $Url
$($_.Exception.Message)

$Hint

Alternativ die Datei manuell herunterladen und als
    $zip
ablegen, danach dieses Skript erneut starten.
"@
            exit 1
        }
    } else {
        Write-Info "nutze bereits geladene Datei: $ZipName"
    }

    Write-Info "entpacke nach $TargetDir ..."
    $tmp = Join-Path $Downloads ("_tmp_" + [IO.Path]::GetFileNameWithoutExtension($ZipName))
    if (Test-Path $tmp) { Remove-Item $tmp -Recurse -Force }
    New-Item -ItemType Directory -Path $tmp -Force | Out-Null

    # Ueber .NET entpacken statt Expand-Archive:
    # 1. Expand-Archive (Windows PowerShell 5.1) bricht bei sehr grossen Archiven
    #    mit vielen tausend Dateien gelegentlich mitten im Entpacken ab mit
    #    "Remove-Item: ... kann nicht gefunden werden" - ein bekannter Bug in
    #    dessen interner -Force-Aufraeumlogik (Microsoft.PowerShell.Archive.psm1).
    # 2. So laesst sich zusaetzlich per $ExcludeTopLevel unbenutzter Ballast mit
    #    sehr tiefen Pfaden ueberspringen (siehe PostgreSQL-Aufruf unten: das
    #    volle Windows MAX_PATH-Limit von 260 Zeichen wird sonst leicht
    #    ueberschritten, z.B. durch pgAdmin4s vendorisiertes Python/Azure-SDK -
    #    Pfade darin sind bis zu 170 Zeichen lang, dazu kommt der eigene, lange
    #    Projektordnername).
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $excludePatterns = $ExcludeTopLevel | ForEach-Object { "(^|/)" + [regex]::Escape($_) + "(/|$)" }
    try {
        $zipArchive = [System.IO.Compression.ZipFile]::OpenRead($zip)
        try {
            foreach ($entry in $zipArchive.Entries) {
                $skip = $false
                foreach ($pat in $excludePatterns) {
                    if ($entry.FullName -match $pat) { $skip = $true; break }
                }
                if ($skip) { continue }

                $relPath = $entry.FullName -replace '/', [System.IO.Path]::DirectorySeparatorChar
                $destPath = Join-Path $tmp $relPath

                if ([string]::IsNullOrEmpty($entry.Name)) {
                    # Reiner Verzeichniseintrag ohne Datei, z.B. nginx' leere
                    # "logs"/"temp"-Ordner - die braucht nginx selbst beim Start
                    # (error_log/client_body_temp) und legt sie NICHT rekursiv
                    # selbst an. Explizit anlegen, sonst fehlen sie: unten wird
                    # sonst nur fuer tatsaechliche Dateien ein Zielordner erzeugt.
                    if (-not (Test-Path $destPath)) { New-Item -ItemType Directory -Path $destPath -Force | Out-Null }
                    continue
                }

                $destDir = Split-Path -Parent $destPath
                if (-not (Test-Path $destDir)) { New-Item -ItemType Directory -Path $destDir -Force | Out-Null }
                [System.IO.Compression.ZipFileExtensions]::ExtractToFile($entry, $destPath, $true)
            }
        } finally {
            $zipArchive.Dispose()
        }
    } catch {
        Write-Error @"
Entpacken von $ZipName fehlgeschlagen: $($_.Exception.Message)

Moegliche Ursache: $zip ist beschaedigt oder unvollstaendig heruntergeladen.
Datei loeschen und dieses Skript erneut starten, dann wird sie neu geladen:
    Remove-Item "$zip"
"@
        exit 1
    }

    # Manche ZIPs (PostgreSQL, Node) haben genau einen Wurzelordner, andere
    # (PHP) entpacken direkt flach - beides auf $TargetDir normalisieren.
    $entries = @(Get-ChildItem -Path $tmp)
    if ($entries.Count -eq 1 -and $entries[0].PSIsContainer) {
        $source = $entries[0].FullName
    } else {
        $source = $tmp
    }

    if (Test-Path $TargetDir) { Remove-Item $TargetDir -Recurse -Force }
    Move-Item -Path $source -Destination $TargetDir
    Remove-Item $tmp -Recurse -Force -ErrorAction SilentlyContinue
    Write-Ok "fertig: $TargetDir"
}

function Test-PortFree([int]$p) {
    try {
        $listener = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Loopback, $p)
        $listener.Start(); $listener.Stop()
        return $true
    } catch { return $false }
}

# ---------------------------------------------------------------------------
# Ab hier laufen die eigentlichen Setup-Schritte, dabei koennen bereits
# Hintergrundprozesse gestartet sein (allen voran PostgreSQL), wenn ein
# spaeterer Schritt fehlschlaegt (z.B. "composer install" wegen einer
# veralteten VCRUNTIME140.dll, siehe WINDOWS.md). Ohne diesen Trap wuerde
# ein solcher Abbruch PostgreSQL verwaist im Hintergrund weiterlaufen
# lassen - der naechste Lauf sieht dann eine "postmaster.pid"-Datei, die
# angeblich noch zu einem laufenden Server gehoert, und bricht ab mit
# "PostgreSQL hat sich sofort wieder beendet ... lock file already exists".
# Deshalb hier bei jedem Abbruch aufraeumen (siehe auch die Karteileichen-
# Pruefung direkt vor dem PostgreSQL-Start weiter unten, die einen bereits
# vorhandenen Fall davon selbst heilt).
# ---------------------------------------------------------------------------
trap {
    # WICHTIG: ohne dieses Write-Host wuerde der Trap die eigentliche
    # Fehlermeldung (z.B. von Write-Error weiter oben im Skript) stillschweigend
    # verschlucken - man saehe nur noch "Abbruch - raeume auf" ohne zu wissen,
    # woran es lag. Deshalb hier zuerst den Originalfehler ausgeben, dann
    # aufraeumen.
    Write-Host ""
    Write-Host "FEHLER: $($_.Exception.Message)" -ForegroundColor Red
    Write-Host ""
    Write-Warn2 "Abbruch - raeume gestartete Dienste auf, damit sie nicht verwaist weiterlaufen ..."
    try { Stop-Services } catch { }
    exit 1
}

# ---------------------------------------------------------------------------
Write-Host ""
Write-Host "Vetsoft Office - Windows-Setup (ohne Docker/WSL)" -ForegroundColor White
Write-Host ""

foreach ($d in @($Runtime, $Downloads, $LogDir)) {
    if (-not (Test-Path $d)) { New-Item -ItemType Directory -Path $d -Force | Out-Null }
}

# --- Port-Pruefung -------------------------------------------------------
Write-Step "Pruefe Ports"
if (-not (Test-PortFree $Port)) {
    $wer = ""
    try {
        $owner = (Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction Stop |
                  Select-Object -First 1).OwningProcess
        $op = Get-Process -Id $owner -ErrorAction SilentlyContinue
        if ($op) { $wer = "`nBelegt von: $($op.ProcessName) (PID $($op.Id))`n            $($op.Path)" }
    } catch { }
    Write-Error @"
Port $Port ist bereits belegt.$wer

Stammt der Prozess aus diesem Setup, hilft:
    .\setup-windows.ps1 -Stop
Sonst einen anderen Port waehlen:
    .\setup-windows.ps1 -Port 8090
"@
    exit 1
}
Write-Ok "Web-Port $Port frei."
if (-not (Test-PortFree $PgPort)) {
    Write-Warn2 "Port $PgPort belegt - laeuft PostgreSQL aus diesem Setup evtl. schon?"
    Write-Warn2 "Falls ja, ist das in Ordnung. Sonst: -PgPort <anderer Port> verwenden."
}

# --- PHP -----------------------------------------------------------------
Write-Step "PHP bereitstellen"
Get-AndExpand -Url $PhpZipUrl -ZipName "php.zip" -TargetDir $PhpDir `
    -MarkerFile $PhpExe `
    -Hint "Aktuelle PHP-Downloads (x64, Non-Thread-Safe, ZIP): https://windows.php.net/download/"

# --- PostgreSQL ----------------------------------------------------------
Write-Step "PostgreSQL bereitstellen"
Get-AndExpand -Url $PgZipUrl -ZipName "pgsql.zip" -TargetDir $PgDir `
    -MarkerFile (Join-Path $PgBin "initdb.exe") `
    -ExcludeTopLevel @("pgAdmin 4") `
    -Hint @"
Aktuelle PostgreSQL-Binaries (Windows x64, 'binaries only' ZIP, Version 18 oder neuer):
https://www.enterprisedb.com/download-postgresql-binaries
WICHTIG: Version 18 oder neuer, sonst kann vs\beispiele.dmp nicht importiert werden.
"@

# --- php.ini -------------------------------------------------------------
Write-Step "PHP konfigurieren"
$PhpIni = Join-Path $PhpDir "php.ini"
if (Test-Path $PhpIni) {
    Write-Info "php.ini vorhanden, bleibt unveraendert."
} else {
    $sessionDir = Join-Path $Runtime "sessions"
    if (-not (Test-Path $sessionDir)) { New-Item -ItemType Directory -Path $sessionDir -Force | Out-Null }
    $iniContent = @"
; Von setup-windows.ps1 erzeugt. Anpassungen bleiben bei einem erneuten
; Lauf erhalten (die Datei wird nur angelegt, wenn sie noch nicht existiert).
extension_dir = "$(Join-Path $PhpDir 'ext')"

extension=pgsql
extension=pdo_pgsql
extension=gd
extension=zip
extension=mbstring
extension=curl
extension=openssl
extension=fileinfo
extension=intl
extension=exif
extension=sodium

; nginx setzte client_max_body_size 30m - hier das Gegenstueck
upload_max_filesize = 30M
post_max_size = 30M
memory_limit = 512M
max_execution_time = 300

date.timezone = Europe/Berlin
session.save_path = "$sessionDir"

; Fehler ins Log statt in die Seite (Rechnungs-PDFs werden sonst korrupt,
; sobald eine Warnung mit in die Ausgabe rutscht)
display_errors = Off
log_errors = On
error_log = "$(Join-Path $LogDir 'php-error.log')"

; Wie docker-compose\config\php.ini (dort output_buffering=8192) - ohne das
; senden mehrere Stellen in der Anwendung (z.B. home\login_form.php: erst
; wird per bs_page_begin::write() schon Seiten-HTML ausgegeben, danach bei
; erfolgreichem Login noch ein header("Location: ...")) einen Redirect erst
; NACH eigenem Output. Ohne Output-Buffering scheitert das mit "headers
; already sent", der Redirect fehlt und es bleibt eine weisse/leere Seite
; stehen. PHPs eigene php.ini-production/-development (auch im Zip dabei)
; setzen dasselbe default-maessig auf 4096 - hier daher nicht dem PHP-
; Rohzustand (Aus) ueberlassen.
output_buffering = 8192
"@
    Set-Content -Path $PhpIni -Value $iniContent -Encoding ASCII
    Write-Ok "php.ini angelegt."
}

# --- Konfigurationsdateien der Anwendung ---------------------------------
Write-Step "Anwendungs-Konfiguration"

$ConfigInc = Join-Path $VsDir "vs_office_inc\config.inc.php"
if (-not (Test-Path $ConfigInc)) {
    Copy-Item (Join-Path $VsDir "vs_office_inc\config.inc.php.default") $ConfigInc
    Write-Ok "config.inc.php angelegt."
} else {
    Write-Info "config.inc.php vorhanden, bleibt unveraendert."
}

# vs_db_objects_inc.php zeigt in der Vorlage auf den Docker-Service
# "postgres-praxis" - hier auf die lokale Instanz umschreiben. Beide
# Verbindungen (demo/neu) zeigen bewusst auf dieselbe Datenbank: dieses
# Setup bringt nur die Lernversion mit (siehe WINDOWS.md).
$DbInc = Join-Path $VsDir "vs_lib\vs_db_objects_inc.php"
$dbIncContent = @"
<?php
/*
 * Von setup-windows.ps1 erzeugt (natives Windows-Setup ohne Docker).
 * Verbindet gegen die lokale PostgreSQL-Instanz aus windows-runtime\pgsql.
 * Wird bei jedem Setup-Lauf neu geschrieben.
 */

  define("vs_host","127.0.0.1");
  define("vs_port","$PgPort");
  define("vs_dbname","$DbName");
  define("vs_user","postgres");
  define("vs_password","postgres");
  define("vs_dbtyp","1");

  // Dieses Setup enthaelt nur die Lernversion/Beispieldaten, deshalb
  // zeigen beide Verbindungen auf dieselbe Datenbank (so ausdruecklich
  // in der Vorlage vorgesehen: "Fuer eine einfache Einzel-DB-Installation
  // koennen beide auf dieselbe Datenbank zeigen").
  define("vs_constring_demo", "host=127.0.0.1 port=$PgPort dbname=$DbName user=postgres password=postgres");
  define("vs_constring_neu",  "host=127.0.0.1 port=$PgPort dbname=$DbName user=postgres password=postgres");
  define("vs_constring", vs_constring_demo);

  function vs_active_constring()
  {
      if (session_status() === PHP_SESSION_NONE) {
          @session_start();
      }
      if (isset(`$_SESSION['vs_active_db']) && `$_SESSION['vs_active_db'] === 'neu') {
          return vs_constring_neu;
      }
      return vs_constring_demo;
  }
?>
"@
[System.IO.File]::WriteAllText($DbInc, $dbIncContent, (New-Object System.Text.UTF8Encoding $false))
Write-Ok "vs_db_objects_inc.php auf 127.0.0.1:$PgPort gesetzt."

# --- Datenbank -----------------------------------------------------------
Write-Step "Datenbank vorbereiten"

if ($Reset -and (Test-Path $PgData)) {
    Write-Warn2 "-Reset: bestehende Datenbank wird geloescht und neu aufgebaut."
    Invoke-Native (Join-Path $PgBin "pg_ctl.exe") @("-D", $PgData, "-m", "fast", "stop") | Out-Null
    Start-Sleep -Seconds 2
    Remove-Item $PgData -Recurse -Force
}

$freshCluster = $false
if (-not (Test-Path (Join-Path $PgData "PG_VERSION"))) {
    Write-Info "lege Datenbank-Cluster an (initdb) ..."
    $pwFile = Join-Path $Runtime "pgpass.tmp"
    Set-Content -Path $pwFile -Value "postgres" -Encoding ASCII -NoNewline
    try {
        $rc = Invoke-Native (Join-Path $PgBin "initdb.exe") `
            @("-D", $PgData, "-U", "postgres", "--pwfile=$pwFile", "--encoding=UTF8", "--locale=C") `
            { Write-Info $args[0] }
    } finally {
        Remove-Item $pwFile -Force -ErrorAction SilentlyContinue
    }
    if ($rc -ne 0 -or -not (Test-Path (Join-Path $PgData "PG_VERSION"))) {
        Write-Error "initdb ist fehlgeschlagen (Exitcode $rc) - siehe Ausgabe oben."
        exit 1
    }
    $freshCluster = $true
    Write-Ok "Cluster angelegt."
} else {
    Write-Info "Cluster vorhanden."
}

# Karteileiche abraeumen: bricht ein Lauf zwischen PostgreSQL-Start und dem
# naechsten "-Stop" ab (siehe Trap-Kommentar oben - das war bislang der
# Regelfall bei jedem Fehler in einem spaeteren Schritt), bleibt eine
# postmaster.pid stehen, die auf einen laengst nicht mehr laufenden Prozess
# zeigt. PostgreSQL verweigert dann jeden Neustart mit "lock file
# postmaster.pid already exists", obwohl gar nichts mehr laeuft. Deshalb
# hier selbst nachsehen, ob die PID darin wirklich noch zu einem laufenden
# postgres.exe aus diesem Setup gehoert, sonst die Datei als Karteileiche
# entfernen, bevor PostgreSQL gestartet wird.
$PmPidFile = Join-Path $PgData "postmaster.pid"
if (Test-Path $PmPidFile) {
    $pmPid = (Get-Content $PmPidFile -ErrorAction SilentlyContinue | Select-Object -First 1)
    $stillRunning = $false
    if ($pmPid -match '^\d+$') {
        $p = Get-Process -Id $pmPid -ErrorAction SilentlyContinue
        if ($p -and $p.Path -and ($p.Path -ieq (Join-Path $PgBin "postgres.exe"))) {
            $stillRunning = $true
        }
    }
    if (-not $stillRunning) {
        Write-Warn2 "verwaiste postmaster.pid gefunden (PID $pmPid laeuft nicht mehr) - wird entfernt."
        Remove-Item $PmPidFile -Force -ErrorAction SilentlyContinue
    }
}

Write-Info "starte PostgreSQL auf Port $PgPort ..."
$pgLog = Join-Path $LogDir "postgres.log"

# NICHT ueber "pg_ctl start | ..." starten: pg_ctl startet postgres.exe als
# Enkelprozess, der die Schreibseite der Pipe erbt. Die Pipeline endet dann
# erst, wenn der Server sich beendet - das Skript haengt. Deshalb postgres.exe
# direkt als Hintergrundprozess starten (analog zum PHP-Webserver unten) und
# die Bereitschaft mit pg_isready abfragen. Beendet wird weiter mit pg_ctl
# stop, das findet den Server ueber postmaster.pid.
$pgProc = Start-Process -FilePath (Join-Path $PgBin "postgres.exe") `
    -ArgumentList @("-D", "`"$PgData`"", "-p", "$PgPort", "-h", "127.0.0.1") `
    -RedirectStandardError $pgLog -WindowStyle Hidden -PassThru

# Der Prozess ist sofort da, nimmt aber erst nach dem Recovery Verbindungen
# an - das kann einen Moment dauern.
$ready = $false
for ($i = 0; $i -lt 30; $i++) {
    Start-Sleep -Seconds 1
    if ($pgProc.HasExited) {
        Write-Error "PostgreSQL hat sich sofort wieder beendet (Exitcode $($pgProc.ExitCode)). Log: $pgLog"
        exit 1
    }
    $rc = Invoke-Native (Join-Path $PgBin "pg_isready.exe") @("-h", "127.0.0.1", "-p", "$PgPort")
    if ($rc -eq 0) { $ready = $true; break }
}
if (-not $ready) {
    Write-Error "PostgreSQL nimmt keine Verbindungen an. Log: $pgLog"
    exit 1
}
Write-Ok "PostgreSQL laeuft."

$env:PGPASSWORD = "postgres"
$psql = Join-Path $PgBin "psql.exe"

$dbExists = Invoke-NativeCapture $psql @(
    "-h", "127.0.0.1", "-p", "$PgPort", "-U", "postgres", "-t", "-A",
    "-c", "SELECT 1 FROM pg_database WHERE datname='$DbName'")

if ($dbExists -ne "1") {
    Write-Info "lege Datenbank '$DbName' an und importiere Beispieldaten ..."
    Invoke-Native (Join-Path $PgBin "createdb.exe") `
        @("-h", "127.0.0.1", "-p", "$PgPort", "-U", "postgres", $DbName) `
        { Write-Info $args[0] } | Out-Null
    Invoke-Native (Join-Path $PgBin "pg_restore.exe") `
        @("-h", "127.0.0.1", "-p", "$PgPort", "-U", "postgres",
          "-d", $DbName, "--no-owner", (Join-Path $VsDir "beispiele.dmp")) `
        { if ($args[0] -match "error|FEHLER") { Write-Warn2 $args[0] } } | Out-Null

    # Gegenprobe: ohne Besitzer-Daten ist der Import schiefgegangen
    $cnt = Invoke-NativeCapture $psql @(
        "-h", "127.0.0.1", "-p", "$PgPort", "-U", "postgres", "-d", $DbName, "-t", "-A",
        "-c", "SELECT count(*) FROM vs_besitzer")
    if (-not $cnt -or [int]$cnt -lt 1) {
        Write-Error "Import der Beispieldaten fehlgeschlagen (keine Besitzer in der Datenbank)."
        exit 1
    }
    # beispiele.dmp bringt eine mittlerweile toten Fiskaly-Sandbox-TSS als
    # tse_id/client_id mit. Bezahlung ist ohne TSE-Konfiguration bewusst
    # autark moeglich (siehe tse_lib.php::tse_aktiv()) - deshalb hier leeren,
    # statt jede Zahlung gegen die tote TSS laufen und mit einem
    # Fiskaly-Fehler scheitern zu lassen. TSE-Nutzung: fisk_cli_v2/setup_new_tss.php.
    Invoke-Native $psql @(
        "-h", "127.0.0.1", "-p", "$PgPort", "-U", "postgres", "-d", $DbName,
        "-q", "-c", "UPDATE vs_config SET var_value = '' WHERE var_name IN ('tse_id','client_id');") | Out-Null

    Write-Ok "Beispieldaten importiert ($cnt Besitzer)."
} else {
    Write-Info "Datenbank '$DbName' vorhanden (Zuruecksetzen: -Reset)."
}

# Offene SQL-Migrationen einspielen. Die Skripte sind durchweg mit
# IF NOT EXISTS / WHERE NOT EXISTS formuliert, ein erneuter Lauf ist
# deshalb unschaedlich.
$sqlDir = Join-Path $VsDir "tools\sql"
if (Test-Path $sqlDir) {
    Write-Info "wende SQL-Migrationen an ..."
    Get-ChildItem -Path $sqlDir -Filter "*.sql" | Sort-Object Name | ForEach-Object {
        Invoke-Native $psql `
            @("-h", "127.0.0.1", "-p", "$PgPort", "-U", "postgres", "-d", $DbName,
              "-q", "-f", $_.FullName) `
            { if ($args[0] -match "FEHLER|ERROR") { Write-Warn2 $args[0] } } | Out-Null
    }
    Write-Ok "Migrationen angewendet."
}

# --- Abhaengigkeiten (vendor / node_modules) -----------------------------
Write-Step "Abhaengigkeiten der Anwendung"

$vendorAutoload = Join-Path $VsDir "vendor\autoload.php"
if (-not (Test-Path $vendorAutoload)) {
    $composerPhar = Join-Path $Runtime "composer.phar"
    if (-not (Test-Path $composerPhar)) {
        Write-Info "lade Composer ..."
        try {
            Invoke-WebRequest -Uri $ComposerUrl -OutFile $composerPhar -UseBasicParsing
        } catch {
            Write-Error "Composer-Download fehlgeschlagen: $($_.Exception.Message)"
            exit 1
        }
    }
    Write-Info "installiere PHP-Bibliotheken (dauert einen Moment) ..."
    Push-Location $VsDir
    Invoke-Native $PhpExe `
        @("-c", $PhpIni, $composerPhar, "install", "--no-interaction", "--no-progress") `
        { Write-Info $args[0] } | Out-Null
    Pop-Location
    if (-not (Test-Path $vendorAutoload)) {
        Write-Error "composer install ist fehlgeschlagen - siehe Ausgabe oben."
        exit 1
    }
    Write-Ok "PHP-Bibliotheken installiert."
} else {
    Write-Info "vendor\ vorhanden."
}

$nodeModules = Join-Path $VsDir "node_modules"
if (-not (Test-Path (Join-Path $nodeModules "bootstrap"))) {
    Write-Step "Frontend-Bibliotheken"
    Get-AndExpand -Url $NodeZipUrl -ZipName "node.zip" -TargetDir $NodeDir `
        -MarkerFile (Join-Path $NodeDir "npm.cmd") `
        -Hint "Aktuelle Node.js-Downloads (Windows x64, ZIP): https://nodejs.org/en/download"

    Write-Info "installiere Frontend-Bibliotheken (npm ci, dauert einen Moment) ..."
    Push-Location $VsDir
    $env:Path = "$NodeDir;$env:Path"
    Invoke-Native (Join-Path $NodeDir "npm.cmd") @("ci", "--no-audit", "--no-fund") `
        { Write-Info $args[0] } | Out-Null
    Pop-Location
    if (-not (Test-Path (Join-Path $nodeModules "bootstrap"))) {
        Write-Error "npm ci ist fehlgeschlagen - siehe Ausgabe oben."
        exit 1
    }
    Write-Ok "Frontend-Bibliotheken installiert."
} else {
    Write-Info "node_modules\ vorhanden."
}

# --- Webserver starten: nginx + php-cgi-Pool ------------------------------
# Dieselbe Server-Architektur wie die Docker-Installation (nginx + mehrere
# PHP-Worker) statt eines einzelnen, seriell arbeitenden Prozesses - siehe
# Kopfkommentar. Ein vorheriger Lauf wird zuerst sauber beendet, falls noch
# etwas laeuft (z.B. nach einem Absturz), sonst schlaegt der Start der
# php-cgi-Ports weiter unten fehl. -SkipPostgres: PostgreSQL laeuft bereits
# aus dem "Datenbank vorbereiten"-Schritt weiter oben in DIESEM Lauf und
# muss fuer die Anwendung weiterlaufen - ohne den Schalter wuerde es hier
# mit abgeschossen und nirgends wieder gestartet.
Write-Step "Webserver starten"
Stop-Services -SkipPostgres | Out-Null

# Fiskaly-Zugangsdaten aus .env in die Prozess-Umgebung uebernehmen (das
# docker-compose.yml reicht sie ebenso als Umgebungsvariablen an PHP durch).
# Start-Process vererbt die Prozessumgebung an die Kindprozesse (php-cgi),
# wie es der bisherige php.exe-Aufruf auch schon tat. Ohne sie laeuft alles
# ausser der TSE-Anbindung - siehe WINDOWS.md.
$envFile = Join-Path $Root ".env"
if (Test-Path $envFile) {
    Get-Content $envFile | ForEach-Object {
        if ($_ -match '^\s*(FISKALY_API_KEY|FISKALY_API_SECRET)\s*=\s*(.+?)\s*$') {
            Set-Item -Path "env:$($Matches[1])" -Value $Matches[2]
        }
    }
    if ($env:FISKALY_API_KEY) { Write-Info "Fiskaly-Zugangsdaten aus .env uebernommen." }
} else {
    Write-Info "keine .env vorhanden - TSE/Fiskaly bleibt inaktiv (fuer's Ausprobieren ohne Belang)."
}

# --- nginx bereitstellen ---------------------------------------------------
Get-AndExpand -Url $NginxZipUrl -ZipName "nginx.zip" -TargetDir $NginxDir `
    -MarkerFile $NginxExe `
    -Hint "Aktuelle nginx-Windows-Downloads (ZIP): https://nginx.org/en/download.html"

# --- php-cgi-Pool starten ---------------------------------------------------
# Kein PHP_FCGI_CHILDREN (siehe Kopfkommentar zu $PhpCgiChildren): stattdessen
# $PhpCgiChildren unabhaengige php-cgi.exe, je ein eigener TCP-Port, nginx
# verteilt per upstream-Block. Bewusst OHNE PHP_FCGI_MAX_REQUESTS - ein
# selbst beendender php-cgi-Prozess wuerde hier nicht automatisch neu
# gestartet (kein Supervisor), die Prozesse laufen deshalb unbegrenzt.
Write-Step "PHP-Prozesspool starten ($PhpCgiChildren x php-cgi)"
$phpCgiPids = @()
for ($i = 0; $i -lt $PhpCgiChildren; $i++) {
    $cgiPort = $PhpCgiBasePort + $i
    $proc = Start-Process -FilePath $PhpCgiExe `
        -ArgumentList @("-c", "`"$PhpIni`"", "-b", "127.0.0.1:$cgiPort") `
        -RedirectStandardOutput (Join-Path $LogDir "php-cgi-$cgiPort.log") `
        -RedirectStandardError (Join-Path $LogDir "php-cgi-$cgiPort.err.log") `
        -WindowStyle Hidden -PassThru
    $phpCgiPids += $proc.Id
}
Set-Content -Path $PhpCgiPidsFile -Value ($phpCgiPids -join "`n") -Encoding ASCII
Start-Sleep -Seconds 2
$phpCgiAlive = @($phpCgiPids | Where-Object { Get-Process -Id $_ -ErrorAction SilentlyContinue }).Count
if ($phpCgiAlive -lt $PhpCgiChildren) {
    Write-Error "Nur $phpCgiAlive von $PhpCgiChildren php-cgi-Prozessen laufen. Logs: $(Join-Path $LogDir 'php-cgi-*.err.log')"
    exit 1
}
Write-Ok "$PhpCgiChildren php-cgi-Prozesse laufen (Ports $PhpCgiBasePort-$($PhpCgiBasePort + $PhpCgiChildren - 1))."

# --- nginx-Config erzeugen und starten -------------------------------------
# Pfade mit / statt \ - nginx unter Windows erwartet/normalisiert
# Vorwaertsslashes in der Config zuverlaessiger als Backslashes.
# fastcgi_params/mime.types kommen aus dem entpackten nginx-ZIP selbst
# (conf\), per absolutem Pfad eingebunden statt relativ zum Arbeits-
# verzeichnis - fehlten die, kaeme (wie beim Linux-Pendant getestet und
# bestaetigt) trotz HTTP 200 ein leerer Seiteninhalt zurueck.
$fwd = { param($p) $p -replace '\\', '/' }
$vsDirFwd    = & $fwd $VsDir
$logDirFwd   = & $fwd $LogDir
$nginxConfDirFwd = & $fwd (Join-Path $NginxDir "conf")
$nginxPidFileFwd = & $fwd $NginxPidFile
$nginxDirFwd = & $fwd $NginxDir

$upstreamLines = (0..($PhpCgiChildren - 1) | ForEach-Object {
    "        server 127.0.0.1:$($PhpCgiBasePort + $_);"
}) -join "`n"

$nginxConfContent = @"
worker_processes 1;
error_log $logDirFwd/nginx-error.log;
pid $nginxPidFileFwd;

events {
    worker_connections 128;
}

http {
    include $nginxConfDirFwd/mime.types;
    default_type application/octet-stream;
    client_max_body_size 30m;
    access_log $logDirFwd/nginx-access.log;

    upstream php_pool {
$upstreamLines
    }

    server {
        listen 127.0.0.1:$Port;
        index home/start.php index.php index.html;
        root $vsDirFwd;

        # Sicherheits-Header (siehe integrationen/haertung/README.md). CSP bewusst nicht
        # streng (Vue-Inline-Templates brauchen unsafe-inline/-eval), sperrt aber fremde
        # Quellen, Einbettung in fremde Seiten, fremde Formularziele und <base>-Umbiegen.
        server_tokens off;
        fastcgi_hide_header X-Powered-By;
        add_header X-Content-Type-Options "nosniff" always;
        add_header X-Frame-Options "SAMEORIGIN" always;
        add_header Referrer-Policy "same-origin" always;
        add_header Permissions-Policy "camera=(), microphone=(), geolocation=(), payment=(), usb=()" always;
        add_header Content-Security-Policy "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; frame-src 'self' blob: data:; object-src 'self' blob:; media-src 'self' blob: data:; worker-src 'self' blob:; frame-ancestors 'self'; base-uri 'self'; form-action 'self'" always;
        # Nicht ueber HTTP ausliefern: Dotfiles, DB-Dumps/SQL/Skripte,
        # Config-Backups/-Vorlagen (config.inc.php-<Datum>, *.php.default/.template)
        # und reine CLI-/Include-Verzeichnisse. Muss vor dem PHP-Block stehen.
        # Startadresse: ohne Regel lieferte index home/start.php die Seite unter /
        location = / { absolute_redirect off; return 302 /home/start.php; }
        location ~ /\. { deny all; }
        location ~* \.(dmp|sql|sh|env|log|bak)`$ { deny all; }
        location ~ \.php[.-] { deny all; }
        location ^~ /fisk_cli_v2/ { deny all; }
        location ^~ /admin/scripts/ { deny all; }
        location ^~ /admin/include/ { deny all; }

        # Patienten-/Praxisdaten und Abhaengigkeiten: nie direkt ueber HTTP
        # (die App liefert sie nur ueber die angemeldeten APIs aus).
        location ^~ /vsdata/ { deny all; }
        location ^~ /int_data/ { deny all; }
        location ^~ /Roentgen-Export { deny all; }
        location ^~ /vendor/ { deny all; }
        location ^~ /templates/ { deny all; }
        location ^~ /install-docs/ { deny all; }
        location ~ ^/(composer\.(json|lock)|package(-lock)?\.json)`$ { deny all; }
        location ~ ^/\.settings { deny all; }
        # node_modules: nur die im Frontend eingebundenen Pakete
        location ~* ^/node_modules/.*\.php`$ { deny all; }
        location ~ ^/node_modules/(?!(bootstrap|bootstrap-icons|bootstrap-datepicker|vanillajs-datepicker|jquery|lucide-static|vue|@fontsource-variable/newsreader)/) { deny all; }

        location ~ \.php`$ {
            try_files `$uri =404;
            fastcgi_split_path_info ^(.+\.php)(/.+)`$;
            fastcgi_pass php_pool;
            fastcgi_index index.php;
            include $nginxConfDirFwd/fastcgi_params;
            fastcgi_param SCRIPT_FILENAME `$document_root`$fastcgi_script_name;
            fastcgi_param PATH_INFO `$fastcgi_path_info;
        }
    }
}
"@
# UTF8 ohne BOM (New-Object ... $false) - Set-Content -Encoding UTF8 wuerde
# unter Windows PowerShell 5.1 immer eine BOM voranstellen, die nginx als
# Config-Datei nicht erwartet.
[System.IO.File]::WriteAllText($NginxConf, $nginxConfContent, (New-Object System.Text.UTF8Encoding $false))

# -p (Prefix) explizit setzen: ohne -p sucht nginx seine Default-Pfade
# (u.a. "logs/error.log" fuer die eigenen Startmeldungen und den Default
# fuer client_body_temp_path etc., beides in der Config oben nicht explizit
# gesetzt) relativ zum AKTUELLEN ARBEITSVERZEICHNIS DES AUFRUFERS, nicht
# relativ zu nginx.exe. Ruft man das Skript aus dem Projektordner auf (der
# Normalfall), landet nginx damit faelschlich bei z.B.
# "<Projektordner>\temp\client_body_temp" statt "windows-runtime\nginx\temp\
# ...", und CreateDirectory() schlaegt fehl, weil der Zwischenordner "temp"
# dort gar nicht existiert (schon beobachtet: "nginx: configuration file
# ... test failed" trotz "syntax is ok"). Mit explizitem -p ist das Verhalten
# unabhaengig vom Arbeitsverzeichnis des Aufrufers - deshalb hier UND beim
# eigentlichen Start (auch wenn -WorkingDirectory dort bisher zufaellig
# geholfen hat).
#
# "nginx -t" schreibt seine Bestaetigung/Fehler nach stderr - dafuer
# Invoke-Native mit sammelndem OnLine statt Invoke-NativeCapture, das
# stderr-Zeilen (ErrorRecord) verwirft und hier sonst immer leer waere.
$nginxTestLines = New-Object System.Collections.Generic.List[string]
$nginxTestRc = Invoke-Native $NginxExe @("-t", "-c", $NginxConf, "-p", $nginxDirFwd) { $nginxTestLines.Add($args[0]) }
if ($nginxTestRc -ne 0) {
    Write-Error "nginx-Konfiguration ungueltig:`n$($nginxTestLines -join "`n")"
    exit 1
}

$nginxProc = Start-Process -FilePath $NginxExe `
    -ArgumentList @("-c", "`"$NginxConf`"", "-p", "`"$nginxDirFwd`"") `
    -WorkingDirectory $NginxDir `
    -WindowStyle Hidden -PassThru
Set-Content -Path $NginxPidFile -Value $nginxProc.Id -Encoding ASCII
Start-Sleep -Seconds 2

if (-not (Test-PortFree $Port)) {
    Write-Ok "nginx laeuft (Port $Port belegt)."
} else {
    Write-Error "nginx scheint nicht zu laufen (Port $Port weiterhin frei). Log: $(Join-Path $LogDir 'nginx-error.log')"
    exit 1
}

$url = "http://127.0.0.1:$Port/home/login_form.php"

# Gegenprobe: antwortet die Anwendung wirklich?
try {
    $resp = Invoke-WebRequest -Uri $url -UseBasicParsing -TimeoutSec 15 -MaximumRedirection 5
    Write-Ok "Anwendung antwortet (HTTP $($resp.StatusCode))."
} catch {
    Write-Warn2 "Die Anwendung antwortet noch nicht sauber: $($_.Exception.Message)"
    Write-Warn2 "Logs: $(Join-Path $LogDir 'nginx-error.log')  /  $(Join-Path $LogDir 'php-error.log')  /  $(Join-Path $LogDir 'php-cgi-*.err.log')"
}

Register-AutoStart

Write-Host ""
Write-Host "-----------------------------------------------------------" -ForegroundColor Green
Write-Host " Vetsoft Office laeuft:" -ForegroundColor Green
Write-Host ""
Write-Host "   $url" -ForegroundColor White
Write-Host ""
Write-Host "   Anmeldung: vetsoft / vetsoft   (Beispieldaten)" -ForegroundColor Green
Write-Host "-----------------------------------------------------------" -ForegroundColor Green
Write-Host ""
Write-Host "Beenden:        .\setup-windows.ps1 -Stop"
Write-Host "Daten zuruecksetzen: .\setup-windows.ps1 -Reset"
Write-Host "Alles entfernen:     .\setup-windows.ps1 -Clean"
Write-Host ""

if (-not $NoBrowser) { Start-Process $url }
