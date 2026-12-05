#Requires -RunAsAdministrator
#Requires -Version 5.1
<#
.SYNOPSIS
    Sets up Legend of the Green Dragon (NB-Core) on Windows Server with IIS,
    PHP 8 (FastCGI), MariaDB and a Cloudflare Tunnel.

.DESCRIPTION
    Run it twice:

      1. .\Setup-LoGD.ps1
         Installs and configures everything. Then open the web installer on
         the server itself at https://127.0.0.1:<HttpsPort>/installer.php,
         so nobody on the internet can reach it before you do.

      2. .\Setup-LoGD.ps1 -LockDown -TunnelToken <token>
         After the web installer has finished: removes the installer, takes
         away the game's write access to its own code folder, enables the
         hourly maintenance task and only then publishes the game through
         the Cloudflare Tunnel.

    The script is safe to re-run; it skips what is already in place and never
    overwrites dbconnect.php.

    What it sets up:
      - IIS with CGI/FastCGI, request filtering and URL Rewrite 2.1
      - PHP (latest release of -PhpBranch, NTS x64) in -PhpDir with a hardened
        php.ini (disabled shell functions, secure sessions, OPcache)
      - MariaDB (latest release of -MariaDbBranch), listening on 127.0.0.1 only,
        with a 'lotgd' database and a user limited to that database
      - IIS site bound to https://127.0.0.1:<HttpsPort> only, with its own app
        pool identity and a self-signed certificate for cloudflared to talk to
      - The cloudflared service, which publishes the site at https://<HostName>
      - A scheduled task that runs cron.php every 5 minutes as NETWORK SERVICE

    Generated passwords are written to <DataRoot>\private\setup-secrets.txt,
    readable by Administrators only.

.EXAMPLE
    .\Setup-LoGD.ps1

.EXAMPLE
    .\Setup-LoGD.ps1 -LockDown -TunnelToken eyJhIjoi...
#>
[CmdletBinding()]
param(
    [string]$HostName = 'okg.sanfeld.com',
    [string]$SiteRoot = 'C:\inetpub\okg\game',
    [string]$DataRoot = 'C:\inetpub\okg\data',
    [string]$PhpDir = 'C:\PHP\okg',
    [string]$PhpBranch = '8.4',
    # Path to a PHP NTS x64 zip you downloaded yourself (skips the download).
    [string]$PhpZip,
    [string]$MariaDbBranch = '11.4',
    # Path to a MariaDB MSI you downloaded yourself (skips the download).
    [string]$MariaDbMsi,
    # Only needed when MariaDB is already installed on this server.
    [SecureString]$MariaDbRootPassword,
    [string]$DatabaseName = 'okg',
    [string]$DatabaseUser = 'okg',
    [int]$HttpsPort = 8444,
    [string]$SiteName = 'OKG',
    [string]$AppPoolName = 'OKG',
    [string]$TimeZone = 'Europe/Stockholm',
    # Token from Cloudflare Zero Trust > Networks > Tunnels. Pass it together
    # with -LockDown, so the game only goes public once it is installed.
    [string]$TunnelToken,
    [switch]$SkipMariaDb,
    [switch]$LockDown
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'   # Invoke-WebRequest is very slow with the progress bar
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

# Well-known SIDs, so the script also works on a Swedish (or any) Windows.
$SID_ADMINS   = '*S-1-5-32-544'
$SID_SYSTEM   = '*S-1-5-18'
$SID_NETSVC   = '*S-1-5-20'
$SID_CREATOR  = '*S-1-3-0'
$PoolAccount  = "IIS AppPool\$AppPoolName"

$PackageRoot  = $PSScriptRoot
$PrivateDir   = Join-Path $DataRoot 'private'
$SecretsFile  = Join-Path $PrivateDir 'setup-secrets.txt'
$DownloadDir  = Join-Path $PrivateDir 'downloads'
$PhpCgi       = Join-Path $PhpDir 'php-cgi.exe'
$PhpCli       = Join-Path $PhpDir 'php.exe'
$PhpIni       = Join-Path $PhpDir 'php.ini'
$CronTaskName = "$SiteName maintenance (cron.php)"   # OKG: per site, so it sits beside LoGD's
$CertName     = "LoGD origin ($HostName)"

# ---------------------------------------------------------------------------
# Helpers
# ---------------------------------------------------------------------------

function Write-Step([string]$Text) {
    Write-Host ''
    Write-Host "==> $Text" -ForegroundColor Cyan
}

function Write-Ok([string]$Text)   { Write-Host "    $Text" -ForegroundColor Green }
function Write-Info([string]$Text) { Write-Host "    $Text" }
function Write-Warn2([string]$Text){ Write-Host "    $Text" -ForegroundColor Yellow }

function Invoke-Native {
    # Runs an external program and throws when it fails.
    param([string]$FilePath, [string[]]$Arguments, [int[]]$OkCodes = @(0))
    & $FilePath @Arguments
    $code = $LASTEXITCODE
    if ($OkCodes -notcontains $code) {
        throw "$([IO.Path]::GetFileName($FilePath)) failed with exit code $code"
    }
}

function Invoke-Msi {
    param([string]$Msi, [string[]]$Properties = @(), [string]$LogName)
    $log = Join-Path $PrivateDir $LogName
    $msiArgs = @('/i', "`"$Msi`"", '/qn', '/norestart', '/lie', "`"$log`"") + $Properties
    $p = Start-Process -FilePath 'msiexec.exe' -ArgumentList $msiArgs -Wait -PassThru
    if (@(0, 3010, 1641) -notcontains $p.ExitCode) {
        throw "Installing $([IO.Path]::GetFileName($Msi)) failed (exit code $($p.ExitCode)). See $log"
    }
}

function Get-Download {
    param([string]$Url, [string]$FileName, [string]$Sha256)
    New-Item -ItemType Directory -Force -Path $DownloadDir | Out-Null
    $target = Join-Path $DownloadDir $FileName
    if (-not (Test-Path $target)) {
        Write-Info "Downloading $Url"
        Invoke-WebRequest -Uri $Url -OutFile $target -UseBasicParsing
    }
    if ($Sha256) {
        $actual = (Get-FileHash -Path $target -Algorithm SHA256).Hash
        if ($actual -ne $Sha256.ToUpperInvariant()) {
            Remove-Item $target -Force
            throw "Checksum mismatch for $FileName (expected $Sha256, got $actual). The file was deleted; run the script again."
        }
        Write-Ok "Checksum OK: $FileName"
    }
    return $target
}

function New-RandomPassword([int]$Length = 32) {
    # Letters and digits only, so the value is safe in SQL, ini files and URLs.
    $chars = [char[]]'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'
    $bytes = New-Object byte[] $Length
    $rng = [Security.Cryptography.RandomNumberGenerator]::Create()
    $rng.GetBytes($bytes)
    -join ($bytes | ForEach-Object { $chars[$_ % $chars.Length] })
}

function Read-Secrets {
    $map = @{}
    if (Test-Path $SecretsFile) {
        foreach ($line in Get-Content $SecretsFile) {
            if ($line -match '^\s*([A-Za-z0-9_]+)\s*=\s*(.*)$') { $map[$Matches[1]] = $Matches[2] }
        }
    }
    return $map
}

function Save-Secret([string]$Key, [string]$Value) {
    $map = Read-Secrets
    $map[$Key] = $Value
    $lines = @('# Legend of the Green Dragon setup secrets - Administrators only.')
    foreach ($k in ($map.Keys | Sort-Object)) { $lines += "$k=$($map[$k])" }
    Set-Content -Path $SecretsFile -Value $lines -Encoding ASCII
}

function Set-Acl2 {
    # Thin wrapper around icacls that throws on failure.
    param([string]$Path, [string[]]$Arguments)
    $out = & icacls.exe $Path @Arguments 2>&1
    if ($LASTEXITCODE -ne 0) { throw "icacls $Path $($Arguments -join ' ') failed: $out" }
}

function ConvertFrom-SecureString2([SecureString]$Secure) {
    $bstr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($Secure)
    try { [Runtime.InteropServices.Marshal]::PtrToStringBSTR($bstr) }
    finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr) }
}

