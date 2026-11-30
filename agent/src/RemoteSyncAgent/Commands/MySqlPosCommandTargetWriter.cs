using System.Globalization;
using System.Text.Json;
using MySqlConnector;
using RemoteSyncAgent.Capture;
using RemoteSyncAgent.Transport;

namespace RemoteSyncAgent.Commands;

public sealed record CommandWriteOutcome(
    bool Success,
    string? ErrorCode,
    string? ErrorMessage,
    Dictionary<string, object?>? Result
);

public interface ICommandTargetWriter
{
    Task<CommandWriteOutcome> ExecuteWriteAsync(
        string writeConnectionString,
        PendingCommandEnvelope command,
        CancellationToken ct);
}

public interface ISchemaAwareCommandTargetWriter : ICommandTargetWriter
{
    Task<CommandWriteOutcome> ExecuteWriteAsync(
        string writeConnectionString,
        PendingCommandEnvelope command,
        IReadOnlyList<RemoteFieldMapping>? fieldMappings,
        CancellationToken ct);
}

public sealed class MySqlPosCommandTargetWriter : ISchemaAwareCommandTargetWriter
{
    public Task<CommandWriteOutcome> ExecuteWriteAsync(
        string writeConnectionString,
        PendingCommandEnvelope command,
        CancellationToken ct)
        => ExecuteWriteAsync(writeConnectionString, command, null, ct);

    public async Task<CommandWriteOutcome> ExecuteWriteAsync(
        string writeConnectionString,
        PendingCommandEnvelope command,
        IReadOnlyList<RemoteFieldMapping>? fieldMappings,
        CancellationToken ct)
    {
        await using var conn = new MySqlConnection(writeConnectionString);
        await conn.OpenAsync(ct);
        await using var tx = await conn.BeginTransactionAsync(ct);

        try
        {
            CommandWriteOutcome outcome = command.CommandType switch
            {
                "product.price.update" => await UpdateProductPriceAsync(conn, tx, command, fieldMappings, ct),
                "order.status.update" => await UpdateOrderStatusAsync(conn, tx, command, fieldMappings, ct),
                "inventory.stock.adjust" => await AdjustInventoryStockAsync(conn, tx, command, fieldMappings, ct),
                _ => new CommandWriteOutcome(false, "UNSUPPORTED_COMMAND", $"Unsupported command type [{command.CommandType}].", null),
            };

            if (outcome.Success)
            {
                await tx.CommitAsync(ct);
            }
            else
            {
                await tx.RollbackAsync(ct);
            }

            return outcome;
        }
        catch (Exception ex)
        {
            await tx.RollbackAsync(ct);
            return new CommandWriteOutcome(false, "MYSQL_WRITE_ERROR", ex.Message, null);
        }
    }

    private static (string Table, string IdCol, string PriceCol, string? UpdatedCol) ResolveProductWriteSchema(IReadOnlyList<RemoteFieldMapping>? mappings)
    {
        var prodMaps = mappings?.Where(m => string.Equals(m.CanonicalEntity, "product", StringComparison.OrdinalIgnoreCase)).ToList();
        if (prodMaps is null || prodMaps.Count == 0 || prodMaps.All(m => m.SourceTable == "tbl_items"))
        {
            return ("tbl_items", "item_code", "unit_price", "updated_at");
        }

        var table = prodMaps[0].SourceTable;
        var idCol = prodMaps.FirstOrDefault(m => m.CanonicalField == "external_id")?.SourceColumn
            ?? prodMaps.FirstOrDefault(m => m.CanonicalField == "sku")?.SourceColumn
            ?? "prod_id";
        var priceCol = prodMaps.FirstOrDefault(m => m.CanonicalField == "base_price")?.SourceColumn ?? "sell_price_yer";
        var updatedCol = prodMaps.FirstOrDefault(m => m.CanonicalField == "source_updated_at")?.SourceColumn;

        if (!IncrementalPollingCaptureProvider.IsValidSqlIdentifier(table) ||
            !IncrementalPollingCaptureProvider.IsValidSqlIdentifier(idCol) ||
            !IncrementalPollingCaptureProvider.IsValidSqlIdentifier(priceCol) ||
            (updatedCol is not null && !IncrementalPollingCaptureProvider.IsValidSqlIdentifier(updatedCol)))
        {
            throw new InvalidOperationException("Unsafe SQL identifier in remote product write mapping.");
        }

        return (table, idCol, priceCol, updatedCol);
    }

