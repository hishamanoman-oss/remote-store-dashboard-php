# Backup, Recovery & Verification Drill Guide

## 1. Automated Backup Command
The platform includes an Artisan backup utility backed by `mariadb-dump` / `mysqldump`:
```bash
php artisan platform:db:backup
```
Backups are stored locally in `platform/storage/backups/` (excluded from Git via `.gitignore`) or to a custom path via `--output=`.

## 2. Safe Restore Command
Restore uses a confirmation guard (`--force`) and replays cleanly into the target database:
```bash
php artisan platform:db:restore --file=storage/backups/rbd_platform_YYYYMMDD_HHMMSS.sql --force
```

## 3. Recommended Production Cadence
- **Full Nightly Dump:** `mariadb-dump --single-transaction --routines --triggers` encrypted at rest (AES-256 / KMS) and copied off-host.
- **Monthly Restore Drill:** Restore into an isolated staging schema and verify row counts on `orders`, `inventory_ledger_entries`, `financial_metrics_snapshots`, and `audit_logs`, plus `Ed25519` license & command signature integrity.
