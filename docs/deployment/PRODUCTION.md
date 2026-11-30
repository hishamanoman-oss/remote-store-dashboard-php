# Production Deployment Guide (RBD v2.0)

## 1. Architecture & Process Topology
Remote Business Dashboard v2.0 separates concerns cleanly across:
- **Web Application (`platform/`):** Laravel 13 + Livewire 4 + Tailwind CSS v4 (Vite build) served via PHP 8.4+ FPM behind Nginx/Caddy/IIS reverse proxy.
- **Realtime WebSockets (`Reverb`):** `php artisan reverb:start` listening behind TLS WebSocket proxy (`wss://`).
- **Async Workers:** `php artisan queue:work` + `php artisan schedule:work` for queued sync batches, scheduled report generation, and alert evaluation.
- **Relational Store:** MariaDB 11.4+ (`InnoDB`, `utf8mb4_unicode_ci`), strict tenant-scoped access via `BelongsToTenant`.
- **On-Premise Edge Sync (`agent/`):** `.NET 10` Windows Worker Service (`RemoteSyncAgent`) running near customer POS databases.

## 2. Deployment Modes
- **Multi-Tenant SaaS (`PLATFORM_DEPLOYMENT_MODE=saas`):** Use `platform/deploy/saas/.env.saas.example` and `platform/deploy/saas/PRODUCTION_SAAS.md`. Enforce commercial plans (`starter`, `business`, `enterprise`) via `PlanEntitlementService` and `EnsureSubscriptionActive`.
- **Self-Hosted On-Premise (`PLATFORM_DEPLOYMENT_MODE=self_hosted`):** Use `platform/deploy/self-hosted/.env.self-hosted.example`, `platform/scripts/self-hosted-install.ps1`, and Ed25519 signed licenses verified offline via `php artisan platform:license:verify --key-id=<ID>`.

## 3. Pre-Flight Checklist
1. `composer install --no-dev --optimize-autoloader`
2. `npm ci && npm run build`
3. `php artisan migrate --force`
4. `php artisan config:cache && php artisan route:cache && php artisan view:cache`
5. Verify `/api/v1/health` returns `200 OK`.
6. Verify `SecurityHeadersMiddleware` returns `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, and CSP headers cleanly without console errors.
