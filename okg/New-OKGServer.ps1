#Requires -RunAsAdministrator
<#
.SYNOPSIS
    Builds the OKG test server next to the LoGD server on this machine.

.DESCRIPTION
    Run once, as Administrator, from a download of the Sanfeld/OKG repository
    (GitHub: Code -> Download ZIP, unzipped). It leaves the LoGD site alone and:

      1. sets up a second IIS site "OKG" (C:\inetpub\okg, PHP in C:\PHP\okg,
         HTTPS on 127.0.0.1:8444 for okg.sanfeld.com) with its own database
         "okg" and user, using Setup-LoGD.ps1 with OKG's defaults; the MariaDB
         root password is read from LoGD's setup secrets;
      2. copies the LoGD database into "okg" and removes the players: every
         account that is not staff, and mail, chat, news, logs and per-player
         data. Staff accounts, modules, settings, creatures, drinks and the
         rest of the game's content stay;
      3. switches off every module not in okg\modules-kept.txt (about 75%);
         they stay installed and can be switched back on in Manage Modules;
      4. writes dbconnect.php (from LoGD's, with OKG's database), installs the
         old modules and their compatibility layer, locks the site down and
         installs the "OKG Updater" (releases of Sanfeld/OKG).

    Cloudflare already routes okg.sanfeld.com to 127.0.0.1:8444 through the
    LOTGD tunnel, so the game is online when this finishes.

    Safe to run again: it asks before replacing an existing OKG database.

.EXAMPLE
    cd C:\Users\me\Downloads\OKG-main
    .\okg\New-OKGServer.ps1
#>
[CmdletBinding()]
param(
    [string]$LoGDRoot  = 'C:\inetpub\lotgd',
    [string]$OkgRoot   = 'C:\inetpub\okg',
    [string]$SourceDb  = 'lotgd',
    [string]$OkgDb     = 'okg',
    [string]$HostName  = 'okg.sanfeld.com',
    [int]$HttpsPort    = 8444,
    [string]$AppPool   = 'OKG',
    [string]$PhpDir    = 'C:\PHP\okg',
    [switch]$Force
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'

$Repo     = Split-Path -Parent $PSScriptRoot
$OkgGame  = Join-Path $OkgRoot 'game'
$OkgData  = Join-Path $OkgRoot 'data'
$OkgPriv  = Join-Path $OkgData 'private'
$KeepFile = Join-Path $PSScriptRoot 'modules-kept.txt'
$NoBom    = New-Object System.Text.UTF8Encoding($false)

function Write-Step([string]$Text) { Write-Host ''; Write-Host "==> $Text" -ForegroundColor Cyan }
function Write-Ok([string]$Text)   { Write-Host "    $Text" -ForegroundColor Green }
function Write-Info([string]$Text) { Write-Host "    $Text" }

function Read-SecretsFile([string]$Path) {
    $map = @{}
    if (Test-Path $Path) {
        foreach ($line in Get-Content $Path) {
            if ($line -match '^\s*([A-Za-z0-9_]+)\s*=\s*(.*)$') { $map[$Matches[1]] = $Matches[2] }
        }
    }
    return $map
}

# ---------------------------------------------------------------------------
Write-Step 'Checking'
foreach ($p in @((Join-Path $Repo 'Setup-LoGD.ps1'), (Join-Path $Repo 'game\index.php'), (Join-Path $Repo 'legacy-modules\Install-LegacyModules.ps1'), (Join-Path $Repo 'updater\Install-LoGDUpdater.ps1'), $KeepFile)) {
    if (-not (Test-Path $p)) { throw "Not found: $p. Run this from an unzipped download of the OKG repository." }
}
$logdConnect = Join-Path $LoGDRoot 'game\dbconnect.php'
if (-not (Test-Path $logdConnect)) { throw "LoGD's dbconnect.php not found at $logdConnect." }
$logdSecrets = Read-SecretsFile (Join-Path $LoGDRoot 'data\private\setup-secrets.txt')
$rootPw = $logdSecrets['MARIADB_ROOT_PASSWORD']
if (-not $rootPw) {
    $rootPw = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR((Read-Host -AsSecureString 'MariaDB root password')))
}
$svc = Get-CimInstance Win32_Service | Where-Object { $_.Name -match '^(MariaDB|MySQL)' } | Select-Object -First 1
if (-not $svc -or $svc.PathName -notmatch '^"?(.+?\\bin)\\') { throw 'The MariaDB service was not found.' }
$bin = $Matches[1]
$mysql = Join-Path $bin 'mysql.exe'; if (-not (Test-Path $mysql)) { $mysql = Join-Path $bin 'mariadb.exe' }
$dump = Join-Path $bin 'mysqldump.exe'; if (-not (Test-Path $dump)) { $dump = Join-Path $bin 'mariadb-dump.exe' }
Write-Ok "LoGD found, MariaDB tools in $bin"

