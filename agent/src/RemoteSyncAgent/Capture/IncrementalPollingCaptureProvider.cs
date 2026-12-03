using System.Globalization;
using System.Security.Cryptography;
using System.Text;
using System.Text.Json;
using System.Text.RegularExpressions;
using MySqlConnector;
using RemoteSyncAgent.Storage;
using RemoteSyncAgent.Transport;

namespace RemoteSyncAgent.Capture;

/// <summary>
/// Default capture strategy: strictly read-only incremental polling over allow-listed tables/columns.
/// Supports both default mock_pos_db tables and dynamic schema mappings fetched from /api/v1/agent/config.
/// </summary>
public sealed partial class IncrementalPollingCaptureProvider : IChangeCaptureProvider
{
    [GeneratedRegex("^[A-Za-z_][A-Za-z0-9_]{0,63}$", RegexOptions.Compiled)]
    private static partial Regex SafeIdentifierRegex();

    public static bool IsValidSqlIdentifier(string? identifier)
        => !string.IsNullOrWhiteSpace(identifier) && SafeIdentifierRegex().IsMatch(identifier);
    public string StrategyName => "incremental_polling";

    public static readonly IReadOnlySet<string> DefaultAllowedTables = new HashSet<string>(StringComparer.OrdinalIgnoreCase)
    {
        "tbl_branches",
        "tbl_warehouses",
        "tbl_clients",
        "tbl_items",
        "tbl_stock_qty",
        "tbl_invoices",
        "tbl_invoice_lines",
    };

    public static bool IsAllowedTable(string tableName)
        => DefaultAllowedTables.Contains(tableName);

    public async Task<CaptureResult> CaptureIncrementalAsync(
        string mysqlConnectionString,
        IReadOnlySet<string> allowedTables,
        SqliteOutboxStore store,
        CancellationToken cancellationToken)
    {
        var events = new List<CapturedEvent>();
        var checkpoints = new List<SyncCheckpoint>();

        await using var conn = new MySqlConnection(mysqlConnectionString);
        await conn.OpenAsync(cancellationToken);

        if (allowedTables.Contains("tbl_branches"))
        {
            await CaptureBranchesAsync(conn, store, events, checkpoints, cancellationToken);
        }

        if (allowedTables.Contains("tbl_warehouses"))
        {
            await CaptureWarehousesAsync(conn, store, events, checkpoints, cancellationToken);
        }

        if (allowedTables.Contains("tbl_clients"))
        {
            await CaptureClientsAsync(conn, store, events, checkpoints, cancellationToken);
        }

        if (allowedTables.Contains("tbl_items"))
        {
            await CaptureItemsAsync(conn, store, events, checkpoints, cancellationToken);
        }

        if (allowedTables.Contains("tbl_stock_qty"))
        {
            await CaptureStockAsync(conn, store, events, checkpoints, cancellationToken);
        }

        if (allowedTables.Contains("tbl_invoices"))
        {
            await CaptureInvoicesAsync(conn, store, events, checkpoints, cancellationToken);
        }

        return new CaptureResult(events, checkpoints);
    }

    private static async Task CaptureBranchesAsync(
        MySqlConnection conn,
        SqliteOutboxStore store,
        List<CapturedEvent> events,
        List<SyncCheckpoint> checkpoints,
        CancellationToken ct)
    {
        var cp = store.GetCheckpoint("tbl_branches");
        var lastId = cp?.LastPk ?? 0;

        await using var cmd = conn.CreateCommand();
        cmd.CommandText = """
            SELECT br_id, br_name, br_city
            FROM tbl_branches
            WHERE br_id > @lastId
            ORDER BY br_id ASC
            LIMIT 250;
            """;
        cmd.Parameters.AddWithValue("@lastId", lastId);

        long maxId = lastId;
        await using var reader = await cmd.ExecuteReaderAsync(ct);
        while (await reader.ReadAsync(ct))
        {
            var id = reader.GetInt64("br_id");
            maxId = Math.Max(maxId, id);
            var payload = new Dictionary<string, object?>
            {
                ["br_id"] = id,
                ["br_name"] = reader.GetString("br_name"),
                ["br_city"] = reader.IsDBNull(reader.GetOrdinal("br_city")) ? null : reader.GetString("br_city"),
            };

            events.Add(BuildEvent("branch", id.ToString(CultureInfo.InvariantCulture), payload, "tbl_branches", "br_id", id.ToString(CultureInfo.InvariantCulture)));
        }

        if (maxId > lastId)
        {
            checkpoints.Add(new SyncCheckpoint("tbl_branches", "br_id", maxId.ToString(CultureInfo.InvariantCulture), maxId));
        }
    }