# ---------------------------------------------------------------------------
# Steps
# ---------------------------------------------------------------------------

function Initialize-Folders {
    Write-Step 'Preparing folders'
    foreach ($d in @($SiteRoot, $DataRoot, $PrivateDir,
                     (Join-Path $DataRoot 'cache'), (Join-Path $DataRoot 'opcache'), (Join-Path $DataRoot 'sessions'),
                     (Join-Path $DataRoot 'tmp'), (Join-Path $DataRoot 'logs'))) {
        New-Item -ItemType Directory -Force -Path $d | Out-Null
    }
    # The private folder (secrets, installer logs, downloads) is Administrators only.
    Set-Acl2 $PrivateDir @('/inheritance:r', '/grant:r', "${SID_ADMINS}:(OI)(CI)F", "${SID_SYSTEM}:(OI)(CI)F")
    # php.ini points auto_prepend_file here, so it must exist before PHP runs.
    Copy-Item (Join-Path $PackageRoot 'support\cloudflare-real-ip.php') (Join-Path $DataRoot 'cloudflare-real-ip.php') -Force
    Write-Ok "Game:  $SiteRoot"
    Write-Ok "Data:  $DataRoot"
}

function Install-IisFeatures {
    Write-Step 'Installing IIS features'
    if (-not (Get-Command Install-WindowsFeature -ErrorAction SilentlyContinue)) {
        throw 'Install-WindowsFeature is missing. This script is written for Windows Server.'
    }
    $features = 'Web-Server', 'Web-WebServer', 'Web-Common-Http', 'Web-Default-Doc', 'Web-Http-Errors',
                'Web-Static-Content', 'Web-Http-Logging', 'Web-Stat-Compression', 'Web-Filtering',
                'Web-CGI', 'Web-Mgmt-Console'
    Write-Info 'This can take 5-15 minutes the first time; a progress bar is shown.'
    # Show the progress bar here: without it the step looks frozen.
    $saved = $ProgressPreference
    $ProgressPreference = 'Continue'
    try { $result = Install-WindowsFeature -Name $features }
    finally { $ProgressPreference = $saved }
    if ($result.RestartNeeded -eq 'Yes') { Write-Warn2 'Windows wants a restart after IIS install. Restart, then run the script again.' }
    Write-Ok 'IIS with FastCGI is installed'
    Import-Module WebAdministration
}

