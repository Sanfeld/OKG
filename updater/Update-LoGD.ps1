#Requires -RunAsAdministrator
<#
.SYNOPSIS
    OKG Updater: installs new versions of the game from GitHub releases.

.DESCRIPTION
    Runs every minute as SYSTEM (scheduled task "OKG Updater", created by
    Install-LoGDUpdater.ps1). Most runs do nothing and end at once. It:

      - checks GitHub for a new release every 6 hours, or when asked;
      - does what the game's "Game updates" page asks (data\update\request-*.json):
        check, update, rollback, nightly updates on/off;
      - with nightly updates on, installs a new release between 03:00 and 05:00.

    An update:
      1. downloads okg-<version>.zip from the release and checks its SHA-256
      2. copies the current game to data\private\update-previous (for going back)
      3. stops the game, copies the new files over it (never dbconnect.php,
         the installer or logs; old modules only where they are installed)
      4. runs the database migrations, clears the caches, starts the game
      5. checks that the game answers; if not, puts the old files back.

    The game itself never changes its own files: they stay read-only for the
    web server. The game only leaves request files and reads status.json.
#>
param(
    [string]$Root      = 'C:\inetpub\okg',
    [string]$Repo      = 'Sanfeld/OKG',
    [string]$AppPool   = 'OKG',
    [string]$HostName  = 'okg.sanfeld.com',
    [int]$HttpsPort    = 8444,
    [string]$PhpExe    = 'C:\PHP\okg\php.exe',
    [switch]$CheckNow
)

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

$Game        = Join-Path $Root 'game'
$UpdDir      = Join-Path $Root 'data\update'
$Private     = Join-Path $Root 'data\private'
$BackupDir   = Join-Path $Private 'update-previous'
$WorkDir     = Join-Path $Private 'update-work'
$ConfigFile  = Join-Path $Private 'updater-config.json'
$LogFile     = Join-Path $Private 'updater.log'
$StatusFile  = Join-Path $UpdDir 'status.json'
$MaintenanceFlag = Join-Path $Game 'maintenance.on'
$CheckEvery  = [TimeSpan]::FromHours(6)

# ---------------------------------------------------------------------------
# Small helpers
# ---------------------------------------------------------------------------
function Write-Log([string]$Text) {
    $line = '{0:yyyy-MM-dd HH:mm:ss}  {1}' -f (Get-Date), $Text
    Add-Content -Path $LogFile -Value $line -Encoding UTF8
    if ((Get-Item $LogFile).Length -gt 1MB) {
        $keep = Get-Content $LogFile -Tail 2000 -Encoding UTF8
        Set-Content -Path $LogFile -Value $keep -Encoding UTF8
    }
}

function Read-Json([string]$Path) {
    if (-not (Test-Path $Path)) { return $null }
    # -Encoding UTF8: Windows PowerShell 5.1 would otherwise read the file as
    # Windows-1252 and garble any non-ASCII text a little more on every run.
    try { return (Get-Content -Raw -Encoding UTF8 -Path $Path) | ConvertFrom-Json } catch { return $null }
}

function Write-JsonFile([string]$Path, $Object) {
    $json = $Object | ConvertTo-Json -Depth 5
    $tmp = "$Path.tmp"
    [IO.File]::WriteAllText($tmp, $json, (New-Object Text.UTF8Encoding($false)))
    Move-Item -Path $tmp -Destination $Path -Force
}

function ConvertTo-Ver([string]$Text) {
    $t = ($Text -replace '^[vV]', '').Trim()
    $v = $null
    if ([version]::TryParse($t, [ref]$v)) { return $v }
    return $null
}

function Get-InstalledVersion([string]$Folder) {
    $f = Join-Path $Folder 'LOTGD_VERSION'
    if (Test-Path $f) { return (Get-Content -Raw $f).Trim() }
    return ''
}

# Runs a program and returns its output (stdout and stderr) as text lines.
# In Windows PowerShell 5.1, "2>&1" with ErrorActionPreference=Stop turns the
# first stderr line into a terminating error, so it is relaxed just here.
function Invoke-Native([string]$Exe, [string[]]$Arguments) {
    $saved = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $out = & $Exe @Arguments 2>&1 | ForEach-Object { "$_" }
        return [pscustomobject]@{ Code = $LASTEXITCODE; Lines = @($out) }
    } finally {
        $ErrorActionPreference = $saved
    }
}

# The last few lines that say something (tools often end with blank lines).
function Get-Tail($Lines, [int]$Count = 4) {
    return (@($Lines | Where-Object { $_ -and $_.Trim() }) | Select-Object -Last $Count | ForEach-Object { $_.Trim() }) -join ' | '
}

function Invoke-Robocopy([string[]]$Arguments) {
    $r = Invoke-Native 'robocopy.exe' ($Arguments + @('/R:2', '/W:2', '/NFL', '/NDL', '/NJH', '/NJS', '/NP'))
    if ($r.Code -ge 8) { throw "robocopy failed (code $($r.Code)): $(Get-Tail $r.Lines)" }
}

# ---------------------------------------------------------------------------
# State shown on the game's "Game updates" page
# ---------------------------------------------------------------------------
$config = Read-Json $ConfigFile
if (-not $config) { $config = [pscustomobject]@{} }
foreach ($k in 'auto', 'failedVersion', 'lastAutoTry') {
    if (-not ($config.PSObject.Properties.Name -contains $k)) {
        $config | Add-Member -NotePropertyName $k -NotePropertyValue $(if ($k -eq 'auto') { $false } else { '' })
    }
}
# Nightly backups (2026.12.71): where to, how many to keep, when last made.
foreach ($k in 'backupDir', 'backupKeep', 'lastBackup') {
    if (-not ($config.PSObject.Properties.Name -contains $k)) {
        $default = switch ($k) { 'backupDir' { 'C:\OKG-backups' } 'backupKeep' { 7 } default { '' } }
        $config | Add-Member -NotePropertyName $k -NotePropertyValue $default
    }
}

