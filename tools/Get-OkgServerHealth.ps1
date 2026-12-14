<#
.SYNOPSIS
    Collects what is needed to find out why the OKG server stops responding.
    Read-only: it changes nothing. Run in PowerShell as administrator:

        powershell -ExecutionPolicy Bypass -File .\Get-OkgServerHealth.ps1

    Writes okg-health.txt to your Desktop. Attach that file in the chat.
#>

$out = Join-Path ([Environment]::GetFolderPath('Desktop')) 'okg-health.txt'
$since30 = (Get-Date).AddDays(-30)
$since14 = (Get-Date).AddDays(-14)

function Section([string]$Title) {
    "`r`n==================== $Title ====================" | Out-File $out -Append -Encoding utf8
}
function Put($Object) {
    $Object | Out-String -Width 220 | Out-File $out -Append -Encoding utf8
}
function Events([string]$Log, [hashtable]$Filter, [int]$Max = 60) {
    try {
        $f = @{ LogName = $Log } + $Filter
        Get-WinEvent -FilterHashtable $f -MaxEvents $Max -ErrorAction Stop |
            Select-Object TimeCreated, Id, LevelDisplayName, ProviderName,
                @{ n = 'Message'; e = { ($_.Message -split "`r?`n")[0] } }
    } catch {
        "(none, or not readable: $($_.Exception.Message))"
    }
}

"OKG server health, $(Get-Date -Format 'yyyy-MM-dd HH:mm:ss') on $env:COMPUTERNAME" | Out-File $out -Encoding utf8

Section 'Windows and uptime'
$os = Get-CimInstance Win32_OperatingSystem
Put ([pscustomobject]@{
    Windows       = $os.Caption
    Build         = $os.BuildNumber
    LastBoot      = $os.LastBootUpTime
    UptimeHours   = [math]::Round(((Get-Date) - $os.LastBootUpTime).TotalHours, 1)
    MemoryGB      = [math]::Round($os.TotalVisibleMemorySize / 1MB, 1)
    FreeMemoryGB  = [math]::Round($os.FreePhysicalMemory / 1MB, 2)
    CommitUsedGB  = [math]::Round(($os.TotalVirtualMemorySize - $os.FreeVirtualMemory) / 1MB, 1)
    CommitLimitGB = [math]::Round($os.TotalVirtualMemorySize / 1MB, 1)
})
$cs = Get-CimInstance Win32_ComputerSystem
Put ([pscustomobject]@{ Model = $cs.Model; CPUs = $cs.NumberOfLogicalProcessors; AutoPagefile = $cs.AutomaticManagedPagefile })
Put (Get-CimInstance Win32_PageFileUsage | Select-Object Name, AllocatedBaseSize, CurrentUsage, PeakUsage)

Section 'Boots, shutdowns and crashes (30 days): 41 = lost power/hang reset, 6008 = unexpected shutdown, 1074 = restart by a program or user, 6005/6006 = clean start/stop'
Put (Events 'System' @{ Id = 41, 1074, 6005, 6006, 6008, 1001; StartTime = $since30 } 80 | Sort-Object TimeCreated)

Section 'Windows Update installs (14 days)'
Put (Events 'System' @{ ProviderName = 'Microsoft-Windows-WindowsUpdateClient'; StartTime = $since14 } 60 | Sort-Object TimeCreated)
Put (Get-HotFix | Sort-Object InstalledOn -Descending | Select-Object -First 10 HotFixID, Description, InstalledOn)

Section 'Everything in the System log from 11 Dec 23:30 to 12 Dec 01:00 (when the updater stopped)'
Put (Events 'System' @{ StartTime = [datetime]'2026-12-11 23:30'; EndTime = [datetime]'2026-12-12 01:00' } 200 | Sort-Object TimeCreated)

Section 'Everything in the Application log in the same window'
Put (Events 'Application' @{ StartTime = [datetime]'2026-12-11 23:30'; EndTime = [datetime]'2026-12-12 01:00' } 200 | Sort-Object TimeCreated)

Section 'System log errors and warnings around 10 Dec 06:00-09:00 (the Bad gateway reports)'
Put (Events 'System' @{ Level = 1, 2, 3; StartTime = [datetime]'2026-12-10 06:00'; EndTime = [datetime]'2026-12-10 09:00' } 100 | Sort-Object TimeCreated)

Section 'Critical and error events in the System log (14 days), counted by source'
$err = @()
try { $err = Get-WinEvent -FilterHashtable @{ LogName = 'System'; Level = 1, 2; StartTime = $since14 } -MaxEvents 2000 -ErrorAction Stop } catch { }
Put ($err | Group-Object ProviderName, Id | Sort-Object Count -Descending | Select-Object -First 25 Count, Name,
    @{ n = 'Last'; e = { ($_.Group | Sort-Object TimeCreated -Descending | Select-Object -First 1).TimeCreated } },
    @{ n = 'Message'; e = { (($_.Group | Select-Object -First 1).Message -split "`r?`n")[0] } })

Section 'Low memory warnings (Resource-Exhaustion-Detector, 30 days)'
Put (Events 'System' @{ ProviderName = 'Microsoft-Windows-Resource-Exhaustion-Detector'; StartTime = $since30 } 30)