function Install-UrlRewrite {
    Write-Step 'Installing IIS URL Rewrite 2.1'
    if (Test-Path 'HKLM:\SOFTWARE\Microsoft\IIS Extensions\URL Rewrite') {
        Write-Ok 'Already installed'
        return
    }
    $msi = Get-Download -Url 'https://download.microsoft.com/download/1/2/8/128E2E22-C1B9-44A4-BE2A-5859ED1D4592/rewrite_amd64_en-US.msi' -FileName 'rewrite_amd64_en-US.msi'
    Invoke-Msi -Msi $msi -LogName 'urlrewrite-install.log'
    Write-Ok 'Installed'
}

function Install-VcRedist {
    Write-Step 'Installing Visual C++ runtime (needed by PHP)'
    $exe = Get-Download -Url 'https://aka.ms/vs/17/release/vc_redist.x64.exe' -FileName 'vc_redist.x64.exe'
    $p = Start-Process -FilePath $exe -ArgumentList '/install', '/quiet', '/norestart' -Wait -PassThru
    # 1638 = a newer version is already installed
    if (@(0, 1638, 3010) -notcontains $p.ExitCode) { throw "vc_redist failed with exit code $($p.ExitCode)" }
    Write-Ok 'Visual C++ runtime is in place'
}

function Get-PhpRelease {
    $bases = 'https://windows.php.net/downloads/releases/', 'https://www.php.net/~windows/releases/'
    foreach ($base in $bases) {
        try {
            $json = Invoke-RestMethod -Uri ($base + 'releases.json') -UseBasicParsing
            $branch = $json.PSObject.Properties[$PhpBranch]
            if (-not $branch) { throw "PHP branch $PhpBranch not found in releases.json" }
            $build = $branch.Value.PSObject.Properties | Where-Object { $_.Name -match '^nts-vs\d+-x64$' } | Select-Object -First 1
            if (-not $build) { throw "No NTS x64 build listed for PHP $PhpBranch" }
            return [pscustomobject]@{
                Version = $branch.Value.version
                Url     = $base + $build.Value.zip.path
                File    = $build.Value.zip.path
                Sha256  = $build.Value.zip.sha256
            }
        } catch {
            Write-Warn2 "Could not read $($base)releases.json: $($_.Exception.Message)"
        }
    }
    throw "Could not find a PHP download. Download the PHP $PhpBranch 'VS17 x64 Non Thread Safe' zip from https://windows.php.net/download/ and re-run with -PhpZip <path>."
}

function Install-Php {
    Write-Step "Installing PHP $PhpBranch (NTS x64)"
    if ($PhpZip) {
        $zip = (Resolve-Path $PhpZip).Path
        Write-Info "Using $zip"
    } else {
        $rel = Get-PhpRelease
        Write-Info "Latest $PhpBranch release: $($rel.Version)"
        $zip = Get-Download -Url $rel.Url -FileName $rel.File -Sha256 $rel.Sha256
    }

    # php-cgi.exe is locked while the site runs, so stop the pool for an update.
    $poolPath = "IIS:\AppPools\$AppPoolName"
    $poolWasRunning = $false
    if ((Test-Path $poolPath) -and (Get-WebAppPoolState -Name $AppPoolName).Value -eq 'Started') {
        Stop-WebAppPool -Name $AppPoolName
        $poolWasRunning = $true
        Start-Sleep -Seconds 3
    }

    $tmp = Join-Path $env:TEMP ("php-extract-" + [guid]::NewGuid())
    Expand-Archive -Path $zip -DestinationPath $tmp -Force
    New-Item -ItemType Directory -Force -Path $PhpDir | Out-Null
    & robocopy.exe $tmp $PhpDir /E /NFL /NDL /NJH /NJS /NP /XF php.ini | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "Copying PHP to $PhpDir failed (robocopy exit $LASTEXITCODE)" }
    Remove-Item $tmp -Recurse -Force

    Write-PhpIni

    $ver = & $PhpCli -n -r 'echo PHP_VERSION;'
    Write-Ok "PHP $ver installed in $PhpDir"

    if ($poolWasRunning) { Start-WebAppPool -Name $AppPoolName }
}