$old = Read-Json $StatusFile
$status = [ordered]@{
    current     = Get-InstalledVersion $Game
    latest      = ''
    available   = $false
    notes       = ''
    zipUrl      = ''
    shaUrl      = ''
    checkedAt   = ''
    auto        = [bool]$config.auto
    state       = ''
    error       = ''
    lastResult  = ''
    canRollback = (Test-Path (Join-Path $BackupDir 'common.php'))
    previous    = Get-InstalledVersion $BackupDir
    history     = @()
    backupLast  = ''
    backupFile  = ''
    backupSize  = ''
    backupError = ''
    backupDir   = [string]$config.backupDir
    backupKeep  = [int]$config.backupKeep
    updaterSeen = (Get-Date).ToString('yyyy-MM-dd HH:mm')
    # The same moment as seconds since 1970 (UTC), free of time zones, for the game page.
    updaterSeenUnix = [int64]([DateTime]::UtcNow - [DateTime]'1970-01-01').TotalSeconds
}
if ($old) {
    foreach ($k in 'latest', 'notes', 'zipUrl', 'shaUrl', 'checkedAt', 'error', 'lastResult', 'backupLast', 'backupFile', 'backupSize', 'backupError') {
        if ($null -ne $old.$k) { $status[$k] = [string]$old.$k }
    }
    if ($status.notes.Length -gt 4000) { $status.notes = $status.notes.Substring(0, 4000) + ' ...' }
    # Notes garbled by version 2026.12.1 of this script (read as Windows-1252): fetch them again.
    if ($status.notes -match '\u00C3[\u0080-\u00FF\u0192\u2020-\u203A]') { $status.notes = ''; $status.checkedAt = '' }
    if ($old.history) { $status.history = @($old.history) }
}

function Save-Status {
    if ($script:status.notes.Length -gt 4000) { $script:status.notes = $script:status.notes.Substring(0, 4000) + ' ...' }
    $script:status.current = Get-InstalledVersion $Game
    $script:status.previous = Get-InstalledVersion $BackupDir
    $script:status.canRollback = (Test-Path (Join-Path $BackupDir 'common.php'))
    $cur = ConvertTo-Ver $script:status.current
    $lat = ConvertTo-Ver $script:status.latest
    $script:status.available = [bool]($lat -and ((-not $cur) -or ($lat -gt $cur)))
    $script:status.auto = [bool]$script:config.auto
    Write-JsonFile $StatusFile $script:status
}

function Add-History([string]$Text) {
    $line = '{0:yyyy-MM-dd HH:mm}  {1}' -f (Get-Date), $Text
    $script:status.history = @($line) + @($script:status.history | Select-Object -First 19)
    Write-Log $Text
}

# ---------------------------------------------------------------------------
# GitHub
# ---------------------------------------------------------------------------
function Update-Check {
    try {
        $rel = Invoke-RestMethod -Uri "https://api.github.com/repos/$Repo/releases/latest" -UseBasicParsing -TimeoutSec 60 `
            -Headers @{ 'User-Agent' = 'OKG-Updater'; 'Accept' = 'application/vnd.github+json' }
        $zip = $rel.assets | Where-Object { $_.name -like 'okg-*.zip' } | Select-Object -First 1
        $sha = $rel.assets | Where-Object { $_.name -like 'okg-*.zip.sha256' } | Select-Object -First 1
        if (-not $zip -or -not $sha) { throw "release $($rel.tag_name) has no okg-*.zip with a .sha256" }
        $script:status.latest = ($rel.tag_name -replace '^[vV]', '')
        $script:status.notes = [string]$rel.body
        if ($script:status.notes.Length -gt 4000) { $script:status.notes = $script:status.notes.Substring(0, 4000) + ' ...' }
        $script:status.zipUrl = $zip.browser_download_url
        $script:status.shaUrl = $sha.browser_download_url
        $script:status.error = ''
    } catch {
        if ($_.Exception.Response -and [int]$_.Exception.Response.StatusCode -eq 404) {
            $script:status.error = 'No release has been published on GitHub yet.'
        } else {
            $script:status.error = "Could not check GitHub: $($_.Exception.Message)"
        }
    }
    $script:status.checkedAt = (Get-Date).ToString('yyyy-MM-dd HH:mm')
}

# ---------------------------------------------------------------------------
# The game
# ---------------------------------------------------------------------------
function Stop-Game {
    Import-Module WebAdministration
    if ((Get-WebAppPoolState -Name $AppPool).Value -ne 'Stopped') {
        Stop-WebAppPool -Name $AppPool
        for ($i = 0; $i -lt 30 -and (Get-WebAppPoolState -Name $AppPool).Value -ne 'Stopped'; $i++) { Start-Sleep -Seconds 1 }
    }
}

function Start-Game {
    Import-Module WebAdministration
    if ((Get-WebAppPoolState -Name $AppPool).Value -ne 'Started') { Start-WebAppPool -Name $AppPool }
}

# While the flag file exists, IIS answers every request with the maintenance
# page (web.config rule "Maintenance", 503.99 -> errors\maintenance.html).
# That replaces stopping the app pool, which makes IIS itself answer with a
# plain white "503 Service Unavailable" page that can't be changed.
# $NewGame: the release being installed. If this server's game doesn't have the
# page yet, its page and web.config rule are brought in first.
function Enter-Maintenance([string]$NewGame = '') {
    $cfg = Join-Path $Game 'web.config'
    $page = Join-Path $Game 'errors\maintenance.html'
    if ($NewGame) {
        $newPage = Join-Path $NewGame 'errors\maintenance.html'
        $newCfg = Join-Path $NewGame 'web.config'
        if (Test-Path $newPage) {
            New-Item -ItemType Directory -Path (Split-Path $page) -Force | Out-Null
            Copy-Item $newPage $page -Force
        }
        if ((Test-Path $newCfg) -and -not (Select-String -Path $cfg -Pattern 'maintenance.on' -SimpleMatch -Quiet) `
                -and (Select-String -Path $newCfg -Pattern 'maintenance.on' -SimpleMatch -Quiet)) {
            Copy-Item $newCfg $cfg -Force
            Write-Log 'Brought in the web.config with the maintenance page'
        }
    }
    if ((Test-Path $page) -and (Test-Path $cfg) -and (Select-String -Path $cfg -Pattern 'maintenance.on' -SimpleMatch -Quiet)) {
        Set-Content -Path $MaintenanceFlag -Value (Get-Date -Format 'yyyy-MM-dd HH:mm:ss') -Encoding ASCII
        Start-Sleep -Seconds 3   # let pages already being built finish
        Write-Log 'Maintenance page on'
        return
    }
    Write-Log 'No maintenance page here yet: stopping the app pool instead'
    Stop-Game
}

