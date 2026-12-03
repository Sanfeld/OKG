#Requires -RunAsAdministrator
#Requires -Version 5.1
<#
.SYNOPSIS
    Adds the old DragonPrime module collection (fixed for PHP 8 / NB-Core) to
    the Legend of the Green Dragon game set up by Setup-LoGD.ps1.

.DESCRIPTION
    1. Backs up the game's current modules folder.
    2. Copies the fixed modules, their images and shared libraries into the game.
    3. Hooks the compatibility library (modules\lib\legacy_compat.php) into PHP's
       auto_prepend file, so old functions like each() and ereg() exist again.
    4. Switches MariaDB to the relaxed SQL mode old modules were written for
       (skip with -KeepStrictSql).
    5. Installs and activates "legacycompat", the small helper module that keeps
       PHP 8 from flooding admin pages with warnings from old modules.
    6. Optionally installs every module (-InstallAll) and/or activates the ones
       you name (-Activate). Each module is installed in its own PHP process, so
       one broken module cannot stop the rest; the results go to a log file.

    Copying never removes or overwrites NB-Core's own modules. Re-running the
    script is safe.

.EXAMPLE
    .\Install-LegacyModules.ps1 -InstallAll

.EXAMPLE
    .\Install-LegacyModules.ps1 -Activate dwellings,inventory,alignment,drinks