function Write-PhpIni {
    $template = Join-Path $PhpDir 'php.ini-production'
    if (-not (Test-Path $template)) { throw "php.ini-production not found in $PhpDir" }
    if (Test-Path $PhpIni) { Copy-Item $PhpIni "$PhpIni.bak" -Force }

    $ext = Join-Path $PhpDir 'ext'
    $settings = [ordered]@{
        'extension_dir'           = "`"$ext`""
        'date.timezone'           = $TimeZone
        'expose_php'              = 'Off'
        'display_errors'          = 'Off'
        'display_startup_errors'  = 'Off'
        'log_errors'              = 'On'
        'error_log'               = "`"$(Join-Path $DataRoot 'logs\php-errors.log')`""
        'memory_limit'            = '256M'
        'max_execution_time'      = '60'
        'max_input_time'          = '60'
        'post_max_size'           = '8M'
        'upload_max_filesize'     = '4M'
        'file_uploads'            = 'On'
        'allow_url_include'       = 'Off'
        'enable_dl'               = 'Off'
        # No open_basedir: on Windows it makes every file check ~25x slower
        # (measured: 1.3 s per page). The game is fenced off with NTFS
        # permissions instead (its own app pool identity, see Set-GamePermissions).
        # Nothing in the game shells out; this keeps a buggy module from doing so.
        'disable_functions'       = 'exec,passthru,shell_exec,system,proc_open,popen,dl'
        'upload_tmp_dir'          = "`"$(Join-Path $DataRoot 'tmp')`""
        'sys_temp_dir'            = "`"$(Join-Path $DataRoot 'tmp')`""
        'session.save_path'       = "`"$(Join-Path $DataRoot 'sessions')`""
        'session.use_strict_mode' = '1'
        'session.use_only_cookies'= '1'
        'session.cookie_httponly' = '1'
        'session.cookie_secure'   = '1'
        'session.cookie_samesite' = 'Lax'
        'cgi.fix_pathinfo'        = '1'
        'cgi.force_redirect'      = '0'
        'fastcgi.impersonate'     = '1'
        'fastcgi.logging'         = '0'
        'realpath_cache_size'     = '4096K'
        'realpath_cache_ttl'      = '600'
        'opcache.enable'          = '1'
        'opcache.enable_cli'      = '0'
        'opcache.memory_consumption' = '128'
        'opcache.interned_strings_buffer' = '16'
        'opcache.max_accelerated_files'   = '20000'
        'opcache.validate_timestamps'     = '1'
        'opcache.revalidate_freq'         = '2'
        # Compiled code also kept on disk, so a restart starts warm.
        'opcache.file_cache'              = "`"$(Join-Path $DataRoot 'opcache')`""
        # Real visitor IP behind Cloudflare Tunnel (see cloudflare-real-ip.php).
        'auto_prepend_file'       = "`"$(Join-Path $DataRoot 'cloudflare-real-ip.php')`""
    }

    $lines = [Collections.Generic.List[string]](Get-Content $template)
    # Comment out any active line for a key we set, so ours (at the end) wins clearly.
    foreach ($key in $settings.Keys) {
        $pattern = '^\s*' + [regex]::Escape($key) + '\s*='
        for ($i = 0; $i -lt $lines.Count; $i++) {
            if ($lines[$i] -match $pattern) { $lines[$i] = ';' + $lines[$i] }
        }
    }

    $lines.Add('')
    $lines.Add('; ---------------------------------------------------------------')
    $lines.Add('; Legend of the Green Dragon settings (written by Setup-LoGD.ps1)')
    $lines.Add('; ---------------------------------------------------------------')
    $lines.Add('[PHP]')
    foreach ($key in $settings.Keys) { $lines.Add("$key = $($settings[$key])") }

    # Extensions: required ones must exist, recommended ones are added when present.
    $required    = 'mysqli', 'pdo_mysql', 'mbstring', 'openssl'
    $recommended = 'gd', 'zip', 'curl', 'fileinfo', 'intl', 'sodium'
    foreach ($e in $required) {
        if (-not (Test-Path (Join-Path $ext "php_$e.dll"))) { throw "Required PHP extension php_$e.dll is missing in $ext" }
        $lines.Add("extension=$e")
    }
    foreach ($e in $recommended) {
        if (Test-Path (Join-Path $ext "php_$e.dll")) { $lines.Add("extension=$e") }
    }
    # PHP 8.4 ships OPcache as a DLL; from 8.5 it is built in.
    if (Test-Path (Join-Path $ext 'php_opcache.dll')) { $lines.Add('zend_extension=opcache') }

    Set-Content -Path $PhpIni -Value $lines -Encoding ASCII

    # PHP code without double quotes: Windows PowerShell 5.1 strips them from native arguments.
    $code = 'foreach ([''mysqli'', ''pdo_mysql'', ''mbstring''] as $e) { if (!extension_loaded($e)) { echo ''missing:'' . $e . '' ''; } }'
    $check = & $PhpCli -c $PhpIni -d 'auto_prepend_file=' -r $code 2>&1
    if ("$check" -match 'missing:') { throw "PHP extensions did not load: $check" }
    Write-Ok "php.ini written ($PhpIni)"
}

function Get-MariaDbService {
    Get-CimInstance Win32_Service | Where-Object { $_.Name -match '^(MariaDB|MySQL)' -or $_.PathName -match 'mysqld|mariadbd' } | Select-Object -First 1
}

function Install-MariaDb {
    Write-Step "Setting up MariaDB $MariaDbBranch"
    $secrets = Read-Secrets
    $svc = Get-MariaDbService
    $rootPw = $null

    if (-not $svc) {
        if ($MariaDbMsi) {
            $msi = (Resolve-Path $MariaDbMsi).Path
        } else {
            $api = Invoke-RestMethod -Uri "https://downloads.mariadb.org/rest-api/mariadb/$MariaDbBranch/latest/" -UseBasicParsing
            $release = $api.releases.PSObject.Properties | Select-Object -First 1
            $file = $release.Value.files | Where-Object { $_.os -eq 'Windows' -and $_.cpu -eq 'x86_64' -and $_.package_type -match 'MSI' } | Select-Object -First 1
            if (-not $file) { throw "No Windows MSI listed for MariaDB $MariaDbBranch. Download it yourself and use -MariaDbMsi." }
            Write-Info "Latest $MariaDbBranch release: $($release.Name)"
            $url = $file.file_download_url -replace '^http://', 'https://'
            $msi = Get-Download -Url $url -FileName $file.file_name -Sha256 $file.checksum.sha256sum
        }
        $rootPw = New-RandomPassword
        Save-Secret 'MARIADB_ROOT_PASSWORD' $rootPw
        Invoke-Msi -Msi $msi -LogName 'mariadb-install.log' -Properties @('SERVICENAME=MariaDB', 'PORT=3306', "PASSWORD=$rootPw", 'UTF8=1')
        $svc = Get-MariaDbService
        if (-not $svc) { throw 'MariaDB was installed but its service was not found.' }
        Write-Ok "MariaDB installed as service '$($svc.Name)'"
    } else {
        Write-Ok "Found existing database service '$($svc.Name)'"
        if ($MariaDbRootPassword) { $rootPw = ConvertFrom-SecureString2 $MariaDbRootPassword }
        elseif ($secrets.ContainsKey('MARIADB_ROOT_PASSWORD')) { $rootPw = $secrets['MARIADB_ROOT_PASSWORD'] }
        else { $rootPw = ConvertFrom-SecureString2 (Read-Host -AsSecureString "MariaDB root password for '$($svc.Name)'") }
    }

    # Listen on 127.0.0.1 only.
    if ($svc.PathName -match '--defaults-file="?([^"]+?\.ini)') {
        $ini = $Matches[1]
        $content = Get-Content $ini
        if (-not ($content -match '^\s*bind-address\s*=')) {
            $out = [Collections.Generic.List[string]]::new()
            foreach ($l in $content) {
                $out.Add($l)
                if ($l -match '^\s*\[mysqld\]\s*$') { $out.Add('bind-address=127.0.0.1') }
            }
            Set-Content -Path $ini -Value $out -Encoding ASCII
            Restart-Service -Name $svc.Name
            Write-Ok "MariaDB now listens on 127.0.0.1 only ($ini)"
        } else {
            Write-Info "bind-address already set in $ini, left as is"
        }
    } else {
        Write-Warn2 'Could not find my.ini from the service; check that MariaDB only listens on 127.0.0.1.'
    }

    # Find the command-line client next to the server binary.
    if ($svc.PathName -match '^\s*"([^"]+)"') { $serverExe = $Matches[1] }
    else { $serverExe = ($svc.PathName.Trim() -split '\s+')[0] }
    $bin = Split-Path $serverExe
    $client = @('mariadb.exe', 'mysql.exe') | ForEach-Object { Join-Path $bin $_ } | Where-Object { Test-Path $_ } | Select-Object -First 1
    if (-not $client) { throw "MariaDB client not found in $bin" }

    $dbPw = $secrets['LOTGD_DB_PASSWORD']
    if (-not $dbPw) { $dbPw = New-RandomPassword; Save-Secret 'LOTGD_DB_PASSWORD' $dbPw }

    $sql = @"
CREATE DATABASE IF NOT EXISTS ``$DatabaseName`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DatabaseUser'@'127.0.0.1' IDENTIFIED BY '$dbPw';
CREATE USER IF NOT EXISTS '$DatabaseUser'@'localhost' IDENTIFIED BY '$dbPw';
ALTER USER '$DatabaseUser'@'127.0.0.1' IDENTIFIED BY '$dbPw';
ALTER USER '$DatabaseUser'@'localhost' IDENTIFIED BY '$dbPw';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, ALTER, INDEX, LOCK TABLES, CREATE TEMPORARY TABLES, REFERENCES, CREATE VIEW, SHOW VIEW ON ``$DatabaseName``.* TO '$DatabaseUser'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, ALTER, INDEX, LOCK TABLES, CREATE TEMPORARY TABLES, REFERENCES, CREATE VIEW, SHOW VIEW ON ``$DatabaseName``.* TO '$DatabaseUser'@'localhost';
FLUSH PRIVILEGES;
"@
    # Credentials go in a temporary option file, not on the command line.
    $cnf = Join-Path $PrivateDir 'root-client.cnf'
    Set-Content -Path $cnf -Encoding ASCII -Value @('[client]', 'user=root', "password=$rootPw", 'host=127.0.0.1', 'port=3306')
    try {
        $sql | & $client "--defaults-extra-file=$cnf"
        if ($LASTEXITCODE -ne 0) { throw "Creating the database failed (exit $LASTEXITCODE). Is the root password right?" }
    } finally {
        Remove-Item $cnf -Force -ErrorAction SilentlyContinue
    }
    Write-Ok "Database '$DatabaseName' and user '$DatabaseUser' are ready (host 127.0.0.1)"
}

function Copy-Game {
    Write-Step 'Copying game files'
    $src = Join-Path $PackageRoot 'game'
    if (-not (Test-Path (Join-Path $src 'index.php'))) { throw "Game files not found in $src" }

    $exclude = @()
    $installed = Test-Path (Join-Path $SiteRoot 'dbconnect.php')
    if ($installed) {
        # Never bring the installer back on an installed game: the game refuses
        # to run while installer.php exists.
        $exclude = @('dbconnect.php', 'installer.php')
        Write-Info 'Existing installation found; keeping dbconnect.php and not restoring installer.php'
    }
    $rcArgs = @($src, $SiteRoot, '/E', '/NFL', '/NDL', '/NJH', '/NJS', '/NP')
    if ($exclude.Count) { $rcArgs += '/XF'; $rcArgs += $exclude }
    & robocopy.exe @rcArgs | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "Copying the game failed (robocopy exit $LASTEXITCODE)" }

    Write-Ok "Game copied to $SiteRoot"
}