    private static async Task CaptureWarehousesAsync(
        MySqlConnection conn,
        SqliteOutboxStore store,
        List<CapturedEvent> events,
        List<SyncCheckpoint> checkpoints,
        CancellationToken ct)
    {
        var cp = store.GetCheckpoint("tbl_warehouses");
        var lastId = cp?.LastPk ?? 0;

        await using var cmd = conn.CreateCommand();
        cmd.CommandText = """
            SELECT wh_id, br_id, wh_name
            FROM tbl_warehouses
            WHERE wh_id > @lastId
            ORDER BY wh_id ASC
            LIMIT 250;
            """;
        cmd.Parameters.AddWithValue("@lastId", lastId);

        long maxId = lastId;
        await using var reader = await cmd.ExecuteReaderAsync(ct);
        while (await reader.ReadAsync(ct))
        {
            var id = reader.GetInt64("wh_id");
            maxId = Math.Max(maxId, id);
            var payload = new Dictionary<string, object?>
            {
                ["wh_id"] = id,
                ["br_id"] = reader.GetInt64("br_id"),
                ["wh_name"] = reader.GetString("wh_name"),
            };

            events.Add(BuildEvent("warehouse", id.ToString(CultureInfo.InvariantCulture), payload, "tbl_warehouses", "wh_id", id.ToString(CultureInfo.InvariantCulture)));
        }

        if (maxId > lastId)
        {
            checkpoints.Add(new SyncCheckpoint("tbl_warehouses", "wh_id", maxId.ToString(CultureInfo.InvariantCulture), maxId));
        }
    }

    private static async Task CaptureClientsAsync(
        MySqlConnection conn,
        SqliteOutboxStore store,
        List<CapturedEvent> events,
        List<SyncCheckpoint> checkpoints,
        CancellationToken ct)
    {
        var cp = store.GetCheckpoint("tbl_clients");
        var lastTs = cp?.LastCursorValue ?? "1970-01-01 00:00:00";
        var lastPk = cp?.LastPk ?? 0;

        await using var cmd = conn.CreateCommand();
        cmd.CommandText = """
            SELECT client_no, full_name, mobile_no, email_addr, DATE_FORMAT(updated_at, '%Y-%m-%d %H:%i:%s') AS updated_at_str
            FROM tbl_clients
            WHERE updated_at > @lastTs OR (updated_at = @lastTs AND client_no > @lastPk)
            ORDER BY updated_at ASC, client_no ASC
            LIMIT 250;
            """;
        cmd.Parameters.AddWithValue("@lastTs", lastTs);
        cmd.Parameters.AddWithValue("@lastPk", lastPk);

        var maxTs = lastTs;
        var maxPk = lastPk;
        await using var reader = await cmd.ExecuteReaderAsync(ct);
        while (await reader.ReadAsync(ct))
        {
            var id = reader.GetInt64("client_no");
            var ts = reader.GetString("updated_at_str");
            if (string.CompareOrdinal(ts, maxTs) > 0 || (ts == maxTs && id > maxPk))
            {
                maxTs = ts;
                maxPk = id;
            }

            var payload = new Dictionary<string, object?>
            {
                ["client_no"] = id,
                ["full_name"] = reader.GetString("full_name"),
                ["mobile_no"] = reader.IsDBNull(reader.GetOrdinal("mobile_no")) ? null : reader.GetString("mobile_no"),
                ["email_addr"] = reader.IsDBNull(reader.GetOrdinal("email_addr")) ? null : reader.GetString("email_addr"),
                ["updated_at"] = ts,
            };

            events.Add(BuildEvent("customer", id.ToString(CultureInfo.InvariantCulture), payload, "tbl_clients", "updated_at", ts));
        }

        if (maxTs != lastTs || maxPk != lastPk)
        {
            checkpoints.Add(new SyncCheckpoint("tbl_clients", "updated_at", maxTs, maxPk));
        }
    }

    private static async Task CaptureItemsAsync(
        MySqlConnection conn,
        SqliteOutboxStore store,
        List<CapturedEvent> events,
        List<SyncCheckpoint> checkpoints,
        CancellationToken ct)
    {
        var cp = store.GetCheckpoint("tbl_items");
        var lastTs = cp?.LastCursorValue ?? "1970-01-01 00:00:00";
        var lastPk = cp?.LastPk ?? 0;

        await using var cmd = conn.CreateCommand();
        cmd.CommandText = """
            SELECT item_code, item_sku, item_title, cat_name, unit_price, cost_price, is_active,
                   DATE_FORMAT(updated_at, '%Y-%m-%d %H:%i:%s') AS updated_at_str
            FROM tbl_items
            WHERE updated_at > @lastTs OR (updated_at = @lastTs AND item_code > @lastPk)
            ORDER BY updated_at ASC, item_code ASC
            LIMIT 250;
            """;
        cmd.Parameters.AddWithValue("@lastTs", lastTs);
        cmd.Parameters.AddWithValue("@lastPk", lastPk);

        var maxTs = lastTs;
        var maxPk = lastPk;
        await using var reader = await cmd.ExecuteReaderAsync(ct);
        while (await reader.ReadAsync(ct))
        {
            var id = reader.GetInt64("item_code");
            var ts = reader.GetString("updated_at_str");
            if (string.CompareOrdinal(ts, maxTs) > 0 || (ts == maxTs && id > maxPk))
            {
                maxTs = ts;
                maxPk = id;
            }

            var payload = new Dictionary<string, object?>
            {
                ["item_code"] = id,
                ["item_sku"] = reader.GetString("item_sku"),
                ["item_title"] = reader.GetString("item_title"),
                ["cat_name"] = reader.IsDBNull(reader.GetOrdinal("cat_name")) ? null : reader.GetString("cat_name"),
                ["unit_price"] = reader.GetDecimal("unit_price").ToString("0.0000", CultureInfo.InvariantCulture),
                ["cost_price"] = reader.IsDBNull(reader.GetOrdinal("cost_price"))
                    ? null
                    : reader.GetDecimal("cost_price").ToString("0.0000", CultureInfo.InvariantCulture),
                ["is_active"] = reader.GetBoolean("is_active") ? 1 : 0,
                ["updated_at"] = ts,
            };

            events.Add(BuildEvent("product", id.ToString(CultureInfo.InvariantCulture), payload, "tbl_items", "updated_at", ts));
        }

        if (maxTs != lastTs || maxPk != lastPk)
        {
            checkpoints.Add(new SyncCheckpoint("tbl_items", "updated_at", maxTs, maxPk));
        }
    }

