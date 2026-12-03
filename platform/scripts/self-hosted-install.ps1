<#
.SYNOPSIS
    Portable Self-Hosted installer & bootstrap script for Remote Business Dashboard (RBD).
#>
[CmdletBinding()]
param(
    [string]$PlatformDir = (Resolve-Path (Join-Path $PSScriptRoot "..")).Path,
    [string]$PhpPath = "",
    [string]$DbHost = "127.0.0.1",
    [int]$DbPort = 3306,
    [string]$TenantName = "",
    [string]$TenantSlug = "",
    [string]$Currency = "YER",
    [string]$AdminName = "Platform Administrator",
    [string]$AdminEmail = "",
    [string]$AdminPassword = "",
    [switch]$NonInteractive,
    [switch]$SeedDemo,
    [string]$VerifyLicenseKeyId = ""
)

$ErrorActionPreference = "Stop"

function Resolve-PhpBinary([string]$ExplicitPath) {
    if (-not [string]::IsNullOrWhiteSpace($ExplicitPath)) {
        if (-not (Test-Path $ExplicitPath)) {
            throw "PHP binary not found at specified path: $ExplicitPath"
        }
        return (Resolve-Path $ExplicitPath).Path
    }

    $cmd = Get-Command php -ErrorAction SilentlyContinue
    if ($cmd) {
        return $cmd.Source
    }

    foreach ($candidate in @("C:\php\php.exe", "C:\Program Files\PHP\php.exe")) {
        if (Test-Path $candidate) {
            return $candidate
        }
    }

    throw "PHP binary not found in PATH. Install PHP 8.4+ and add it to PATH, or pass -PhpPath."
}

$resolvedPhp = Resolve-PhpBinary $PhpPath

$envFile = Join-Path $PlatformDir ".env"
$templateEnv = Join-Path $PlatformDir "deploy\self-hosted\.env.self-hosted.example"

if (-not (Test-Path $envFile)) {
    Copy-Item $templateEnv $envFile
    $envContent = Get-Content $envFile -Raw
    $envContent = $envContent -replace '(?m)^DB_HOST=.*$', "DB_HOST=$DbHost"
    $envContent = $envContent -replace '(?m)^DB_PORT=.*$', "DB_PORT=$DbPort"
    Set-Content -Path $envFile -Value $envContent -Encoding UTF8 -NoNewline
    Write-Host "Created $envFile from self-hosted template. Populate DB_PASSWORD and PLATFORM_LICENSE_PUBLIC_KEY before running production traffic."
}

if (-not $SeedDemo -and -not $NonInteractive) {
    if ([string]::IsNullOrWhiteSpace($TenantName)) {
        $TenantName = Read-Host "Initial Tenant / Organization Name (leave blank to skip tenant bootstrap)"
    }
    if (-not [string]::IsNullOrWhiteSpace($TenantName) -and [string]::IsNullOrWhiteSpace($AdminEmail)) {
        $AdminEmail = Read-Host "Initial Platform Admin Email"
    }
    if (-not [string]::IsNullOrWhiteSpace($AdminEmail) -and [string]::IsNullOrWhiteSpace($AdminPassword)) {
        $secPwd = Read-Host "Initial Platform Admin Password" -AsSecureString
        $bstr = [System.Runtime.InteropServices.Marshal]::SecureStringToBSTR($secPwd)
        try {
            $AdminPassword = [System.Runtime.InteropServices.Marshal]::PtrToStringAuto($bstr)
        }
        finally {
            [System.Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)
        }
    }
}

Push-Location $PlatformDir
try {
    & $resolvedPhp -r "echo 'PHP_VERSION=' . PHP_VERSION . PHP_EOL;"

    $currentEnv = Get-Content $envFile -Raw
    if ($currentEnv -match '(?m)^APP_KEY=\s*$') {
        & $resolvedPhp artisan key:generate --force --no-ansi
    }

    & $resolvedPhp artisan migrate --force --no-ansi

    if ($SeedDemo) {
        & $resolvedPhp artisan db:seed --class="Database\Seeders\DevelopmentDemoSeeder" --force --no-ansi
    }
    else {
        $bootstrapArgs = @(
            "artisan", "platform:bootstrap", "--no-ansi",
            "--currency=$Currency",
            "--admin-name=$AdminName"
        )
        if (-not [string]::IsNullOrWhiteSpace($TenantName)) { $bootstrapArgs += "--tenant-name=$TenantName" }
        if (-not [string]::IsNullOrWhiteSpace($TenantSlug)) { $bootstrapArgs += "--tenant-slug=$TenantSlug" }
        if (-not [string]::IsNullOrWhiteSpace($AdminEmail)) { $bootstrapArgs += "--admin-email=$AdminEmail" }
        if (-not [string]::IsNullOrWhiteSpace($AdminPassword)) { $bootstrapArgs += "--admin-password=$AdminPassword" }

        & $resolvedPhp @bootstrapArgs
    }

    if ($VerifyLicenseKeyId -ne "") {
        & $resolvedPhp artisan platform:license:verify --key-id="$VerifyLicenseKeyId" --no-ansi
    }

    & $resolvedPhp artisan optimize:clear --no-ansi
    Write-Host "SELF_HOSTED_INSTALL_READY host=$DbHost port=$DbPort php=$resolvedPhp"
}
finally {
    Pop-Location
}