function Install-AppPool {
    Write-Step 'Creating IIS app pool'
    if (-not (Test-Path "IIS:\AppPools\$AppPoolName")) {
        New-WebAppPool -Name $AppPoolName | Out-Null
    }
    $pool = "IIS:\AppPools\$AppPoolName"
    Set-ItemProperty $pool -Name managedRuntimeVersion -Value ''
    Set-ItemProperty $pool -Name processModel.identityType -Value 'ApplicationPoolIdentity'
    Set-ItemProperty $pool -Name processModel.loadUserProfile -Value $false
    # Always warm: never stopped for being idle, recycled at 04:30 rather than every 29 h.
    Set-ItemProperty $pool -Name startMode -Value 'AlwaysRunning'
    Set-ItemProperty $pool -Name processModel.idleTimeout -Value ([TimeSpan]::Zero)
    Set-ItemProperty $pool -Name recycling.periodicRestart.time -Value ([TimeSpan]::Zero)
    Set-ItemProperty $pool -Name recycling.periodicRestart.schedule -Value @{ value = '04:30:00' }
    Write-Ok "App pool '$AppPoolName' (no managed code, own identity)"
}

function Set-GamePermissions {
    param([switch]$Locked)
    Write-Step 'Setting file permissions'
    # Game folder: no inherited access (so ordinary users and other sites can't
    # read it); the app pool and the cron account may read and run it.
    Set-Acl2 $SiteRoot @('/inheritance:r', '/grant:r',
        "${SID_ADMINS}:(OI)(CI)F", "${SID_SYSTEM}:(OI)(CI)F",
        "${PoolAccount}:(OI)(CI)RX", "${SID_NETSVC}:(OI)(CI)RX")
    Set-Acl2 (Join-Path $SiteRoot 'logs') @('/grant:r', "${PoolAccount}:(OI)(CI)M", "${SID_NETSVC}:(OI)(CI)M")

    if ($Locked) {
        # /grant:r above already replaced the app pool's write right with RX.
        Set-Acl2 $SiteRoot @('/remove:g', $SID_CREATOR)
        $db = Join-Path $SiteRoot 'dbconnect.php'
        if (Test-Path $db) {
            Set-Acl2 $db @('/setowner', $SID_ADMINS)
            Set-Acl2 $db @('/reset')
        }
        Write-Ok 'Game code is read-only for the web server'
    } else {
        # The web installer must be able to create dbconnect.php in the site
        # root. Write on the folder itself only (not the files in it), and full
        # rights on files the app pool creates. -LockDown takes this away again.
        Set-Acl2 $SiteRoot @('/grant', "${PoolAccount}:(W)", "${SID_CREATOR}:(OI)(IO)M")
        Write-Warn2 'The web server can create dbconnect.php until you run -LockDown'
    }

    # Data folder: app pool reads the prepend file, writes cache/sessions/tmp/logs.
    Set-Acl2 $DataRoot @('/inheritance:r', '/grant:r',
        "${SID_ADMINS}:(OI)(CI)F", "${SID_SYSTEM}:(OI)(CI)F",
        "${PoolAccount}:RX", "${SID_NETSVC}:RX")
    Set-Acl2 (Join-Path $DataRoot 'cloudflare-real-ip.php') @('/grant:r', "${PoolAccount}:RX", "${SID_NETSVC}:RX")
    foreach ($d in 'cache', 'opcache', 'sessions', 'tmp', 'logs') {
        Set-Acl2 (Join-Path $DataRoot $d) @('/grant:r', "${PoolAccount}:(OI)(CI)M", "${SID_NETSVC}:(OI)(CI)M")
    }
    # Re-assert the private folder after the data root's inheritance change.
    Set-Acl2 $PrivateDir @('/inheritance:r', '/grant:r', "${SID_ADMINS}:(OI)(CI)F", "${SID_SYSTEM}:(OI)(CI)F")
    Write-Ok 'Permissions set'
}