    private static async Task CaptureStockAsync(
        MySqlConnection conn,
        SqliteOutboxStore store,
        List<CapturedEvent> events,
        List<SyncCheckpoint> checkpoints,
        CancellationToken ct)
    {
        var cp = store.GetCheckpoint("tbl_stock_qty");
        var lastTs = cp?.LastCursorValue ?? "1970-01-01 00:00:00";
        var lastComposite = cp?.LastPk ?? 0;

        await using var cmd = conn.CreateCommand();
        cmd.CommandText = """
            SELECT wh_id, item_code, qty_on_hand, qty_reserved,
                   DATE_FORMAT(last_changed_at, '%Y-%m-%d %H:%i:%s') AS changed_at_str,
                   ((wh_id * 1000000) + item_code) AS composite_pk
            FROM tbl_stock_qty
            WHERE last_changed_at > @lastTs OR (last_changed_at = @lastTs AND ((wh_id * 1000000) + item_code) > @lastPk)
            ORDER BY last_changed_at ASC, wh_id ASC, item_code ASC
            LIMIT 250;
            """;
        cmd.Parameters.AddWithValue("@lastTs", lastTs);
        cmd.Parameters.AddWithValue("@lastPk", lastComposite);

        var maxTs = lastTs;
        var maxComposite = lastComposite;
        await using var reader = await cmd.ExecuteReaderAsync(ct);
        while (await reader.ReadAsync(ct))
        {
            var whId = reader.GetInt64("wh_id");
            var itemCode = reader.GetInt64("item_code");
            var compPk = reader.GetInt64("composite_pk");
            var ts = reader.GetString("changed_at_str");
            if (string.CompareOrdinal(ts, maxTs) > 0 || (ts == maxTs && compPk > maxComposite))
            {
                maxTs = ts;
                maxComposite = compPk;
            }

            var extId = $"{whId}-{itemCode}";
            var payload = new Dictionary<string, object?>
            {
                ["wh_id"] = whId,
                ["item_code"] = itemCode,
                ["qty_on_hand"] = reader.GetDecimal("qty_on_hand").ToString("0.0000", CultureInfo.InvariantCulture),
                ["qty_reserved"] = reader.GetDecimal("qty_reserved").ToString("0.0000", CultureInfo.InvariantCulture),
                ["last_changed_at"] = ts,
            };

            events.Add(BuildEvent("inventory_balance", extId, payload, "tbl_stock_qty", "last_changed_at", ts));
        }

        if (maxTs != lastTs || maxComposite != lastComposite)
        {
            checkpoints.Add(new SyncCheckpoint("tbl_stock_qty", "last_changed_at", maxTs, maxComposite));
        }
    }

