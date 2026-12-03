param(
    [Parameter(Mandatory = $true)]
    [string]$BackupFile,
    [Parameter(Mandatory = $true)]
    [string]$TargetDatabase,
    [string]$DbHost = '127.0.0.1',
    [int]$Port = 3306,
    [string]$Username = '',
    [string]$Password = '',
    [Alias('MariaDbBinDir')]
    [string]$BinDir = ''
)

$ErrorActionPreference = 'Stop'

if (-not (Test-Path $BackupFile)) {
    throw "Backup file not found: $BackupFile"
}

$checksumFile = "$BackupFile.sha256"
if (-not (Test-Path $checksumFile)) {
    throw "Checksum file missing: $checksumFile"
}

$expectedHash = ((Get-Content $checksumFile -Raw).Trim() -split '\s+')[0].ToLowerInvariant()
$actualHash = (Get-FileHash -Path $BackupFile -Algorithm SHA256).Hash.ToLowerInvariant()

if ($expectedHash -ne $actualHash) {
    throw "SHA-256 integrity verification FAILED! Expected=$expectedHash Actual=$actualHash"
}

$platformRoot = Split-Path -Parent $PSScriptRoot
$envFile = Join-Path $platformRoot '.env'

function Read-DotEnvValue([string]$Path, [string]$Key, [string]$Fallback = '') {
    if (-not (Test-Path $Path)) { return $Fallback }
    foreach ($line in Get-Content $Path) {
        $trimmed = $line.Trim()
        if ($trimmed -eq '' -or $trimmed.StartsWith('#')) { continue }
        $idx = $trimmed.IndexOf('=')
        if ($idx -lt 0) { continue }
        if ($trimmed.Substring(0, $idx).Trim() -eq $Key) {
            return $trimmed.Substring($idx + 1).Trim().Trim('"').Trim("'")
        }
    }
    return $Fallback
}

function Resolve-ClientBinary([string]$ExplicitBinDir) {
    if (-not [string]::IsNullOrWhiteSpace($ExplicitBinDir)) {
        foreach ($name in @('mariadb.exe', 'mysql.exe', 'mariadb', 'mysql')) {
            $candidate = Join-Path $ExplicitBinDir $name
            if (Test-Path $candidate) { return $candidate }
        }
        throw "mariadb/mysql client not found inside BinDir: $ExplicitBinDir"
    }

    foreach ($cmdName in @('mariadb', 'mysql')) {
        $cmd = Get-Command $cmdName -ErrorAction SilentlyContinue
        if ($cmd) { return $cmd.Source }
    }

    throw 'Neither mariadb nor mysql CLI client was found in PATH. Install MariaDB/MySQL client tools and add them to PATH, or pass -BinDir.'
}

if ([string]::IsNullOrWhiteSpace($Username)) {
    $Username = Read-DotEnvValue $envFile 'DB_USERNAME' 'root'
    if ([string]::IsNullOrEmpty($Password)) {
        $Password = Read-DotEnvValue $envFile 'DB_PASSWORD' ''
    }
}

$clientExe = Resolve-ClientBinary $BinDir

$authArgs = @("--host=$DbHost", "--port=$Port", "--user=$Username")
if (-not [string]::IsNullOrEmpty($Password)) {
    $authArgs += "--password=$Password"
}

$createSql = "CREATE DATABASE IF NOT EXISTS ``$TargetDatabase`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
& $clientExe @authArgs -e $createSql
if ($LASTEXITCODE -ne 0) {
    throw "Failed to prepare target database $TargetDatabase"
}

$escapedPath = $BackupFile.Replace('\', '/')
$restoreArgs = $authArgs + @($TargetDatabase, '-e', "SOURCE $escapedPath;")
& $clientExe @restoreArgs
if ($LASTEXITCODE -ne 0) {
    throw "Restore into $TargetDatabase failed with exit code $LASTEXITCODE"
}

Write-Output "SHA256_VERIFIED=$actualHash"
Write-Output "RESTORED_DATABASE=$TargetDatabase"
