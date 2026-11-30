# Contributing to Remote Business Dashboard

We welcome clean, well-tested contributions that uphold multi-tenant isolation, financial precision, and agent security.

## Engineering Standards
1. **Multi-Tenant Isolation:** Every tenant-owned Eloquent model MUST use `BelongsToTenant` and never bypass scoping outside explicit administrative boundaries (`TenantContext::runWithoutTenantScope`).
2. **Exact Financial Arithmetic:** Never use PHP `float` for monetary amounts, quantities, taxes, or margins. Always use `DECIMAL(18,4)` columns and `App\Support\DecimalMath` (`bcmath`).
3. **Surgical Verification:** Before opening a PR, run all checks with zero skipped or relaxed assertions:
   - PHP syntax lint (`php -l`)
   - Laravel test suite (`php artisan test --no-ansi`)
   - Frontend build & Playwright E2E suite (`npm run build && npx playwright test --reporter=list`)
   - `.NET 10` agent suite (`dotnet test agent/RemoteSyncAgent.sln`)
4. **Never Commit Secrets:** Never commit `.env`, database backups, DPAPI stores, SQLite runtime caches, or Ed25519 private keys.
