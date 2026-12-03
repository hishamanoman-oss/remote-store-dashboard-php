using Microsoft.Extensions.Hosting;
using Microsoft.Extensions.Logging;
using Microsoft.Extensions.Options;
using RemoteSyncAgent.Capture;
using RemoteSyncAgent.Commands;
using RemoteSyncAgent.Configuration;
using RemoteSyncAgent.Security;
using RemoteSyncAgent.Storage;
using RemoteSyncAgent.Transport;

namespace RemoteSyncAgent.Workers;

public sealed class SyncWorkerService : BackgroundService
{
    private readonly ILogger<SyncWorkerService> _logger;
    private readonly AgentOptions _options;
    private readonly ISecretStore _secretStore;
    private readonly IChangeCaptureProvider _captureProvider;
    private readonly IPlatformApiClient _apiClient;
    private readonly CommandExecutionService? _commandExecutor;

    public SyncWorkerService(
        ILogger<SyncWorkerService> logger,
        IOptions<AgentOptions> options,
        ISecretStore secretStore,
        IChangeCaptureProvider captureProvider,
        IPlatformApiClient apiClient,
        CommandExecutionService? commandExecutor = null)
    {
        _logger = logger;
        _options = options.Value;
        _secretStore = secretStore;
        _captureProvider = captureProvider;
        _apiClient = apiClient;
        _commandExecutor = commandExecutor;
    }

    protected override async Task ExecuteAsync(CancellationToken stoppingToken)
    {
        var dataDir = _options.ResolveDataDirectory();
        var secretsPath = Path.Combine(dataDir, "agent.secrets.dpapi");
        var sqlitePath = Path.Combine(dataDir, "agent-outbox.sqlite");

        var store = new SqliteOutboxStore(sqlitePath);
        store.EnsureInitialized();

        _logger.LogInformation("RemoteSyncAgent started (strategy={Strategy}, dataDir={DataDir}, inboundPorts=0).", _captureProvider.StrategyName, dataDir);

        while (!stoppingToken.IsCancellationRequested)
        {
            var intervalSec = Math.Max(1, _options.PollIntervalSeconds);
            try
            {
                var secrets = _secretStore.Load(secretsPath, _options.ResolveProtectionScope());
                if (secrets is null)
                {
                    _logger.LogWarning("No enrolled secrets found at {Path}. Run CLI `enroll` command first.", secretsPath);
                }
                else
                {
                    await RunSingleCycleAsync(secrets, store, stoppingToken);
                }
            }
            catch (OperationCanceledException) when (stoppingToken.IsCancellationRequested)
            {
                break;
            }
            catch (Exception ex)
            {
                _logger.LogError("Sync cycle error: {Message}", SecretRedactor.Redact(ex.Message));
            }

            try
            {
                await Task.Delay(TimeSpan.FromSeconds(intervalSec), stoppingToken);
            }
            catch (OperationCanceledException)
            {
                break;
            }
        }

        _logger.LogInformation("RemoteSyncAgent shutting down gracefully.");
    }

