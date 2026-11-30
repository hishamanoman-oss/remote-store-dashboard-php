# Self-Hosted On-Premise Deployment Profile

## Overview
This profile configures RBD v2.0 for dedicated enterprise single-tenant or on-premise Windows/Linux deployments (`PLATFORM_DEPLOYMENT_MODE=self_hosted`) using offline **Ed25519** license verification.

## Installation & Licensing Workflow
1. Provision MariaDB 11.4+ and PHP 8.4+ runtime (or use `platform/scripts/self-hosted-install.ps1` on Windows Server).
2. Configure `.env` from `.env.self-hosted.example` and embed only `PLATFORM_LICENSE_PUBLIC_KEY` (never deploy vendor `PLATFORM_LICENSE_PRIVATE_KEY` to customer servers).
3. Verify the customer license offline:
   ```bash
   php artisan platform:license:verify --key-id=LIC-XXXX
   ```
4. Build frontend assets (`npm ci && npm run build`) and deploy the `.NET 10` Windows Service Sync Agent alongside local POS databases.
