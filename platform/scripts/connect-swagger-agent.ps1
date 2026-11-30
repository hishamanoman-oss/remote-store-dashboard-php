<#
.SYNOPSIS
    Enrolls and runs a dedicated .NET 10 RemoteSyncAgent instance for Swagger Electronics
    using isolated local DPAPI + SQLite storage (%LOCALAPPDATA%\RemoteSyncAgent\swagger).
#>
[CmdletBinding()]
param(
    [string]$EnrollmentCode = "",
    [string]$ApiUrl = "http://127.0.0.1:8000",
    [string]$DeviceId = "swagger-pos-gateway-01",
    [string]$DeviceName = "Swagger Electronics Storefront Gateway",
    [int]$PollSeconds = 2,
    [switch]$EnrollOnly
)

$ErrorActionPreference = "Stop"

$credFile = Join-Path $env:LOCALAPPDATA "RemoteSyncAgent\swagger\credentials.json"
if (-not (Test-Path $credFile)) {
    throw "Swagger local credentials file not found at: $credFile"
}

$creds = Get-Content -Raw -Encoding UTF8 $credFile | ConvertFrom-Json
$dataDir = Join-Path $env:LOCALAPPDATA "RemoteSyncAgent\swagger\runtime"
New-Item -ItemType Directory -Force -Path $dataDir | Out-Null

if ([string]::IsNullOrWhiteSpace($EnrollmentCode)) {
    $EnrollmentCode = Read-Host "Enter the one-time Enrollment Code generated from /integrations (e.g. RBD-XXXXXX-XXXXXX)"
}

if ([string]::IsNullOrWhiteSpace($EnrollmentCode)) {
    throw "Enrollment code is required."
}

$repoRoot = (Resolve-Path (Join-Path $PSScriptRoot "..\..")).Path
$agentProj = Join-Path $repoRoot "agent\src\RemoteSyncAgent\RemoteSyncAgent.csproj"

$readConn = "Server=$($creds.host);Port=$($creds.port);Database=$($creds.database);User ID=$($creds.reader_user);Password=$($creds.reader_password);SslMode=Disabled;"
$writeConn = "Server=$($creds.host);Port=$($creds.port);Database=$($creds.database);User ID=$($creds.writer_user);Password=$($creds.writer_password);SslMode=Disabled;"

Write-Host "Enrolling Swagger Electronics agent ($DeviceId) with API $ApiUrl ..."
& dotnet run --project $agentProj --no-restore -- enroll `
    --api-url $ApiUrl `
    --code $EnrollmentCode.Trim() `
    --device-id $DeviceId `
    --device-name $DeviceName `
    --mysql-conn $readConn `
    --mysql-write-conn $writeConn `
    --dpapi-scope CurrentUser `
    --data-dir $dataDir

if ($LASTEXITCODE -ne 0) {
    throw "Agent enrollment failed with exit code $LASTEXITCODE."
}

Write-Host "Enrollment & DPAPI encryption complete! State stored at: $dataDir"

if ($EnrollOnly) {
    exit 0
}

Write-Host "Starting live Swagger Electronics Sync Agent (PollInterval=${PollSeconds}s, Ctrl+C to stop)..."
& dotnet run --project $agentProj --no-restore -- run --poll-seconds $PollSeconds --data-dir $dataDir
