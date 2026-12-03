# Self-Hosted On-Premise Deployment Profile

## Overview
This profile configures RBD v2.1 for dedicated single-tenant or on-premise Windows/Linux deployments (`PLATFORM_DEPLOYMENT_MODE=self_hosted`) using offline **Ed25519** cryptographic license enforcement (`EnsureValidSelfHostedLicense`).

## Installation & Licensing Workflow
1. Provision MariaDB 11.4+ (default port `3306`) and PHP 8.4+ on `PATH`, then run the portable installer from an elevated PowerShell prompt:
   ```powershell
   .\platform\scripts\self-hosted-install.ps1 -TenantName "Acme Footwear" -AdminEmail "admin@acme.local"
   ```
   (The installer automatically copies `.env.self-hosted.example`, generates `APP_KEY`, runs migrations, seeds RBAC roles/plans via `platform:bootstrap`, and prompts interactively if credentials were omitted.)
2. Populate `DB_PASSWORD`, SMTP (`MAIL_*`) settings, and **only** the vendor `PLATFORM_LICENSE_PUBLIC_KEY` in `.env` (never deploy `PLATFORM_LICENSE_PRIVATE_KEY` to customer servers).
3. Activate the customer license in the web UI at `/platform/tenants` (Instance & License Manager) by importing the signed `.json` bundle — all operational routes are gated by `EnsureValidSelfHostedLicense` until a valid non-revoked, non-expired Ed25519 license is active. Or verify via CLI:
   ```bash
   php artisan platform:license:verify --key-id=LIC-XXXX
   ```
4. Build frontend assets (`npm ci && npm run build`) and install the `.NET 10` single-file Sync Agent Windows Service alongside local POS databases.
