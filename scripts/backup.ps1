<#
.SYNOPSIS
    Backs up the QR Scan database and uploads folder with daily/weekly rotation.

.DESCRIPTION
    Windows/PowerShell equivalent of scripts/backup.sh.
    Writes gzipped database dumps and zipped uploads archives to a folder
    outside the web root, keeping 7 daily and 35 weekly backups by default.

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File C:\museum\qr-scan\scripts\backup.ps1
#>

[CmdletBinding()]
param(
    [string]$BackupDir           = (Join-Path $env:USERPROFILE 'Backups\qr-scan'),
    [string]$DbName              = 'digital_museum',
    [string]$DefaultsFile        = (Join-Path $env:USERPROFILE '.my.cnf'),
    [int]   $RetentionDailyDays  = 7,
    [int]   $RetentionWeeklyDays = 35,
    [string]$MysqlBin            = 'C:\xampp\mysql\bin',
    [string]$ProjectRoot         = ''
)

$ErrorActionPreference = 'Stop'

if ([string]::IsNullOrWhiteSpace($ProjectRoot)) {
    if ($PSScriptRoot) {
        $ProjectRoot = Split-Path -Parent $PSScriptRoot
    } else {
        $ProjectRoot = (Get-Location).Path
    }
}

$stamp     = Get-Date -Format 'yyyy-MM-dd_HHmmss'
$dailyDir  = Join-Path $BackupDir 'daily'
$weeklyDir = Join-Path $BackupDir 'weekly'
$logFile   = Join-Path $BackupDir 'backup.log'

New-Item -ItemType Directory -Force -Path $dailyDir, $weeklyDir | Out-Null

function Write-Log {
    param([string]$Message)
    $line = '{0} {1}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $Message
    Add-Content -Path $logFile -Value $line
    Write-Host $line
}

function Assert-Path {
    param([string]$Path, [string]$Name)
    if (-not (Test-Path -LiteralPath $Path)) {
        throw "$Name not found: $Path"
    }
}

function Compress-Gzip {
    param([string]$InFile, [string]$OutFile)
    $in  = [System.IO.File]::OpenRead($InFile)
    $out = [System.IO.File]::Create($OutFile)
    $gz  = New-Object System.IO.Compression.GZipStream($out, [System.IO.Compression.CompressionMode]::Compress)
    try {
        $in.CopyTo($gz)
    } finally {
        $gz.Dispose(); $out.Dispose(); $in.Dispose()
    }
}

$mysqldump = Join-Path $MysqlBin 'mysqldump.exe'
$uploadsDir = Join-Path (Join-Path $ProjectRoot 'public') 'uploads'

Assert-Path $mysqldump  'mysqldump.exe'
Assert-Path $DefaultsFile 'MySQL defaults file'
Assert-Path $uploadsDir 'uploads directory'

Write-Log "Starting backup of database '$DbName' and uploads\"

$dbSql  = Join-Path $dailyDir ".db-$stamp.sql"
$dbErr  = Join-Path $dailyDir ".db-$stamp.err"
$dbGz   = Join-Path $dailyDir "db-$stamp.sql.gz"
$upZip  = Join-Path $dailyDir "uploads-$stamp.zip"

try {
    $dumpArgs = @(
        "--defaults-extra-file=$DefaultsFile",
        '--single-transaction',
        '--no-tablespaces',
        '--routines',
        '--triggers',
        '--default-character-set=utf8mb4',
        $DbName
    )

    $proc = Start-Process -FilePath $mysqldump -ArgumentList $dumpArgs `
        -NoNewWindow -Wait -PassThru `
        -RedirectStandardOutput $dbSql -RedirectStandardError $dbErr

    if ($proc.ExitCode -ne 0) {
        $errText = ''
        if (Test-Path -LiteralPath $dbErr) { $errText = Get-Content -LiteralPath $dbErr -Raw }
        throw "mysqldump failed (exit $($proc.ExitCode)): $errText"
    }

    Compress-Gzip -InFile $dbSql -OutFile $dbGz
    Remove-Item -LiteralPath $dbSql -Force
    Remove-Item -LiteralPath $dbErr -Force -ErrorAction SilentlyContinue
    Write-Log "Database dump: $dbGz"

    Compress-Archive -Path $uploadsDir -DestinationPath $upZip -Force
    Write-Log "Uploads archive: $upZip"

    if ((Get-Date).DayOfWeek -eq [System.DayOfWeek]::Sunday) {
        Copy-Item -LiteralPath $dbGz  -Destination (Join-Path $weeklyDir (Split-Path $dbGz -Leaf))  -Force
        Copy-Item -LiteralPath $upZip -Destination (Join-Path $weeklyDir (Split-Path $upZip -Leaf)) -Force
        Write-Log 'Weekly copy created'
    }

    Get-ChildItem -LiteralPath $dailyDir -File |
        Where-Object { $_.LastWriteTime -lt (Get-Date).AddDays(-$RetentionDailyDays) } |
        Remove-Item -Force

    Get-ChildItem -LiteralPath $weeklyDir -File |
        Where-Object { $_.LastWriteTime -lt (Get-Date).AddDays(-$RetentionWeeklyDays) } |
        Remove-Item -Force

    Write-Log "Backup complete: $BackupDir"
} finally {
    Remove-Item -LiteralPath $dbSql -Force -ErrorAction SilentlyContinue
    Remove-Item -LiteralPath $dbErr -Force -ErrorAction SilentlyContinue
}
