# Changelog

All notable changes to **Remote Business Dashboard (RBD)** are documented in this file.

## [2.0.0-rc1] - 2026-11-30

### Added — Commercial SaaS, Self-Hosted Packaging & Documentation (Phase 10)
- Commercial subscription schema (`subscription_plans`, `subscriptions`, `billing_records`), policies, factories, and `PlanEntitlementService`.
- Runtime subscription suspension isolation (`EnsureSubscriptionActive`) plus quota & feature enforcement across branches, warehouses, team members, data sources, remote commands, and scheduled reports.
- 4-step Tenant Onboarding Wizard (`/onboarding`) and Billing & Usage Workspace (`/billing`), plus Platform Admin plan switching, subscription suspend/reactivate, and Ed25519 license issue/verify UI controls in `/platform/tenants`.
- Artisan CLI commands: `platform:license:issue` and `platform:license:verify` using `CarbonImmutable` expiries and libsodium Ed25519 signatures.
- Deployment profiles (`platform/deploy/saas/`, `platform/deploy/self-hosted/`), `platform/scripts/self-hosted-install.ps1`, and verified `.NET 10` Release packaging.
- Complete documentation suite: OpenAPI 3.1 spec, Production/Backup/Agent/Connector/User guides, `README.md`, `SECURITY.md`, `CONTRIBUTING.md`, `LICENSE` (MIT), and live Playwright screenshots under `docs/screenshots/v2/`.

### Earlier Verified v2.0 Platform Phases (01–09)
- **Phase 09:** Security headers & CSP middleware, rate limiters, adversarial tenant-isolation & concurrency tests, database backup/restore Artisan tools & drill, CI pipeline.
- **Phase 08:** Chart.js analytics visualizations, custom alert rules & notification bell, CSV/Excel/PDF audited exports, scheduled reports, performance targets, and RTL/LTR + mobile UX polish.
- **Phase 07:** Remote Command Center (`remote_commands` outbox, Ed25519 command signer, dual-control approvals, `.NET 10` guarded remote write execution & reconciliation).
- **Phase 06:** Real-time BI Dashboard, Products/Inventory/Orders/Customers/Financials workspaces with exact `bcmath` domain services.
- **Phase 05A & 05B:** Laravel connector framework, idempotent `/api/v1/agent/*` ingestion API, `.NET 10` Windows Worker Service (`RemoteSyncAgent`) with DPAPI & SQLite offline buffer, and Laravel Reverb live updates.
- **Phase 01–04:** Multi-tenant architecture (`BelongsToTenant`), RBAC, canonical commerce domain, immutable `inventory_ledger_entries`, and financial metrics engine.