    private static async Task CaptureInvoicesAsync(
        MySqlConnection conn,
        SqliteOutboxStore store,
        List<CapturedEvent> events,
        List<SyncCheckpoint> checkpoints,
        CancellationToken ct)
    {
        var cp = store.GetCheckpoint("tbl_invoices");
        var lastTs = cp?.LastCursorValue ?? "1970-01-01 00:00:00";
        var lastPk = cp?.LastPk ?? 0;

        var rawInvoices = new List<(long InvId, string UpdatedAtStr, Dictionary<string, object?> Payload)>();

        await using (var cmd = conn.CreateCommand())
        {
            cmd.CommandText = """
                SELECT inv_id, inv_number, br_id, client_no, inv_status,
                       gross_amt, disc_amt, tax_amt, net_amt, paid_amt, currency_code,
                       DATE_FORMAT(created_at, '%Y-%m-%d %H:%i:%s') AS created_at_str,
                       DATE_FORMAT(updated_at, '%Y-%m-%d %H:%i:%s') AS updated_at_str
                FROM tbl_invoices
                WHERE updated_at > @lastTs OR (updated_at = @lastTs AND inv_id > @lastPk)
                ORDER BY updated_at ASC, inv_id ASC
                LIMIT 200;
                """;
            cmd.Parameters.AddWithValue("@lastTs", lastTs);
            cmd.Parameters.AddWithValue("@lastPk", lastPk);

            await using var reader = await cmd.ExecuteReaderAsync(ct);
            while (await reader.ReadAsync(ct))
            {
                var invId = reader.GetInt64("inv_id");
                var updatedStr = reader.GetString("updated_at_str");
                var payload = new Dictionary<string, object?>
                {
                    ["inv_id"] = invId,
                    ["inv_number"] = reader.GetString("inv_number"),
                    ["br_id"] = reader.GetInt64("br_id"),
                    ["client_no"] = reader.IsDBNull(reader.GetOrdinal("client_no")) ? null : reader.GetInt64("client_no"),
                    ["inv_status"] = reader.GetString("inv_status"),
                    ["gross_amt"] = reader.GetDecimal("gross_amt").ToString("0.0000", CultureInfo.InvariantCulture),
                    ["disc_amt"] = reader.GetDecimal("disc_amt").ToString("0.0000", CultureInfo.InvariantCulture),
                    ["tax_amt"] = reader.GetDecimal("tax_amt").ToString("0.0000", CultureInfo.InvariantCulture),
                    ["net_amt"] = reader.GetDecimal("net_amt").ToString("0.0000", CultureInfo.InvariantCulture),
                    ["paid_amt"] = reader.GetDecimal("paid_amt").ToString("0.0000", CultureInfo.InvariantCulture),
                    ["currency_code"] = reader.GetString("currency_code"),
                    ["created_at"] = reader.GetString("created_at_str"),
                    ["updated_at"] = updatedStr,
                };
                rawInvoices.Add((invId, updatedStr, payload));
            }
        }

        var maxTs = lastTs;
        var maxPk = lastPk;

        foreach (var (invId, ts, payload) in rawInvoices)
        {
            if (string.CompareOrdinal(ts, maxTs) > 0 || (ts == maxTs && invId > maxPk))
            {
                maxTs = ts;
                maxPk = invId;
            }

            var lines = new List<Dictionary<string, object?>>();
            await using var lineCmd = conn.CreateCommand();
            lineCmd.CommandText = """
                SELECT line_id, inv_id, item_code, qty, unit_price, line_total
                FROM tbl_invoice_lines
                WHERE inv_id = @invId
                ORDER BY line_id ASC;
                """;
            lineCmd.Parameters.AddWithValue("@invId", invId);

            await using var lineReader = await lineCmd.ExecuteReaderAsync(ct);
            while (await lineReader.ReadAsync(ct))
            {
                lines.Add(new Dictionary<string, object?>
                {
                    ["line_id"] = lineReader.GetInt64("line_id"),
                    ["inv_id"] = lineReader.GetInt64("inv_id"),
                    ["item_code"] = lineReader.GetInt64("item_code"),
                    ["qty"] = lineReader.GetDecimal("qty").ToString("0.0000", CultureInfo.InvariantCulture),
                    ["unit_price"] = lineReader.GetDecimal("unit_price").ToString("0.0000", CultureInfo.InvariantCulture),
                    ["line_total"] = lineReader.GetDecimal("line_total").ToString("0.0000", CultureInfo.InvariantCulture),
                });
            }

            payload["items"] = lines;
            events.Add(BuildEvent("order", invId.ToString(CultureInfo.InvariantCulture), payload, "tbl_invoices", "updated_at", ts));
        }

        if (maxTs != lastTs || maxPk != lastPk)
        {
            checkpoints.Add(new SyncCheckpoint("tbl_invoices", "updated_at", maxTs, maxPk));
        }
    }

    public async Task<CaptureResult> CaptureFromMappingsAsync(
        string mysqlConnectionString,
        IReadOnlyList<RemoteFieldMapping> fieldMappings,
        SqliteOutboxStore store,
        CancellationToken cancellationToken)
    {
        if (fieldMappings.Count == 0 ||
            fieldMappings.All(m => DefaultAllowedTables.Contains(m.SourceTable)))
        {
            var tables = fieldMappings.Count > 0
                ? fieldMappings.Select(m => m.SourceTable).Where(IsAllowedTable).ToHashSet(StringComparer.OrdinalIgnoreCase)
                : DefaultAllowedTables;
            if (tables.Count == 0)
            {
                tables = DefaultAllowedTables;
            }

            return await CaptureIncrementalAsync(mysqlConnectionString, tables, store, cancellationToken);
        }

        var events = new List<CapturedEvent>();
        var checkpoints = new List<SyncCheckpoint>();

        await using var conn = new MySqlConnection(mysqlConnectionString);
        await conn.OpenAsync(cancellationToken);

        var discoveredColumns = await LoadDiscoveredColumnsAsync(conn, cancellationToken);

        await CaptureMappedFlatEntityAsync(conn, discoveredColumns, fieldMappings, store, events, checkpoints, "branch", ["external_id", "code"], cancellationToken);
        await CaptureMappedFlatEntityAsync(conn, discoveredColumns, fieldMappings, store, events, checkpoints, "warehouse", ["external_id", "code"], cancellationToken);
        await CaptureMappedFlatEntityAsync(conn, discoveredColumns, fieldMappings, store, events, checkpoints, "customer", ["external_id", "code"], cancellationToken);
        await CaptureMappedFlatEntityAsync(conn, discoveredColumns, fieldMappings, store, events, checkpoints, "product", ["external_id", "sku"], cancellationToken);
        await CaptureMappedInventoryAsync(conn, discoveredColumns, fieldMappings, store, events, checkpoints, cancellationToken);
        await CaptureMappedOrdersAsync(conn, discoveredColumns, fieldMappings, store, events, checkpoints, cancellationToken);

        return new CaptureResult(events, checkpoints);
    }

