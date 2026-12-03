# Multi-Tenant SaaS Production Deployment Profile

## Overview
This profile configures Remote Business Dashboard (RBD) v2.1 in multi-tenant cloud SaaS mode (`PLATFORM_DEPLOYMENT_MODE=saas`).

## Required Environment & Infrastructure Controls
1. **Application Key, SMTP & TLS:**
   - Generate `APP_KEY` via `php artisan key:generate --force`, set `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, and configure SMTP (`MAIL_*`) for self-service password reset emails.
   - Terminate TLS 1.3 at Nginx/Caddy/ALB in front of PHP-FPM & Reverb using the reference template `platform/deploy/saas/nginx.conf.example`.
2. **Subscription & Quota Enforcement:** Commercial plans (`starter`, `business`, `enterprise`) enforce `max_users`, `max_branches`, `max_warehouses`, `max_data_sources`, feature gates (`remote_commands`, `scheduled_reports`), and suspension isolation via `PlanEntitlementService` and `EnsureSubscriptionActive`.
3. **Bootstrap Roles & Plans (Zero Demo Data):**
   ```bash
   php artisan migrate --force
   php artisan platform:bootstrap --admin-email=admin@example.com --admin-password="STRONG_PASSWORD"
   ```
4. **Background Processes (Supervisor):** Use `platform/deploy/saas/supervisor.conf.example` to supervise:
   - `php artisan queue:work database --sleep=3 --tries=3 --max-time=3600`
   - `php artisan schedule:work`
   - `php artisan reverb:start --host=127.0.0.1 --port=8080`
5. **Database Isolation & Backups:** Use dedicated MariaDB 11.4+ / MySQL 8+ credentials (`rbd_app` on standard port `3306`) and schedule encrypted automated backups per `docs/deployment/BACKUP_RESTORE.md`.
6. **POS Connectivity:** Cloud SaaS customers keep their POS database strictly local behind their firewall and connect via the `.NET 10` Sync Agent (`POST /api/v1/agent/schema` + `POST /api/v1/agent/sync/batches`).
