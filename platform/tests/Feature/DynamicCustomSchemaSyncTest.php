<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Customers\Models\Customer;
use App\Domain\Finance\Support\DecimalMath;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Integrations\Models\DataSource;
use App\Domain\Integrations\Models\FieldMapping;
use App\Domain\Orders\Models\Order;
use App\Domain\Organizations\Models\Branch;
use App\Domain\Organizations\Models\Warehouse;
use App\Domain\Sales\Models\Product;
use App\Domain\Synchronization\Services\ReconciliationService;
use App\Domain\Synchronization\Services\SyncIngestionService;
use App\Domain\Tenants\Models\Tenant;
use App\Domain\Tenants\Services\TenantContext;
use App\Infrastructure\Connectors\LocalMysqlReadOnlyConnector;
use App\Models\User;
use App\Presentation\Livewire\IntegrationCenterWorkspace;
use Database\Seeders\DevelopmentDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class DynamicCustomSchemaSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DevelopmentDemoSeeder::class);
    }

    public function test_auto_suggest_mappings_and_dynamic_ingestion_support_custom_swg_schema(): void
    {
        /** @var TenantContext $ctx */
        $ctx = app(TenantContext::class);
        $owner = User::query()->where('email', 'owner@demo.local')->firstOrFail();
        $ownerRole = Role::query()->whereNull('tenant_id')->where('slug', 'tenant_owner')->firstOrFail();

        $tenantYer = $ctx->runWithoutTenantScope(fn () => Tenant::query()->create([
            'slug' => 'custom-yer-electronics-test',
            'name' => 'Custom YER Store Test',
            'status' => 'active',
            'default_currency' => 'YER',
            'default_timezone' => 'Asia/Aden',
            'default_locale' => 'ar',
        ]));
        $ownerMem = $ctx->runWithoutTenantScope(function () use ($tenantYer, $owner, $ownerRole) {
            $m = TenantMembership::query()->create([
                'tenant_id' => $tenantYer->id,
                'user_id' => $owner->id,
                'status' => 'active',
                'is_default' => false,
                'joined_at' => now(),
            ]);
            $m->roles()->sync([$ownerRole->id]);

            return $m;
        });

        $ctx->bind($tenantYer, $ownerMem);

        $source = DataSource::query()->create([
            'name' => 'Custom Store POS Test Source',
            'connector_type' => 'local_mysql_agent',
            'status' => 'active',
            'freshness_status' => 'disconnected',
            'capture_mode' => 'incremental_polling',
            'sync_interval_seconds' => 30,
            'capabilities_json' => [
                'supports_read' => true,
                'supports_write' => true,
                'supports_polling' => true,
                'supports_cdc' => false,
                'supports_webhooks' => false,
                'allowed_write_commands' => ['product.price.update', 'order.status.update', 'inventory.stock.adjust'],
            ],
            'config_encrypted' => [
                'connection_profile' => 'custom',
                'host' => '127.0.0.1',
                'port' => 3307,
                'database' => 'swagger_electronics_pos',
                'username' => 'swagger_reader',
                'password' => '',
            ],
        ]);

        // Test auto-suggest mappings against a discovered swg_* schema
        $mockSwgSchema = [
            'swg_branches' => ['branch_key' => 'varchar', 'branch_title' => 'varchar', 'city_name' => 'varchar', 'modified_at' => 'datetime'],
            'swg_warehouses' => ['wh_key' => 'varchar', 'branch_key' => 'varchar', 'wh_title' => 'varchar', 'modified_at' => 'datetime'],
            'swg_customers' => ['cust_code' => 'varchar', 'cust_name' => 'varchar', 'phone_num' => 'varchar', 'email_text' => 'varchar', 'branch_key' => 'varchar', 'modified_at' => 'datetime'],
            'swg_products' => ['prod_id' => 'int', 'sku_code' => 'varchar', 'prod_name' => 'varchar', 'category_title' => 'varchar', 'sell_price_yer' => 'decimal', 'cost_price_yer' => 'decimal', 'reorder_min' => 'decimal', 'active_flag' => 'tinyint', 'modified_at' => 'datetime'],
            'swg_stock' => ['wh_key' => 'varchar', 'prod_id' => 'int', 'on_hand_qty' => 'decimal', 'reserved_qty' => 'decimal', 'updated_at' => 'datetime'],
            'swg_sales' => ['sale_id' => 'int', 'invoice_no' => 'varchar', 'branch_key' => 'varchar', 'wh_key' => 'varchar', 'cust_code' => 'varchar', 'sale_status' => 'varchar', 'gross_yer' => 'decimal', 'discount_yer' => 'decimal', 'tax_yer' => 'decimal', 'paid_yer' => 'decimal', 'refunded_yer' => 'decimal', 'currency_code' => 'varchar', 'sold_at' => 'datetime', 'modified_at' => 'datetime'],
            'swg_sale_items' => ['item_row_id' => 'int', 'sale_id' => 'int', 'prod_id' => 'int', 'qty_sold' => 'decimal', 'unit_price_yer' => 'decimal', 'line_net_yer' => 'decimal'],
        ];

        Livewire::actingAs($owner)
            ->test(IntegrationCenterWorkspace::class)
            ->set('selectedSourceId', $source->id)
            ->set('discoveredSchema', $mockSwgSchema)
            ->call('autoSuggestMappings')
            ->assertDispatched('toast');

        $this->assertTrue(FieldMapping::query()->where('data_source_id', $source->id)->where('source_table', 'swg_products')->exists());
        $this->assertTrue(FieldMapping::query()->where('data_source_id', $source->id)->where('source_table', 'swg_sales')->exists());

        /** @var SyncIngestionService $ingestion */
        $ingestion = app(SyncIngestionService::class);
        $run = $ingestion->ingestBatch($source, null, [
            [
                'event_id' => 'swg-br-1',
                'entity_type' => 'branch',
                'external_id' => 'SANA-SAKHR',
                'payload' => ['branch_key' => 'SANA-SAKHR', 'branch_title' => 'فرع صنعاء - شارع صخر', 'city_name' => 'صنعاء'],
            ],
            [
                'event_id' => 'swg-wh-1',
                'entity_type' => 'warehouse',
                'external_id' => 'WH-SANA-01',
                'payload' => ['wh_key' => 'WH-SANA-01', 'branch_key' => 'SANA-SAKHR', 'wh_title' => 'مستودع صنعاء الرئيسي'],
            ],
            [
                'event_id' => 'swg-cust-1',
                'entity_type' => 'customer',
                'external_id' => 'SWG-CUST-001',
                'payload' => ['cust_code' => 'SWG-CUST-001', 'cust_name' => 'شركة سبأ', 'phone_num' => '+967771100201', 'branch_key' => 'SANA-SAKHR'],
            ],
            [
                'event_id' => 'swg-prod-1',
                'entity_type' => 'product',
                'external_id' => '15',
                'payload' => [
                    'prod_id' => 15,
                    'sku_code' => 'SWG-CHG-015',
                    'prod_name' => 'شاحن ألعاب 230W',
                    'category_title' => 'شواحن',
                    'sell_price_yer' => '42000.0000',
                    'cost_price_yer' => null,
                    'reorder_min' => '3.0000',
                    'active_flag' => 1,
                ],
            ],
            [
                'event_id' => 'swg-stk-1',
                'entity_type' => 'inventory_balance',
                'external_id' => 'WH-SANA-01|15',
                'payload' => ['wh_key' => 'WH-SANA-01', 'prod_id' => 15, 'on_hand_qty' => '6.0000', 'reserved_qty' => '0.0000'],
            ],
            [
                'event_id' => 'swg-ord-1',
                'entity_type' => 'order',
                'external_id' => '28',
                'payload' => [
                    'sale_id' => 28,
                    'invoice_no' => 'SWG-TEST-028',
                    'branch_key' => 'SANA-SAKHR',
                    'wh_key' => 'WH-SANA-01',
                    'cust_code' => 'SWG-CUST-001',
                    'sale_status' => 'completed',
                    'gross_yer' => '42000.0000',
                    'discount_yer' => '0.0000',
                    'tax_yer' => '0.0000',
                    'paid_yer' => '42000.0000',
                    'refunded_yer' => '0.0000',
                    'currency_code' => 'YER',
                    'sold_at' => now()->toDateTimeString(),
                    'items' => [
                        ['item_row_id' => 1, 'sale_id' => 28, 'prod_id' => 15, 'qty_sold' => '1.0000', 'unit_price_yer' => '42000.0000', 'line_net_yer' => '42000.0000'],
                    ],
                ],
            ],
        ], 'manual');

        $this->assertSame('succeeded', $run->status);
        $this->assertSame(6, $run->records_upserted);

        $branch = Branch::query()->where('code', 'SANA-SAKHR')->firstOrFail();
        $wh = Warehouse::query()->where('code', 'WH-SANA-01')->firstOrFail();
        $cust = Customer::query()->where('code', 'SWG-CUST-001')->firstOrFail();
        $prod = Product::query()->where('sku', 'SWG-CHG-015')->firstOrFail();
        $order = Order::query()->where('order_number', 'SWG-TEST-028')->firstOrFail();

        $this->assertSame($branch->id, $cust->branch_id);
        $this->assertSame('3.0000', DecimalMath::normalize((string) $prod->reorder_point));
        $this->assertNull($prod->cost_price);
        $this->assertSame('YER', $order->currency_code);
        $this->assertSame($wh->id, $order->warehouse_id);
        $this->assertFalse($order->has_complete_cost_data);

        /** @var ReconciliationService $reconciler */
        $reconciler = app(ReconciliationService::class);
        $reconcileResult = $reconciler->reconcile($source, null, [
            'swg_branches' => 1,
            'swg_warehouses' => 1,
            'swg_customers' => 1,
            'swg_products' => 1,
            'swg_stock' => 1,
            'swg_sales' => 1,
            'swg_sale_items' => 1,
        ]);

        $this->assertTrue($reconcileResult['in_sync']);
        $this->assertSame('swg_sales', $reconcileResult['entities']['order']['source_table']);
    }

    public function test_live_connector_syncs_and_reconciles_swagger_electronics_pos_cleanly(): void
    {
        $localCredPath = getenv('LOCALAPPDATA').'\\RemoteSyncAgent\\swagger\\credentials.json';
        if (! is_string($localCredPath) || ! file_exists($localCredPath)) {
            $this->markTestSkipped('Local swagger credentials.json not present in CI.');
        }

        $rawCreds = ltrim((string) file_get_contents($localCredPath), "\xEF\xBB\xBF");
        $creds = json_decode($rawCreds, true);
        if (! is_array($creds) || empty($creds['reader_password'])) {
            $this->markTestSkipped('Invalid swagger credentials.json.');
        }

        /** @var TenantContext $ctx */
        $ctx = app(TenantContext::class);
        $owner = User::query()->where('email', 'owner@demo.local')->firstOrFail();
        $ownerRole = Role::query()->whereNull('tenant_id')->where('slug', 'tenant_owner')->firstOrFail();

        $tenantYer = $ctx->runWithoutTenantScope(fn () => Tenant::query()->create([
            'slug' => 'swagger-live-sync-test',
            'name' => 'Swagger Live Sync Test',
            'status' => 'active',
            'default_currency' => 'YER',
            'default_timezone' => 'Asia/Aden',
            'default_locale' => 'ar',
        ]));
        $ownerMem = $ctx->runWithoutTenantScope(function () use ($tenantYer, $owner, $ownerRole) {
            $m = TenantMembership::query()->create([
                'tenant_id' => $tenantYer->id,
                'user_id' => $owner->id,
                'status' => 'active',
                'is_default' => false,
                'joined_at' => now(),
            ]);
            $m->roles()->sync([$ownerRole->id]);

            return $m;
        });

        $ctx->bind($tenantYer, $ownerMem);

        $source = DataSource::query()->create([
            'name' => 'Swagger Live DB Test',
            'connector_type' => 'local_mysql_agent',
            'status' => 'active',
            'freshness_status' => 'disconnected',
            'capture_mode' => 'incremental_polling',
            'sync_interval_seconds' => 30,
            'capabilities_json' => [
                'supports_read' => true,
                'supports_write' => true,
                'supports_polling' => true,
                'supports_cdc' => false,
                'supports_webhooks' => false,
                'allowed_write_commands' => ['product.price.update', 'order.status.update', 'inventory.stock.adjust'],
            ],
            'config_encrypted' => [
                'connection_profile' => 'custom',
                'host' => $creds['host'] ?? '127.0.0.1',
                'port' => $creds['port'] ?? 3307,
                'database' => $creds['database'] ?? 'swagger_electronics_pos',
                'username' => $creds['reader_user'] ?? 'swagger_reader',
                'password' => $creds['reader_password'],
            ],
        ]);

        Livewire::actingAs($owner)
            ->test(IntegrationCenterWorkspace::class)
            ->call('discoverSchema', $source->id)
            ->call('autoSuggestMappings')
            ->assertDispatched('toast');

        $conn = new LocalMysqlReadOnlyConnector($source->fresh());
        $testRes = $conn->testConnection();
        $this->assertTrue($testRes['ok']);
        $this->assertSame('swagger_electronics_pos', $testRes['database']);

        /** @var SyncIngestionService $ingestion */
        $ingestion = app(SyncIngestionService::class);
        $liveRun = $ingestion->syncFromConnector($source->fresh(), $conn, 'manual');
        $conn->disconnect();

        $this->assertSame('succeeded', $liveRun->status, (string) $liveRun->error_summary);
        $this->assertDatabaseHas('products', ['sku' => 'SWG-LPT-001', 'currency_code' => 'YER']);
        $this->assertDatabaseHas('orders', ['order_number' => 'SWG-2026-0001', 'currency_code' => 'YER']);

        /** @var ReconciliationService $reconciler */
        $reconciler = app(ReconciliationService::class);
        $liveRecon = $reconciler->reconcile($source->fresh());
        $this->assertTrue($liveRecon['in_sync'], (string) json_encode($liveRecon));
    }
}
