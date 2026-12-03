param(
    [string]$ServiceName = "RemoteBusinessSyncAgent",
    [string]$DisplayName = "Remote Business Platform Local Sync Agent",
    [string]$InstallDir = "C:\ProgramData\RemoteBusinessPlatform\SyncAgentApp",
    [string]$DataDir = "C:\ProgramData\RemoteBusinessPlatform\SyncAgentData",
    [string]$PrebuiltDir = ""
)

$ErrorActionPreference = "Stop"
$agentRoot = Split-Path -Parent $PSScriptRoot
$projPath = Join-Path $agentRoot "src\RemoteSyncAgent\RemoteSyncAgent.csproj"

New-Item -ItemType Directory -Force -Path $InstallDir | Out-Null
New-Item -ItemType Directory -Force -Path $DataDir | Out-Null

$exePath = Join-Path $InstallDir "RemoteSyncAgent.exe"

if (-not [string]::IsNullOrWhiteSpace($PrebuiltDir)) {
    if (-not (Test-Path (Join-Path $PrebuiltDir "RemoteSyncAgent.exe"))) {
        throw "Prebuilt agent executable (RemoteSyncAgent.exe) not found in PrebuiltDir: $PrebuiltDir"
    }
    Write-Host "Deploying prebuilt RemoteSyncAgent from $PrebuiltDir to $InstallDir ..."
    Copy-Item -Path (Join-Path $PrebuiltDir "*") -Destination $InstallDir -Recurse -Force
}
elseif (Test-Path (Join-Path $PSScriptRoot "RemoteSyncAgent.exe")) {
    # Bundled release folder mode (exe lives side-by-side with install-service.ps1)
    Write-Host "Deploying bundled RemoteSyncAgent from $PSScriptRoot to $InstallDir ..."
    Copy-Item -Path (Join-Path $PSScriptRoot "*") -Destination $InstallDir -Recurse -Force -Exclude "install-service.ps1"
}
elseif (Test-Path $projPath) {
    Write-Host "Publishing RemoteSyncAgent (.NET 10 Windows) to $InstallDir ..."
    dotnet publish $projPath -c Release -r win-x64 --self-contained true -p:PublishSingleFile=true -p:IncludeNativeLibrariesForSelfExtract=true -o $InstallDir
    if ($LASTEXITCODE -ne 0) {
        throw "dotnet publish failed with exit code $LASTEXITCODE"
    }
}
else {
    throw "No prebuilt RemoteSyncAgent.exe or .NET source project found. Pass -PrebuiltDir pointing to the release bundle."
}

if (-not (Test-Path $exePath)) {
    throw "Expected agent binary missing at $exePath after deployment."
}

$binPathArg = "`"$exePath`" run --data-dir `"$DataDir`" --dpapi-scope LocalMachine"

$existing = Get-Service -Name $ServiceName -ErrorAction SilentlyContinue
if ($existing) {
    Write-Host "Stopping and replacing existing service $ServiceName ..."
    Stop-Service -Name $ServiceName -Force -ErrorAction SilentlyContinue
    sc.exe delete $ServiceName | Out-Null
    Start-Sleep -Seconds 2
}

sc.exe create $ServiceName binPath= $binPathArg start= auto DisplayName= $DisplayName
sc.exe failure $ServiceName reset= 86400 actions= restart/5000/restart/15000/restart/60000
Write-Host "Service $ServiceName installed cleanly at $exePath."
Write-Host "Next: run `"$exePath`" enroll --api-url `"https://YOUR-RBD-URL`" --code `"CODE`" --mysql `"Server=127.0.0.1;Port=3306;Database=POS;Uid=reader;Pwd=PASS;`" --data-dir `"$DataDir`" --dpapi-scope LocalMachine"
Write-Host "Then start service: Start-Service $ServiceName"
