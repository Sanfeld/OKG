#Requires -RunAsAdministrator
<#
.SYNOPSIS
    One-time setup of the OKG Updater (game updates from GitHub releases).

.DESCRIPTION
    - Copies Update-LoGD.ps1 to C:\inetpub\okg\updater (Administrators and
      SYSTEM only: the web server cannot read or change it).
    - Creates data\update, the only folder the game and the updater share:
      the game may leave request files there and read status.json.
    - Creates the scheduled task "OKG Updater" (SYSTEM, every minute).
    - Copies the "Game updates" module into the game and activates it.
    - Runs a first check, so the Game updates page has something to show.

    Run it from the repository folder (or an unpacked release). Safe to run
    again; nightly updates start switched OFF.
#>
param(
    [string]$Root     = 'C:\inetpub\okg',
    [string]$AppPool  = 'OKG',
    [string]$PhpExe   = 'C:\PHP\okg\php.exe',
    [string]$TaskName = 'OKG Updater'
)

$ErrorActionPreference = 'Stop'
$here = Split-Path -Parent $PSCommandPath
$repo = Split-Path -Parent $here
$SID_ADMINS = '*S-1-5-32-544'
$SID_SYSTEM = '*S-1-5-18'
$Pool = "IIS AppPool\$AppPool"

function Write-Ok([string]$t) { Write-Host "  OK  $t" -ForegroundColor Green }
function Set-Acl2([string]$Path, [string[]]$Arguments) {
    $out = & icacls.exe $Path @Arguments 2>&1
    if ($LASTEXITCODE -ne 0) { throw "icacls $Path failed: $out" }
}

$game = Join-Path $Root 'game'
if (-not (Test-Path (Join-Path $game 'common.php'))) { throw "The game was not found in $game." }

# 1. The updater script, out of the web server's reach.
$updDir = Join-Path $Root 'updater'
New-Item -ItemType Directory -Path $updDir -Force | Out-Null
Copy-Item (Join-Path $here 'Update-LoGD.ps1') (Join-Path $updDir 'Update-LoGD.ps1') -Force
Set-Acl2 $updDir @('/inheritance:r', '/grant:r', "${SID_ADMINS}:(OI)(CI)F", "${SID_SYSTEM}:(OI)(CI)F")
Write-Ok "Updater script in $updDir"

# 2. The shared folder.
$shared = Join-Path $Root 'data\update'
New-Item -ItemType Directory -Path $shared -Force | Out-Null
Set-Acl2 $shared @('/inheritance:r', '/grant:r', "${SID_ADMINS}:(OI)(CI)F", "${SID_SYSTEM}:(OI)(CI)F", "${Pool}:(OI)(CI)M")
Write-Ok "Shared folder $shared (game: request files in, status.json out)"

# 3. The scheduled task.
$script = Join-Path $updDir 'Update-LoGD.ps1'
$action = New-ScheduledTaskAction -Execute 'powershell.exe' `
    -Argument "-NoProfile -NonInteractive -ExecutionPolicy Bypass -File `"$script`" -Root `"$Root`" -AppPool `"$AppPool`" -PhpExe `"$PhpExe`""
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 1) -RepetitionDuration (New-TimeSpan -Days 3650)
# Also when the server boots, every minute from then on: a restart must not stop it.
$boot = New-ScheduledTaskTrigger -AtStartup
$boot.Delay = 'PT2M'
$boot.Repetition = $trigger.Repetition
$trigger = @($trigger, $boot)
$settings = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 30) -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -RestartCount 3 -RestartInterval (New-TimeSpan -Minutes 1)
$principal = New-ScheduledTaskPrincipal -UserId 'SYSTEM' -LogonType ServiceAccount -RunLevel Highest
Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $trigger -Settings $settings -Principal $principal `
    -Description 'Installs OKG updates from GitHub releases when asked on the Game updates page (or nightly, if switched on).' -Force | Out-Null
Write-Ok "Scheduled task '$TaskName' (SYSTEM, every minute)"

# 4. The game module.
$module = Join-Path $repo 'game\modules\gameupdate.php'
if (Test-Path $module) {
    Copy-Item $module (Join-Path $game 'modules\gameupdate.php') -Force
    if (Test-Path (Join-Path $game 'bin\legacy-modules')) {
        Push-Location $game
        try { & $PhpExe 'bin\legacy-modules' 'activate' 'gameupdate' } finally { Pop-Location }
    } else {
        Write-Host '  !!  bin\legacy-modules not found: activate "Game updates (GitHub)" in the Module Manager.' -ForegroundColor Yellow
    }
    Remove-Item (Join-Path $Root 'data\cache\*') -Recurse -Force -ErrorAction SilentlyContinue
    Write-Ok 'Game updates module installed and active'
} else {
    Write-Host "  !!  $module not found: install the gameupdate module by hand." -ForegroundColor Yellow
}

# 5. First check.
& powershell.exe -NoProfile -ExecutionPolicy Bypass -File $script -Root $Root -AppPool $AppPool -PhpExe $PhpExe -CheckNow
$status = Get-Content -Raw -Encoding UTF8 (Join-Path $shared 'status.json') | ConvertFrom-Json
Write-Host ''
Write-Host "Installed version : $(if ($status.current) { $status.current } else { 'unknown (no LOTGD_VERSION yet)' })"
Write-Host "Latest on GitHub  : $(if ($status.latest) { $status.latest } else { '-' })"
if ($status.error) { Write-Host "Note              : $($status.error)" -ForegroundColor Yellow }
Write-Host ''
Write-Host 'Open the game > Superuser Grotto > Game updates.' -ForegroundColor Cyan
