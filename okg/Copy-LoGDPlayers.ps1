<#
.SYNOPSIS
    Copies player accounts from the LoGD game into OKG, as new hires.

.DESCRIPTION
    Run this on the game server, in PowerShell opened with "Run as
    administrator", from an unzipped download of the OKG repository:

        .\okg\Copy-LoGDPlayers.ps1                 # everyone not yet in OKG
        .\okg\Copy-LoGDPlayers.ps1 -Login Tucher   # just these players

    Each copied player keeps their login, password, e-mail address and
    character name, and starts over in OKG: level 1 in Simpevarp with the
    title New Hire, Work Gloves and Dark Blue Work Clothes, and no job yet
    (they choose one on their first new day). Nothing changes in LoGD: the
    players can keep playing both games.

    Players already in OKG (same login) are skipped. If a player's account
    number is already taken in OKG, they get a new one.
#>
[CmdletBinding()]
param(
    [string[]]$Login   = @(),
    [string]$LoGDRoot  = 'C:\inetpub\lotgd',
    [string]$OkgRoot   = 'C:\inetpub\okg',
    [string]$SourceDb  = 'lotgd',
    [string]$OkgDb     = 'okg',
    [switch]$Yes
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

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

function Sql-Quote([string]$Text) { return "'" + ($Text -replace '\\', '\\\\' -replace "'", "''") + "'" }

# ---------------------------------------------------------------------------
Write-Step 'Checking'
$rootPw = (Read-SecretsFile (Join-Path $LoGDRoot 'data\private\setup-secrets.txt'))['MARIADB_ROOT_PASSWORD']
if (-not $rootPw) {
    $rootPw = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR((Read-Host -AsSecureString 'MariaDB root password')))
}
$svc = Get-CimInstance Win32_Service | Where-Object { $_.Name -match '^(MariaDB|MySQL)' } | Select-Object -First 1
if (-not $svc -or $svc.PathName -notmatch '^"?(.+?\\bin)\\') { throw 'The MariaDB service was not found.' }
$bin = $Matches[1]
$mysql = Join-Path $bin 'mysql.exe'; if (-not (Test-Path $mysql)) { $mysql = Join-Path $bin 'mariadb.exe' }

$priv = Join-Path $OkgRoot 'data\private'
if (-not (Test-Path $priv)) { throw "OKG's data folder was not found at $priv." }
$cnf = Join-Path $priv 'root-client.cnf'
Set-Content -Path $cnf -Encoding ASCII -Value @('[client]', 'user=root', "password=$rootPw", 'host=127.0.0.1', 'port=3306')
try {
    function Invoke-Sql([string]$Sql) {
        $out = $Sql | & $mysql "--defaults-extra-file=$cnf" '--batch' '--skip-column-names' '--default-character-set=utf8mb4' $OkgDb 2>&1
        if ($LASTEXITCODE -ne 0) { throw "SQL failed: $out" }
        return $out
    }

    # Both games must have the same account table (same game version).
    $cols = "SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION) FROM information_schema.COLUMNS WHERE TABLE_NAME = 'accounts' AND TABLE_SCHEMA = "
    $a = Invoke-Sql ($cols + (Sql-Quote $SourceDb) + ';')
    $b = Invoke-Sql ($cols + (Sql-Quote $OkgDb) + ';')
    if ("$a" -ne "$b") { throw "The account tables of '$SourceDb' and '$OkgDb' differ. Update both games to their latest versions first." }
    Write-Ok 'Both games found, with the same account table'

    # -----------------------------------------------------------------------
    Write-Step 'Players to copy'
    $where = "s.login NOT IN (SELECT login FROM $OkgDb.accounts)"
    if ($Login.Count -gt 0) {
        $where += ' AND s.login IN (' + (($Login | ForEach-Object { Sql-Quote $_ }) -join ',') + ')'
    }
    $list = @(Invoke-Sql "SELECT CONCAT(s.login, ' (level ', s.level, ', ', IF(s.race = '', 'no race', s.race), ')') FROM $SourceDb.accounts s WHERE $where ORDER BY s.acctid;" | Where-Object { "$_".Trim() -ne '' })
    if ($list.Count -eq 0) {
        Write-Ok 'Nobody to copy: every LoGD player is already in OKG.'
        return
    }
    $list | ForEach-Object { Write-Info "$_" }
    if (-not $Yes) {
        $answer = Read-Host "Copy these $($list.Count) player(s) into OKG as new hires? (y/n)"
        if ($answer -notmatch '^(y|yes|j|ja)$') { Write-Info 'Nothing copied.'; return }
    }

    # -----------------------------------------------------------------------
    Write-Step 'Copying'
    $startGold = Invoke-Sql "SELECT COALESCE((SELECT value FROM settings WHERE setting = 'newplayerstartgold'), '50');"
    $turns = Invoke-Sql "SELECT COALESCE((SELECT value FROM settings WHERE setting = 'turns'), '10');"
    $village = Invoke-Sql "SELECT COALESCE((SELECT value FROM settings WHERE setting = 'villagename'), 'Simpevarp');"
    $sql = @"
CREATE TEMPORARY TABLE okg_newhires AS SELECT s.* FROM $SourceDb.accounts s WHERE $where;
ALTER TABLE okg_newhires MODIFY acctid INT UNSIGNED NULL;
UPDATE okg_newhires SET acctid = NULL WHERE acctid IN (SELECT acctid FROM $OkgDb.accounts);
UPDATE okg_newhires SET
    level = 1, experience = 0, gold = $([int]"$startGold"), goldinbank = 0, gems = 0,
    weapon = 'Work Gloves', weapondmg = 0, weaponvalue = 0,
    armor = 'Dark Blue Work Clothes', armordef = 0, armorvalue = 0,
    attack = 1, defense = 1, hitpoints = 10, maxhitpoints = 10, alive = 1,
    turns = $([int]"$turns"), playerfights = 3, resurrections = 0, age = 0,
    dragonkills = 0, dragonpoints = '', dragonage = 0, bestdragonage = 0, seendragon = 0, seenmaster = 0,
    race = '', specialty = '', title = 'New Hire', ctitle = '',
    name = CONCAT('New Hire ', IF(COALESCE(playername, '') = '', login, playername)),
    location = $(Sql-Quote "$village"), restorepage = 'village.php', allowednavs = 'a:1:{s:11:"village.php";b:1;}',
    badguy = '', companions = '', bufflist = '', specialinc = '', specialmisc = '',
    hashorse = 0, fedmount = 0, marriedto = 0, clanid = 0, clanrank = 0,
    loggedin = 0, lasthit = '2000-01-01 00:00:00';
INSERT INTO $OkgDb.accounts SELECT * FROM okg_newhires;
SELECT CONCAT(login, ' -> account ', acctid) FROM $OkgDb.accounts WHERE login IN (SELECT login FROM okg_newhires) ORDER BY acctid;
"@
    $done = @(Invoke-Sql $sql | Where-Object { "$_".Trim() -ne '' })
    $done | ForEach-Object { Write-Ok "$_" }

    Write-Step 'Done'
    Write-Info "Copied $($done.Count) player(s). They log in to OKG with their LoGD name and password,"
    Write-Info 'start as New Hires in Simpevarp, and choose their job on their first new day.'
    Write-Info 'Their LoGD characters are unchanged.'
}
finally {
    Remove-Item $cnf -Force -ErrorAction SilentlyContinue
}
