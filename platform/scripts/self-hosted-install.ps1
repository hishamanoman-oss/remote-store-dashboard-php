<#
.SYNOPSIS
    Automated Windows Server / Self-Hosted installer check & initialization script for RBD v2.0.
#>
[CmdletBinding()]
param(
    [string]$PlatformDir = (Resolve-Path (Join-Path $PSScriptRoot "..")).Path,
    [string]$PhpPath = "C:\rbd-runtime\php\php.exe",
    [string]$DbHost = "127.0.0.1",
    [int]$DbPort = 3307,
    [switch]$SeedDemo,
    [string]$VerifyLicenseKeyId = ""
)

$ErrorActionPreference = "Stop"

if (-not (Test-Path $PhpPath)) {
    throw "PHP binary not found at $PhpPath"
}

$envFile = Join-Path $PlatformDir ".env"
$templateEnv = Join-Path $PlatformDir "deploy\self-hosted\.env.self-hosted.example"

if (-not (Test-Path $envFile)) {
    Copy-Item $templateEnv $envFile
    Write-Host "Created $envFile from self-hosted template. Populate DB_PASSWORD and PLATFORM_LICENSE_PUBLIC_KEY before running production traffic."
}

Push-Location $PlatformDir
try {
    & $PhpPath -r "echo 'PHP_VERSION=' . PHP_VERSION . PHP_EOL;"
    & $PhpPath artisan migrate --force --no-ansi
    if ($SeedDemo) {
        & $PhpPath artisan db:seed --class="Database\Seeders\DevelopmentDemoSeeder" --force --no-ansi
    }

    if ($VerifyLicenseKeyId -ne "") {
        & $PhpPath artisan platform:license:verify --key-id="$VerifyLicenseKeyId" --no-ansi
    }

    & $PhpPath artisan optimize:clear --no-ansi
    Write-Host "SELF_HOSTED_INSTALL_READY host=$DbHost port=$DbPort"
}
finally {
    Pop-Location
}