function Install-Site {
    Write-Step 'Configuring the IIS site'
    $psPath = 'MACHINE/WEBROOT/APPHOST'

    # FastCGI application for this PHP build.
    $fcgiFilter = "system.webServer/fastCgi/application[@fullPath='$PhpCgi']"
    if (-not (Get-WebConfiguration -PSPath $psPath -Filter $fcgiFilter)) {
        Add-WebConfiguration -PSPath $psPath -Filter 'system.webServer/fastCgi' -Value @{
            fullPath = $PhpCgi; maxInstances = 0; instanceMaxRequests = 10000
            activityTimeout = 70; requestTimeout = 90; idleTimeout = 86400
        }
        Add-WebConfiguration -PSPath $psPath -Filter "$fcgiFilter/environmentVariables" -Value @{ name = 'PHPRC'; value = $PhpDir }
        Add-WebConfiguration -PSPath $psPath -Filter "$fcgiFilter/environmentVariables" -Value @{ name = 'PHP_FCGI_MAX_REQUESTS'; value = '10000' }
    }
    Write-Ok "FastCGI: $PhpCgi"

    # Site bound to loopback only; cloudflared is the only way in.
    # (Get-Website -Name is unreliable on some IIS versions; test the path.)
    if (-not (Test-Path "IIS:\Sites\$SiteName")) {
        $id = ((Get-Website | Measure-Object -Property Id -Maximum).Maximum) + 1
        if (-not $id -or $id -lt 2) { $id = 2 }
        New-Website -Name $SiteName -Id $id -PhysicalPath $SiteRoot -ApplicationPool $AppPoolName `
            -IPAddress '127.0.0.1' -Port $HttpsPort -Ssl | Out-Null
    } else {
        Set-ItemProperty "IIS:\Sites\$SiteName" -Name physicalPath -Value $SiteRoot
        Set-ItemProperty "IIS:\Sites\$SiteName" -Name applicationPool -Value $AppPoolName
    }
    # Drop any binding other than https on 127.0.0.1:<port>.
    Get-WebBinding -Name $SiteName | Where-Object { $_.protocol -ne 'https' -or $_.bindingInformation -notlike "127.0.0.1:${HttpsPort}:*" } |
        Remove-WebBinding
    if (-not (Get-WebBinding -Name $SiteName -Protocol https)) {
        New-WebBinding -Name $SiteName -Protocol https -IPAddress '127.0.0.1' -Port $HttpsPort
    }
    Write-Ok "Site '$SiteName' on https://127.0.0.1:$HttpsPort (not reachable from the network)"

    # Certificate for the cloudflared -> IIS hop (never leaves this machine).
    $cert = Get-ChildItem Cert:\LocalMachine\My | Where-Object { $_.FriendlyName -eq $CertName -and $_.NotAfter -gt (Get-Date).AddDays(30) } | Select-Object -First 1
    if (-not $cert) {
        $cert = New-SelfSignedCertificate -DnsName $HostName, 'localhost' -CertStoreLocation 'Cert:\LocalMachine\My' `
            -FriendlyName $CertName -NotAfter (Get-Date).AddYears(10) -KeyAlgorithm RSA -KeyLength 2048 -KeyExportPolicy NonExportable
    }
    $sslPath = "IIS:\SslBindings\127.0.0.1!$HttpsPort"
    if (Test-Path $sslPath) {
        if ((Get-Item $sslPath).Thumbprint -ne $cert.Thumbprint) { Remove-Item $sslPath -Force }
    }
    if (-not (Test-Path $sslPath)) {
        (Get-WebBinding -Name $SiteName -Protocol https).AddSslCertificate($cert.Thumbprint, 'My')
    }
    Write-Ok "Certificate $($cert.Thumbprint) bound"

    # PHP handler for this site only.
    # The handlers section prepends site-level entries, so *.php is matched
    # before the inherited StaticFile catch-all.
    if (-not (Get-WebConfiguration -PSPath $psPath -Location $SiteName -Filter "system.webServer/handlers/add[@name='PHP_via_FastCGI']")) {
        Add-WebConfigurationProperty -PSPath $psPath -Location $SiteName -Filter 'system.webServer/handlers' -Name '.' -Value @{
            name = 'PHP_via_FastCGI'; path = '*.php'; verb = 'GET,HEAD,POST'; modules = 'FastCgiModule'
            scriptProcessor = $PhpCgi; resourceType = 'File'; requireAccess = 'Script'
        }
    }
    # Anonymous requests run as the app pool identity, not IUSR.
    Set-WebConfigurationProperty -PSPath $psPath -Location $SiteName -Filter 'system.webServer/security/authentication/anonymousAuthentication' -Name userName -Value ''

    if ((Get-WebAppPoolState -Name $AppPoolName).Value -ne 'Started') { Start-WebAppPool -Name $AppPoolName }
    if ((Get-WebsiteState -Name $SiteName).Value -ne 'Started') { Start-Website -Name $SiteName }
    Write-Ok 'Site started'
}

