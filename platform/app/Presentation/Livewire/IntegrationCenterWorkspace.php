<?php

declare(strict_types=1);

namespace App\Presentation\Livewire;

use App\Application\Services\AuditLogger;
use App\Domain\Billing\Services\PlanEntitlementService;
use App\Domain\Integrations\Models\ConnectorInstance;
use App\Domain\Integrations\Models\DataSource;
use App\Domain\Integrations\Models\FieldMapping;
use App\Domain\Synchronization\Models\SyncError;
use App\Domain\Synchronization\Models\SyncRun;
use App\Domain\Synchronization\Services\FreshnessEvaluator;
use App\Domain\Synchronization\Services\ReconciliationService;
use App\Domain\Synchronization\Services\SyncIngestionService;
use App\Domain\Tenants\Services\TenantContext;
use App\Infrastructure\Connectors\LocalMysqlReadOnlyConnector;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

final class IntegrationCenterWorkspace extends Component
{
    public string $activeTab = 'sources';

    public ?int $selectedSourceId = null;

    /** @var array{ok: bool, message: string}|null */
    public ?array $connectionTestResult = null;

    /** @var array<string, array<string, string>> */
    public array $discoveredSchema = [];

    public string $schemaDiscoveryOrigin = '';

    public ?string $schemaDiscoveredAt = null;

    /** @var array<string, mixed>|null */
    public ?array $reconciliationResult = null;

    public ?string $generatedEnrollmentCode = null;

    public string $newDeviceName = 'Windows Store Sync Agent';

    // New/Edit Data Source Modal
    public bool $showCreateSourceModal = false;

    public ?int $editingSourceId = null;

    public string $sourceName = '';

    public string $connectorType = 'local_mysql_agent';

    public string $captureMode = 'incremental_polling';

    public int $syncIntervalSeconds = 30;

    public string $dbProfile = 'mock_pos';

    public string $dbHost = '127.0.0.1';

    public int $dbPort = 3307;

    public string $dbDatabase = '';

    public string $dbUsername = '';

    public string $dbPassword = '';

    public bool $allowRemoteWrite = false;

    // Add/Update Field Mapping form
    public string $mapEntity = 'product';

    public string $mapSourceTable = 'tbl_items';

    public string $mapSourceColumn = '';

    public string $mapCanonicalField = '';

    public string $mapTransformRule = 'trim';

    public bool $mapIsRequired = false;

    public function mount(): void
    {
        Gate::authorize('viewAny', DataSource::class);

        $first = DataSource::query()->orderBy('id')->first();
        $this->selectedSourceId = $first?->id;
        if ($first !== null) {
            $this->hydrateAgentSchemaFromSource($first);
        }
    }