    private static (string Table, string IdCol, string StatusCol, string? UpdatedCol) ResolveOrderWriteSchema(IReadOnlyList<RemoteFieldMapping>? mappings)
    {
        var ordMaps = mappings?.Where(m => string.Equals(m.CanonicalEntity, "order", StringComparison.OrdinalIgnoreCase)).ToList();
        if (ordMaps is null || ordMaps.Count == 0 || ordMaps.All(m => m.SourceTable == "tbl_invoices"))
        {
            return ("tbl_invoices", "inv_id", "inv_status", "updated_at");
        }

        var table = ordMaps[0].SourceTable;
        var idCol = ordMaps.FirstOrDefault(m => m.CanonicalField == "external_id")?.SourceColumn
            ?? ordMaps.FirstOrDefault(m => m.CanonicalField == "order_number")?.SourceColumn
            ?? "sale_id";
        var statusCol = ordMaps.FirstOrDefault(m => m.CanonicalField == "status")?.SourceColumn ?? "sale_status";
        var updatedCol = ordMaps.FirstOrDefault(m => m.CanonicalField == "source_updated_at")?.SourceColumn;

        if (!IncrementalPollingCaptureProvider.IsValidSqlIdentifier(table) ||
            !IncrementalPollingCaptureProvider.IsValidSqlIdentifier(idCol) ||
            !IncrementalPollingCaptureProvider.IsValidSqlIdentifier(statusCol) ||
            (updatedCol is not null && !IncrementalPollingCaptureProvider.IsValidSqlIdentifier(updatedCol)))
        {
            throw new InvalidOperationException("Unsafe SQL identifier in remote order write mapping.");
        }

        return (table, idCol, statusCol, updatedCol);
    }

    private static (string Table, string WhCol, string ProdCol, string QtyCol, string? UpdatedCol) ResolveStockWriteSchema(IReadOnlyList<RemoteFieldMapping>? mappings)
    {
        var stkMaps = mappings?.Where(m => string.Equals(m.CanonicalEntity, "inventory_balance", StringComparison.OrdinalIgnoreCase)).ToList();
        if (stkMaps is null || stkMaps.Count == 0 || stkMaps.All(m => m.SourceTable == "tbl_stock_qty"))
        {
            return ("tbl_stock_qty", "wh_id", "item_code", "qty_on_hand", "last_changed_at");
        }

        var table = stkMaps[0].SourceTable;
        var whCol = stkMaps.FirstOrDefault(m => m.CanonicalField == "warehouse_external_id")?.SourceColumn ?? "wh_key";
        var prodCol = stkMaps.FirstOrDefault(m => m.CanonicalField == "product_external_id")?.SourceColumn ?? "prod_id";
        var qtyCol = stkMaps.FirstOrDefault(m => m.CanonicalField == "on_hand")?.SourceColumn ?? "on_hand_qty";
        var updatedCol = stkMaps.FirstOrDefault(m => m.CanonicalField == "source_updated_at")?.SourceColumn;

        if (!IncrementalPollingCaptureProvider.IsValidSqlIdentifier(table) ||
            !IncrementalPollingCaptureProvider.IsValidSqlIdentifier(whCol) ||
            !IncrementalPollingCaptureProvider.IsValidSqlIdentifier(prodCol) ||
            !IncrementalPollingCaptureProvider.IsValidSqlIdentifier(qtyCol) ||
            (updatedCol is not null && !IncrementalPollingCaptureProvider.IsValidSqlIdentifier(updatedCol)))
        {
            throw new InvalidOperationException("Unsafe SQL identifier in remote stock write mapping.");
        }

        return (table, whCol, prodCol, qtyCol, updatedCol);
    }

