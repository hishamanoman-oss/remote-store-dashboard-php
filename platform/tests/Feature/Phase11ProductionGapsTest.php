<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Integrations\Models\ConnectorInstance;
use App\Domain\Integrations\Models\DataSource;
use App\Domain\Integrations\Models\FieldMapping;
use App\Domain\Tenants\Models\License;
use App\Domain\Tenants\Models\Tenant;
use App\Domain\Tenants\Services\Ed25519LicenseService;
use App\Domain\Tenants\Services\TenantContext;
use App\Models\User;
use App\Presentation\Livewire\IntegrationCenterWorkspace;
use Database\Seeders\DevelopmentDemoSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

final class Phase11ProductionGapsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DevelopmentDemoSeeder::class);
    }

    public function test_agent_can_push_remote_schema_and_livewire_discovers_and_automaps_without_tcp_access(): void
    {
        /** @var TenantContext $ctx */
        $ctx = app(TenantContext::class);
        $owner = User::query()->where('email', 'owner@demo.local')->firstOrFail();
        $tenantA = $ctx->runWithoutTenantScope(fn () => Tenant::query()->where('slug', 'al-noor-trading')->firstOrFail());

        // Create an unreachable-TCP source (mimics real SaaS behind store firewall) + active enrolled agent instance
        $source = $ctx->runWithoutTenantScope(fn () => DataSource::query()->create([
            'tenant_id' => $tenantA->id,
            'name' => 'Cloud SaaS Remote Store Agent',
            'connector_type' => 'local_mysql_agent',
            'status' => 'active',
            'freshness_status' => 'live',
            'capture_mode' => 'incremental_polling',
            'sync_interval_seconds' => 30,
            'config_encrypted' => [
                'host' => '127.0.0.1',
                'port' => 39999,
                'database' => 'unreachable_remote_pos',
                'username' => 'pos_reader',
                'password' => 'secret',
            ],
        ]));

        $rawToken = bin2hex(random_bytes(24));
        $ctx->runWithoutTenantScope(fn () => ConnectorInstance::query()->create([
            'tenant_id' => $tenantA->id,
            'data_source_id' => $source->id,
            'device_id' => 'remote-pos-pc-01',
            'device_name' => 'Cashier PC 01',
            'agent_version' => '2.1.0',
            'token_hash' => hash('sha256', $rawToken),
            'status' => 'active',
        ]));

        // Unauthenticated schema push must fail
        $this->postJson('/api/v1/agent/schema', [
            'tables' => ['swg_items' => ['id' => 'bigint']],
        ])->assertStatus(401);

        // SQL-injection / invalid identifier must fail with 422
        $this->withToken($rawToken)->postJson('/api/v1/agent/schema', [
            'tables' => ['swg_items; DROP TABLE users' => ['id' => 'bigint']],
        ])->assertStatus(422);

        // Valid schema push from agent persists strictly on that DataSource
        $schemaPayload = [
            'tables' => [
                'swg_branches' => ['id' => 'bigint', 'branch_code' => 'varchar', 'branch_name' => 'varchar', 'city' => 'varchar'],
                'swg_items' => ['id' => 'bigint', 'sku_code' => 'varchar', 'item_name' => 'varchar', 'sell_price_yer' => 'decimal'],
                'swg_sales' => ['id' => 'bigint', 'invoice_no' => 'varchar', 'grand_total' => 'decimal', 'created_at' => 'datetime'],
            ],
        ];

        $this->withToken($rawToken)
            ->postJson('/api/v1/agent/schema', $schemaPayload)
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('data_source_id', $source->id)
            ->assertJsonPath('tables_count', 3);

        $source->refresh();
        $this->assertNotNull($source->schema_discovered_at);
        $this->assertArrayHasKey('swg_items', $source->discovered_schema_json);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'integration.schema_pushed_by_agent',
            'entity_id' => (string) $source->id,
            'tenant_id' => $tenantA->id,
        ]);

        // Livewire IntegrationCenterWorkspace uses agent-pushed schema directly without TCP connection
        $ctx->bind($tenantA, $owner->activeMemberships()->where('tenant_id', $tenantA->id)->first());

        Livewire::actingAs($owner)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->test(IntegrationCenterWorkspace::class)
            ->call('selectSource', $source->id)
            ->call('discoverSchema', $source->id)
            ->assertSet('schemaDiscoveryOrigin', 'agent')
            ->assertSee('swg_items')
            ->assertSee(__('ui.discovered_via_agent'))
            ->call('autoSuggestMappings')
            ->assertDispatched('toast');

        $this->assertGreaterThan(
            0,
            $ctx->runWithoutTenantScope(fn () => FieldMapping::query()->where('data_source_id', $source->id)->count())
        );
    }

    public function test_self_hosted_mode_enforces_valid_ed25519_license_middleware_and_unlocks_when_activated(): void
    {
        /** @var TenantContext $ctx */
        $ctx = app(TenantContext::class);
        /** @var Ed25519LicenseService $licenseSvc */
        $licenseSvc = app(Ed25519LicenseService::class);

        $keys = $licenseSvc->generateKeyPair();
        config([
            'platform.deployment_mode' => 'self_hosted',
            'platform.license_public_key' => $keys['public_key'],
            'platform.license_private_key' => $keys['secret_key'],
        ]);

        $owner = User::query()->where('email', 'owner@demo.local')->firstOrFail();
        $platformAdmin = User::query()->where('email', 'admin@platform.local')->firstOrFail();
        $tenantA = $ctx->runWithoutTenantScope(fn () => Tenant::query()->where('slug', 'al-noor-trading')->firstOrFail());

        // Remove/revoke all licenses to simulate unactivated Self-Hosted server
        $ctx->runWithoutTenantScope(fn () => License::query()->delete());

        // Regular tenant owner is blocked from /dashboard -> redirected to /license-required -> 403 view
        $this->actingAs($owner)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->get('/dashboard')
            ->assertRedirect(route('license.required'));

        $this->actingAs($owner)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->get('/license-required')
            ->assertStatus(403)
            ->assertSee(__('ui.license_required_title'));

        // Public health status route remains accessible
        $this->get('/system-status')->assertOk();

        // Platform admin visiting /dashboard is redirected cleanly to /platform/tenants with banner
        $this->actingAs($platformAdmin)
            ->get('/dashboard')
            ->assertRedirect(route('platform.tenants'));

        // Platform admin can load /platform/tenants directly to import a license
        $this->actingAs($platformAdmin)
            ->get('/platform/tenants')
            ->assertOk();

        // Issue & persist valid signed Ed25519 license
        $payload = [
            'license_key_id' => 'LIC-SH-GATE-01',
            'edition' => 'enterprise_self_hosted',
            'tenant_slug' => $tenantA->slug,
            'issued_at' => now()->utc()->toIso8601String(),
            'expires_at' => now()->addDays(180)->utc()->toIso8601String(),
        ];
        $signature = $licenseSvc->signPayload($payload, $keys['secret_key']);

        $ctx->runWithoutTenantScope(fn () => License::query()->create([
            'tenant_id' => $tenantA->id,
            'license_key_id' => $payload['license_key_id'],
            'edition' => $payload['edition'],
            'payload_json' => $payload,
            'signature' => $signature,
            'status' => 'active',
            'issued_at' => now(),
            'expires_at' => now()->addDays(180),
            'verified_at' => now(),
        ]));

        // Regular owner can now access /dashboard cleanly and /license-required redirects back
        $this->actingAs($owner)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->get('/dashboard')
            ->assertOk();

        $this->actingAs($owner)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->get('/license-required')
            ->assertRedirect(route('dashboard'));
    }

    public function test_production_bootstrap_command_creates_admin_tenant_and_plans_without_demo_data(): void
    {
        $this->artisan('platform:bootstrap', [
            '--tenant-name' => 'Bootstrap Clean Store',
            '--tenant-slug' => 'bootstrap-clean-store',
            '--currency' => 'YER',
            '--admin-name' => 'Store Founder',
            '--admin-email' => 'founder@cleanstore.local',
            '--admin-password' => 'StrongPass#2026',
        ])->assertSuccessful();

        $tenant = app(TenantContext::class)->runWithoutTenantScope(
            fn () => Tenant::query()->where('slug', 'bootstrap-clean-store')->first()
        );
        $this->assertNotNull($tenant);
        $this->assertSame('YER', $tenant->default_currency);

        $user = User::query()->where('email', 'founder@cleanstore.local')->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->is_platform_admin);

        $membershipExists = app(TenantContext::class)->runWithoutTenantScope(
            fn () => TenantMembership::query()->where('tenant_id', $tenant->id)->where('user_id', $user->id)->where('status', 'active')->exists()
        );
        $this->assertTrue($membershipExists);
    }

    public function test_pwa_manifest_icons_and_self_service_password_reset_flow_work_end_to_end(): void
    {
        // PWA files exist cleanly on public path & manifest link exists on /login
        $manifestPath = public_path('manifest.json');
        $this->assertFileExists($manifestPath);
        $manifest = json_decode((string) file_get_contents($manifestPath), true, 16, JSON_THROW_ON_ERROR);
        $this->assertSame('/dashboard', $manifest['start_url']);
        $this->assertFileExists(public_path('icons/icon-192.png'));
        $this->assertFileExists(public_path('icons/icon-512.png'));
        $this->assertFileExists(public_path('icons/icon.svg'));

        $this->get('/login')
            ->assertOk()
            ->assertSee('rel="manifest"', false)
            ->assertSee(route('password.request'), false);

        // Forgot & Reset password flow
        Notification::fake();

        $user = User::query()->where('email', 'owner@demo.local')->firstOrFail();

        $this->get('/forgot-password')->assertOk();

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect()
            ->assertSessionHas('status', __('ui.password_reset_link_sent'));

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $token = $notification->token;

            $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))
                ->assertOk()
                ->assertSee($token);

            $this->post(route('password.update'), [
                'token' => $token,
                'email' => $user->email,
                'password' => 'NewSecurePass@2026',
                'password_confirmation' => 'NewSecurePass@2026',
            ])->assertRedirect(route('login'))
                ->assertSessionHas('status', __('ui.password_reset_success'));

            return true;
        });

        $user->refresh();
        $this->assertTrue(Hash::check('NewSecurePass@2026', (string) $user->password));
        $this->assertFalse(Hash::check('Demo@Phase03!', (string) $user->password));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.password_reset_completed',
            'entity_id' => (string) $user->id,
        ]);
    }

    public function test_agent_reenrollment_handles_same_source_retire_and_rejects_cross_tenant_or_cross_source_conflicts(): void
    {
        /** @var TenantContext $ctx */
        $ctx = app(TenantContext::class);
        $tenantA = $ctx->runWithoutTenantScope(fn () => Tenant::query()->where('slug', 'al-noor-trading')->firstOrFail());
        $tenantB = $ctx->runWithoutTenantScope(fn () => Tenant::query()->where('slug', 'horizon-retail')->firstOrFail());

        $sourceA1 = $ctx->runWithoutTenantScope(fn () => DataSource::query()->create([
            'tenant_id' => $tenantA->id,
            'name' => 'Tenant A Primary POS',
            'connector_type' => 'local_mysql_agent',
            'status' => 'active',
            'freshness_status' => 'live',
            'capture_mode' => 'incremental_polling',
            'sync_interval_seconds' => 30,
        ]));

        $sourceA2 = $ctx->runWithoutTenantScope(fn () => DataSource::query()->create([
            'tenant_id' => $tenantA->id,
            'name' => 'Tenant A Secondary POS',
            'connector_type' => 'local_mysql_agent',
            'status' => 'active',
            'freshness_status' => 'live',
            'capture_mode' => 'incremental_polling',
            'sync_interval_seconds' => 30,
        ]));

        $sourceB1 = $ctx->runWithoutTenantScope(fn () => DataSource::query()->create([
            'tenant_id' => $tenantB->id,
            'name' => 'Tenant B POS',
            'connector_type' => 'local_mysql_agent',
            'status' => 'active',
            'freshness_status' => 'live',
            'capture_mode' => 'incremental_polling',
            'sync_interval_seconds' => 30,
        ]));

        $oldToken = bin2hex(random_bytes(24));
        $oldInstance = $ctx->runWithoutTenantScope(fn () => ConnectorInstance::query()->create([
            'tenant_id' => $tenantA->id,
            'data_source_id' => $sourceA1->id,
            'device_id' => 'shared-cashier-pc-01',
            'device_name' => 'Cashier PC 01',
            'agent_version' => '2.0.2',
            'token_hash' => hash('sha256', $oldToken),
            'status' => 'active',
        ]));

        // 1. Cross-tenant conflict -> 409 Conflict
        $codeB = 'RBD-CROSS-TENANT-01';
        $ctx->runWithoutTenantScope(fn () => ConnectorInstance::query()->create([
            'tenant_id' => $tenantB->id,
            'data_source_id' => $sourceB1->id,
            'device_id' => 'pending-b-'.uniqid(),
            'device_name' => 'Pending B',
            'enrollment_code_hash' => hash('sha256', $codeB),
            'enrollment_expires_at' => now()->addMinutes(30),
            'status' => 'pending_enrollment',
        ]));

        $this->postJson('/api/v1/agent/enroll', [
            'enrollment_code' => $codeB,
            'device_id' => 'shared-cashier-pc-01',
            'device_name' => 'Hijack Attempt',
        ])->assertStatus(409)
            ->assertJsonPath('message', 'Device ID is already registered to another organization. Use a unique device_id.');

        // 2. Same tenant, DIFFERENT data source -> 409 Conflict
        $codeA2 = 'RBD-SAME-TENANT-DIFF-SRC';
        $ctx->runWithoutTenantScope(fn () => ConnectorInstance::query()->create([
            'tenant_id' => $tenantA->id,
            'data_source_id' => $sourceA2->id,
            'device_id' => 'pending-a2-'.uniqid(),
            'device_name' => 'Pending A2',
            'enrollment_code_hash' => hash('sha256', $codeA2),
            'enrollment_expires_at' => now()->addMinutes(30),
            'status' => 'pending_enrollment',
        ]));

        $this->postJson('/api/v1/agent/enroll', [
            'enrollment_code' => $codeA2,
            'device_id' => 'shared-cashier-pc-01',
            'device_name' => 'Other Source',
        ])->assertStatus(409)
            ->assertJsonPath('message', 'Device ID is already assigned to another data source in this organization.');

        // 3. Same tenant AND same data source -> retires old row preserving history & activates new token cleanly
        $codeA1New = 'RBD-SAME-SOURCE-REENROLL';
        $pendingA1 = $ctx->runWithoutTenantScope(fn () => ConnectorInstance::query()->create([
            'tenant_id' => $tenantA->id,
            'data_source_id' => $sourceA1->id,
            'device_id' => 'pending-a1-'.uniqid(),
            'device_name' => 'Pending A1',
            'enrollment_code_hash' => hash('sha256', $codeA1New),
            'enrollment_expires_at' => now()->addMinutes(30),
            'status' => 'pending_enrollment',
        ]));

        $resp = $this->postJson('/api/v1/agent/enroll', [
            'enrollment_code' => $codeA1New,
            'device_id' => 'shared-cashier-pc-01',
            'device_name' => 'Cashier PC 01 Reinstalled',
            'agent_version' => '2.1.0',
        ])->assertOk();

        $oldInstance->refresh();
        $pendingA1->refresh();

        $this->assertSame('revoked', $oldInstance->status);
        $this->assertNull($oldInstance->token_hash);
        $this->assertStringStartsWith('shared-cashier-pc-01#replaced-'.$oldInstance->id.'-', $oldInstance->device_id);
        $this->assertSame('active', $pendingA1->status);
        $this->assertSame('shared-cashier-pc-01', $pendingA1->device_id);

        // Old bearer token must no longer authenticate; new bearer token works
        $this->withToken($oldToken)->postJson('/api/v1/agent/heartbeat', [])->assertStatus(401);
        $this->withToken((string) $resp->json('bearer_token'))->postJson('/api/v1/agent/heartbeat', [])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'agent.reenrolled',
            'entity_id' => (string) $pendingA1->id,
            'tenant_id' => $tenantA->id,
        ]);
    }
}