    private static async Task<Dictionary<string, HashSet<string>>> LoadDiscoveredColumnsAsync(MySqlConnection conn, CancellationToken ct)
    {
        var map = new Dictionary<string, HashSet<string>>(StringComparer.OrdinalIgnoreCase);
        await using var cmd = conn.CreateCommand();
        cmd.CommandText = """
            SELECT TABLE_NAME, COLUMN_NAME
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE();
            """;
        await using var reader = await cmd.ExecuteReaderAsync(ct);
        while (await reader.ReadAsync(ct))
        {
            var t = reader.GetString(0);
            var c = reader.GetString(1);
            if (!map.TryGetValue(t, out var set))
            {
                set = new HashSet<string>(StringComparer.OrdinalIgnoreCase);
                map[t] = set;
            }
            set.Add(c);
        }
        return map;
    }

    public static async Task<Dictionary<string, Dictionary<string, string>>> DiscoverSchemaSnapshotAsync(
        string mysqlConnectionString,
        CancellationToken ct)
    {
        var raw = new List<(string Table, string Column, string DataType)>();
        await using var conn = new MySqlConnection(mysqlConnectionString);
        await conn.OpenAsync(ct);

        await using var cmd = conn.CreateCommand();
        cmd.CommandText = """
            SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
            ORDER BY TABLE_NAME, ORDINAL_POSITION;
            """;

        await using var reader = await cmd.ExecuteReaderAsync(ct);
        while (await reader.ReadAsync(ct))
        {
            var tableName = reader.IsDBNull(0) ? string.Empty : reader.GetString(0);
            var colName = reader.IsDBNull(1) ? string.Empty : reader.GetString(1);
            var dataType = reader.IsDBNull(2) ? "varchar" : reader.GetString(2);
            raw.Add((tableName, colName, dataType));
        }

        return SanitizeDiscoveredSchema(raw);
    }

    public static Dictionary<string, Dictionary<string, string>> SanitizeDiscoveredSchema(
        IEnumerable<(string Table, string Column, string DataType)> rows)
    {
        var schema = new Dictionary<string, Dictionary<string, string>>(StringComparer.OrdinalIgnoreCase);
        foreach (var (tableName, colName, dataType) in rows)
        {
            if (!IsValidSqlIdentifier(tableName) || !IsValidSqlIdentifier(colName))
            {
                continue;
            }

            if (!schema.TryGetValue(tableName, out var cols))
            {
                cols = new Dictionary<string, string>(StringComparer.OrdinalIgnoreCase);
                schema[tableName] = cols;
            }

            cols[colName] = string.IsNullOrWhiteSpace(dataType) ? "varchar" : dataType.Trim().ToLowerInvariant();
        }

        return schema;
    }

    public static string ComputeSchemaHash(IReadOnlyDictionary<string, Dictionary<string, string>> tables)
    {
        var ordered = new SortedDictionary<string, SortedDictionary<string, string>>(StringComparer.Ordinal);
        foreach (var (tbl, cols) in tables)
        {
            var sortedCols = new SortedDictionary<string, string>(StringComparer.Ordinal);
            foreach (var (col, typ) in cols)
            {
                sortedCols[col] = typ;
            }
            ordered[tbl] = sortedCols;
        }

        var json = JsonSerializer.Serialize(ordered);
        return Convert.ToHexString(SHA256.HashData(Encoding.UTF8.GetBytes(json))).ToLowerInvariant();
    }

    private static string? ResolveSafeColumn(
        IReadOnlyDictionary<string, HashSet<string>> schema,
        string table,
        string? candidate)
    {
        if (!IsValidSqlIdentifier(table) || !IsValidSqlIdentifier(candidate))
        {
            return null;
        }
        if (!schema.TryGetValue(table, out var cols) || !cols.Contains(candidate!))
        {
            return null;
        }
        return candidate!;
    }