function Install-CronTask {
    param([switch]$Enable)
    Write-Step 'Scheduling cron.php'
    $action = New-ScheduledTaskAction -Execute $PhpCli -Argument "-c `"$PhpIni`" `"$(Join-Path $SiteRoot 'cron.php')`" 31" -WorkingDirectory $SiteRoot
    $trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).Date.AddMinutes(7) -RepetitionInterval (New-TimeSpan -Minutes 5)
    # Resolve NETWORK SERVICE by SID: its name is localized on non-English Windows.
    $netSvc = (New-Object Security.Principal.SecurityIdentifier 'S-1-5-20').Translate([Security.Principal.NTAccount]).Value
    $principal = New-ScheduledTaskPrincipal -UserId $netSvc -LogonType ServiceAccount
    $settings = New-ScheduledTaskSettingsSet -ExecutionTimeLimit (New-TimeSpan -Minutes 30) -MultipleInstances IgnoreNew -StartWhenAvailable
    Register-ScheduledTask -TaskName $CronTaskName -Action $action -Trigger $trigger -Principal $principal -Settings $settings -Force | Out-Null
    if ($Enable) {
        Enable-ScheduledTask -TaskName $CronTaskName | Out-Null
        Write-Ok "'$CronTaskName' runs every hour"
    } else {
        Disable-ScheduledTask -TaskName $CronTaskName | Out-Null
        Write-Info "'$CronTaskName' created, but stays off until -LockDown"
    }
}