# Fresh PHP processes for the new files, then the game is open again. A recycle
# starts the new worker before the old one stops, so nobody sees a 503 from IIS.
function Exit-Maintenance {
    Import-Module WebAdministration
    if ((Get-WebAppPoolState -Name $AppPool).Value -eq 'Started') { Restart-WebAppPool -Name $AppPool } else { Start-Game }
    if (Test-Path -LiteralPath $MaintenanceFlag) {
        Remove-Item -LiteralPath $MaintenanceFlag -Force
        Write-Log 'Maintenance page off'
    }
}

function Clear-GameCache {
    Get-ChildItem (Join-Path $Root 'data\cache') -Force -ErrorAction SilentlyContinue |
        Remove-Item -Recurse -Force -ErrorAction SilentlyContinue
}

# True when the game's home page answers normally (through IIS, as players reach it).
function Test-Game {
    $old = [Net.ServicePointManager]::ServerCertificateValidationCallback
    [Net.ServicePointManager]::ServerCertificateValidationCallback = { $true }   # loopback, self-signed
    try {
        for ($i = 0; $i -lt 12; $i++) {
            try {
                $req = [Net.HttpWebRequest]::Create("https://127.0.0.1:$HttpsPort/home.php")
                $req.Host = $HostName
                $req.Timeout = 20000
                $req.AllowAutoRedirect = $true
                $res = $req.GetResponse()
                $body = (New-Object IO.StreamReader($res.GetResponseStream())).ReadToEnd()
                $code = [int]$res.StatusCode
                $res.Close()
                if ($code -eq 200 -and $body -match '<html' -and $body -notmatch 'Application Error') { return $true }
            } catch { }
            Start-Sleep -Seconds 5
        }
        return $false
    } finally {
        [Net.ServicePointManager]::ServerCertificateValidationCallback = $old
    }
}

function Restore-Backup {
    Enter-Maintenance
    try {
        Invoke-Robocopy @($BackupDir, $Game, '/MIR', '/XF', 'dbconnect.php', 'maintenance.on')
        Clear-GameCache
    } finally {
        Exit-Maintenance
    }
}

# ---------------------------------------------------------------------------
# Update
# ---------------------------------------------------------------------------
# ---------------------------------------------------------------------------
# Backups: the game database (MariaDB's own dump tool, one consistent snapshot)
# and dbconnect.php, zipped as <database>-<date>-<time>.zip in the backup folder.
# The newest $config.backupKeep are kept. Made every night after 02:00, before
# every update, and when asked on the Game updates page.
# ---------------------------------------------------------------------------
function Get-DbSettings {
    $dbc = Join-Path $Game 'dbconnect.php'
    if (-not (Test-Path -LiteralPath $dbc)) { throw 'dbconnect.php not found' }
    $text = [IO.File]::ReadAllText($dbc)
    $get = {
        param($name)
        $m = [regex]::Match($text, "'$name'\s*=>\s*'((?:[^'\\]|\\.)*)'")
        if ($m.Success) { $m.Groups[1].Value -replace "\\(['\\])", '$1' } else { '' }
    }
    $db = [ordered]@{ host = (& $get 'DB_HOST'); user = (& $get 'DB_USER'); pass = (& $get 'DB_PASS'); name = (& $get 'DB_NAME'); port = '' }
    if ($db.host -match '^(.*):(\d+)$') { $db.host = $Matches[1]; $db.port = $Matches[2] }
    if (-not $db.name -or -not $db.user) { throw 'could not read the database settings from dbconnect.php' }
    return $db
}

function Find-DumpTool {
    $dirs = @()
    Get-CimInstance Win32_Service -ErrorAction SilentlyContinue | Where-Object { $_.Name -match 'MariaDB|MySQL' -and $_.PathName } | ForEach-Object {
        $exe = ($_.PathName -replace '^\s*"([^"]+)".*$', '$1') -replace '^\s*(\S+\.exe).*$', '$1'
        $dirs += Split-Path $exe
    }
    $dirs += @(Get-ChildItem 'C:\Program Files\MariaDB*\bin', 'C:\Program Files\MySQL\*\bin' -Directory -ErrorAction SilentlyContinue | ForEach-Object { $_.FullName })
    foreach ($d in $dirs) {
        foreach ($n in 'mariadb-dump.exe', 'mysqldump.exe') {
            $p = Join-Path $d $n
            if (Test-Path -LiteralPath $p) { return $p }
        }
    }
    throw 'could not find mariadb-dump.exe (is MariaDB installed as a service?)'
}