    private static async Task CaptureMappedFlatEntityAsync(
        MySqlConnection conn,
        IReadOnlyDictionary<string, HashSet<string>> schema,
        IReadOnlyList<RemoteFieldMapping> mappings,
        SqliteOutboxStore store,
        List<CapturedEvent> events,
        List<SyncCheckpoint> checkpoints,
        string entityType,
        string[] idFieldPriority,
        CancellationToken ct)
    {
        var entityMaps = mappings.Where(m => string.Equals(m.CanonicalEntity, entityType, StringComparison.OrdinalIgnoreCase)).ToList();
        if (entityMaps.Count == 0)
        {
            return;
        }

        var table = entityMaps[0].SourceTable;
        if (!IsValidSqlIdentifier(table) || !schema.ContainsKey(table))
        {
            return;
        }

        string? idCol = null;
        foreach (var f in idFieldPriority)
        {
            idCol = ResolveSafeColumn(schema, table, entityMaps.FirstOrDefault(m => m.CanonicalField == f)?.SourceColumn);
            if (idCol is not null) break;
        }
        idCol ??= ResolveSafeColumn(schema, table, entityMaps[0].SourceColumn);
        if (idCol is null) return;

        var cursorCol = ResolveSafeColumn(schema, table, entityMaps.FirstOrDefault(m => m.CanonicalField == "source_updated_at")?.SourceColumn) ?? idCol;
        var selectCols = entityMaps
            .Select(m => ResolveSafeColumn(schema, table, m.SourceColumn))
            .Where(c => c is not null)
            .Select(c => c!)
            .Concat([idCol, cursorCol])
            .Distinct(StringComparer.OrdinalIgnoreCase)
            .ToList();

        var cp = store.GetCheckpoint(table);
        var lastVal = cp?.LastCursorValue ?? string.Empty;

        var colsSql = string.Join(", ", selectCols.Select(c => $"`{c}`"));
        await using var cmd = conn.CreateCommand();
        if (!string.IsNullOrEmpty(lastVal))
        {
            var op = string.Equals(cursorCol, idCol, StringComparison.OrdinalIgnoreCase) ? ">" : ">=";
            cmd.CommandText = $"SELECT {colsSql} FROM `{table}` WHERE `{cursorCol}` {op} @lastVal ORDER BY `{cursorCol}` ASC, `{idCol}` ASC LIMIT 250;";
            cmd.Parameters.AddWithValue("@lastVal", lastVal);
        }
        else
        {
            cmd.CommandText = $"SELECT {colsSql} FROM `{table}` ORDER BY `{cursorCol}` ASC, `{idCol}` ASC LIMIT 250;";
        }

        string maxCursor = lastVal;
        await using var reader = await cmd.ExecuteReaderAsync(ct);
        while (await reader.ReadAsync(ct))
        {
            var payload = ReadRowDictionary(reader, selectCols);
            var extId = Convert.ToString(payload[idCol], CultureInfo.InvariantCulture) ?? string.Empty;
            var cursorVal = FormatCursorValue(payload[cursorCol]);
            if (string.IsNullOrEmpty(extId)) continue;

            if (string.IsNullOrEmpty(maxCursor) || string.CompareOrdinal(cursorVal, maxCursor) > 0)
            {
                maxCursor = cursorVal;
            }

            events.Add(BuildEvent(entityType, extId, payload, table, cursorCol, cursorVal));
        }

        if (!string.IsNullOrEmpty(maxCursor) && maxCursor != lastVal)
        {
            checkpoints.Add(new SyncCheckpoint(table, cursorCol, maxCursor, 0));
        }
    }

