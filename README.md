# Remote Business Dashboard (RBD) v2.0

<p align="center">
  <strong>Multi-Tenant Retail & POS Analytics Platform + Secure .NET 10 Local Sync Agent</strong><br>
  <em>منصة تحليل الأعمال المتعددة المنشآت والربط اللحظي الآمن مع أنظمة نقاط البيع المحلية</em>
</p>

---

## Executive Overview | نظرة عامة تنفيذية

**Remote Business Dashboard (RBD) v2.0** transforms local point-of-sale and ERP databases into a real-time, multi-tenant business intelligence and controlled remote-operations platform without requiring inbound firewall ports on store networks.

- **Web Platform (`platform/`):** Laravel 13.44.1, Livewire 4.4.10, Tailwind CSS v4, Chart.js, Laravel Reverb v1.14.0 WebSockets, MariaDB 11.4.
- **Local Sync Agent (`agent/`):** `.NET 10` (`net10.0-windows`) Windows Worker Service with DPAPI credential encryption, embedded SQLite store-and-forward offline buffer, MySQL incremental/full CDC polling, and Ed25519-verified remote command execution.
- **Zero-Float Financial Integrity:** Exact `DECIMAL(18,4)` + PHP `bcmath` calculations, immutable `inventory_ledger_entries`, and `Profit Guard` partial-cost visibility.
- **Deployment Flexibility:** Multi-Tenant SaaS (`PLATFORM_DEPLOYMENT_MODE=saas` with plan quotas & billing records) or Self-Hosted On-Premise (`PLATFORM_DEPLOYMENT_MODE=self_hosted` with offline **Ed25519** cryptographic licensing).

---

## Visual Showcase | لقطات حية من النظام (v2.0.0)

| Arabic RTL Light Dashboard | English LTR Dark Dashboard |
| :---: | :---: |
| ![Dashboard AR Light](docs/screenshots/v2/dashboard-ar-light.png) | ![Dashboard EN Dark](docs/screenshots/v2/dashboard-en-dark.png) |

| Integration Center | Remote Command Center |
| :---: | :---: |
| ![Integration Center](docs/screenshots/v2/integrations-center.png) | ![Command Center](docs/screenshots/v2/command-center.png) |

| Reports & Targets Center | Notification Bell Dropdown & Sticky Sidebar |
| :---: | :---: |
| ![Reports Center](docs/screenshots/v2/reports-center.png) | ![Notification Bell Open](docs/screenshots/v2/notification-bell-open.png) |

| Mobile Responsive Dashboard (390×844) | Clean v2 Repository Structure |
| :---: | :--- |
| ![Mobile Dashboard](docs/screenshots/v2/mobile-dashboard.png) | `platform/` — Laravel 13 + Livewire 4 + Reverb + Vite<br>`agent/` — `.NET 10` Windows Worker Service + xUnit<br>`docs/` — OpenAPI 3.1, Deployment, Integration & User Guides<br>`.github/` — Automated CI Pipeline<br>`README.md`, `CHANGELOG.md`, `SECURITY.md`, `CONTRIBUTING.md`, `LICENSE` |

---

## Architecture Highlights

```
+-----------------------------+        HTTPS / TLS + Bearer (SHA-256)        +-------------------------------------+
|   Store / Branch LAN        | ---------------------------------------------> |       RBD Cloud / Central Host      |
|                             |   Idempotent Batches + Heartbeat + Command Ack |                                     |
|  [Local POS MySQL/MariaDB]  |                                                |  Laravel 13 Platform + REST API v1  |
|             ^               | <--------------------------------------------- |  - BelongsToTenant Global Scoping   |
|  (mock_pos_reader / Write)  |      Ed25519-Signed Pending Write Commands     |  - PlanEntitlementService & Quotas  |
|             |               |                                                |  - MariaDB 11.4 Immutable Ledger    |
|  [.NET 10 RemoteSyncAgent]  |        Laravel Reverb WebSockets (8080)        |  - Livewire 4 + Chart.js + Exports  |
|  - Windows DPAPI Encryption | <============================================> |  - Real-time Alerts & Schedules     |
|  - SQLite Offline Queue     |                                                +-------------------------------------+
+-----------------------------+
```

---

## Key Modules & Capabilities

1. **Multi-Tenant Isolation & Enterprise RBAC:** Mandatory `BelongsToTenant` global scoping, `user_branch_access` row-level branch filtering, 5 default RBAC roles + platform super-admin plane.
2. **Canonical Commerce & Immutable Inventory Ledger:** Products, categories, variants, customers, orders, refunds, payments, and double-entry `inventory_ledger_entries` reconciled safely under MariaDB row locks.
3. **Real-Time BI Dashboard & Chart.js:** Daily trend comparisons, branch net-sales vs collections, inventory health distribution, KPI attainment vs targets, live Reverb freshness indicators.
4. **Integration Center & `.NET 10` Local Sync Agent:** Single-use enrollment codes, field mapping registry, live CSV imports, heartbeat/cursor monitoring, and idempotent ingestion (`/api/v1/agent/*`).
5. **Controlled Remote Command Center:** Allow-listed write operations (`product.price.update`, `order.status.update`, `inventory.stock.adjust`) with dual-control approvals and Ed25519 signature verification on the edge agent.
6. **Alerts, Exports & Commercial Readiness:** Rule-driven notifications, audited CSV / Excel (`.xlsx`) / PDF exports, scheduled reports, `/onboarding` 4-step wizard, `/billing` quota meters, and offline `Ed25519` Self-Hosted license CLI.

---

## Quick Start (Local Standalone Runtime)

1. Configure `platform/.env` from `platform/.env.example` and start MariaDB 11.4 (e.g. `127.0.0.1:3307`).
2. Install PHP & JS dependencies and build assets:
   ```bash
   cd platform
   composer install
   npm ci && npm run build
   php artisan migrate:fresh --seed
   ```
3. Start Laravel HTTP server and Reverb WebSocket server:
   ```bash
   php artisan reverb:start --host=127.0.0.1 --port=8080
   php artisan serve --host=127.0.0.1 --port=8000
   ```
4. Run full automated verification:
   ```bash
   php artisan test --no-ansi
   npx playwright test --reporter=list
   dotnet test ../agent/RemoteSyncAgent.sln --no-restore
   ```

---

## Documentation Directory

- [OpenAPI 3.1 Specification](docs/api/OPENAPI_SPEC.yaml)
- [Production Deployment Guide](docs/deployment/PRODUCTION.md) & [SaaS](platform/deploy/saas/PRODUCTION_SAAS.md) / [Self-Hosted](platform/deploy/self-hosted/PRODUCTION_SELF_HOSTED.md) Profiles
- [Backup & Restore Drill Guide](docs/deployment/BACKUP_RESTORE.md)
- [.NET 10 Sync Agent Setup Guide](docs/integrations/AGENT_SETUP_GUIDE.md)
- [Connector Developer Guide](docs/integrations/CONNECTOR_DEVELOPER_GUIDE.md)
- [Owner & Admin Guide (AR / EN)](docs/user-guide/OWNER_AND_ADMIN_GUIDE.md)
- [Changelog](CHANGELOG.md) | [Security Policy](SECURITY.md) | [Contributing](CONTRIBUTING.md)

---

## License

Released under the [MIT License](LICENSE).
