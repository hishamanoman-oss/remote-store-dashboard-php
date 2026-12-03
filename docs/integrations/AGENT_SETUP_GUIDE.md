# Local Sync Agent (.NET 10) Setup & Operations Guide

## 1. Prerequisites
- Windows 10/11 or Windows Server 2019/2022
- On customer store PCs using the prebuilt self-contained single-file release bundle (`build-release-bundle.ps1`): **no `.NET SDK` or runtime install is required**.
- On developer/build machines compiling from source: `.NET 10 SDK`.
- Network read access to local POS MySQL/MariaDB (least-privilege read-only user) and outbound HTTPS to the RBD Platform `/api/v1/agent/*`.

## 2. Generating a One-Time Enrollment Code
1. Sign in to the RBD Platform as an Owner or System Admin (`integrations.manage` permission).
2. Navigate to **Integration Center** (`/integrations`).
3. Create or select a `local_mysql_agent` data source and click **Generate Enrollment Code**.

## 3. Building & Installing the Single-File Agent Release
To build a standalone customer release bundle (self-contained `win-x64` single executable):
```powershell
./agent/installer/build-release-bundle.ps1
```
To install on the customer store PC from a prebuilt folder (no SDK required, run PowerShell as Administrator):
```powershell
./install-service.ps1 -PrebuiltDir "C:\rbd-agent-release" -InstallDir "C:\ProgramData\RemoteBusinessPlatform\SyncAgentApp"
```
Or, when installing from source on a machine with `.NET 10 SDK`:
```powershell
./agent/installer/install-service.ps1 -InstallDir "C:\rbd-agent"
```
For local development testing:
```powershell
cd agent/installer
./run-agent-dev.ps1
```

## 4. Security Architecture
- **Zero Plaintext Cloud Token Storage:** Once enrolled via `/api/v1/agent/enroll`, the bearer token and MySQL password are encrypted locally using **Windows DPAPI** (`System.Security.Cryptography.ProtectedData`, `DataProtectionScope.LocalMachine` / `CurrentUser`).
- **Offline Store-and-Forward Buffer & Remote Schema Push:** Incremental batches and cursors are buffered in an embedded **SQLite** database (`agent-outbox.sqlite`) and replayed with strict `Idempotency-Key` headers upon reconnect. At startup and on schema changes, the agent pushes `INFORMATION_SCHEMA.COLUMNS` metadata cleanly to `POST /api/v1/agent/schema`.
- **Optional Remote Write Execution:** Write commands (`product.price.update`, `order.status.update`, `inventory.stock.adjust`) are disabled by default (`AllowRemoteWrite=false`) and execute ONLY after verifying the server's **Ed25519** cryptographic signature and allow-list.