function Invoke-Backup([string]$Why) {
    $dir = [string]$script:config.backupDir
    $keep = [math]::Max(1, [int]$script:config.backupKeep)
    $script:status.state = 'Backing up the database...'; Save-Status
    $opt = Join-Path $Private ('backup-' + [guid]::NewGuid().ToString('N') + '.cnf')
    $tmp = Join-Path $UpdDir ('backup-' + [guid]::NewGuid().ToString('N'))
    try {
        if (-not (Test-Path -LiteralPath $dir)) {
            New-Item -ItemType Directory -Path $dir -Force | Out-Null
            # Player data and the database password: administrators and SYSTEM only.
            & icacls.exe $dir /inheritance:r /grant:r '*S-1-5-32-544:(OI)(CI)F' '*S-1-5-18:(OI)(CI)F' | Out-Null
        }
        $db = Get-DbSettings
        $dump = Find-DumpTool
        $q = { param($v) '"' + ($v -replace '\\', '\\' -replace '"', '\"') + '"' }
        $lines = @('[client]', "user=$(& $q $db.user)", "password=$(& $q $db.pass)", "host=$(& $q $(if ($db.host) { $db.host } else { '127.0.0.1' }))")
        if ($db.port) { $lines += "port=$($db.port)" }
        [IO.File]::WriteAllLines($opt, $lines, (New-Object Text.UTF8Encoding($false)))
        New-Item -ItemType Directory -Path $tmp -Force | Out-Null
        $sql = Join-Path $tmp "$($db.name).sql"
        $err = Join-Path $tmp 'dump-errors.txt'
        $p = Start-Process -FilePath $dump -NoNewWindow -Wait -PassThru -RedirectStandardError $err -ArgumentList @(
            "--defaults-extra-file=`"$opt`"", '--single-transaction', '--quick', '--routines', '--triggers', '--events',
            '--hex-blob', '--default-character-set=utf8mb4', "--result-file=`"$sql`"", $db.name)
        if ($p.ExitCode -ne 0) {
            $why = (Get-Content -LiteralPath $err -Raw -ErrorAction SilentlyContinue)
            throw "the database dump failed ($($p.ExitCode)): $why"
        }
        Remove-Item -LiteralPath $err -Force -ErrorAction SilentlyContinue
        Copy-Item -LiteralPath (Join-Path $Game 'dbconnect.php') -Destination $tmp
        $stamp = Get-Date -Format 'yyyy-MM-dd-HHmm'
        $zip = Join-Path $dir "$($db.name)-$stamp.zip"
        Compress-Archive -Path (Join-Path $tmp '*') -DestinationPath $zip -CompressionLevel Optimal -Force
        $size = (Get-Item -LiteralPath $zip).Length
        $old = @(Get-ChildItem -LiteralPath $dir -Filter "$($db.name)-*.zip" -File | Sort-Object LastWriteTime -Descending | Select-Object -Skip $keep)
        $old | Remove-Item -Force -ErrorAction SilentlyContinue
        $script:config.lastBackup = (Get-Date).ToString('yyyy-MM-dd')
        $script:status.backupLast = (Get-Date).ToString('yyyy-MM-dd HH:mm')
        $script:status.backupFile = $zip
        $script:status.backupSize = '{0:N1} MB' -f ($size / 1MB)
        $script:status.backupError = ''
        Write-Log "Backup ($Why): $zip, $($script:status.backupSize); $($old.Count) old backup(s) removed"
    } catch {
        $script:status.backupError = "$(Get-Date -Format 'yyyy-MM-dd HH:mm') $($_.Exception.Message)"
        Write-Log "Backup failed ($Why): $($_.Exception.Message)"
        $script:config.lastBackup = (Get-Date).ToString('yyyy-MM-dd')   # tried today; next try tomorrow (or when asked)
    } finally {
        Remove-Item -LiteralPath $opt -Force -ErrorAction SilentlyContinue
        Remove-Item -LiteralPath $tmp -Recurse -Force -ErrorAction SilentlyContinue
        $script:status.backupDir = [string]$script:config.backupDir
        $script:status.backupKeep = [int]$script:config.backupKeep
        $script:status.state = ''; Save-Status
    }
}

function Install-Update([string]$Why) {
    $target = $script:status.latest
    $from = Get-InstalledVersion $Game
    if (-not $from) { $from = 'unknown' }
    if (-not $script:status.zipUrl) { throw 'Nothing to install: check for updates first.' }
    Invoke-Backup "before updating to $target"

    $script:status.state = "Downloading $target..."; $script:status.error = ''; Save-Status
    if (Test-Path $WorkDir) { Remove-Item $WorkDir -Recurse -Force }
    New-Item -ItemType Directory -Path $WorkDir -Force | Out-Null
    $zip = Join-Path $WorkDir 'release.zip'
    $headers = @{ 'User-Agent' = 'OKG-Updater' }
    Invoke-WebRequest -Uri $script:status.zipUrl -OutFile $zip -UseBasicParsing -Headers $headers -TimeoutSec 600
    $shaText = (Invoke-WebRequest -Uri $script:status.shaUrl -UseBasicParsing -Headers $headers -TimeoutSec 60).Content
    if ($shaText -is [byte[]]) { $shaText = [Text.Encoding]::ASCII.GetString($shaText) }
    $expected = ($shaText.Trim() -split '\s+')[0].ToUpperInvariant()
    $actual = (Get-FileHash $zip -Algorithm SHA256).Hash
    if ($expected -ne $actual) { throw "the download's checksum is wrong (expected $expected, got $actual); nothing was changed" }

    $script:status.state = "Unpacking $target..."; Save-Status
    $x = Join-Path $WorkDir 'x'
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    [IO.Compression.ZipFile]::ExtractToDirectory($zip, $x)
    $newGame = Join-Path $x 'game'
    foreach ($must in 'common.php', 'LOTGD_VERSION', 'src\Lotgd', 'vendor\autoload.php') {
        if (-not (Test-Path (Join-Path $newGame $must))) { throw "the release is incomplete (game\$must missing); nothing was changed" }
    }
    if ((Get-InstalledVersion $newGame) -ne $target) { throw "the release says it is $(Get-InstalledVersion $newGame), not $target; nothing was changed" }

    # A newer updater comes first: it may fix how the rest of the update works.
    # Replace this script, ask for the same update again, and let the next run
    # (within a minute) carry on with the new updater.
    $newUpdater = Join-Path $x 'updater\Update-LoGD.ps1'
    if ($PSCommandPath -and (Test-Path $newUpdater) -and
        (Get-FileHash $newUpdater).Hash -ne (Get-FileHash $PSCommandPath).Hash) {
        Copy-Item $newUpdater $PSCommandPath -Force
        $again = @{ action = 'update'; by = 'updater'; at = (Get-Date).ToUniversalTime().ToString('o') } | ConvertTo-Json
        [IO.File]::WriteAllText((Join-Path $UpdDir 'request-0-updater.json'), $again, (New-Object Text.UTF8Encoding($false)))
        Remove-Item $WorkDir -Recurse -Force -ErrorAction SilentlyContinue
        $script:status.state = "The updater updated itself; installing $target with the new updater in a minute..."
        Write-Log "Updater replaced by the one in $target; the update continues on the next run"
        return
    }

    $script:status.state = "Saving the current version ($from) for going back..."; Save-Status
    New-Item -ItemType Directory -Path $BackupDir -Force | Out-Null
    Invoke-Robocopy @($Game, $BackupDir, '/MIR', '/XF', 'maintenance.on')

    $script:status.state = "Installing $target (the game is down for about a minute)..."; Save-Status
    Write-Log "Installing $target over $from ($Why)"
    $stopped = $false
    try {
        Enter-Maintenance $newGame; $stopped = $true

        # The game: everything except the server's own files and the installer (removed at lock-down).
        Invoke-Robocopy @($newGame, $Game, '/E',
            '/XF', (Join-Path $newGame 'dbconnect.php'), (Join-Path $newGame 'installer.php'),
            '/XD', (Join-Path $newGame 'install'), (Join-Path $newGame 'logs'))

        # Old modules: only update the ones installed here, and never over a module the game itself ships.
        $legacy = Join-Path $x 'legacy-modules\modules'
        $updated = 0
        if (Test-Path $legacy) {
            $gameModules = Join-Path $newGame 'modules'
            Get-ChildItem $legacy -Recurse -File | ForEach-Object {
                $rel = $_.FullName.Substring($legacy.Length).TrimStart('\')
                if (Test-Path (Join-Path $gameModules $rel)) { return }
                $dest = Join-Path (Join-Path $Game 'modules') $rel
                if (Test-Path $dest) { Copy-Item $_.FullName $dest -Force; $updated++ }
            }
        }
        Write-Log "Old modules updated in place: $updated files"

        # Files the new version no longer has (updater\removed-files.txt).
        $removedList = Join-Path $x 'updater\removed-files.txt'
        if (Test-Path $removedList) {
            $removed = 0
            $gameFull = [IO.Path]::GetFullPath($Game).TrimEnd('\') + '\'
            foreach ($line in Get-Content -Path $removedList -Encoding UTF8) {
                $rel = $line.Trim()
                if (-not $rel -or $rel.StartsWith('#')) { continue }
                $rel = $rel.Replace('/', '\').TrimEnd('\')
                # Only paths inside a subfolder of the game; never upwards, never dbconnect.php.
                if ($rel -match '\.\.' -or $rel -match '^[\\]|:' -or $rel -notmatch '\\' -or $rel -match 'dbconnect\.php$') {
                    Write-Log "Not removing '$line' (not allowed)"; continue
                }
                $full = [IO.Path]::GetFullPath((Join-Path $Game $rel))
                if (-not $full.StartsWith($gameFull, [StringComparison]::OrdinalIgnoreCase)) { continue }
                if (Test-Path -LiteralPath $full) { Remove-Item -LiteralPath $full -Recurse -Force; $removed++ }
            }
            Write-Log "Removed files and folders the new version no longer has: $removed"
        }

        # Database changes that come with the new version.
        $script:status.state = "Updating the database for $target..."; Save-Status
        # Doctrine's own command, not bin\doctrine: that wrapper needs passthru(),
        # which the server's php.ini disables. Errors go to the output, not just the log.
        Push-Location $Game
        try {
            $r = Invoke-Native $PhpExe @('-d', 'display_errors=stderr', 'vendor\bin\doctrine-migrations', 'migrations:migrate',
                '--configuration=src/Lotgd/Config/migrations.php', '--db-configuration=src/Lotgd/Config/migrations-db.php',
                '--no-interaction', '--allow-no-migration')
        } finally { Pop-Location }
        Write-Log ("Migrations (exit $($r.Code)): " + (Get-Tail $r.Lines 6))
        if ($r.Code -ne 0) {
            $why = Get-Tail $r.Lines
            if (-not $why) { $why = "exit code $($r.Code), no output; see data\logs\php-errors.log" }
            throw "the database update failed: $why"
        }

        Clear-GameCache
        Exit-Maintenance; $stopped = $false
        $script:status.state = "Checking that $target works..."; Save-Status
        if (-not (Test-Game)) { throw 'the game did not answer normally after the update' }
    } catch {
        $why = $_.Exception.Message
        Write-Log "Update to $target FAILED: $why. Going back to $from."
        $script:status.state = "Something went wrong, going back to $from..."; Save-Status
        try { Restore-Backup } catch { Write-Log "Going back failed too: $($_.Exception.Message)" }
        if ($stopped -or (Test-Path -LiteralPath $MaintenanceFlag)) { try { Exit-Maintenance } catch { Start-Game } }
        $script:config.failedVersion = $target
        throw "Update to $target failed ($why). The game was put back to $from."
    }

    Remove-Item $WorkDir -Recurse -Force -ErrorAction SilentlyContinue
    $script:config.failedVersion = ''
    $script:status.state = ''
    $script:status.lastResult = "Updated $from -> $target"
    Add-History "Updated $from -> $target ($Why)"
}

function Invoke-Rollback([string]$Why) {
    if (-not (Test-Path (Join-Path $BackupDir 'common.php'))) { throw 'There is no previous version to go back to.' }
    $from = Get-InstalledVersion $Game
    $to = Get-InstalledVersion $BackupDir
    $script:status.state = "Going back to $to..."; Save-Status
    Restore-Backup
    if (-not (Test-Game)) { Write-Log 'Warning: the game did not answer normally after going back.' }
    Remove-Item $BackupDir -Recurse -Force -ErrorAction SilentlyContinue   # one step back only
    $script:status.state = ''
    $script:status.lastResult = "Went back $from -> $to"
    Add-History "Went back $from -> $to ($Why)"
}

# ---------------------------------------------------------------------------
# The game's maintenance task (cron.php)
# ---------------------------------------------------------------------------
# Older setups started cron.php without telling it what to do, so it did
# nothing and the first player of each game day waited for the daily work.
# Make the task run "cron.php 31" (new day, database, comments, characters,
# realtime) every 5 minutes; cron.php itself does the daily work only once per
# game day. Changes nothing when the task is already right.
# The updater's own task also starts when the server boots (2026.12.69). A
# restart on the night of 11-12 December stopped the every-minute trigger and
# nothing ran for days. Runs every time; changes the task only when needed.
function Repair-UpdaterTask {
    if (-not $PSCommandPath) { return }
    $me = $PSCommandPath
    $tasks = @(Get-ScheduledTask -ErrorAction SilentlyContinue | Where-Object {
        @($_.Actions | Where-Object { $_.Arguments -and $_.Arguments.Contains($me) }).Count -gt 0
    })
    foreach ($t in $tasks) {
        $triggers = @($t.Triggers)
        $hasBoot = @($triggers | Where-Object { $_.CimClass.CimClassName -eq 'MSFT_TaskBootTrigger' }).Count -gt 0
        if ($hasBoot) { continue }
        $boot = New-ScheduledTaskTrigger -AtStartup
        $boot.Delay = 'PT2M'
        $boot.Repetition = (New-ScheduledTaskTrigger -Once -At (Get-Date) -RepetitionInterval (New-TimeSpan -Minutes 1) -RepetitionDuration (New-TimeSpan -Days 3650)).Repetition
        $settings = $t.Settings
        $settings.RestartCount = 3
        $settings.RestartInterval = 'PT1M'
        Set-ScheduledTask -TaskName $t.TaskName -TaskPath $t.TaskPath -Trigger ($triggers + $boot) -Settings $settings | Out-Null
        Write-Log "Updater task '$($t.TaskName)' now also starts when the server boots"
    }
}

# A watchdog beside the updater (2026.12.70): its own small task, as SYSTEM,
# every 10 minutes. If the updater has not written its status for 15 minutes
# (a run hung, as on 12 December), it stops the stuck run and starts it again.
function Repair-Watchdog {
    if (-not $PSCommandPath) { return }
    $name = 'OKG Updater watchdog'
    $updaterTask = @(Get-ScheduledTask -ErrorAction SilentlyContinue | Where-Object {
        @($_.Actions | Where-Object { $_.Arguments -and $_.Arguments.Contains($PSCommandPath) }).Count -gt 0
    }) | Select-Object -First 1
    if (-not $updaterTask) { return }
    $dog = Join-Path (Split-Path $PSCommandPath) 'Watch-Updater.ps1'
    $body = @"
# Written by the OKG Updater. Restarts it when it has been silent for 15 minutes.
`$ErrorActionPreference = 'Stop'
`$log = '$LogFile'
try {
    `$s = Get-Content -LiteralPath '$StatusFile' -Raw | ConvertFrom-Json
    `$seen = [int64]`$s.updaterSeenUnix
    `$now = [int64]([DateTime]::UtcNow - [DateTime]'1970-01-01').TotalSeconds
    if (`$seen -gt 0 -and (`$now - `$seen) -gt 900) {
        Stop-ScheduledTask -TaskName '$($updaterTask.TaskName)' -TaskPath '$($updaterTask.TaskPath)' -ErrorAction SilentlyContinue
        Get-CimInstance Win32_Process -Filter "Name='powershell.exe'" | Where-Object { `$_.CommandLine -and `$_.CommandLine.Contains('$PSCommandPath') } |
            ForEach-Object { Stop-Process -Id `$_.ProcessId -Force -ErrorAction SilentlyContinue }
        Start-Sleep -Seconds 5
        Start-ScheduledTask -TaskName '$($updaterTask.TaskName)' -TaskPath '$($updaterTask.TaskPath)'
        Add-Content -LiteralPath `$log -Encoding UTF8 -Value ('{0:yyyy-MM-dd HH:mm:ss}  Watchdog: the updater was silent for {1} minutes; restarted it' -f (Get-Date), [int]((`$now - `$seen) / 60))
    }
} catch {
    Add-Content -LiteralPath `$log -Encoding UTF8 -Value ('{0:yyyy-MM-dd HH:mm:ss}  Watchdog error: {1}' -f (Get-Date), `$_.Exception.Message)
}
"@
    $current = if (Test-Path -LiteralPath $dog) { [IO.File]::ReadAllText($dog) } else { '' }
    if ($current -ne $body) {
        [IO.File]::WriteAllText($dog, $body, (New-Object Text.UTF8Encoding($true)))
        Write-Log 'Watchdog script written'
    }
    if (Get-ScheduledTask -TaskName $name -ErrorAction SilentlyContinue) { return }
    $action = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument "-NoProfile -NonInteractive -ExecutionPolicy Bypass -File `"$dog`""
    $every = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(2) -RepetitionInterval (New-TimeSpan -Minutes 10) -RepetitionDuration (New-TimeSpan -Days 3650)
    $boot = New-ScheduledTaskTrigger -AtStartup
    $boot.Delay = 'PT10M'
    $boot.Repetition = $every.Repetition
    $settings = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 5) -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries
    $principal = New-ScheduledTaskPrincipal -UserId 'SYSTEM' -LogonType ServiceAccount -RunLevel Highest
    Register-ScheduledTask -TaskName $name -Action $action -Trigger @($every, $boot) -Settings $settings -Principal $principal `
        -Description 'Restarts the OKG Updater when it has been silent for 15 minutes.' -Force | Out-Null
    Write-Log "Watchdog task '$name' created (every 10 minutes)"
}

function Repair-CronTask {
    $cron = Join-Path $Game 'cron.php'
    $tasks = @(Get-ScheduledTask -ErrorAction SilentlyContinue | Where-Object {
        @($_.Actions | Where-Object { $_.Arguments -and $_.Arguments.Contains($cron) }).Count -gt 0
    })
    foreach ($t in $tasks) {
        $a = @($t.Actions | Where-Object { $_.Arguments -and $_.Arguments.Contains($cron) })[0]
        $trig = @($t.Triggers)[0]
        $argsOk = $a.Arguments -match 'cron\.php"?\s+31\s*$'
        $every5 = $trig -and $trig.Repetition -and $trig.Repetition.Interval -eq 'PT5M'
        if ($argsOk -and $every5) { continue }
        $newArgs = ($a.Arguments -replace '(cron\.php"?)\s+\d+\s*$', '$1').TrimEnd() + ' 31'
        $action = New-ScheduledTaskAction -Execute $a.Execute -Argument $newArgs -WorkingDirectory $a.WorkingDirectory
        $trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).Date.AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 5)
        Set-ScheduledTask -TaskName $t.TaskName -TaskPath $t.TaskPath -Action $action -Trigger $trigger | Out-Null
        Write-Log "Maintenance task '$($t.TaskName)' now runs cron.php 31 every 5 minutes"
    }
}

# One-time speed-ups (2026.12.28). They keep PHP warm between players and let
# the game cache its own lookups. Runs once; delete data\private\perf-tuned.txt
# to run it again.
function Repair-Performance {
    $marker = Join-Path $Private 'perf-tuned.txt'
    if ((Test-Path -LiteralPath $marker) -and ((Get-Content -LiteralPath $marker -Raw).Trim() -eq '1')) { return }
    Import-Module WebAdministration
    $apphost = 'MACHINE/WEBROOT/APPHOST'
    $data = Join-Path $Root 'data'
    $poolAccount = "IIS AppPool\$AppPool"

    # 1. App pool: always running, never shut down for being idle, recycled at
    #    04:30 instead of every 29 hours (a recycle empties OPcache).
    $pool = "IIS:\AppPools\$AppPool"
    Set-ItemProperty $pool -Name startMode -Value 'AlwaysRunning'
    Set-ItemProperty $pool -Name processModel.idleTimeout -Value ([TimeSpan]::Zero)
    Set-ItemProperty $pool -Name recycling.periodicRestart.time -Value ([TimeSpan]::Zero)
    Set-ItemProperty $pool -Name recycling.periodicRestart.schedule -Value @{ value = '04:30:00' }

    # 2. FastCGI: php-cgi processes hold the compiled code; keep them for a
    #    quiet day instead of 5 minutes.
    $cgi = Join-Path (Split-Path $PhpExe) 'php-cgi.exe'
    $fcgi = "system.webServer/fastCgi/application[@fullPath='$cgi']"
    if (Get-WebConfiguration -PSPath $apphost -Filter $fcgi) {
        Set-WebConfigurationProperty -PSPath $apphost -Filter $fcgi -Name idleTimeout -Value 86400
    }

    # 3. OPcache file cache: compiled code also kept on disk, so a restart
    #    starts warm instead of compiling every file again.
    $oc = Join-Path $data 'opcache'
    if (-not (Test-Path -LiteralPath $oc)) { New-Item -ItemType Directory -Path $oc -Force | Out-Null }
    & icacls.exe $oc /grant:r "${poolAccount}:(OI)(CI)M" | Out-Null
    $ini = Join-Path (Split-Path $PhpExe) 'php.ini'
    if ((Test-Path -LiteralPath $ini) -and -not (Select-String -LiteralPath $ini -Pattern '^\s*opcache\.file_cache\s*=' -Quiet)) {
        Add-Content -LiteralPath $ini -Value "opcache.file_cache = `"$oc`""
    }

    # 4. The game's own data cache (settings, module hooks, ...) in data\cache.
    $dbc = Join-Path $Game 'dbconnect.php'
    if (Test-Path -LiteralPath $dbc) {
        $text = [IO.File]::ReadAllText($dbc)
        $new = $text
        if ($new -match "'DB_DATACACHEPATH'\s*=>\s*''") {
            $cachePhp = (Join-Path $data 'cache').Replace('\', '\\')
            $new = [regex]::Replace($new, "('DB_DATACACHEPATH'\s*=>\s*)''", { param($m) $m.Groups[1].Value + "'" + $cachePhp + "'" })
        }
        $new = [regex]::Replace($new, "('DB_USEDATACACHE'\s*=>\s*)(0|false)\b", '${1}1')
        if ($new -ne $text) {
            [IO.File]::WriteAllText($dbc, $new, (New-Object Text.UTF8Encoding($false)))
            Write-Log 'Turned on the game data cache'
        }
    }

    # 5. Application Initialization (an IIS feature): IIS loads the home page
    #    itself after every start, so the first player never waits for it.
    $site = Get-Website | Where-Object { $_.physicalPath -eq $Game } | Select-Object -First 1
    $feature = Get-Command Get-WindowsFeature -ErrorAction SilentlyContinue
    if ($site -and $feature) { try {
        if (-not (Get-WindowsFeature -Name Web-AppInit).Installed) {
            Install-WindowsFeature -Name Web-AppInit | Out-Null
            Write-Log 'Installed the IIS Application Initialization feature'
        }
        if ((Get-WindowsFeature -Name Web-AppInit).Installed) {
            Set-ItemProperty "IIS:\Sites\$($site.Name)" -Name applicationDefaults.preloadEnabled -Value $true
            $ai = 'system.webServer/applicationInitialization'
            Set-WebConfigurationProperty -PSPath $apphost -Location $site.Name -Filter $ai -Name doAppInitAfterRestart -Value $true
            if (-not (Get-WebConfiguration -PSPath $apphost -Location $site.Name -Filter "$ai/add[@initializationPage='/index.php']")) {
                Add-WebConfigurationProperty -PSPath $apphost -Location $site.Name -Filter $ai -Name '.' -Value @{ initializationPage = '/index.php' }
            }
        }
    } catch { Write-Log "Could not set up the IIS warm-up: $($_.Exception.Message)" } }

    if ((Get-WebAppPoolState -Name $AppPool).Value -eq 'Started') { Restart-WebAppPool -Name $AppPool }
    Set-Content -LiteralPath $marker -Value '1'
    Write-Log 'Speed-ups applied: always-on app pool, warm PHP, OPcache file cache, data cache, warm-up'
}

# ---------------------------------------------------------------------------
# Main
# ---------------------------------------------------------------------------
$mutex = New-Object Threading.Mutex($false, 'Global\OKGUpdater')
$got = $false
try { $got = $mutex.WaitOne(0) } catch [Threading.AbandonedMutexException] { $got = $true }   # an earlier run died holding it: ours now
if (-not $got) { exit 0 }   # another run is busy
try {
    foreach ($d in $UpdDir, $Private) { if (-not (Test-Path $d)) { New-Item -ItemType Directory -Path $d -Force | Out-Null } }

    # A maintenance flag left by a run that died (this run holds the lock, so
    # no update is busy): open the game again.
    if (Test-Path -LiteralPath $MaintenanceFlag) {
        Write-Log 'Found the maintenance page still on from an earlier run; turning it off'
        try { Exit-Maintenance } catch { Remove-Item -LiteralPath $MaintenanceFlag -Force -ErrorAction SilentlyContinue }
    }

    # The task and speed-up checks ask Windows (scheduled tasks, IIS) and can hang
    # while Windows is busy installing updates: once an hour is enough.
    $repairMark = Join-Path $Private 'repairs-checked.txt'
    $repairDue = -not (Test-Path -LiteralPath $repairMark) -or ((Get-Date) - (Get-Item -LiteralPath $repairMark).LastWriteTime).TotalMinutes -ge 60
    if ($repairDue) {
        Set-Content -LiteralPath $repairMark -Value (Get-Date -Format 'yyyy-MM-dd HH:mm') -Encoding ASCII
        try { Repair-UpdaterTask } catch { Write-Log "Could not check the updater task: $($_.Exception.Message)" }
        try { Repair-Watchdog } catch { Write-Log "Could not check the watchdog: $($_.Exception.Message)" }
        try { Repair-CronTask } catch { Write-Log "Could not check the maintenance task: $($_.Exception.Message)" }
        try { Repair-Performance } catch { Write-Log "Could not apply the speed-ups: $($_.Exception.Message)" }
    }

    # 1. Requests from the game's page, oldest first (each read once, then removed).
    #    Switches and checks are all applied; of update/rollback, the last one wins.
    $action = ''; $by = ''; $backupNow = $false
    Get-ChildItem -Path $UpdDir -Filter 'request*.json' -File | Sort-Object Name | ForEach-Object {
        $req = Read-Json $_.FullName
        Remove-Item $_.FullName -Force -ErrorAction SilentlyContinue
        if (-not $req) { return }
        $a = [string]$req.action
        $who = if ($req.by) { "by $([string]$req.by -replace '[^\w .-]', '')" } else { '' }
        switch ($a) {
            'auto' {
                $config.auto = [bool]$req.on
                Add-History ("Nightly updates turned " + $(if ($config.auto) { 'on' } else { 'off' }) + " $who")
            }
            'check' { if (-not $action) { $action = 'check' } }
            'backup' { $backupNow = $true }
            'backupdir' {
                $d = ([string]$req.dir).Trim().TrimEnd('\')
                # A local folder outside the game; never inside the web site.
                if ($d -match '^[A-Za-z]:\\[^:*?"<>|]+$' -and $d -notmatch '\.\.' -and -not $d.StartsWith($Root, [StringComparison]::OrdinalIgnoreCase)) {
                    $config.backupDir = $d
                    Add-History "Backup folder set to $d $who"
                } else {
                    Add-History "Backup folder '$d' refused: use a local folder like D:\OKG-backups, outside the game $who"
                }
            }
            'backupkeep' {
                $n = [int]$req.keep
                if ($n -ge 1 -and $n -le 60) { $config.backupKeep = $n; Add-History "Backups kept set to $n $who" }
            }
            { $_ -in 'update', 'rollback' } { $action = $a; $by = $who }
            default { Write-Log "Ignored unknown request '$a'" }
        }
    }

    # 2. Check GitHub when asked, or every 6 hours.
    $last = $null
    if ($status.checkedAt) { try { $last = [datetime]::ParseExact($status.checkedAt, 'yyyy-MM-dd HH:mm', $null) } catch { } }
    if ($CheckNow -or $action -in 'check', 'update' -or -not $last -or ((Get-Date) - $last) -gt $CheckEvery) {
        Update-Check
    }
    Save-Status

    # 2b. The nightly backup (from 02:00, once a day), or one asked for now.
    $status.backupDir = [string]$config.backupDir
    $status.backupKeep = [int]$config.backupKeep
    if ($backupNow -or ((Get-Date).Hour -ge 2 -and $config.lastBackup -ne (Get-Date).ToString('yyyy-MM-dd'))) {
        Invoke-Backup $(if ($backupNow) { 'asked' } else { 'nightly' })
    }

    # 3. Update, rollback, or a nightly update.
    try {
        if ($action -eq 'update') {
            if ($status.available) { Install-Update "asked $by" } else { $status.lastResult = 'Already up to date.' }
        } elseif ($action -eq 'rollback') {
            Invoke-Rollback "asked $by"
        } elseif ($config.auto -and $status.available -and (Get-Date).Hour -ge 3 -and (Get-Date).Hour -lt 5 `
                -and $config.failedVersion -ne $status.latest -and $config.lastAutoTry -ne (Get-Date).ToString('yyyy-MM-dd')) {
            $config.lastAutoTry = (Get-Date).ToString('yyyy-MM-dd')
            Install-Update 'nightly update'
        }
    } catch {
        $status.state = ''
        $status.error = $_.Exception.Message
        $status.lastResult = $_.Exception.Message
        Add-History $_.Exception.Message
    }

    Save-Status
    Write-JsonFile $ConfigFile $config
} catch {
    try { Write-Log "Updater error: $($_.Exception.Message)" } catch { }
    exit 1
} finally {
    $mutex.ReleaseMutex()
    $mutex.Dispose()
}
