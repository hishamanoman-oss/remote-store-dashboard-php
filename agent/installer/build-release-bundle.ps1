<#
.SYNOPSIS
    Builds a self-contained single-file win-x64 customer release bundle of RemoteSyncAgent (.NET 10).
#>
[CmdletBinding()]
param(
    [string]$OutputDir = (Join-Path (Split-Path -Parent (Split-Path -Parent $PSScriptRoot)) "dist\RemoteSyncAgent-win-x64"),
    [string]$Configuration = "Release"
)

$ErrorActionPreference = "Stop"
$agentRoot = Split-Path -Parent $PSScriptRoot
$projPath = Join-Path $agentRoot "src\RemoteSyncAgent\RemoteSyncAgent.csproj"

if (-not (Test-Path $projPath)) {
    throw "RemoteSyncAgent.csproj not found at $projPath"
}

if (Test-Path $OutputDir) {
    Remove-Item -Path $OutputDir -Recurse -Force
}
New-Item -ItemType Directory -Force -Path $OutputDir | Out-Null

Write-Host "Building self-contained single-file RemoteSyncAgent (win-x64) into $OutputDir ..."
dotnet publish $projPath `
    -c $Configuration `
    -r win-x64 `
    --self-contained true `
    -p:PublishSingleFile=true `
    -p:IncludeNativeLibrariesForSelfExtract=true `
    -p:EnableCompressionInSingleFile=true `
    -o $OutputDir

if ($LASTEXITCODE -ne 0) {
    throw "dotnet publish failed with exit code $LASTEXITCODE"
}

Copy-Item -Path (Join-Path $PSScriptRoot "install-service.ps1") -Destination (Join-Path $OutputDir "install-service.ps1") -Force

$readmeText = @"
Remote Business Dashboard — Local Sync Agent (Self-Contained Win-x64)
=====================================================================

No .NET SDK or runtime installation is required on the customer store PC.

1. Install as Windows Service (Run PowerShell as Administrator):
   .\install-service.ps1 -PrebuiltDir .

2. Enroll with one-time code from RBD Integration Center (/integrations):
   "C:\ProgramData\RemoteBusinessPlatform\SyncAgentApp\RemoteSyncAgent.exe" enroll ^
     --api-url "https://YOUR-PLATFORM-DOMAIN" ^
     --code "ENROLL-CODE" ^
     --mysql "Server=127.0.0.1;Port=3306;Database=POS_DB;Uid=pos_reader;Pwd=PASSWORD;" ^
     --data-dir "C:\ProgramData\RemoteBusinessPlatform\SyncAgentData" ^
     --dpapi-scope LocalMachine

3. Start Service:
   Start-Service RemoteBusinessSyncAgent
"@

Set-Content -Path (Join-Path $OutputDir "README-INSTALL.txt") -Value $readmeText -Encoding UTF8
Write-Host "AGENT_RELEASE_BUNDLE_READY dir=$OutputDir"