Section 'Disk and file system errors (30 days)'
Put (Events 'System' @{ ProviderName = 'disk', 'Ntfs', 'volmgr', 'storahci', 'stornvme', 'iaStorA', 'Microsoft-Windows-Ntfs'; StartTime = $since30 } 40)

Section 'Disks'
Put (Get-CimInstance Win32_LogicalDisk -Filter 'DriveType=3' | Select-Object DeviceID,
    @{ n = 'SizeGB'; e = { [math]::Round($_.Size / 1GB, 1) } }, @{ n = 'FreeGB'; e = { [math]::Round($_.FreeSpace / 1GB, 1) } })
try { Put (Get-PhysicalDisk | Select-Object FriendlyName, MediaType, HealthStatus, OperationalStatus) } catch { }

Section 'Biggest processes by memory'
Put (Get-Process | Sort-Object PrivateMemorySize64 -Descending | Select-Object -First 20 Name, Id,
    @{ n = 'PrivateMB'; e = { [math]::Round($_.PrivateMemorySize64 / 1MB) } },
    @{ n = 'WorkingSetMB'; e = { [math]::Round($_.WorkingSet64 / 1MB) } }, Handles, StartTime)

Section 'Process counts (many php-cgi or powershell processes would point at the game or the updater)'
Put (Get-Process | Group-Object Name | Sort-Object Count -Descending | Select-Object -First 15 Count, Name)
Put (Get-CimInstance Win32_Process -Filter "Name='powershell.exe'" | Select-Object ProcessId, CreationDate,
    @{ n = 'Command'; e = { if ($_.CommandLine) { $_.CommandLine.Substring(0, [math]::Min(160, $_.CommandLine.Length)) } } })

Section 'CPU now (3 samples)'
try { Put ((Get-Counter '\Processor(_Total)\% Processor Time' -SampleInterval 1 -MaxSamples 3).CounterSamples | Select-Object Timestamp, CookedValue) } catch { }

Section 'Scheduled tasks: OKG Updater and the game maintenance task'
Get-ScheduledTask | Where-Object { $_.TaskName -match 'OKG|LoGD|LOTGD|cron' } | ForEach-Object {
    $i = $_ | Get-ScheduledTaskInfo
    Put ([pscustomobject]@{
        Task = $_.TaskName; State = $_.State; LastRun = $i.LastRunTime; LastResult = ('0x{0:X}' -f $i.LastTaskResult)
        NextRun = $i.NextRunTime; Missed = $i.NumberOfMissedRuns
        Triggers = (($_.Triggers | ForEach-Object { $_.CimClass.CimClassName -replace 'MSFT_Task', '' }) -join ', ')
    })
}
Section 'Task Scheduler errors (14 days)'
Put (Events 'Microsoft-Windows-TaskScheduler/Operational' @{ Level = 1, 2, 3; StartTime = $since14 } 40)

Section 'Remote Desktop'
Put (Get-Service TermService, UmRdpService, SessionEnv -ErrorAction SilentlyContinue | Select-Object Name, Status, StartType)
Put (Events 'Microsoft-Windows-TerminalServices-RemoteConnectionManager/Operational' @{ Level = 1, 2, 3; StartTime = $since14 } 30)
Put (Events 'System' @{ ProviderName = 'TermService', 'Microsoft-Windows-TerminalServices-RemoteConnectionManager', 'TermDD'; StartTime = $since14 } 30)

Section 'IIS app pools'
try {
    Import-Module WebAdministration -ErrorAction Stop
    Get-ChildItem IIS:\AppPools | ForEach-Object {
        Put ([pscustomobject]@{
            Pool = $_.Name; State = $_.State; StartMode = $_.startMode
            IdleTimeout = $_.processModel.idleTimeout; RecycleAt = (($_.recycling.periodicRestart.schedule.Collection | ForEach-Object { $_.value }) -join ' ')
            PrivateMemoryLimitKB = $_.recycling.periodicRestart.privateMemory
        })
    }
} catch { Put "IIS: $($_.Exception.Message)" }
Put (Events 'System' @{ ProviderName = 'Microsoft-Windows-WAS'; StartTime = $since14 } 30)

Section 'FastCGI (PHP) settings'
try {
    Put (Get-WebConfiguration -PSPath 'IIS:\' -Filter 'system.webServer/fastCgi/application' |
        Select-Object fullPath, maxInstances, instanceMaxRequests, activityTimeout, requestTimeout, idleTimeout)
} catch { }

Section 'Services that should be running'
Put (Get-Service | Where-Object { $_.Name -match 'MariaDB|MySQL|cloudflared|W3SVC|WAS' } | Select-Object Name, Status, StartType)

Section 'OKG Updater log (last 60 lines)'
foreach ($p in 'C:\inetpub\okg\data\private\updater.log', 'C:\inetpub\okg\data\update\updater.log') {
    if (Test-Path $p) { "--- $p" | Out-File $out -Append -Encoding utf8; Get-Content $p -Tail 60 | Out-File $out -Append -Encoding utf8 }
}
Get-ChildItem 'C:\inetpub\okg\data\private', 'C:\inetpub\okg\data\update' -Filter '*.log' -ErrorAction SilentlyContinue |
    ForEach-Object { "--- found log: $($_.FullName) ($($_.Length) bytes, $($_.LastWriteTime))" | Out-File $out -Append -Encoding utf8 }

Write-Host "Done. Attach this file in the chat: $out" -ForegroundColor Green
