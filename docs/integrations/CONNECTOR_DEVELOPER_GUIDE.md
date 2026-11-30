# Connector Developer Guide

## 1. Canonical Domain Entities
Every POS / ERP connector maps vendor-specific records into the 6 canonical entity types defined in `SyncIngestionService`:
- `branch` (`code`, `name`, `city`, `status`, `timezone`)
- `warehouse` (`branch_external_id`, `code`, `name`, `is_default`, `status`)
- `customer` (`code`, `branch_external_id`, `name`, `phone`, `email`, `status`)
- `product` (`sku`, `name`, `category_code`, `base_price`, `cost_price`, `currency_code`, `reorder_point`, `status`)
- `inventory_balance` (`warehouse_external_id`, `product_sku`, `quantity_on_hand`) -> reconciled via immutable `inventory_ledger_entries` deltas
- `order` (`external_id`, `branch_external_id`, `warehouse_external_id`, `customer_external_id`, `order_number`, `status`, `payment_status`, `lines[]`, `payments[]`)

## 2. Implementing a Laravel Connector
Implement `App\Domain\Integrations\Contracts\PosConnectorInterface` and register the driver in `ConnectorRegistry`.
All monetary values MUST be transmitted as exact decimal strings (never IEEE-754 floats) so `OrderFinancialService` and `DecimalMath` preserve `DECIMAL(18,4)` accuracy via `bcmath`.

## 3. Idempotency & Webhook Signing
- Every agent batch request MUST send a unique `Idempotency-Key` HTTP header.
- Webhook integrations MUST verify `X-Webhook-Signature: sha256=<HMAC_SHA256(body, secret)>` and reject duplicate `X-Webhook-Delivery-Id` deliveries gracefully.
