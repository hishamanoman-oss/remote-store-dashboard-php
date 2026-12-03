using RemoteSyncAgent.Capture;
using RemoteSyncAgent.Storage;

namespace RemoteSyncAgent.Tests;

public sealed class IncrementalPollingCaptureTests : IDisposable
{
    private readonly string _tempDir = Path.Combine(Path.GetTempPath(), $"rbd-capture-test-{Guid.NewGuid():N}");

    public void Dispose()
    {
        if (Directory.Exists(_tempDir))
        {
            Directory.Delete(_tempDir, recursive: true);
        }
    }

    [Fact]
    public void Allow_list_enforces_strict_readonly_POS_tables_and_rejects_arbitrary_tables()
    {
        Assert.True(IncrementalPollingCaptureProvider.IsAllowedTable("tbl_branches"));
        Assert.True(IncrementalPollingCaptureProvider.IsAllowedTable("tbl_invoices"));
        Assert.True(IncrementalPollingCaptureProvider.IsAllowedTable("tbl_invoice_lines"));

        Assert.False(IncrementalPollingCaptureProvider.IsAllowedTable("users"));
        Assert.False(IncrementalPollingCaptureProvider.IsAllowedTable("tbl_invoices; DROP TABLE tbl_items;--"));

        Assert.True(IncrementalPollingCaptureProvider.IsValidSqlIdentifier("swg_products"));
        Assert.True(IncrementalPollingCaptureProvider.IsValidSqlIdentifier("sell_price_yer"));
        Assert.False(IncrementalPollingCaptureProvider.IsValidSqlIdentifier("swg_products; DROP TABLE users"));
        Assert.False(IncrementalPollingCaptureProvider.IsValidSqlIdentifier("1bad_table"));
    }

    [Fact]
    public async Task Checkpoints_persist_cursor_advancement_and_CdcBinlogStub_fails_explicitly()
    {
        var dbPath = Path.Combine(_tempDir, "cp.sqlite");
        var store = new SqliteOutboxStore(dbPath);
        store.EnsureInitialized();

        Assert.Null(store.GetCheckpoint("tbl_invoices"));
        store.UpsertCheckpoint("tbl_invoices", "updated_at", "2026-11-27 01:00:00", 28);

        var cp = store.GetCheckpoint("tbl_invoices");
        Assert.NotNull(cp);
        Assert.Equal("updated_at", cp.CursorColumn);
        Assert.Equal("2026-11-27 01:00:00", cp.LastCursorValue);
        Assert.Equal(28, cp.LastPk);

        var stub = new CdcBinlogCaptureStub();
        await Assert.ThrowsAsync<NotSupportedException>(() =>
            stub.CaptureIncrementalAsync("Server=x;", IncrementalPollingCaptureProvider.DefaultAllowedTables, store, CancellationToken.None));
    }

    [Fact]
    public void SanitizeDiscoveredSchema_and_ComputeSchemaHash_filter_bad_identifiers_and_are_deterministic()
    {
        var schemaA = IncrementalPollingCaptureProvider.SanitizeDiscoveredSchema([
            ("swg_items", "id", "BIGINT"),
            ("swg_items", "item_name", "VARCHAR"),
            ("swg_sales", "total_yer", "DECIMAL"),
            ("bad; DROP TABLE users", "id", "INT"),
            ("swg_items", "bad col", "TEXT"),
        ]);

        var schemaB = IncrementalPollingCaptureProvider.SanitizeDiscoveredSchema([
            ("swg_sales", "total_yer", "decimal"),
            ("swg_items", "item_name", "varchar"),
            ("swg_items", "id", "bigint"),
        ]);

        Assert.Equal(2, schemaA.Count);
        Assert.False(schemaA.ContainsKey("bad; DROP TABLE users"));
        Assert.False(schemaA["swg_items"].ContainsKey("bad col"));
        Assert.Equal("bigint", schemaA["swg_items"]["id"]);

        var hashA = IncrementalPollingCaptureProvider.ComputeSchemaHash(schemaA);
        var hashB = IncrementalPollingCaptureProvider.ComputeSchemaHash(schemaB);
        Assert.Equal(hashA, hashB);
        Assert.Equal(64, hashA.Length);
    }
}
