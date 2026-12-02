# Changelog

All notable changes to **Remote Business Dashboard (RBD)** are documented in this file.

## [2.0.2] - 2026-12-02

### Security & Governance
- **Self-Hosted Mode Lockdown (`/platform/tenants` & `/billing`):**
  - Enforced backend `403 Forbidden` guards in `PlatformTenantsManager` on all SaaS-only mutations (`openCreateTenant`, `createTenant`, `openAssignOwner`, `saveAssignedOwner`, `changeTenantPlan`/`updatePlan`, `toggleSubscriptionStatus`/`toggleSubscriptionSuspension`, `toggleTenantStatus`, `deleteTenant`, `issueLicense`, `exportLicense`, `toggleLicenseRevocation`, `deleteLicense`) and in `BillingAndUsageWorkspace::changePlan` when `PLATFORM_DEPLOYMENT_MODE=self_hosted`.
  - Cleaned up the `self_hosted` UI to display **«Instance & License»** («الترخيص وإعدادات النسخة») with only the single customer organization edit control, the **Import & Activate Ed25519 License** panel (JSON paste/file upload, Public-Key-only verification), active license verification/JSON preview, and read-only `/billing` usage meters.
  - Added `PLATFORM_DISABLE_PRIVATE_KEY` flag support in `config/platform.php` so isolated self-hosted deployments reliably boot with an empty private key even when `.env` contains vendor defaults.

### Added & Improved
- **Ed25519 License JSON Handoff, Licensee Tracking, Revocation & Safe Delete:**
  - Added **Export License JSON** and **View JSON** controls on license rows (`PlatformTenantsManager`) plus `licensee_name` inside signed `Ed25519` payloads (`--licensee="..."` in `platform:license:issue` and UI input in SaaS mode), rejecting outer/payload mismatches on import.
  - Added SaaS **Revoke / Reactivate** controls (blocking exports and flagging `License is revoked.` verification failures when revoked) and confirmed **Delete** modal for licenses (`platform.license.deleted` audit log).
- **SaaS Confirmed Tenant Deletion:** Added a **Delete** drawer requiring exact tenant `slug` confirmation (`platform.tenant.deleted` audit log).
- **Dynamic Schema Auto-Mapping Support:** Extended `IntegrationCenterWorkspace::buildSchemaMappingSuggestions` for broader custom POS table/column naming patterns.
- **Repository Hygiene:** Excluded local store simulation SQL/scripts (`swagger_pos`, `ana_wa_anta_pos`, `*swagger*`, `*ana-wa-anta*`) via `.gitignore` and untracked legacy simulation artifacts so GitHub contains pure commercial product code only.

## [2.0.1] - 2026-12-01

### Added & Improved
- **Platform Super Admin Tenant & Owner Management (`/platform/tenants`):** Added optional initial `tenant_owner` onboarding fields in the Create Tenant modal, an **Assign Owner** workflow for existing tenants (new user creation or existing email linkage with automatic `manage` branch access and `audit_logs`), and a unified **Edit Tenant & Owner** support modal inside `PlatformTenantsManager`.
- **Dynamic Multi-Schema Connector & `.NET 10` Agent Support:** Generalized `IntegrationCenterWorkspace`, `SyncIngestionService`, `ReconciliationService`, `IncrementalPollingCaptureProvider`, `MySqlPosCommandTargetWriter`, `SyncWorkerService`, and `CommandExecutionService` to connect custom MySQL schemas dynamically via `/api/v1/agent/config`, alongside the standalone `swagger_electronics_pos` (`YER`) store simulation database and helper scripts (`connect-swagger-agent.ps1`, `simulate-swagger-sale.ps1`).
- **Surgical UI & Dark Mode Polish:**
  - Updated `/orders`, `/financials`, and `kpi-card.blade.php` to use comfortable responsive grids (`grid-cols-1 sm:grid-cols-2 lg:grid-cols-3`), `min-w-0`, `tabular-nums`, and secondary currency labels (`text-xs font-medium`) so multi-million `YER` values stay cleanly inside card borders.
  - Added missing `dark:hover:bg-*` / `dark:hover:text-*` coverage across 13 controls in 7 Blade views (`/onboarding`, `/billing`, `/alerts`, `/integrations`, `/inventory`, `/commands`, `/reports`), verified by automated Playwright test `platform/tests/e2e/visual-dark-hover-and-kpi.spec.js`.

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
