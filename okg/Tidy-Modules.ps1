<#
.SYNOPSIS
    Cleans up OKG's modules: uninstalls every module that is not in use and
    moves its files out of the game, keeping a full copy.

.DESCRIPTION
    Run this on the game server, in PowerShell opened with "Run as
    administrator", from an unzipped download of the OKG repository:

        .\okg\Tidy-Modules.ps1

    1. Backs up first, into C:\inetpub\okg\module-archive\<date>\:
       the whole modules folder (modules\) and the OKG database
       (okg-database.sql).
    2. Switches on OKG's own work skills (Cutting, Safety, Rigging), which
       switches the fantasy specialties off.
    3. Uninstalls every installed module that is not active, except OKG's own
       modules (they stay installed even when switched off).
    4. Moves the files of every module that is neither active nor one of OKG's
       own out of game\modules (they stay in the archive).
    5. Empties the game's cache.

    To bring a module back later: copy its .php file (and its folder, if it
    has one) from the archive's modules\ folder into
    C:\inetpub\okg\game\modules, then install it in Manage Modules.
#>
[CmdletBinding()]
param(
    [string]$OkgRoot  = 'C:\inetpub\okg',
    [string]$LoGDRoot = 'C:\inetpub\lotgd',
    [string]$PhpDir   = 'C:\PHP\okg',
    [string]$OkgDb    = 'okg',
    [switch]$Yes
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

function Write-Step([string]$Text) { Write-Host ''; Write-Host "==> $Text" -ForegroundColor Cyan }
function Write-Ok([string]$Text)   { Write-Host "    $Text" -ForegroundColor Green }
function Write-Info([string]$Text) { Write-Host "    $Text" }
function Write-Warn([string]$Text) { Write-Host "    $Text" -ForegroundColor Yellow }

function Read-SecretsFile([string]$Path) {
    $map = @{}
    if (Test-Path $Path) {
        foreach ($line in Get-Content $Path) {
            if ($line -match '^\s*([A-Za-z0-9_]+)\s*=\s*(.*)$') { $map[$Matches[1]] = $Matches[2] }
        }
    }
    return $map
}

# OKG's own modules: never uninstalled or moved, even when switched off.
$OwnModules = @(
    'okgplant', 'okgjobs', 'okgspeccutting', 'okgspecsafety', 'okgspecrigging',
    'claudeconnector', 'playerlist', 'gameupdate', 'grottosort', 'staysignedin', 'legacycompat',
    'nuclearcreatures', 'nuclearevents', 'chernobyl', 'threemile', 'forsmark', 'barseback', 'fukushima', 'dragonstail'
)
$OwnSkills = @('okgspeccutting', 'okgspecsafety', 'okgspecrigging')

$Repo    = Split-Path -Parent $PSScriptRoot
$Game    = Join-Path $OkgRoot 'game'
$Modules = Join-Path $Game 'modules'
$Data    = Join-Path $OkgRoot 'data'
$PhpCli  = Join-Path $PhpDir 'php.exe'
$PhpIni  = Join-Path $PhpDir 'php.ini'
$Cli     = Join-Path $Game 'bin\legacy-modules'

# ---------------------------------------------------------------------------
Write-Step 'Checking'
foreach ($p in @($Modules, $PhpCli, $PhpIni, (Join-Path $Repo 'legacy-modules\bin\legacy-modules'))) {
    if (-not (Test-Path $p)) { throw "Not found: $p" }
}
$rootPw = (Read-SecretsFile (Join-Path $LoGDRoot 'data\private\setup-secrets.txt'))['MARIADB_ROOT_PASSWORD']
if (-not $rootPw) {
    $rootPw = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR((Read-Host -AsSecureString 'MariaDB root password')))
}
$svc = Get-CimInstance Win32_Service | Where-Object { $_.Name -match '^(MariaDB|MySQL)' } | Select-Object -First 1
if (-not $svc -or $svc.PathName -notmatch '^"?(.+?\\bin)\\') { throw 'The MariaDB service was not found.' }
$bin = $Matches[1]
$mysql = Join-Path $bin 'mysql.exe'; if (-not (Test-Path $mysql)) { $mysql = Join-Path $bin 'mariadb.exe' }
$dump = Join-Path $bin 'mysqldump.exe'; if (-not (Test-Path $dump)) { $dump = Join-Path $bin 'mariadb-dump.exe' }

# The module tool from this download (it can uninstall), next to the game.
Copy-Item (Join-Path $Repo 'legacy-modules\bin\legacy-modules') $Cli -Force
Write-Ok 'OKG, PHP and MariaDB found'

