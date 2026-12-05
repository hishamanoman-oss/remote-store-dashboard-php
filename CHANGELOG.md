# Changelog

All notable changes to **Remote Business Dashboard (RBD)** are documented in this file.

## [2.1.1] - 2026-12-06

### Fixed — Connector Re-Enrollment & Conflict Isolation
- **Atomic `AgentController::enroll()` Re-Enrollment Rotation:** Wrapped connector activation in `DB::transaction()` with `lockForUpdate()` in [`AgentController.php`](file:///c:/xampp/htdocs/myproject/platform/app/Presentation/Http/Controllers/Api/V1/AgentController.php) so re-enrolling a store gateway with the same `device_id` on the same `(tenant_id, data_source_id)` safely retires the prior `ConnectorInstance` (`status = 'revoked'`, `token_hash = null`, unique `device_id` rotation fitting `varchar(120)`), preserves historical foreign keys (`sync_runs`, `remote_commands`, `command_attempts`), and logs `agent.reenrolled` in `audit_logs`.
- **Cross-Tenant & Cross-Source `409 Conflict` Guards:** Rejects duplicate `device_id` attempts targeting a different organization or a different `data_source_id` with clean `409 Conflict` JSON responses (zero `500 UniqueConstraintViolationException`).
- **Automated & Live Pre-Production Verification:** Added 3 feature tests in [`Phase11ProductionGapsTest.php`](file:///c:/xampp/htdocs/myproject/platform/tests/Feature/Phase11ProductionGapsTest.php) and completed full 6-checkpoint live Go-Live Verification (`READY FOR PRODUCTION`, `70/70` PHPUnit tests, `14/14` `.NET 10` xUnit tests).

## [2.1.0] - 2026-12-03

### Added — Real-Customer Production Readiness (Gaps A–E)
- **Gap A — Remote Agent-Driven Schema Discovery (`POST /api/v1/agent/schema`):**
  - Added nullable `discovered_schema_json` and `schema_discovered_at` columns to `data_sources` (`2026_12_03_000018_add_discovered_schema_to_data_sources.php`) and updated `DataSource` model.
  - Added throttled, connector-authenticated `AgentController::uploadSchema` (`POST /api/v1/agent/schema`) with strict SQL identifier validation and `audit_logs` tracking (`integration.schema_pushed_by_agent`).
  - Updated `IntegrationCenterWorkspace::discoverSchema()` and `autoSuggestMappings()` to use agent-pushed schemas without requiring cloud-to-local TCP access (with direct MySQL fallback when absent), displaying a **Discovered via Local Sync Agent** badge and timestamp.
  - Updated `.NET 10` `RemoteSyncAgent` (`IncrementalPollingCaptureProvider`, `PlatformApiClient`, `SyncWorkerService`) to query local `INFORMATION_SCHEMA.COLUMNS`, compute a deterministic SHA-256 hash, and upload schema snapshots on startup and schema changes.
- **Gap B — Runtime Self-Hosted Ed25519 License Gate (`EnsureValidSelfHostedLicense`):**
  - Added `EnsureValidSelfHostedLicense` middleware in the `web` group enforcing active, non-revoked, non-expired cryptographically verified `Ed25519` licenses whenever `PLATFORM_DEPLOYMENT_MODE=self_hosted` (no-op in `saas` mode; `/login`, `/logout`, `/forgot-password`, `/reset-password/*`, `/system-status`, `/preferences/*`, `/platform/tenants`, `/license-required`, `/up`, and `/api/*` remain accessible).
  - Redirects Platform Admins to `/platform/tenants` with a visible alert banner and presents regular users a clean bilingual `403` `/license-required` page with zero stack traces.
- **Gap C — Portable Installers, Production Templates & Zero-Demo Bootstrap:**
  - Added `platform:bootstrap` Artisan command (`BootstrapProductionCommand`) seeding RBAC permissions, roles, commercial plans, and optional initial tenant/admin without demo data.
  - Updated `platform/scripts/self-hosted-install.ps1`, `backup-db.ps1`, and `restore-db.ps1` to auto-detect `php` / `mariadb-dump` / `mysqldump` / `mariadb` / `mysql` from `PATH`, default port `3306`, auto-run `key:generate`, and support non-interactive or prompted customer bootstrapping.
  - Updated `.env.saas.example` & `.env.self-hosted.example` (`DB_PORT=3306`, full SMTP `MAIL_*` config) and added reference `platform/deploy/saas/nginx.conf.example` and `supervisor.conf.example`.
- **Gap D — Self-Contained Single-File `.NET 10` Agent Release Bundle:**
  - Updated `agent/installer/install-service.ps1` to support `-PrebuiltDir` / bundled side-by-side binary deployment without `.NET 10 SDK` on store PCs, added `agent/installer/build-release-bundle.ps1` (`win-x64` single-file self-contained build), and fixed `-InstallDir` documentation in `docs/integrations/AGENT_SETUP_GUIDE.md`.
- **Gap E — Mobile PWA Manifest/Icons & Self-Service Password Reset:**
  - Added `platform/public/manifest.json`, SVG/PNG app icons (`icons/icon.svg`, `icons/icon-192.png`, `icons/icon-512.png`), and `<head>` manifest/theme-color tags across layouts and auth views.
  - Added rate-limited, bilingual `/forgot-password` and `/reset-password/{token}` workflows (`PasswordResetController`) with uniform anti-enumeration responses and `audit_logs` recording.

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