#>
[CmdletBinding()]
param(
    [string]$GameRoot = 'C:\inetpub\okg\game',
    [string]$DataRoot = 'C:\inetpub\okg\data',
    [string]$PhpDir = 'C:\PHP\okg',
    [string]$AppPoolName = 'OKG',
    # Install (not activate) every module in the package, to register them and
    # test each one's install routine against your database.
    [switch]$InstallAll,
    # Modules to install and activate (what they require is installed and activated too).
    [string[]]$Activate = @(),
    # Leave MariaDB in strict SQL mode (old modules will hit SQL errors).
    [switch]$KeepStrictSql,
    # Only (re)run installs/activations, do not copy files again.
    [switch]$SkipCopy
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'Continue'

$PackageRoot = $PSScriptRoot
$PhpCli = Join-Path $PhpDir 'php.exe'
$PhpIni = Join-Path $PhpDir 'php.ini'
$Cli = Join-Path $GameRoot 'bin\legacy-modules'
$Prepend = Join-Path $DataRoot 'cloudflare-real-ip.php'
$Compat = Join-Path $GameRoot 'modules\lib\legacy_compat.php'
$PrivateDir = Join-Path $DataRoot 'private'
$Stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$NoBom = New-Object System.Text.UTF8Encoding($false)

function Write-Step([string]$Text) { Write-Host ''; Write-Host "==> $Text" -ForegroundColor Cyan }
function Write-Ok([string]$Text)   { Write-Host "    $Text" -ForegroundColor Green }
function Write-Info([string]$Text) { Write-Host "    $Text" }
function Write-Warn2([string]$Text){ Write-Host "    $Text" -ForegroundColor Yellow }

function Invoke-ModuleCli {
    # Runs bin\legacy-modules for one module; returns its OK/WARN/FAIL line.
    param([string]$Command, [string]$Module)
    # A module may print PHP warnings on stderr; that must not stop this script.
    $ErrorActionPreference = 'Continue'
    $out = & $PhpCli -c $PhpIni $Cli $Command $Module 2>&1 | Out-String
    $line = ($out -split "`r?`n" | ForEach-Object { $_.Trim() } | Where-Object { $_ -match "^(OK|WARN|FAIL) $([regex]::Escape($Module)) " } | Select-Object -Last 1)
    if (-not $line) {
        $err = ($out -split "`r?`n" | Where-Object { $_ -match 'Fatal|Error|Exception' } | Select-Object -First 1)
        $line = "FAIL $Module PHP stopped: $(if ($err) { $err.Trim() } else { 'no output' })"
    }
    return $line
}

# ---------------------------------------------------------------------------
Write-Step 'Checking'
foreach ($p in @($GameRoot, $DataRoot, $PhpCli, $PhpIni)) {
    if (-not (Test-Path $p)) { throw "Not found: $p  (adjust -GameRoot / -DataRoot / -PhpDir)" }
}
if (-not (Test-Path (Join-Path $GameRoot 'dbconnect.php'))) { throw "The game is not installed yet ($GameRoot\dbconnect.php missing)." }
$srcModules = Join-Path $PackageRoot 'modules'
if (-not $SkipCopy -and -not (Test-Path (Join-Path $srcModules 'legacycompat.php'))) { throw "Package folder 'modules' not found next to this script." }
Write-Ok "Game: $GameRoot"

if (-not $SkipCopy) {
    # -----------------------------------------------------------------------
    Write-Step 'Backing up the current modules folder'
    $backupDir = Join-Path $PrivateDir 'backups'
    New-Item -ItemType Directory -Force -Path $backupDir | Out-Null
    $backup = Join-Path $backupDir "modules-$Stamp.zip"
    Compress-Archive -Path (Join-Path $GameRoot 'modules\*') -DestinationPath $backup -CompressionLevel Fastest
    Write-Ok "Backup: $backup"

    # -----------------------------------------------------------------------
    Write-Step 'Copying modules into the game'
    # NB-Core's own modules always win; the package does not contain them, this is only a guard.
    $exclude = @()
    $bundled = 'charrestore','cities','darkhorse','expbar','fairy','healthbar','lovers','namecolor','racecat','racedwarf','raceelf',
               'racehuman','racestorm','racetroll','specialtychickenmage','specialtydarkarts','specialtymysticpower',
               'specialtythiefskills','titlechange','tutor'
    foreach ($b in $bundled) { $exclude += "$b.php" }
    $rc = @($srcModules, (Join-Path $GameRoot 'modules'), '/E', '/NFL', '/NDL', '/NJH', '/NJS', '/NP', '/R:1', '/W:1', '/XF') + $exclude
    & robocopy.exe @rc | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "Copying modules failed (robocopy exit $LASTEXITCODE)" }
    New-Item -ItemType Directory -Force -Path (Join-Path $GameRoot 'bin') | Out-Null
    Copy-Item (Join-Path $PackageRoot 'bin\legacy-modules') $Cli -Force
    $count = (Get-ChildItem $srcModules -Filter *.php -File).Count
    Write-Ok "$count modules copied (NB-Core's own modules untouched)"

    # -----------------------------------------------------------------------
    Write-Step 'Loading the compatibility library before every request'
    if (-not (Test-Path $Prepend)) { throw "$Prepend not found (it is created by Setup-LoGD.ps1)." }
    $marker = '// legacy-modules: Install-LegacyModules.ps1'
    $content = [IO.File]::ReadAllText($Prepend)
    if ($content -notmatch [regex]::Escape($marker)) {
        $compatPhp = $Compat.Replace('\', '/')
        $add = @"

$marker
// Re-creates PHP 5 functions (each, ereg, mysql_*) and the legacy_* helpers the fixed modules call.
if (is_file('$compatPhp')) {
    require_once '$compatPhp';
}
"@
        [IO.File]::WriteAllText($Prepend, $content.TrimEnd() + "`r`n" + $add, $NoBom)
        Write-Ok "Added to $Prepend"
    } else {
        Write-Ok 'Already in place'
    }

    # -----------------------------------------------------------------------
    if (-not $KeepStrictSql) {
        Write-Step 'Relaxed SQL mode for old modules'
        $svc = Get-CimInstance Win32_Service | Where-Object { $_.Name -match '^(MariaDB|MySQL)' } | Select-Object -First 1
        if ($svc -and $svc.PathName -match '--defaults-file="?([^"]+?\.ini)') {
            $ini = $Matches[1]
            $lines = [Collections.Generic.List[string]](Get-Content $ini)
            if (-not ($lines | Where-Object { $_ -match '^\s*sql[_-]mode\s*=' })) {
                $idx = -1
                for ($i = 0; $i -lt $lines.Count; $i++) { if ($lines[$i] -match '^\s*\[mysqld\]\s*$') { $idx = $i; break } }
                if ($idx -ge 0) {
                    Copy-Item $ini "$ini.bak-$Stamp"
                    $lines.Insert($idx + 1, '# Old LoGD modules write "" into number columns and let values run past their range;')
                    $lines.Insert($idx + 2, '# strict mode turns that into errors. (Install-LegacyModules.ps1)')
                    $lines.Insert($idx + 3, 'sql_mode=NO_ENGINE_SUBSTITUTION')
                    [IO.File]::WriteAllLines($ini, $lines, $NoBom)
                    Restart-Service -Name $svc.Name
                    Write-Ok "sql_mode set in $ini, $($svc.Name) restarted"
                } else {
                    Write-Warn2 "No [mysqld] section in $ini; sql_mode not changed"
                }
            } else {
                Write-Ok "sql_mode already set in $ini, left as is"
            }
        } else {
            Write-Warn2 'MariaDB service/my.ini not found; sql_mode not changed'
        }
    }

    # -----------------------------------------------------------------------
    Write-Step 'Clearing the game cache and restarting the game'
    $cache = Join-Path $DataRoot 'cache'
    if (Test-Path $cache) { Get-ChildItem $cache -Force | Remove-Item -Recurse -Force -ErrorAction SilentlyContinue }
    try {
        Import-Module WebAdministration
        Restart-WebAppPool -Name $AppPoolName
        Write-Ok 'Cache cleared, app pool restarted'
    } catch {
        Write-Warn2 "Could not restart app pool '$AppPoolName': $($_.Exception.Message)"
    }
}

# ---------------------------------------------------------------------------
Write-Step 'Helper module "legacycompat"'
Write-Info (Invoke-ModuleCli -Command 'activate' -Module 'legacycompat')

$log = Join-Path $PackageRoot "install-results-$Stamp.txt"
$results = [Collections.Generic.List[string]]::new()

if ($InstallAll) {
    Write-Step 'Installing every module (not activating)'
    $all = Get-ChildItem (Join-Path $PackageRoot 'modules') -Filter *.php -File |
        ForEach-Object { $_.BaseName } | Where-Object { $_ -ne 'legacycompat' } | Sort-Object
    $i = 0
    foreach ($m in $all) {
        $i++
        Write-Progress -Activity 'Installing modules' -Status "$m ($i of $($all.Count))" -PercentComplete ([int](100 * $i / $all.Count))
        $results.Add((Invoke-ModuleCli -Command 'install' -Module $m))
    }
    Write-Progress -Activity 'Installing modules' -Completed
}

if ($Activate.Count -gt 0) {
    Write-Step 'Activating'
    foreach ($m in ($Activate | ForEach-Object { $_ -split ',' } | ForEach-Object { $_.Trim() } | Where-Object { $_ })) {
        $line = Invoke-ModuleCli -Command 'activate' -Module $m
        $results.Add($line)
        if ($line -like 'OK*') { Write-Ok $line } else { Write-Warn2 $line }
    }
}

if ($results.Count -gt 0) {
    [IO.File]::WriteAllLines($log, $results, $NoBom)
    $ok = @($results | Where-Object { $_ -like 'OK *' }).Count
    $warn = @($results | Where-Object { $_ -like 'WARN *' }).Count
    $fail = @($results | Where-Object { $_ -like 'FAIL *' })
    Write-Host ''
    Write-Ok "OK: $ok    Installed with a warning: $warn    Failed: $($fail.Count)"
    foreach ($f in $fail) { Write-Warn2 $f }
    Write-Info "Full list: $log"
}

Write-Host ''
Write-Host 'Done.' -ForegroundColor Green
Write-Host 'Activate modules in the game under Superuser -> Manage Modules, or run:'
Write-Host '    .\Install-LegacyModules.ps1 -SkipCopy -Activate module1,module2'
Write-Host 'Do NOT activate "serversuspend" unless you want to close the game for maintenance.'