    public async Task RunSingleCycleAsync(
        AgentSecretsPayload secrets,
        SqliteOutboxStore store,
        CancellationToken ct)
    {
        // 1. Attempt to fetch active config & field mappings (non-fatal if API is temporarily offline)
        IReadOnlySet<string> allowedTables = IncrementalPollingCaptureProvider.DefaultAllowedTables;
        IReadOnlyList<RemoteFieldMapping> remoteMappings = [];
        string? remotePublicKey = null;
        try
        {
            var cfg = await _apiClient.FetchConfigAsync(secrets.ApiBaseUrl, secrets.BearerToken, ct);
            if (cfg is not null)
            {
                remotePublicKey = cfg.CommandSigningPublicKeyEd25519;
                remoteMappings = cfg.FieldMappings;

                var mappedTables = cfg.FieldMappings
                    .Select(m => m.SourceTable)
                    .Where(IncrementalPollingCaptureProvider.IsAllowedTable)
                    .ToHashSet(StringComparer.OrdinalIgnoreCase);

                if (mappedTables.Count > 0)
                {
                    mappedTables.Add("tbl_invoice_lines");
                    allowedTables = mappedTables;
                }
            }
        }
        catch (Exception ex) when (ex is not OperationCanceledException)
        {
            _logger.LogWarning("Unable to refresh remote config (will continue with local checkpoints & outbox): {Err}", SecretRedactor.Redact(ex.Message));
        }

        // 1b. Push read-only MySQL schema snapshot to Platform API on startup or when schema changes (or periodically every 30m)
        if (_captureProvider is IncrementalPollingCaptureProvider)
        {
            try
            {
                var snapshot = await IncrementalPollingCaptureProvider.DiscoverSchemaSnapshotAsync(secrets.MysqlConnectionString, ct);
                if (snapshot.Count > 0)
                {
                    var schemaHash = IncrementalPollingCaptureProvider.ComputeSchemaHash(snapshot);
                    var previousHash = store.GetState("last_schema_hash");
                    var lastPushedStr = store.GetState("last_schema_pushed_utc");
                    var shouldRefreshPeriodic = !DateTimeOffset.TryParse(lastPushedStr, out var lastPushed)
                        || (DateTimeOffset.UtcNow - lastPushed) >= TimeSpan.FromMinutes(30);

                    if (!string.Equals(previousHash, schemaHash, StringComparison.Ordinal) || shouldRefreshPeriodic)
                    {
                        var uploaded = await _apiClient.UploadSchemaAsync(secrets.ApiBaseUrl, secrets.BearerToken, snapshot, ct);
                        if (uploaded)
                        {
                            store.SetState("last_schema_hash", schemaHash);
                            store.SetState("last_schema_pushed_utc", DateTimeOffset.UtcNow.ToString("O"));
                            _logger.LogInformation("Pushed schema snapshot ({Tables} tables) to Platform API.", snapshot.Count);
                        }
                    }
                }
            }
            catch (Exception ex) when (ex is not OperationCanceledException)
            {
                _logger.LogWarning("Schema snapshot discovery/push skipped: {Err}", SecretRedactor.Redact(ex.Message));
            }
        }

        // 2. Capture incremental changes from local read-only MySQL/MariaDB into durable SQLite outbox
        try
        {
            var capture = _captureProvider is IncrementalPollingCaptureProvider dynamicProvider &&
                          remoteMappings.Any(m => !IncrementalPollingCaptureProvider.DefaultAllowedTables.Contains(m.SourceTable))
                ? await dynamicProvider.CaptureFromMappingsAsync(secrets.MysqlConnectionString, remoteMappings, store, ct)
                : await _captureProvider.CaptureIncrementalAsync(
                    secrets.MysqlConnectionString,
                    allowedTables,
                    store,
                    ct);

            if (capture.Events.Count > 0)
            {
                var inserted = store.EnqueueEvents(capture.Events);
                foreach (var cp in capture.UpdatedCheckpoints)
                {
                    store.UpsertCheckpoint(cp.SourceTable, cp.CursorColumn, cp.LastCursorValue, cp.LastPk);
                }

                _logger.LogInformation("Captured {Captured} events ({Inserted} new queued in SQLite outbox).", capture.Events.Count, inserted);
            }
        }
        catch (Exception ex) when (ex is not OperationCanceledException)
        {
            _logger.LogError("Local MySQL read-only capture failed: {Err}", SecretRedactor.Redact(ex.Message));
        }

        // 3. Flush due outbox batches to Platform API with deterministic Idempotency-Key & exponential backoff
        var lastSyncStatus = store.GetState("last_sync_status") ?? "idle";
        while (!ct.IsCancellationRequested)
        {
            var batch = store.GetDuePendingEvents(_options.MaxBatchSize);
            if (batch.Count == 0)
            {
                break;
            }

            var idempotencyKey = SqliteOutboxStore.ComputeBatchIdempotencyKey(batch);
            var ids = batch.Select(x => x.Id).ToList();

            var (success, statusCode, body, err) = await _apiClient.SendSyncBatchAsync(
                secrets.ApiBaseUrl,
                secrets.BearerToken,
                idempotencyKey,
                runType: "incremental",
                events: batch,
                ct: ct);

            if (success)
            {
                store.MarkDelivered(ids);
                lastSyncStatus = body?.Status ?? "succeeded";
                store.SetState("last_sync_status", lastSyncStatus);
                _logger.LogInformation(
                    "Delivered {Count} outbox events (syncRunId={RunId}, upserted={Upserted}, skippedDup={Skipped}).",
                    ids.Count,
                    body?.SyncRunId ?? 0,
                    body?.RecordsUpserted ?? 0,
                    body?.RecordsSkippedDuplicate ?? 0);
            }
            else
            {
                var delay = store.RecordRetryFailure(
                    ids,
                    err ?? $"HTTP {statusCode}",
                    _options.InitialBackoffSeconds,
                    _options.MaxBackoffSeconds);
                lastSyncStatus = "backoff_retry";
                store.SetState("last_sync_status", lastSyncStatus);
                _logger.LogWarning(
                    "Platform ingestion failed ({StatusCode}); {Count} events retained in SQLite outbox with backoff {DelaySec}s: {Err}",
                    statusCode,
                    ids.Count,
                    (int)delay.TotalSeconds,
                    SecretRedactor.Redact(err));
                break;
            }
        }

        // 4. Poll and execute signed remote commands if command executor is registered
        if (_commandExecutor is not null)
        {
            try
            {
                await _commandExecutor.PollAndExecuteAsync(secrets, store, remotePublicKey, ct, fieldMappings: remoteMappings);
            }
            catch (Exception ex) when (ex is not OperationCanceledException)
            {
                _logger.LogError("Remote command polling error: {Err}", SecretRedactor.Redact(ex.Message));
            }
        }

        // 5. Outbound heartbeat
        var queueDepth = store.GetPendingCount();
        await _apiClient.SendHeartbeatAsync(
            secrets.ApiBaseUrl,
            secrets.BearerToken,
            _options.AgentVersion,
            queueDepth,
            lastSyncStatus,
            ct);
    }
}