    private static async Task<CommandWriteOutcome> UpdateProductPriceAsync(
        MySqlConnection conn,
        MySqlTransaction tx,
        PendingCommandEnvelope command,
        IReadOnlyList<RemoteFieldMapping>? fieldMappings,
        CancellationToken ct)
    {
        if (string.IsNullOrWhiteSpace(command.TargetExternalId))
        {
            return new CommandWriteOutcome(false, "INVALID_TARGET_ID", "Missing external product identifier.", null);
        }

        var (table, idCol, priceCol, updatedCol) = ResolveProductWriteSchema(fieldMappings);
        object targetParam = long.TryParse(command.TargetExternalId, NumberStyles.Integer, CultureInfo.InvariantCulture, out var numericId)
            ? numericId
            : command.TargetExternalId;

        var expectedStr = GetJsonString(command.Precondition, "unit_price");
        var newPriceStr = GetJsonString(command.Payload, "new_unit_price");
        if (!decimal.TryParse(expectedStr, NumberStyles.Number, CultureInfo.InvariantCulture, out var expectedPrice) ||
            !decimal.TryParse(newPriceStr, NumberStyles.Number, CultureInfo.InvariantCulture, out var newPrice) ||
            newPrice <= 0m)
        {
            return new CommandWriteOutcome(false, "INVALID_PAYLOAD", "Invalid precondition or new_unit_price.", null);
        }

        await using var selectCmd = conn.CreateCommand();
        selectCmd.Transaction = tx;
        selectCmd.CommandText = $"SELECT `{priceCol}` FROM `{table}` WHERE `{idCol}` = @targetId FOR UPDATE;";
        selectCmd.Parameters.AddWithValue("@targetId", targetParam);
        var currentObj = await selectCmd.ExecuteScalarAsync(ct);
        if (currentObj is null or DBNull)
        {
            return new CommandWriteOutcome(false, "TARGET_NOT_FOUND", $"Item #{command.TargetExternalId} not found in source.", null);
        }

        var currentPrice = Convert.ToDecimal(currentObj, CultureInfo.InvariantCulture);
        if (decimal.Round(currentPrice, 4) != decimal.Round(expectedPrice, 4))
        {
            return new CommandWriteOutcome(
                false,
                "PRECONDITION_FAILED",
                $"Optimistic concurrency check failed: expected unit_price {expectedPrice:0.0000}, actual {currentPrice:0.0000}.",
                null
            );
        }

        var setUpdated = updatedCol is not null ? $", `{updatedCol}` = NOW()" : string.Empty;
        await using var updateCmd = conn.CreateCommand();
        updateCmd.Transaction = tx;
        updateCmd.CommandText = $"UPDATE `{table}` SET `{priceCol}` = @newPrice{setUpdated} WHERE `{idCol}` = @targetId;";
        updateCmd.Parameters.AddWithValue("@newPrice", newPrice);
        updateCmd.Parameters.AddWithValue("@targetId", targetParam);
        await updateCmd.ExecuteNonQueryAsync(ct);

        await using var verifyCmd = conn.CreateCommand();
        verifyCmd.Transaction = tx;
        verifyCmd.CommandText = $"SELECT `{priceCol}` FROM `{table}` WHERE `{idCol}` = @targetId;";
        verifyCmd.Parameters.AddWithValue("@targetId", targetParam);
        var confirmed = Convert.ToDecimal(await verifyCmd.ExecuteScalarAsync(ct), CultureInfo.InvariantCulture);

        return new CommandWriteOutcome(true, null, null, new Dictionary<string, object?>
        {
            ["confirmed_unit_price"] = confirmed.ToString("0.0000", CultureInfo.InvariantCulture),
            ["item_code"] = command.TargetExternalId,
        });
    }

