# Local Sync Agent (.NET 10) Setup & Operations Guide

## 1. Prerequisites
- Windows 10/11 or Windows Server 2019/2022
- `.NET 10 SDK` (or `.NET 10 Desktop/Worker Runtime` for published release builds)
- Network read access to local POS MySQL/MariaDB (e.g. `mock_pos_reader` least-privilege user) and outbound HTTPS to the RBD Platform `/api/v1/agent/*`.

## 2. Generating a One-Time Enrollment Code
1. Sign in to the RBD Platform as an Owner or System Admin (`integrations.manage` permission).
2. Navigate to **Integration Center** (`/integrations`).
3. Create or select a `local_mysql_agent` data source and click **Generate Enrollment Code**.

## 3. Running & Enrolling the Agent
For development testing:
```powershell
cd agent/installer
./run-agent-dev.ps1
```
For production release packaging:
```powershell
dotnet publish agent/src/RemoteSyncAgent/RemoteSyncAgent.csproj -c Release -o ./publish
```
To install as a Windows Service (`RemoteSyncAgent`):
```powershell
./agent/installer/install-service.ps1 -PublishDir "C:\rbd-agent"
```

## 4. Security Architecture
- **Zero Plaintext Cloud Token Storage:** Once enrolled via `/api/v1/agent/enroll`, the bearer token and MySQL password are encrypted locally using **Windows DPAPI** (`System.Security.Cryptography.ProtectedData`, `DataProtectionScope.LocalMachine` / `CurrentUser`).
- **Offline Store-and-Forward Buffer:** Incremental batches and cursors are buffered in an embedded **SQLite** database (`agent/runtime-data/`) and replayed with strict `Idempotency-Key` headers upon reconnect.
- **Optional Remote Write Execution:** Write commands (`product.price.update`, `order.status.update`, `inventory.stock.adjust`) are disabled by default (`AllowRemoteWrite=false`) and execute ONLY after verifying the server's **Ed25519** cryptographic signature and allow-list.