# ---------------------------------------------------------------------------
Write-Step 'Setting up the OKG site (Setup-LoGD.ps1 with OKG defaults)'
$secure = ConvertTo-SecureString $rootPw -AsPlainText -Force
& (Join-Path $Repo 'Setup-LoGD.ps1') -MariaDbRootPassword $secure -HostName $HostName -SiteRoot $OkgGame -DataRoot $OkgData `
    -PhpDir $PhpDir -DatabaseName $OkgDb -DatabaseUser $OkgDb -HttpsPort $HttpsPort -SiteName 'OKG' -AppPoolName $AppPool
$okgSecrets = Read-SecretsFile (Join-Path $OkgPriv 'setup-secrets.txt')
$okgDbPw = $okgSecrets['LOTGD_DB_PASSWORD']
if (-not $okgDbPw) { throw 'The OKG database password was not written by Setup-LoGD.ps1.' }

# Root credentials for the copy, in a temporary option file (never on the command line).
$cnf = Join-Path $OkgPriv 'root-client.cnf'
Set-Content -Path $cnf -Encoding ASCII -Value @('[client]', 'user=root', "password=$rootPw", 'host=127.0.0.1', 'port=3306')
try {
    function Invoke-Sql([string]$Db, [string]$Sql) {
        $out = $Sql | & $mysql "--defaults-extra-file=$cnf" '--batch' '--skip-column-names' $Db 2>&1
        if ($LASTEXITCODE -ne 0) { throw "SQL failed: $out" }
        return $out
    }

    # -----------------------------------------------------------------------
    Write-Step "Copying the '$SourceDb' database into '$OkgDb'"
    $existing = [int](Invoke-Sql $OkgDb "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='$OkgDb';")
    if ($existing -gt 0 -and -not $Force) {
        $answer = Read-Host "The '$OkgDb' database already has $existing tables. Replace them with a fresh copy of LoGD? (yes/no)"
        if ($answer -ne 'yes') { throw 'Stopped: the OKG database was left as it is.' }
    }
    $dumpFile = Join-Path $OkgPriv "copy-of-$SourceDb.sql"
    & $dump "--defaults-extra-file=$cnf" '--single-transaction' '--routines' '--events' '--add-drop-table' "--result-file=$dumpFile" $SourceDb
    if ($LASTEXITCODE -ne 0) { throw "mysqldump failed (exit $LASTEXITCODE)." }
    $import = & cmd.exe /c "`"$mysql`" --defaults-extra-file=`"$cnf`" $OkgDb < `"$dumpFile`"" 2>&1
    if ($LASTEXITCODE -ne 0) { throw "Importing the copy failed: $import" }
    Remove-Item $dumpFile -Force
    Write-Ok 'Copied'

    # -----------------------------------------------------------------------
    Write-Step 'Removing the players (staff accounts stay)'
    $tables = @(Invoke-Sql $OkgDb 'SHOW TABLES;')
    $has = @{}; foreach ($t in $tables) { $has[[string]$t] = $true }
    $sql = [Collections.Generic.List[string]]::new()
    $sql.Add('DELETE FROM accounts WHERE superuser = 0;')
    # Activity of the old world: start empty.
    foreach ($t in 'commentary','news','mail','mailoutbox','debuglog','debuglog_archive','faillog','action_log','presence',
                   'realtime_streams','encounter_slots','granted_navs','bounty','paylog','petitions','logdforum','mod_mightyblogs',
                   'referers','accounts_output') {
        if ($has.ContainsKey($t)) { $sql.Add("DELETE FROM ``$t``;") }
    }
    # Per-player data of removed accounts.
    $orphans = @{ 'module_userprefs' = 'userid'; 'inventory' = 'userid'; 'dwellings' = 'ownerid'; 'partykeys' = 'ownerid'; 'twofactorauth_passkeys' = 'acctid' }
    foreach ($t in $orphans.Keys) {
        if ($has.ContainsKey($t)) { $sql.Add("DELETE FROM ``$t`` WHERE $($orphans[$t]) <> 0 AND $($orphans[$t]) NOT IN (SELECT acctid FROM accounts);") }
    }
    if ($has.ContainsKey('stones')) { $sql.Add('UPDATE stones SET owner = 0 WHERE owner NOT IN (SELECT acctid FROM accounts);') }
    # The game's own address.
    $sql.Add("UPDATE settings SET value = 'https://$HostName/' WHERE setting = 'serverurl';")
    $sql.Add("REPLACE INTO settings (setting, value) VALUES ('gamename', 'OKG'), ('villagename', 'Simpevarp');")
    $sql.Add("UPDATE accounts SET location = 'Simpevarp' WHERE location = 'Degolburg';")
    # Start the staff accounts on a clean page: their stored LoGD page is not copied.
    $sql.Add("UPDATE accounts SET restorepage = 'village.php', allowednavs = 'a:1:{s:11:`"village.php`";b:1;}', loggedin = 0;")
    Invoke-Sql $OkgDb ($sql -join "`n") | Out-Null
    $staff = Invoke-Sql $OkgDb 'SELECT COUNT(*) FROM accounts;'
    Write-Ok "Players removed; $staff staff account(s) kept"

    # -----------------------------------------------------------------------
    Write-Step 'Switching off the modules OKG does not use'
    $keep = @(Get-Content $KeepFile | ForEach-Object { ($_ -split "`t")[0].Trim() } | Where-Object { $_ -match '^[A-Za-z0-9_]+$' })
    $list = ($keep | ForEach-Object { "'$_'" }) -join ','
    Invoke-Sql $OkgDb "UPDATE modules SET active = 0 WHERE active = 1 AND modulename NOT IN ($list);" | Out-Null
    $on = Invoke-Sql $OkgDb 'SELECT COUNT(*) FROM modules WHERE active = 1;'
    $off = Invoke-Sql $OkgDb 'SELECT COUNT(*) FROM modules WHERE active = 0;'
    Write-Ok "$on modules on, $off off (switch any back on in Manage Modules)"
} finally {
    Remove-Item $cnf -Force -ErrorAction SilentlyContinue
}

