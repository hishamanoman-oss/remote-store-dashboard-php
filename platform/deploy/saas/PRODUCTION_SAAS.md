# Multi-Tenant SaaS Production Deployment Profile

## Overview
This profile configures Remote Business Dashboard (RBD) v2.0 in multi-tenant cloud SaaS mode (`PLATFORM_DEPLOYMENT_MODE=saas`).

## Required Environment Controls
1. **Application Key & TLS:** Generate `APP_KEY` via `php artisan key:generate --force`, set `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, and terminate TLS 1.3 at Nginx/Caddy/ALB in front of PHP-FPM & Reverb.
2. **Subscription & Quota Enforcement:** Commercial plans (`starter`, `business`, `enterprise`) enforce `max_users`, `max_branches`, `max_warehouses`, `max_data_sources`, feature gates (`remote_commands`, `scheduled_reports`), and suspension isolation via `PlanEntitlementService` and `EnsureSubscriptionActive`.
3. **Background Processes (Supervisor / systemd):**
   - `php artisan queue:work --sleep=3 --tries=3 --max-time=3600`
   - `php artisan schedule:work`
   - `php artisan reverb:start --host=127.0.0.1 --port=8080`
4. **Database Isolation & Backups:** Use dedicated MariaDB 11.4 credentials (`rbd_app`) and schedule encrypted automated backups per `docs/deployment/BACKUP_RESTORE.md`.
