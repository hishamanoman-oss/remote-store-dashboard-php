<#
.SYNOPSIS
    Inserts a brand-new realistic laptop sale invoice into swagger_electronics_pos
    and deducts inventory from swg_stock so it streams live via the agent & Reverb.
#>
[CmdletBinding()]
param(
    [ValidateSet("SANA-SAKHR", "IBB-ODAIN")]
    [string]$BranchKey = "SANA-SAKHR",
    [int]$ProductId = 0,
    [decimal]$Quantity = 1,
    [decimal]$DiscountYer = 10000.0000
)

$ErrorActionPreference = "Stop"

$credFile = Join-Path $env:LOCALAPPDATA "RemoteSyncAgent\swagger\credentials.json"
if (-not (Test-Path $credFile)) {
    throw "Swagger local credentials file not found at: $credFile"
}

$creds = Get-Content -Raw -Encoding UTF8 $credFile | ConvertFrom-Json
$mariadb = "C:\rbd-runtime\mariadb\bin\mariadb.exe"
$whKey = if ($BranchKey -eq "IBB-ODAIN") { "WH-IBB-01" } else { "WH-SANA-01" }

# Pick a healthy stocked laptop if ProductId not explicitly provided
if ($ProductId -le 0) {
    $pickSql = @"
SELECT p.prod_id
FROM swg_products p
JOIN swg_stock s ON s.prod_id = p.prod_id AND s.wh_key = '$whKey'
WHERE p.prod_id BETWEEN 1 AND 10 AND (s.on_hand_qty - s.reserved_qty) >= $Quantity
ORDER BY RAND()
LIMIT 1;
"@
    $picked = $pickSql | & $mariadb -N -h $creds.host -P $creds.port -u $creds.reader_user "-p$($creds.reader_password)" $creds.database
    $ProductId = [int]($picked.Trim())
    if ($ProductId -le 0) {
        throw "No available laptop stock found in warehouse $whKey."
    }
}

$custSql = "SELECT cust_code, cust_name FROM swg_customers WHERE branch_key = '$BranchKey' ORDER BY RAND() LIMIT 1;"
$custLine = ($custSql | & $mariadb -N -h $creds.host -P $creds.port -u $creds.reader_user "-p$($creds.reader_password)" $creds.database).Trim()
$custParts = $custLine -split "`t", 2
$custCode = $custParts[0]
$custName = $custParts[1]

$prodSql = "SELECT sku_code, prod_name, sell_price_yer FROM swg_products WHERE prod_id = $ProductId;"
$prodLine = ($prodSql | & $mariadb -N -h $creds.host -P $creds.port -u $creds.reader_user "-p$($creds.reader_password)" $creds.database).Trim()
$prodParts = $prodLine -split "`t", 3
$skuCode = $prodParts[0]
$prodName = $prodParts[1]
$unitPrice = [decimal]$prodParts[2]

$grossYer = [decimal]::Round($unitPrice * $Quantity, 4)
if ($DiscountYer -ge $grossYer) { $DiscountYer = 0 }
$netYer = [decimal]::Round($grossYer - $DiscountYer, 4)
$invoiceNo = "SWG-LIVE-" + (Get-Random -Minimum 1000 -Maximum 9999)

# Note: root is used here strictly as the local store POS register inserting a new sale row & updating stock
$insertSql = @"
START TRANSACTION;
INSERT INTO swg_sales
  (invoice_no, branch_key, wh_key, cust_code, sale_status, gross_yer, discount_yer, tax_yer, net_yer, paid_yer, refunded_yer, currency_code, sold_at, modified_at)
VALUES
  ('$invoiceNo', '$BranchKey', '$whKey', '$custCode', 'completed', $grossYer, $DiscountYer, 0.0000, $netYer, $netYer, 0.0000, 'YER', NOW(), NOW());
SET @newSaleId = LAST_INSERT_ID();
INSERT INTO swg_sale_items (sale_id, prod_id, qty_sold, unit_price_yer, line_net_yer)
VALUES (@newSaleId, $ProductId, $Quantity, $unitPrice, $grossYer);
UPDATE swg_stock
SET on_hand_qty = GREATEST(0, on_hand_qty - $Quantity), updated_at = NOW()
WHERE wh_key = '$whKey' AND prod_id = $ProductId;
COMMIT;
SELECT @newSaleId AS sale_id;
"@

$newSaleId = ($insertSql | & $mariadb -N -h $creds.host -P $creds.port -u root --default-character-set=utf8mb4 $creds.database).Trim()
if ($LASTEXITCODE -ne 0) {
    throw "Failed to insert simulated live sale."
}

Write-Host ""
Write-Host "=== LIVE SWAGGER SALE RECORDED IN swagger_electronics_pos ===" -ForegroundColor Green
Write-Host "Sale ID      : $newSaleId"
Write-Host "Invoice No   : $invoiceNo"
Write-Host "Branch       : $BranchKey ($whKey)"
Write-Host "Customer     : $custName ($custCode)"
Write-Host "Product      : $prodName ($skuCode) x $Quantity"
Write-Host "Gross (YER)  : $grossYer YER"
Write-Host "Discount     : $DiscountYer YER"
Write-Host "Net Paid     : $netYer YER"
Write-Host "Watch it appear automatically on /orders & /dashboard via Reverb within ~2-4 seconds!" -ForegroundColor Cyan