    #[On('sync-realtime-refresh')]
    #[On('sync-freshness-refresh')]
    public function refreshFromRealtime(): void
    {
        // Refresh sources, freshness badges, and runs table automatically via Reverb
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['sources', 'enrollment', 'mappings', 'runs'], true)) {
            $this->activeTab = $tab;
        }
    }

    public function selectSource(int $sourceId): void
    {
        $source = DataSource::query()->findOrFail($sourceId);
        Gate::authorize('view', $source);

        $this->selectedSourceId = $source->id;
        $this->connectionTestResult = null;
        $this->discoveredSchema = [];
        $this->schemaDiscoveryOrigin = '';
        $this->schemaDiscoveredAt = null;
        $this->hydrateAgentSchemaFromSource($source);
        $this->reconciliationResult = null;
        $this->generatedEnrollmentCode = null;
    }

    public function openCreateSource(): void
    {
        Gate::authorize('manage', DataSource::class);

        $this->resetValidation();
        $this->editingSourceId = null;
        $this->sourceName = '';
        $this->connectorType = 'local_mysql_agent';
        $this->captureMode = 'incremental_polling';
        $this->syncIntervalSeconds = 30;
        $this->dbProfile = 'mock_pos';
        $this->dbHost = '127.0.0.1';
        $this->dbPort = 3307;
        $this->dbDatabase = '';
        $this->dbUsername = '';
        $this->dbPassword = '';
        $this->allowRemoteWrite = false;
        $this->showCreateSourceModal = true;
    }

    public function openEditSource(int $sourceId): void
    {
        $source = DataSource::query()->findOrFail($sourceId);
        Gate::authorize('manage', $source);

        $this->resetValidation();
        $cfg = is_array($source->config_encrypted) ? $source->config_encrypted : [];
        $caps = is_array($source->capabilities_json) ? $source->capabilities_json : [];

        $this->editingSourceId = $source->id;
        $this->sourceName = $source->name;
        $this->connectorType = $source->connector_type;
        $this->captureMode = $source->capture_mode;
        $this->syncIntervalSeconds = (int) $source->sync_interval_seconds;
        $this->dbProfile = (string) ($cfg['connection_profile'] ?? (! empty($cfg['database']) ? 'custom' : 'mock_pos'));
        $this->dbHost = (string) ($cfg['host'] ?? '127.0.0.1');
        $this->dbPort = (int) ($cfg['port'] ?? 3307);
        $this->dbDatabase = (string) ($cfg['database'] ?? '');
        $this->dbUsername = (string) ($cfg['username'] ?? '');
        $this->dbPassword = '';
        $this->allowRemoteWrite = ! empty($caps['supports_write']);
        $this->showCreateSourceModal = true;
    }

    public function saveSource(AuditLogger $audit, PlanEntitlementService $entitlements): void
    {
        Gate::authorize('manage', DataSource::class);

        if ($this->editingSourceId === null) {
            try {
                $entitlements->assertQuota('data_sources');
            } catch (DomainException $e) {
                $this->addError('sourceName', $e->getMessage());

                return;
            }
        }

        $rules = [
            'sourceName' => ['required', 'string', 'max:150'],
            'connectorType' => ['required', 'in:local_mysql_agent,local_mysql_direct_test,webhook_generic,csv_import'],
            'captureMode' => ['required', 'in:incremental_polling,cdc_binlog,webhooks,manual_csv'],
            'syncIntervalSeconds' => ['required', 'integer', 'min:10', 'max:3600'],
            'dbProfile' => ['required', 'in:mock_pos,custom'],
        ];

        if ($this->dbProfile === 'custom') {
            $rules['dbHost'] = ['required', 'string', 'max:150'];
            $rules['dbPort'] = ['required', 'integer', 'min:1', 'max:65535'];
            $rules['dbDatabase'] = ['required', 'string', 'max:120'];
            $rules['dbUsername'] = ['required', 'string', 'max:120'];
        }

        $validated = $this->validate($rules);

        $existing = $this->editingSourceId !== null ? DataSource::query()->findOrFail($this->editingSourceId) : null;
        $existingCfg = $existing && is_array($existing->config_encrypted) ? $existing->config_encrypted : [];

        $configEncrypted = [
            'connection_profile' => $validated['dbProfile'],
            'webhook_secret' => $existingCfg['webhook_secret'] ?? bin2hex(random_bytes(16)),
        ];

        if ($validated['dbProfile'] === 'custom') {
            $configEncrypted['host'] = trim((string) $this->dbHost);
            $configEncrypted['port'] = (int) $this->dbPort;
            $configEncrypted['database'] = trim((string) $this->dbDatabase);
            $configEncrypted['username'] = trim((string) $this->dbUsername);
            $configEncrypted['password'] = $this->dbPassword !== ''
                ? $this->dbPassword
                : (string) ($existingCfg['password'] ?? '');
        }

        $allowedCommands = $this->allowRemoteWrite
            ? ['product.price.update', 'order.status.update', 'inventory.stock.adjust']
            : [];

        $attributes = [
            'name' => trim($validated['sourceName']),
            'connector_type' => $validated['connectorType'],
            'capture_mode' => $validated['captureMode'],
            'sync_interval_seconds' => $validated['syncIntervalSeconds'],
            'capabilities_json' => [
                'supports_read' => true,
                'supports_write' => (bool) $this->allowRemoteWrite,
                'supports_polling' => true,
                'supports_cdc' => $validated['connectorType'] !== 'webhook_generic',
                'supports_webhooks' => $validated['connectorType'] === 'webhook_generic',
                'allowed_write_commands' => $allowedCommands,
            ],
            'config_encrypted' => $configEncrypted,
        ];

        if ($existing === null) {
            $attributes['status'] = 'active';
            $attributes['freshness_status'] = 'disconnected';
            $source = DataSource::query()->create($attributes);
            $audit->log('integration.source_created', 'data_source', $source->id, ['name' => $source->name, 'profile' => $validated['dbProfile']]);
            $toastMsg = __('ui.created_successfully');
        } else {
            $existing->forceFill($attributes)->save();
            $source = $existing->fresh();
            $audit->log('integration.source_updated', 'data_source', $source->id, ['name' => $source->name, 'profile' => $validated['dbProfile'], 'supports_write' => (bool) $this->allowRemoteWrite]);
            $toastMsg = __('ui.saved_successfully');
        }

        $this->selectedSourceId = $source->id;
        $this->showCreateSourceModal = false;
        $this->editingSourceId = null;
        $this->dbPassword = '';
        $this->dispatch('toast', message: $toastMsg, type: 'success');
    }

    public function testConnection(int $sourceId): void
    {
        $source = DataSource::query()->findOrFail($sourceId);
        Gate::authorize('manage', $source);

        $connector = new LocalMysqlReadOnlyConnector($source);
        $res = $connector->testConnection();
        $connector->disconnect();

        if ($res['ok']) {
            $this->connectionTestResult = [
                'ok' => true,
                'message' => __('ui.connection_ok', [
                    'engine' => $res['engine'] ?? 'MySQL',
                    'database' => $res['database'] ?? '',
                ]),
            ];
        } else {
            $this->connectionTestResult = [
                'ok' => false,
                'message' => $res['error'] ?? 'Connection failed',
            ];
        }
    }

    public function toggleSourceStatus(int $sourceId, AuditLogger $audit): void
    {
        $source = DataSource::query()->findOrFail($sourceId);
        Gate::authorize('manage', $source);

        $newStatus = $source->status === 'paused' ? 'active' : 'paused';
        $source->forceFill(['status' => $newStatus])->save();

        $audit->log('integration.source_status_changed', 'data_source', $source->id, ['status' => $newStatus]);
        $this->dispatch('toast', message: __('ui.saved_successfully'), type: 'success');
    }

    public function runSyncNow(int $sourceId, SyncIngestionService $ingestionService): void
    {
        $source = DataSource::query()->findOrFail($sourceId);
        Gate::authorize('manage', $source);

        $this->selectedSourceId = $source->id;
        $connector = new LocalMysqlReadOnlyConnector($source);

        try {
            $run = $ingestionService->syncFromConnector($source, $connector, 'manual');
            $this->dispatch(
                'toast',
                message: __('ui.sync_completed_summary', [
                    'upserted' => $run->records_upserted,
                    'skipped' => $run->records_skipped_duplicate,
                ]),
                type: $run->status === 'failed' ? 'error' : 'success'
            );
        } catch (Throwable $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
        } finally {
            $connector->disconnect();
        }
    }

    public function discoverSchema(int $sourceId): void
    {
        $source = DataSource::query()->findOrFail($sourceId);
        Gate::authorize('manage', $source);

        $this->selectedSourceId = $source->id;

        if ($this->hydrateAgentSchemaFromSource($source)) {
            $this->activeTab = 'mappings';
            $this->dispatch('toast', message: __('ui.schema_loaded_from_agent'), type: 'success');

            return;
        }

        $connector = new LocalMysqlReadOnlyConnector($source);

        try {
            $this->discoveredSchema = $connector->discoverSchema();
            $this->schemaDiscoveryOrigin = 'direct';
            $this->schemaDiscoveredAt = now()->toDateTimeString();
            $this->activeTab = 'mappings';
        } catch (Throwable $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
        } finally {
            $connector->disconnect();
        }
    }

    public function saveMapping(): void
    {
        $source = $this->selectedSource();
        if ($source === null) {
            return;
        }
        Gate::authorize('manage', $source);

        $validated = $this->validate([
            'mapEntity' => ['required', 'in:branch,warehouse,customer,product,inventory_balance,order,order_item'],
            'mapSourceTable' => ['required', 'string', 'max:120'],
            'mapSourceColumn' => ['required', 'string', 'max:120'],
            'mapCanonicalField' => ['required', 'string', 'max:120'],
            'mapTransformRule' => ['nullable', 'in:,trim,decimal,iso_date,uppercase,map_status'],
            'mapIsRequired' => ['boolean'],
        ]);

        FieldMapping::query()->updateOrCreate(
            [
                'data_source_id' => $source->id,
                'canonical_entity' => $validated['mapEntity'],
                'canonical_field' => trim($validated['mapCanonicalField']),
            ],
            [
                'source_table' => trim($validated['mapSourceTable']),
                'source_column' => trim($validated['mapSourceColumn']),
                'transform_rule' => $validated['mapTransformRule'] !== '' ? $validated['mapTransformRule'] : null,
                'is_required' => (bool) $validated['mapIsRequired'],
            ]
        );

        $this->mapSourceColumn = '';
        $this->mapCanonicalField = '';
        $this->dispatch('toast', message: __('ui.saved_successfully'), type: 'success');
    }

    public function deleteMapping(int $mappingId): void
    {
        $source = $this->selectedSource();
        if ($source === null) {
            return;
        }
        Gate::authorize('manage', $source);

        FieldMapping::query()->where('data_source_id', $source->id)->where('id', $mappingId)->delete();
        $this->dispatch('toast', message: __('ui.saved_successfully'), type: 'success');
    }

    public function autoSuggestMappings(AuditLogger $audit): void
    {
        $source = $this->selectedSource();
        if ($source === null) {
            return;
        }
        Gate::authorize('manage', $source);

        if ($this->discoveredSchema === [] && ! $this->hydrateAgentSchemaFromSource($source)) {
            $connector = new LocalMysqlReadOnlyConnector($source);
            try {
                $this->discoveredSchema = $connector->discoverSchema();
                $this->schemaDiscoveryOrigin = 'direct';
                $this->schemaDiscoveredAt = now()->toDateTimeString();
            } catch (Throwable) {
                $this->discoveredSchema = [];
            } finally {
                $connector->disconnect();
            }
        }

        if ($this->discoveredSchema === []) {
            $this->dispatch('toast', message: __('ui.no_schema_discovered'), type: 'error');

            return;
        }

        $suggestions = $this->buildSchemaMappingSuggestions($this->discoveredSchema);
        if ($suggestions === []) {
            $this->dispatch('toast', message: __('ui.no_schema_discovered'), type: 'error');

            return;
        }

        foreach ($suggestions as [$entity, $table, $col, $canonicalField, $rule, $required]) {
            FieldMapping::query()->updateOrCreate(
                [
                    'data_source_id' => $source->id,
                    'canonical_entity' => $entity,
                    'canonical_field' => $canonicalField,
                ],
                [
                    'source_table' => $table,
                    'source_column' => $col,
                    'transform_rule' => $rule,
                    'is_required' => $required,
                ]
            );
        }

        $audit->log('integration.mappings_auto_suggested', 'data_source', $source->id, ['count' => count($suggestions)]);
        $this->dispatch('toast', message: __('ui.auto_mapping_applied', ['count' => count($suggestions)]), type: 'success');
    }

    /**
     * @param  array<string, array<string, string>>  $schema
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4: string|null, 5: bool}>
     */
    private function buildSchemaMappingSuggestions(array $schema): array
    {
        $tableFind = function (array $exactNames, array $keywords) use ($schema): ?string {
            foreach ($exactNames as $name) {
                if (isset($schema[$name])) {
                    return $name;
                }
            }
            foreach (array_keys($schema) as $tbl) {
                $low = strtolower($tbl);
                foreach ($keywords as $kw) {
                    if (str_contains($low, $kw)) {
                        return $tbl;
                    }
                }
            }

            return null;
        };

        $colFind = function (string $table, array $candidates) use ($schema): ?string {
            $cols = array_keys($schema[$table] ?? []);
            foreach ($candidates as $cand) {
                foreach ($cols as $c) {
                    if (strtolower($c) === strtolower($cand)) {
                        return $c;
                    }
                }
            }

            return null;
        };

        $rows = [];
        $push = function (string $entity, ?string $table, array $spec) use (&$rows, $colFind): void {
            if ($table === null) {
                return;
            }
            foreach ($spec as [$canonical, $candidates, $rule, $req]) {
                $col = $colFind($table, $candidates);
                if ($col !== null) {
                    $rows[] = [$entity, $table, $col, $canonical, $rule, $req];
                }
            }
        };

        $tBranch = $tableFind(['sho_branches', 'swg_branches', 'tbl_branches'], ['branch']);
        $push('branch', $tBranch, [
            ['external_id', ['br_code', 'branch_key', 'br_id', 'id', 'code'], 'trim', true],
            ['code', ['br_code', 'branch_key', 'branch_code', 'br_id'], 'uppercase', true],
            ['name', ['br_title', 'branch_title', 'br_name', 'name', 'title'], 'trim', true],
            ['city', ['br_city', 'city_name', 'city'], 'trim', false],
            ['source_updated_at', ['modified_at', 'updated_at'], 'iso_date', false],
        ]);

        $tWh = $tableFind(['sho_warehouses', 'swg_warehouses', 'tbl_warehouses'], ['warehouse', 'wh']);
        $push('warehouse', $tWh, [
            ['external_id', ['wh_code', 'wh_key', 'wh_id', 'id', 'code'], 'trim', true],
            ['branch_external_id', ['br_code', 'branch_key', 'br_id', 'branch_id'], 'trim', true],
            ['code', ['wh_code', 'wh_key', 'wh_id'], 'uppercase', true],
            ['name', ['wh_title', 'wh_name', 'name', 'title'], 'trim', true],
            ['source_updated_at', ['modified_at', 'updated_at'], 'iso_date', false],
        ]);

        $tCust = $tableFind(['sho_customers', 'swg_customers', 'tbl_clients'], ['customer', 'client']);
        $push('customer', $tCust, [
            ['external_id', ['cust_ref', 'cust_code', 'client_no', 'id', 'code'], 'trim', true],
            ['code', ['cust_ref', 'cust_code', 'client_code', 'client_no'], 'uppercase', true],
            ['name', ['full_name', 'cust_name', 'name'], 'trim', true],
            ['phone', ['mobile_num', 'phone_num', 'mobile_no', 'phone'], 'trim', false],
            ['email', ['email_addr', 'email_text', 'email'], 'trim', false],
            ['branch_external_id', ['br_code', 'branch_key', 'br_id', 'branch_id'], 'trim', false],
            ['source_updated_at', ['modified_at', 'updated_at'], 'iso_date', false],
        ]);

        $tProd = $tableFind(['sho_products', 'swg_products', 'tbl_items'], ['product', 'item']);
        $push('product', $tProd, [
            ['external_id', ['shoe_id', 'prod_id', 'item_code', 'id'], 'trim', true],
            ['sku', ['sku_ref', 'sku_code', 'sku', 'item_code'], 'uppercase', true],
            ['name', ['shoe_name', 'prod_name', 'item_name', 'name'], 'trim', true],
            ['category_name', ['shoe_category', 'category_title', 'cat_name', 'category'], 'trim', false],
            ['base_price', ['retail_price_yer', 'sell_price_yer', 'unit_price', 'base_price', 'price'], 'decimal', true],
            ['cost_price', ['cost_price_yer', 'cost_price', 'cost'], 'decimal', false],
            ['reorder_point', ['min_stock', 'reorder_min', 'reorder_point'], 'decimal', false],
            ['status', ['is_enabled', 'active_flag', 'is_active', 'status'], 'map_status', false],
            ['source_updated_at', ['modified_at', 'updated_at'], 'iso_date', false],
        ]);

        $tStock = $tableFind(['sho_stock', 'swg_stock', 'tbl_stock_qty'], ['stock', 'inventory']);
        $push('inventory_balance', $tStock, [
            ['warehouse_external_id', ['wh_code', 'wh_key', 'wh_id', 'warehouse_id'], 'trim', true],
            ['product_external_id', ['shoe_id', 'prod_id', 'item_code', 'product_id'], 'trim', true],
            ['on_hand', ['on_hand_qty', 'qty_on_hand', 'on_hand'], 'decimal', true],
            ['reserved', ['reserved_qty', 'qty_reserved', 'reserved'], 'decimal', false],
            ['source_updated_at', ['updated_at', 'last_changed_at', 'modified_at'], 'iso_date', false],
        ]);

        $tOrder = $tableFind(['sho_sales', 'swg_sales', 'tbl_invoices'], ['sale', 'invoice', 'order']);
        $push('order', $tOrder, [
            ['external_id', ['sale_id', 'inv_id', 'id'], 'trim', true],
            ['branch_external_id', ['br_code', 'branch_key', 'br_id', 'branch_id'], 'trim', true],
            ['warehouse_external_id', ['wh_code', 'wh_key', 'wh_id', 'warehouse_id'], 'trim', false],
            ['customer_external_id', ['cust_ref', 'cust_code', 'client_no', 'customer_id'], 'trim', false],
            ['order_number', ['inv_code', 'invoice_no', 'inv_no', 'order_number'], 'uppercase', true],
            ['status', ['inv_status', 'sale_status', 'status'], 'map_status', true],
            ['gross_sales', ['gross_yer', 'gross_amt', 'gross_sales'], 'decimal', true],
            ['discount_total', ['discount_yer', 'discount_amt', 'discount_total'], 'decimal', false],
            ['tax_total', ['tax_yer', 'tax_amt', 'tax_total'], 'decimal', false],
            ['paid_total', ['paid_yer', 'paid_amt', 'paid_total'], 'decimal', false],
            ['refunded_total', ['refunded_yer', 'refunded_total'], 'decimal', false],
            ['currency_code', ['currency_code', 'currency'], 'uppercase', false],
            ['placed_at', ['sold_at', 'issued_at', 'placed_at'], 'iso_date', true],
            ['source_updated_at', ['modified_at', 'updated_at'], 'iso_date', false],
        ]);

        $tOrderItem = $tableFind(['sho_sale_items', 'swg_sale_items', 'tbl_invoice_lines'], ['sale_item', 'invoice_line', 'order_item']);
        $push('order_item', $tOrderItem, [
            ['external_id', ['row_id', 'item_row_id', 'line_id', 'id'], 'trim', false],
            ['order_external_id', ['sale_id', 'inv_id', 'order_id'], 'trim', true],
            ['product_external_id', ['shoe_id', 'prod_id', 'item_code', 'product_id'], 'trim', true],
            ['quantity', ['qty', 'qty_sold', 'quantity'], 'decimal', true],
            ['unit_price', ['unit_price_yer', 'unit_price', 'price'], 'decimal', true],
            ['line_total', ['line_net_yer', 'line_total', 'total'], 'decimal', false],
        ]);

        return $rows;
    }

    public function generateEnrollmentCode(int $sourceId, AuditLogger $audit): void
    {
        $source = DataSource::query()->findOrFail($sourceId);
        Gate::authorize('manage', $source);

        $this->validate([
            'newDeviceName' => ['required', 'string', 'max:150'],
        ]);

        $plainCode = 'RBD-'.strtoupper(Str::random(6)).'-'.strtoupper(Str::random(6));

        $instance = ConnectorInstance::query()->create([
            'data_source_id' => $source->id,
            'device_id' => 'pending-'.Str::uuid()->toString(),
            'device_name' => trim($this->newDeviceName),
            'enrollment_code_hash' => hash('sha256', $plainCode),
            'enrollment_expires_at' => now()->addMinutes(30),
            'status' => 'pending_enrollment',
        ]);

        $this->generatedEnrollmentCode = $plainCode;
        $this->selectedSourceId = $source->id;
        $this->activeTab = 'enrollment';

        $audit->log('connector.enrollment_generated', 'connector_instance', $instance->id, [
            'data_source_id' => $source->id,
            'device_name' => $instance->device_name,
        ]);

        $this->dispatch('toast', message: __('ui.enrollment_generated'), type: 'success');
    }

    public function revokeInstance(int $instanceId, AuditLogger $audit, FreshnessEvaluator $evaluator): void
    {
        $instance = ConnectorInstance::query()->with('dataSource')->findOrFail($instanceId);
        Gate::authorize('manage', $instance->dataSource);

        $instance->forceFill([
            'status' => 'revoked',
            'token_hash' => null,
            'enrollment_code_hash' => null,
        ])->save();

        $audit->log('connector.revoked', 'connector_instance', $instance->id, [
            'data_source_id' => $instance->data_source_id,
            'device_id' => $instance->device_id,
        ]);

        $evaluator->refreshAndSave($instance->dataSource);
        $this->dispatch('toast', message: __('ui.instance_revoked'), type: 'success');
    }

    public function runReconciliation(int $sourceId, ReconciliationService $reconciliationService): void
    {
        $source = DataSource::query()->findOrFail($sourceId);
        Gate::authorize('manage', $source);

        $this->selectedSourceId = $source->id;
        $this->reconciliationResult = $reconciliationService->reconcile($source);
        $this->activeTab = 'runs';
        $this->dispatch('toast', message: __('ui.saved_successfully'), type: 'success');
    }

    public function render(TenantContext $tenantContext): View
    {
        Gate::authorize('viewAny', DataSource::class);

        $sources = DataSource::query()->withCount(['instances', 'fieldMappings'])->orderBy('id')->get();
        $selectedSource = $this->selectedSource();
        if ($selectedSource === null && $sources->isNotEmpty()) {
            $selectedSource = $sources->first();
            $this->selectedSourceId = $selectedSource?->id;
        }
        if ($selectedSource !== null && $this->discoveredSchema === []) {
            $this->hydrateAgentSchemaFromSource($selectedSource);
        }

        $instances = $selectedSource
            ? ConnectorInstance::query()->where('data_source_id', $selectedSource->id)->latest('id')->get()
            : collect();

        $mappings = $selectedSource
            ? FieldMapping::query()->where('data_source_id', $selectedSource->id)->orderBy('canonical_entity')->orderBy('id')->get()
            : collect();

        $syncRuns = $selectedSource
            ? SyncRun::query()->where('data_source_id', $selectedSource->id)->latest('id')->limit(15)->get()
            : collect();

        $syncErrors = $selectedSource
            ? SyncError::query()->where('data_source_id', $selectedSource->id)->latest('id')->limit(15)->get()
            : collect();

        return view('livewire.integration-center-workspace', [
            'sources' => $sources,
            'selectedSource' => $selectedSource,
            'instances' => $instances,
            'mappings' => $mappings,
            'syncRuns' => $syncRuns,
            'syncErrors' => $syncErrors,
            'canManage' => $tenantContext->hasPermission('integrations.manage'),
        ]);
    }

    private function hydrateAgentSchemaFromSource(DataSource $source): bool
    {
        $agentSchema = $source->discovered_schema_json;
        if (! is_array($agentSchema) || $agentSchema === []) {
            return false;
        }

        $this->discoveredSchema = $agentSchema;
        $this->schemaDiscoveryOrigin = 'agent';
        $this->schemaDiscoveredAt = $source->schema_discovered_at?->toDateTimeString();

        return true;
    }

    private function selectedSource(): ?DataSource
    {
        if ($this->selectedSourceId === null) {
            return null;
        }

        return DataSource::query()->find($this->selectedSourceId);
    }
}