function Install-Cloudflared {
    Write-Step 'Cloudflare Tunnel'
    if (Get-Service -Name 'cloudflared' -ErrorAction SilentlyContinue) {
        Write-Ok 'cloudflared service is already installed'
        return
    }
    if (-not $TunnelToken) {
        Write-Info 'No -TunnelToken given; the game is not published yet.'
        return
    }
    $exe = @("$env:ProgramFiles\cloudflared\cloudflared.exe", "${env:ProgramFiles(x86)}\cloudflared\cloudflared.exe") | Where-Object { Test-Path $_ } | Select-Object -First 1
    if (-not $exe) {
        $msi = Get-Download -Url 'https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-windows-amd64.msi' -FileName 'cloudflared-windows-amd64.msi'
        Invoke-Msi -Msi $msi -LogName 'cloudflared-install.log'
        $exe = @("$env:ProgramFiles\cloudflared\cloudflared.exe", "${env:ProgramFiles(x86)}\cloudflared\cloudflared.exe") | Where-Object { Test-Path $_ } | Select-Object -First 1
        if (-not $exe) { throw 'cloudflared.exe not found after install' }
    }
    Invoke-Native -FilePath $exe -Arguments @('service', 'install', $TunnelToken)
    Write-Ok 'cloudflared installed as a Windows service'
}

function Test-Local {
    Write-Step 'Checking the site locally'
    $curl = Join-Path $env:SystemRoot 'System32\curl.exe'
    if (-not (Test-Path $curl)) { Write-Warn2 'curl.exe not found; skipping the local check.'; return }
    $base = "https://127.0.0.1:$HttpsPort"
    $tests = @(
        @{ Path = '/';                    Want = @('200', '302', '303') },
        @{ Path = '/cron.php';            Want = @('403') },
        @{ Path = '/vendor/autoload.php'; Want = @('403') },
        @{ Path = '/lib/';                Want = @('403', '404') },
        @{ Path = '/README.md';           Want = @('403', '404') },
        @{ Path = '/composer.lock';       Want = @('403', '404') }
    )
    foreach ($t in $tests) {
        # -k: the loopback certificate is self-signed.
        $code = & $curl -k -s -o NUL -w '%{http_code}' ($base + $t.Path)
        if ($t.Want -contains "$code") { Write-Ok ("{0,-22} {1}" -f $t.Path, $code) }
        else { Write-Warn2 ("{0,-22} {1}  (expected {2})" -f $t.Path, $code, ($t.Want -join '/')) }
    }
}

function Invoke-LockDown {
    Write-Step 'Locking down after installation'
    if (-not (Test-Path (Join-Path $SiteRoot 'dbconnect.php'))) {
        throw "dbconnect.php is not in $SiteRoot yet. Finish the web installer first."
    }
    $installer = Join-Path $SiteRoot 'installer.php'
    if (Test-Path $installer) {
        Move-Item $installer (Join-Path $PrivateDir 'installer.php') -Force
        Write-Ok 'installer.php moved out of the web root'
    }
    Import-Module WebAdministration
    Set-GamePermissions -Locked
    Install-CronTask -Enable
    Install-Cloudflared
    Test-Local
}

# ---------------------------------------------------------------------------
# Main
# ---------------------------------------------------------------------------

if ($LockDown) {
    Invoke-LockDown
    Write-Host ''
    Write-Host 'Done. The game is installed and locked down.' -ForegroundColor Green
    if (Get-Service -Name 'cloudflared' -ErrorAction SilentlyContinue) {
        Write-Host "The game is published at https://$HostName"
        Write-Host "Check from another machine that https://$HostName/cron.php answers 403."
    } else {
        Write-Host 'Publish it with:  .\Setup-LoGD.ps1 -LockDown -TunnelToken <token>'
    }
    return
}

Initialize-Folders
Install-IisFeatures
Install-UrlRewrite
Install-VcRedist
Install-Php
if (-not $SkipMariaDb) { Install-MariaDb } else { Write-Step 'Skipping MariaDB (-SkipMariaDb)' }
Copy-Game
Install-AppPool
# A finished install (dbconnect.php written, installer.php gone) stays locked down on re-runs.
$isInstalled = (Test-Path (Join-Path $SiteRoot 'dbconnect.php')) -and -not (Test-Path (Join-Path $SiteRoot 'installer.php'))
Set-GamePermissions -Locked:$isInstalled
Install-Site
Install-CronTask -Enable:$isInstalled
# The tunnel is only installed on an already locked-down game (see -LockDown).
if ($isInstalled) { Install-Cloudflared }
Test-Local

$secrets = Read-Secrets
Write-Host ''
Write-Host '============================================================' -ForegroundColor Green
Write-Host ' Setup finished. Now run the web installer:' -ForegroundColor Green
Write-Host '============================================================' -ForegroundColor Green
Write-Host "  URL:             https://127.0.0.1:$HttpsPort/installer.php   (in a browser ON THIS SERVER;"
Write-Host '                   accept the certificate warning, it is the self-signed loopback certificate)'
Write-Host '  Database host:   127.0.0.1      (not "localhost")'
Write-Host "  Database name:   $DatabaseName"
Write-Host "  Database user:   $DatabaseUser"
if ($secrets.ContainsKey('LOTGD_DB_PASSWORD')) {
    Write-Host '  Database pass:   see LOTGD_DB_PASSWORD in the secrets file'
}
Write-Host "  Cache directory: $(Join-Path $DataRoot 'cache')"
Write-Host "  Secrets file:    $SecretsFile"
Write-Host ''
Write-Host 'When the installer is done, run:  .\Setup-LoGD.ps1 -LockDown -TunnelToken <token>'