    private static async Task<CommandWriteOutcome> UpdateOrderStatusAsync(
        MySqlConnection conn,
        MySqlTransaction tx,
        PendingCommandEnvelope command,
        IReadOnlyList<RemoteFieldMapping>? fieldMappings,
        CancellationToken ct)
    {
        if (string.IsNullOrWhiteSpace(command.TargetExternalId))
        {
            return new CommandWriteOutcome(false, "INVALID_TARGET_ID", "Missing external order identifier.", null);
        }

        var (table, idCol, statusCol, updatedCol) = ResolveOrderWriteSchema(fieldMappings);
        object targetParam = long.TryParse(command.TargetExternalId, NumberStyles.Integer, CultureInfo.InvariantCulture, out var numericId)
            ? numericId
            : command.TargetExternalId;

        var expectedStatus = GetJsonString(command.Precondition, "inv_status");
        var newStatus = GetJsonString(command.Payload, "new_inv_status");
        if (string.IsNullOrWhiteSpace(expectedStatus) || string.IsNullOrWhiteSpace(newStatus))
        {
            return new CommandWriteOutcome(false, "INVALID_PAYLOAD", "Missing inv_status precondition or new_inv_status.", null);
        }

        await using var selectCmd = conn.CreateCommand();
        selectCmd.Transaction = tx;
        selectCmd.CommandText = $"SELECT `{statusCol}` FROM `{table}` WHERE `{idCol}` = @targetId FOR UPDATE;";
        selectCmd.Parameters.AddWithValue("@targetId", targetParam);
        var currentObj = await selectCmd.ExecuteScalarAsync(ct);
        if (currentObj is null or DBNull)
        {
            return new CommandWriteOutcome(false, "TARGET_NOT_FOUND", $"Invoice #{command.TargetExternalId} not found in source.", null);
        }

        var currentStatus = Convert.ToString(currentObj, CultureInfo.InvariantCulture) ?? string.Empty;
        if (!string.Equals(currentStatus.Trim(), expectedStatus.Trim(), StringComparison.OrdinalIgnoreCase))
        {
            return new CommandWriteOutcome(
                false,
                "PRECONDITION_FAILED",
                $"Optimistic concurrency check failed: expected inv_status '{expectedStatus}', actual '{currentStatus}'.",
                null
            );
        }

        var setUpdated = updatedCol is not null ? $", `{updatedCol}` = NOW()" : string.Empty;
        await using var updateCmd = conn.CreateCommand();
        updateCmd.Transaction = tx;
        updateCmd.CommandText = $"UPDATE `{table}` SET `{statusCol}` = @newStatus{setUpdated} WHERE `{idCol}` = @targetId;";
        updateCmd.Parameters.AddWithValue("@newStatus", newStatus.Trim().ToLowerInvariant());
        updateCmd.Parameters.AddWithValue("@targetId", targetParam);
        await updateCmd.ExecuteNonQueryAsync(ct);

        await using var verifyCmd = conn.CreateCommand();
        verifyCmd.Transaction = tx;
        verifyCmd.CommandText = $"SELECT `{statusCol}` FROM `{table}` WHERE `{idCol}` = @targetId;";
        verifyCmd.Parameters.AddWithValue("@targetId", targetParam);
        var confirmed = Convert.ToString(await verifyCmd.ExecuteScalarAsync(ct), CultureInfo.InvariantCulture) ?? newStatus;

        return new CommandWriteOutcome(true, null, null, new Dictionary<string, object?>
        {
            ["confirmed_inv_status"] = confirmed,
            ["inv_id"] = command.TargetExternalId,
        });
    }