    private static async Task CaptureMappedInventoryAsync(
        MySqlConnection conn,
        IReadOnlyDictionary<string, HashSet<string>> schema,
        IReadOnlyList<RemoteFieldMapping> mappings,
        SqliteOutboxStore store,
        List<CapturedEvent> events,
        List<SyncCheckpoint> checkpoints,
        CancellationToken ct)
    {
        var entityMaps = mappings.Where(m => string.Equals(m.CanonicalEntity, "inventory_balance", StringComparison.OrdinalIgnoreCase)).ToList();
        if (entityMaps.Count == 0) return;

        var table = entityMaps[0].SourceTable;
        if (!IsValidSqlIdentifier(table) || !schema.ContainsKey(table)) return;

        var whCol = ResolveSafeColumn(schema, table, entityMaps.FirstOrDefault(m => m.CanonicalField == "warehouse_external_id")?.SourceColumn);
        var prodCol = ResolveSafeColumn(schema, table, entityMaps.FirstOrDefault(m => m.CanonicalField == "product_external_id")?.SourceColumn);
        if (whCol is null || prodCol is null) return;

        var cursorCol = ResolveSafeColumn(schema, table, entityMaps.FirstOrDefault(m => m.CanonicalField == "source_updated_at")?.SourceColumn) ?? prodCol;
        var selectCols = entityMaps
            .Select(m => ResolveSafeColumn(schema, table, m.SourceColumn))
            .Where(c => c is not null)
            .Select(c => c!)
            .Concat([whCol, prodCol, cursorCol])
            .Distinct(StringComparer.OrdinalIgnoreCase)
            .ToList();

        var cp = store.GetCheckpoint(table);
        var lastVal = cp?.LastCursorValue ?? string.Empty;
        var colsSql = string.Join(", ", selectCols.Select(c => $"`{c}`"));

        await using var cmd = conn.CreateCommand();
        if (!string.IsNullOrEmpty(lastVal))
        {
            cmd.CommandText = $"SELECT {colsSql} FROM `{table}` WHERE `{cursorCol}` >= @lastVal ORDER BY `{cursorCol}` ASC, `{whCol}` ASC, `{prodCol}` ASC LIMIT 250;";
            cmd.Parameters.AddWithValue("@lastVal", lastVal);
        }
        else
        {
            cmd.CommandText = $"SELECT {colsSql} FROM `{table}` ORDER BY `{cursorCol}` ASC, `{whCol}` ASC, `{prodCol}` ASC LIMIT 250;";
        }

        string maxCursor = lastVal;
        await using var reader = await cmd.ExecuteReaderAsync(ct);
        while (await reader.ReadAsync(ct))
        {
            var payload = ReadRowDictionary(reader, selectCols);
            var whVal = Convert.ToString(payload[whCol], CultureInfo.InvariantCulture) ?? string.Empty;
            var prodVal = Convert.ToString(payload[prodCol], CultureInfo.InvariantCulture) ?? string.Empty;
            var cursorVal = FormatCursorValue(payload[cursorCol]);
            if (string.IsNullOrEmpty(whVal) || string.IsNullOrEmpty(prodVal)) continue;

            if (string.IsNullOrEmpty(maxCursor) || string.CompareOrdinal(cursorVal, maxCursor) > 0)
            {
                maxCursor = cursorVal;
            }

            var sep = (whVal.Contains('-') || !whVal.All(char.IsDigit)) ? "|" : "-";
            var extId = $"{whVal}{sep}{prodVal}";
            events.Add(BuildEvent("inventory_balance", extId, payload, table, cursorCol, cursorVal));
        }

        if (!string.IsNullOrEmpty(maxCursor) && maxCursor != lastVal)
        {
            checkpoints.Add(new SyncCheckpoint(table, cursorCol, maxCursor, 0));
        }
    }