# ---------------------------------------------------------------------------
Write-Step 'Writing dbconnect.php for OKG'
$connect = [IO.File]::ReadAllText($logdConnect)
$cache = (Join-Path $OkgData 'cache').Replace('\', '\\')
$connect = [regex]::Replace($connect, "('DB_USER'\s*=>\s*)(['`"]).*?\2", "`${1}'$OkgDb'")
$connect = [regex]::Replace($connect, "('DB_NAME'\s*=>\s*)(['`"]).*?\2", "`${1}'$OkgDb'")
$connect = [regex]::Replace($connect, "('DB_PASS'\s*=>\s*)(['`"]).*?\2", "`${1}'$okgDbPw'")
$connect = [regex]::Replace($connect, "('DB_DATACACHEPATH'\s*=>\s*)(['`"]).*?\2", "`${1}'$cache'")
$connect = $connect -replace '(?m)^//This file automatically created.*$', "// Written by okg\New-OKGServer.ps1 on $(Get-Date -Format 'yyyy-MM-dd HH:mm') from LoGD's dbconnect.php"
[IO.File]::WriteAllText((Join-Path $OkgGame 'dbconnect.php'), $connect, $NoBom)
Set-Content -Path (Join-Path $OkgGame 'LOTGD_VERSION') -Value (Get-Content (Join-Path $Repo 'VERSION') -TotalCount 1).Trim() -Encoding ASCII
# The async settings: LoGD's own file if it has one, else the defaults.
$asyncFile = Join-Path $OkgGame 'config\async.settings.php'
if (-not (Test-Path $asyncFile)) {
    $fromLogd = Join-Path $LoGDRoot 'game\config\async.settings.php'
    $from = if (Test-Path $fromLogd) { $fromLogd } else { Join-Path $OkgGame 'config\async.settings.php.dist' }
    if (Test-Path $from) { Copy-Item $from $asyncFile -Force }
}
Write-Ok 'dbconnect.php, LOTGD_VERSION and async.settings.php written'

# ---------------------------------------------------------------------------
Write-Step 'Old modules and their compatibility layer'
& (Join-Path $Repo 'legacy-modules\Install-LegacyModules.ps1') -GameRoot $OkgGame -DataRoot $OkgData -PhpDir $PhpDir -AppPoolName $AppPool

Write-Step 'Locking the site down'
& (Join-Path $Repo 'Setup-LoGD.ps1') -LockDown -HostName $HostName -SiteRoot $OkgGame -DataRoot $OkgData `
    -PhpDir $PhpDir -DatabaseName $OkgDb -DatabaseUser $OkgDb -HttpsPort $HttpsPort -SiteName 'OKG' -AppPoolName $AppPool

Write-Step 'OKG Updater'
& (Join-Path $Repo 'updater\Install-LoGDUpdater.ps1') -Root $OkgRoot -AppPool $AppPool -PhpExe (Join-Path $PhpDir 'php.exe') -TaskName 'OKG Updater'

Get-ChildItem (Join-Path $OkgData 'cache') -Force -ErrorAction SilentlyContinue | Remove-Item -Recurse -Force -ErrorAction SilentlyContinue
Write-Host ''
Write-Host '============================================================' -ForegroundColor Green
Write-Host " OKG is installed: https://$HostName" -ForegroundColor Green
Write-Host '============================================================' -ForegroundColor Green
Write-Host '  Log in with your LoGD staff account (same name and password).'
Write-Host "  LoGD at $LoGDRoot was not changed."