    private static async Task<CommandWriteOutcome> AdjustInventoryStockAsync(
        MySqlConnection conn,
        MySqlTransaction tx,
        PendingCommandEnvelope command,
        IReadOnlyList<RemoteFieldMapping>? fieldMappings,
        CancellationToken ct)
    {
        string rawWh;
        string rawProd;
        if (command.TargetExternalId.Contains('|'))
        {
            var pipeParts = command.TargetExternalId.Split('|', 2, StringSplitOptions.RemoveEmptyEntries);
            if (pipeParts.Length != 2)
            {
                return new CommandWriteOutcome(false, "INVALID_TARGET_ID", "Invalid external stock composite ID.", null);
            }
            rawWh = pipeParts[0];
            rawProd = pipeParts[1];
        }
        else
        {
            var lastDash = command.TargetExternalId.LastIndexOf('-');
            if (lastDash <= 0 || lastDash >= command.TargetExternalId.Length - 1)
            {
                return new CommandWriteOutcome(false, "INVALID_TARGET_ID", "Invalid external stock composite ID.", null);
            }
            rawWh = command.TargetExternalId[..lastDash];
            rawProd = command.TargetExternalId[(lastDash + 1)..];
        }

        var (table, whCol, prodCol, qtyCol, updatedCol) = ResolveStockWriteSchema(fieldMappings);
        object whParam = long.TryParse(rawWh, NumberStyles.Integer, CultureInfo.InvariantCulture, out var whNum) ? whNum : rawWh;
        object prodParam = long.TryParse(rawProd, NumberStyles.Integer, CultureInfo.InvariantCulture, out var prodNum) ? prodNum : rawProd;

        var expectedStr = GetJsonString(command.Precondition, "qty_on_hand");
        var newQtyStr = GetJsonString(command.Payload, "new_qty_on_hand");
        if (!decimal.TryParse(expectedStr, NumberStyles.Number, CultureInfo.InvariantCulture, out var expectedQty) ||
            !decimal.TryParse(newQtyStr, NumberStyles.Number, CultureInfo.InvariantCulture, out var newQty) ||
            newQty < 0m)
        {
            return new CommandWriteOutcome(false, "INVALID_PAYLOAD", "Invalid precondition or new_qty_on_hand.", null);
        }

        await using var selectCmd = conn.CreateCommand();
        selectCmd.Transaction = tx;
        selectCmd.CommandText = $"SELECT `{qtyCol}` FROM `{table}` WHERE `{whCol}` = @whId AND `{prodCol}` = @prodId FOR UPDATE;";
        selectCmd.Parameters.AddWithValue("@whId", whParam);
        selectCmd.Parameters.AddWithValue("@prodId", prodParam);
        var currentObj = await selectCmd.ExecuteScalarAsync(ct);
        if (currentObj is null or DBNull)
        {
            return new CommandWriteOutcome(false, "TARGET_NOT_FOUND", $"Stock row {rawWh}-{rawProd} not found in source.", null);
        }

        var currentQty = Convert.ToDecimal(currentObj, CultureInfo.InvariantCulture);
        if (decimal.Round(currentQty, 4) != decimal.Round(expectedQty, 4))
        {
            return new CommandWriteOutcome(
                false,
                "PRECONDITION_FAILED",
                $"Optimistic concurrency check failed: expected qty_on_hand {expectedQty:0.0000}, actual {currentQty:0.0000}.",
                null
            );
        }

        var setUpdated = updatedCol is not null ? $", `{updatedCol}` = NOW()" : string.Empty;
        await using var updateCmd = conn.CreateCommand();
        updateCmd.Transaction = tx;
        updateCmd.CommandText = $"UPDATE `{table}` SET `{qtyCol}` = @newQty{setUpdated} WHERE `{whCol}` = @whId AND `{prodCol}` = @prodId;";
        updateCmd.Parameters.AddWithValue("@newQty", newQty);
        updateCmd.Parameters.AddWithValue("@whId", whParam);
        updateCmd.Parameters.AddWithValue("@prodId", prodParam);
        await updateCmd.ExecuteNonQueryAsync(ct);

        await using var verifyCmd = conn.CreateCommand();
        verifyCmd.Transaction = tx;
        verifyCmd.CommandText = $"SELECT `{qtyCol}` FROM `{table}` WHERE `{whCol}` = @whId AND `{prodCol}` = @prodId;";
        verifyCmd.Parameters.AddWithValue("@whId", whParam);
        verifyCmd.Parameters.AddWithValue("@prodId", prodParam);
        var confirmed = Convert.ToDecimal(await verifyCmd.ExecuteScalarAsync(ct), CultureInfo.InvariantCulture);

        return new CommandWriteOutcome(true, null, null, new Dictionary<string, object?>
        {
            ["confirmed_qty_on_hand"] = confirmed.ToString("0.0000", CultureInfo.InvariantCulture),
            ["wh_id"] = rawWh,
            ["item_code"] = rawProd,
        });
    }

    private static string? GetJsonString(JsonElement obj, string propertyName)
    {
        if (obj.ValueKind != JsonValueKind.Object || !obj.TryGetProperty(propertyName, out var prop))
        {
            return null;
        }

        return prop.ValueKind switch
        {
            JsonValueKind.String => prop.GetString(),
            JsonValueKind.Number => prop.GetRawText(),
            _ => null,
        };
    }
}