    private static async Task CaptureMappedOrdersAsync(
        MySqlConnection conn,
        IReadOnlyDictionary<string, HashSet<string>> schema,
        IReadOnlyList<RemoteFieldMapping> mappings,
        SqliteOutboxStore store,
        List<CapturedEvent> events,
        List<SyncCheckpoint> checkpoints,
        CancellationToken ct)
    {
        var orderMaps = mappings.Where(m => string.Equals(m.CanonicalEntity, "order", StringComparison.OrdinalIgnoreCase)).ToList();
        var itemMaps = mappings.Where(m => string.Equals(m.CanonicalEntity, "order_item", StringComparison.OrdinalIgnoreCase)).ToList();
        if (orderMaps.Count == 0) return;

        var orderTable = orderMaps[0].SourceTable;
        if (!IsValidSqlIdentifier(orderTable) || !schema.ContainsKey(orderTable)) return;

        var orderIdCol = ResolveSafeColumn(schema, orderTable, orderMaps.FirstOrDefault(m => m.CanonicalField == "external_id")?.SourceColumn)
            ?? ResolveSafeColumn(schema, orderTable, orderMaps.FirstOrDefault(m => m.CanonicalField == "order_number")?.SourceColumn);
        if (orderIdCol is null) return;

        var orderCursorCol = ResolveSafeColumn(schema, orderTable, orderMaps.FirstOrDefault(m => m.CanonicalField == "source_updated_at")?.SourceColumn)
            ?? ResolveSafeColumn(schema, orderTable, orderMaps.FirstOrDefault(m => m.CanonicalField == "placed_at")?.SourceColumn)
            ?? orderIdCol;

        var orderCols = orderMaps
            .Select(m => ResolveSafeColumn(schema, orderTable, m.SourceColumn))
            .Where(c => c is not null)
            .Select(c => c!)
            .Concat([orderIdCol, orderCursorCol])
            .Distinct(StringComparer.OrdinalIgnoreCase)
            .ToList();

        var cp = store.GetCheckpoint(orderTable);
        var lastVal = cp?.LastCursorValue ?? string.Empty;
        var colsSql = string.Join(", ", orderCols.Select(c => $"`{c}`"));

        var rawOrders = new List<(object RawId, string ExtId, string CursorVal, Dictionary<string, object?> Payload)>();
        await using (var cmd = conn.CreateCommand())
        {
            if (!string.IsNullOrEmpty(lastVal))
            {
                var op = string.Equals(orderCursorCol, orderIdCol, StringComparison.OrdinalIgnoreCase) ? ">" : ">=";
                cmd.CommandText = $"SELECT {colsSql} FROM `{orderTable}` WHERE `{orderCursorCol}` {op} @lastVal ORDER BY `{orderCursorCol}` ASC, `{orderIdCol}` ASC LIMIT 200;";
                cmd.Parameters.AddWithValue("@lastVal", lastVal);
            }
            else
            {
                cmd.CommandText = $"SELECT {colsSql} FROM `{orderTable}` ORDER BY `{orderCursorCol}` ASC, `{orderIdCol}` ASC LIMIT 200;";
            }

            await using var reader = await cmd.ExecuteReaderAsync(ct);
            while (await reader.ReadAsync(ct))
            {
                var payload = ReadRowDictionary(reader, orderCols);
                var rawId = payload[orderIdCol];
                var extId = Convert.ToString(rawId, CultureInfo.InvariantCulture) ?? string.Empty;
                var cursorVal = FormatCursorValue(payload[orderCursorCol]);
                if (rawId is not null && !string.IsNullOrEmpty(extId))
                {
                    rawOrders.Add((rawId, extId, cursorVal, payload));
                }
            }
        }

        var itemTable = itemMaps.FirstOrDefault()?.SourceTable;
        var validItemTable = itemTable is not null && IsValidSqlIdentifier(itemTable) && schema.ContainsKey(itemTable);
        var itemOrderCol = validItemTable ? ResolveSafeColumn(schema, itemTable!, itemMaps.FirstOrDefault(m => m.CanonicalField == "order_external_id")?.SourceColumn) : null;
        var itemCols = validItemTable
            ? itemMaps.Select(m => ResolveSafeColumn(schema, itemTable!, m.SourceColumn)).Where(c => c is not null).Select(c => c!).Distinct(StringComparer.OrdinalIgnoreCase).ToList()
            : [];

        string maxCursor = lastVal;
        foreach (var (rawId, extId, cursorVal, payload) in rawOrders)
        {
            if (string.IsNullOrEmpty(maxCursor) || string.CompareOrdinal(cursorVal, maxCursor) > 0)
            {
                maxCursor = cursorVal;
            }

            var lines = new List<Dictionary<string, object?>>();
            if (validItemTable && itemOrderCol is not null && itemCols.Count > 0)
            {
                var itemColsSql = string.Join(", ", itemCols.Select(c => $"`{c}`"));
                await using var lineCmd = conn.CreateCommand();
                lineCmd.CommandText = $"SELECT {itemColsSql} FROM `{itemTable}` WHERE `{itemOrderCol}` = @orderId;";
                lineCmd.Parameters.AddWithValue("@orderId", rawId);

                await using var lineReader = await lineCmd.ExecuteReaderAsync(ct);
                while (await lineReader.ReadAsync(ct))
                {
                    lines.Add(ReadRowDictionary(lineReader, itemCols));
                }
            }

            payload["items"] = lines;
            events.Add(BuildEvent("order", extId, payload, orderTable, orderCursorCol, cursorVal));
        }

        if (!string.IsNullOrEmpty(maxCursor) && maxCursor != lastVal)
        {
            checkpoints.Add(new SyncCheckpoint(orderTable, orderCursorCol, maxCursor, 0));
        }
    }

    private static Dictionary<string, object?> ReadRowDictionary(MySqlDataReader reader, IReadOnlyList<string> cols)
    {
        var dict = new Dictionary<string, object?>(StringComparer.OrdinalIgnoreCase);
        foreach (var c in cols)
        {
            var ord = reader.GetOrdinal(c);
            if (reader.IsDBNull(ord))
            {
                dict[c] = null;
                continue;
            }

            var val = reader.GetValue(ord);
            dict[c] = val switch
            {
                decimal d => d.ToString("0.0000", CultureInfo.InvariantCulture),
                DateTime dt => dt.ToString("yyyy-MM-dd HH:mm:ss", CultureInfo.InvariantCulture),
                bool b => b ? 1 : 0,
                _ => val,
            };
        }
        return dict;
    }

    private static string FormatCursorValue(object? val)
        => val switch
        {
            null => string.Empty,
            DateTime dt => dt.ToString("yyyy-MM-dd HH:mm:ss", CultureInfo.InvariantCulture),
            _ => Convert.ToString(val, CultureInfo.InvariantCulture) ?? string.Empty,
        };

    public static CapturedEvent BuildEvent(
        string entityType,
        string externalId,
        Dictionary<string, object?> payload,
        string cursorTable,
        string cursorColumn,
        string cursorValue)
    {
        var canonicalJson = JsonSerializer.Serialize(payload);
        var hash = Convert.ToHexString(SHA256.HashData(Encoding.UTF8.GetBytes(canonicalJson))).ToLowerInvariant();
        var eventId = $"{entityType}:{externalId}:{hash[..16]}";

        return new CapturedEvent(
            EventId: eventId,
            EntityType: entityType,
            ExternalId: externalId,
            Payload: payload,
            CursorTable: cursorTable,
            CursorColumn: cursorColumn,
            CursorValue: cursorValue
        );
    }
}