$priv = Join-Path $Data 'private'
$cnf = Join-Path $priv 'root-client.cnf'
Set-Content -Path $cnf -Encoding ASCII -Value @('[client]', 'user=root', "password=$rootPw", 'host=127.0.0.1', 'port=3306')
try {
    function Invoke-Sql([string]$Sql) {
        $out = $Sql | & $mysql "--defaults-extra-file=$cnf" '--batch' '--skip-column-names' $OkgDb 2>&1
        if ($LASTEXITCODE -ne 0) { throw "SQL failed: $out" }
        return @($out | Where-Object { "$_".Trim() -ne '' } | ForEach-Object { "$_".Trim() })
    }
    function Invoke-ModuleCli([string]$Command, [string[]]$Names) {
        $out = & $PhpCli -c $PhpIni $Cli $Command @Names 2>&1 | Out-String
        return @($out -split "`r?`n" | Where-Object { $_ -match '^(OK|FAIL|WARN) ' })
    }

    $installed = Invoke-Sql 'SELECT COUNT(*) FROM modules;'
    $active = Invoke-Sql 'SELECT COUNT(*) FROM modules WHERE active = 1;'
    Write-Info "Now: $installed installed, $active active."
    if (-not $Yes) {
        $answer = Read-Host 'Back up, then uninstall and move out every module that is not in use? (y/n)'
        if ($answer -notmatch '^(y|yes|j|ja)$') { Write-Info 'Nothing changed.'; return }
    }

    # -----------------------------------------------------------------------
    Write-Step 'Backing up'
    $archive = Join-Path (Join-Path $OkgRoot 'module-archive') (Get-Date -Format 'yyyy-MM-dd_HHmm')
    New-Item -ItemType Directory -Path $archive -Force | Out-Null
    & robocopy.exe $Modules (Join-Path $archive 'modules') /E /R:2 /W:2 /NFL /NDL /NJH /NJS /NP | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "Copying the modules folder failed (robocopy $LASTEXITCODE)." }
    $sqlFile = Join-Path $archive 'okg-database.sql'
    & $dump "--defaults-extra-file=$cnf" '--single-transaction' '--routines' "--result-file=$sqlFile" $OkgDb 2>&1 | Out-Null
    if ($LASTEXITCODE -ne 0 -or -not (Test-Path $sqlFile)) { throw 'The database backup failed; nothing was changed.' }
    Write-Ok "Modules folder and database saved in $archive"

    # -----------------------------------------------------------------------
    Write-Step "Switching on OKG's work skills"
    $skills = @($OwnSkills | Where-Object { Test-Path (Join-Path $Modules "$_.php") })
    if ($skills.Count -gt 0) {
        Invoke-ModuleCli 'activate' $skills | ForEach-Object { Write-Info $_ }
    } else {
        Write-Warn 'The work skills are not in this version of the game yet; update OKG first to get them.'
    }

    # -----------------------------------------------------------------------
    Write-Step 'Uninstalling modules that are not in use'
    $keep = @{}
    Invoke-Sql 'SELECT modulename FROM modules WHERE active = 1;' | ForEach-Object { $keep[$_.ToLowerInvariant()] = $true }
    $OwnModules | ForEach-Object { $keep[$_.ToLowerInvariant()] = $true }
    $unused = @(Invoke-Sql 'SELECT modulename FROM modules WHERE active = 0 ORDER BY modulename;' | Where-Object { -not $keep.ContainsKey($_.ToLowerInvariant()) })
    $ok = 0; $forced = 0
    foreach ($m in $unused) {
        $line = @(Invoke-ModuleCli 'uninstall' @($m)) | Select-Object -First 1
        if ($line -like 'OK *') { $ok++; continue }
        # The module's own uninstall failed (old code, or its file is gone): remove its records directly.
        $q = "'" + ($m -replace "'", "''") + "'"
        Invoke-Sql "DELETE FROM module_hooks WHERE modulename = $q; DELETE FROM module_event_hooks WHERE modulename = $q; DELETE FROM module_settings WHERE modulename = $q; DELETE FROM module_userprefs WHERE modulename = $q; DELETE FROM module_objprefs WHERE modulename = $q; DELETE FROM modules WHERE modulename = $q;" | Out-Null
        $forced++
    }
    Write-Ok "Uninstalled: $ok, removed directly: $forced (of $($unused.Count))"

    # -----------------------------------------------------------------------
    Write-Step 'Moving unused module files out of the game'
    $keep = @{}
    Invoke-Sql 'SELECT modulename FROM modules WHERE active = 1;' | ForEach-Object { $keep[$_.ToLowerInvariant()] = $true }
    $OwnModules | ForEach-Object { $keep[$_.ToLowerInvariant()] = $true }
    $moved = 0
    Get-ChildItem $Modules -Filter '*.php' -File | ForEach-Object {
        $name = $_.BaseName
        if ($keep.ContainsKey($name.ToLowerInvariant())) { return }
        Remove-Item $_.FullName -Force
        $dir = Join-Path $Modules $name
        if (Test-Path $dir -PathType Container) { Remove-Item $dir -Recurse -Force }
        $moved++
    }
    Write-Ok "Moved out: $moved modules (copies in $(Join-Path $archive 'modules'))"

    # -----------------------------------------------------------------------
    Write-Step 'Emptying the cache'
    $cache = Join-Path $Data 'cache'
    if (Test-Path $cache) { Get-ChildItem $cache -File | Remove-Item -Force -ErrorAction SilentlyContinue }
    Write-Ok 'Done'

    Write-Step 'Finished'
    $installed = Invoke-Sql 'SELECT COUNT(*) FROM modules;'
    $active = Invoke-Sql 'SELECT COUNT(*) FROM modules WHERE active = 1;'
    Write-Info "Now: $installed installed, $active active."
    Write-Info "Backup: $archive"
}
finally {
    Remove-Item $cnf -Force -ErrorAction SilentlyContinue
}
