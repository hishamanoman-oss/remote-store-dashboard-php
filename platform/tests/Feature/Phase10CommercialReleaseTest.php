<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\SubscriptionPlan;
use App\Domain\Billing\Services\PlanEntitlementService;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Tenants\Models\License;
use App\Domain\Tenants\Models\Tenant;
use App\Domain\Tenants\Services\Ed25519LicenseService;
use App\Domain\Tenants\Services\TenantContext;
use App\Models\User;
use App\Presentation\Livewire\BillingAndUsageWorkspace;
use App\Presentation\Livewire\BranchesManager;
use App\Presentation\Livewire\PlatformTenantsManager;
use App\Presentation\Livewire\TenantOnboardingWorkspace;
use Database\Seeders\DevelopmentDemoSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class Phase10CommercialReleaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DevelopmentDemoSeeder::class);
    }

    public function test_plan_entitlement_service_enforces_starter_quotas_and_features_while_enterprise_allows(): void
    {
        $tenantContext = app(TenantContext::class);
        $entitlements = app(PlanEntitlementService::class);

        $starter = SubscriptionPlan::query()->where('code', 'starter')->firstOrFail();
        $enterprise = SubscriptionPlan::query()->where('code', 'enterprise')->firstOrFail();

        $tenantB = $tenantContext->runWithoutTenantScope(
            fn () => Tenant::query()->where('slug', 'horizon-retail')->firstOrFail()
        );

        $tenantContext->bind($tenantB);
        $subB = $entitlements->latestSubscription($tenantB->id);
        $this->assertNotNull($subB);

        // Downgrade Horizon Retail (1 branch, 1 warehouse) to Starter plan (limit 1 branch, 1 warehouse, no remote_commands)
        $subB->forceFill(['subscription_plan_id' => $starter->id])->save();

        // Branches quota exceeded on Starter
        try {
            $entitlements->assertQuota('branches', $tenantB->id);
            $this->fail('Expected starter branch quota exception was not thrown.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('1 / 1', $e->getMessage());
        }

        // Warehouses quota exceeded on Starter
        try {
            $entitlements->assertQuota('warehouses', $tenantB->id);
            $this->fail('Expected starter warehouse quota exception was not thrown.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('1 / 1', $e->getMessage());
        }

        // Feature gating on Starter: remote_commands and scheduled_reports blocked
        $this->expectException(DomainException::class);
        $entitlements->assertFeature('remote_commands', $tenantB->id);

        // Upgrade back to Enterprise allows quotas and features
        $subB->forceFill(['subscription_plan_id' => $enterprise->id])->save();
        $entitlements->assertQuota('branches', $tenantB->id);
        $entitlements->assertFeature('remote_commands', $tenantB->id);
        $entitlements->assertFeature('scheduled_reports', $tenantB->id);
    }

    public function test_plan_feature_gating_for_scheduled_reports(): void
    {
        $tenantContext = app(TenantContext::class);
        $entitlements = app(PlanEntitlementService::class);
        $starter = SubscriptionPlan::query()->where('code', 'starter')->firstOrFail();
        $tenantB = $tenantContext->runWithoutTenantScope(
            fn () => Tenant::query()->where('slug', 'horizon-retail')->firstOrFail()
        );

        $subB = $entitlements->latestSubscription($tenantB->id);
        $subB->forceFill(['subscription_plan_id' => $starter->id])->save();

        $this->expectException(DomainException::class);
        $entitlements->assertFeature('scheduled_reports', $tenantB->id);
    }

    public function test_suspended_subscription_blocks_tenant_routes_without_impacting_other_tenants(): void
    {
        $tenantContext = app(TenantContext::class);
        $tenantA = $tenantContext->runWithoutTenantScope(
            fn () => Tenant::query()->where('slug', 'al-noor-trading')->firstOrFail()
        );
        $tenantB = $tenantContext->runWithoutTenantScope(
            fn () => Tenant::query()->where('slug', 'horizon-retail')->firstOrFail()
        );
        $owner = User::query()->where('email', 'owner@demo.local')->firstOrFail();

        $subA = Subscription::query()->withoutGlobalScopes()->where('tenant_id', $tenantA->id)->latest('id')->firstOrFail();
        $subA->forceFill(['status' => 'suspended'])->save();

        // Owner on Tenant A is redirected away from /dashboard to /billing, and /billing itself stays accessible
        $this->actingAs($owner)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->get('/dashboard')
            ->assertRedirect(route('billing.index'));

        $this->actingAs($owner)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->get('/billing')
            ->assertOk()
            ->assertSee('data-testid="subscription-suspended-banner"', false);

        // Switching the same owner to Tenant B operates completely unaffected
        $this->actingAs($owner)
            ->withSession(['active_tenant_id' => $tenantB->id])
            ->get('/dashboard')
            ->assertOk();
    }

    public function test_ed25519_license_cli_issue_verify_and_tamper_detection(): void
    {
        $keys = app(Ed25519LicenseService::class)->generateKeyPair();
        config([
            'platform.license_private_key' => $keys['secret_key'],
            'platform.license_public_key' => $keys['public_key'],
        ]);

        $this->artisan('platform:license:issue', [
            '--tenant' => 'al-noor-trading',
            '--edition' => 'enterprise_self_hosted',
            '--days' => 180,
        ])->assertSuccessful();

        $license = License::query()->latest('id')->firstOrFail();
        $this->assertSame('enterprise_self_hosted', $license->edition);
        $this->assertTrue($license->expires_at->greaterThan($license->issued_at));

        $this->artisan('platform:license:verify', [
            '--key-id' => $license->license_key_id,
        ])->assertSuccessful();

        // Tamper payload -> verification MUST fail
        $tampered = $license->payload_json;
        $tampered['edition'] = 'tampered_unlimited';
        $license->forceFill(['payload_json' => $tampered])->save();

        $this->artisan('platform:license:verify', [
            '--key-id' => $license->license_key_id,
        ])->assertFailed();
    }

    public function test_onboarding_wizard_and_billing_workspace_authorization_and_flows(): void
    {
        $owner = User::query()->where('email', 'owner@demo.local')->firstOrFail();
        $observer = User::query()->where('email', 'observer@alnoor.local')->firstOrFail();

        $tenantA = app(TenantContext::class)->runWithoutTenantScope(
            fn () => Tenant::query()->where('slug', 'al-noor-trading')->firstOrFail()
        );

        // Observer cannot access billing or onboarding
        $this->actingAs($observer)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->get('/billing')
            ->assertForbidden();

        $this->actingAs($observer)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->get('/onboarding')
            ->assertForbidden();

        // Owner accesses both & runs wizard + plan update
        $this->actingAs($owner)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->get('/billing')
            ->assertOk();

        $tenantContext = app(TenantContext::class);
        $ownerMemA = $tenantContext->runWithoutTenantScope(fn () => TenantMembership::query()
            ->where('tenant_id', $tenantA->id)
            ->where('user_id', $owner->id)
            ->firstOrFail());
        $tenantContext->bind($tenantA, $ownerMemA);

        Livewire::actingAs($owner)->test(TenantOnboardingWorkspace::class)
            ->set('orgName', 'شركة النور التجارية المحدثة')
            ->call('saveOrganizationStep')
            ->assertSet('step', 2)
            ->set('branchCode', 'ONB-TST-01')
            ->set('branchName', 'فرع التهيئة الاختباري')
            ->set('branchCity', 'الدمام')
            ->set('warehouseName', 'مستودع التهيئة')
            ->call('saveBranchStep')
            ->assertSet('step', 3)
            ->set('selectedPlanCode', 'business')
            ->call('savePlanStep')
            ->assertSet('step', 4);

        Livewire::actingAs($owner)->test(BillingAndUsageWorkspace::class)
            ->set('selectedPlanCode', 'enterprise')
            ->call('changePlan')
            ->assertDispatched('toast');

        $this->assertDatabaseHas('branches', [
            'tenant_id' => $tenantA->id,
            'code' => 'ONB-TST-01',
        ]);
    }

    public function test_platform_admin_can_manage_subscriptions_and_issue_ed25519_licenses(): void
    {
        $keys = app(Ed25519LicenseService::class)->generateKeyPair();
        config([
            'platform.license_private_key' => $keys['secret_key'],
            'platform.license_public_key' => $keys['public_key'],
        ]);

        $admin = User::query()->where('email', 'admin@platform.local')->firstOrFail();
        $tenantA = app(TenantContext::class)->runWithoutTenantScope(
            fn () => Tenant::query()->where('slug', 'al-noor-trading')->firstOrFail()
        );

        $this->actingAs($admin);

        Livewire::test(PlatformTenantsManager::class)
            ->set("tenantPlans.{$tenantA->id}", 'business')
            ->call('changeTenantPlan', $tenantA->id)
            ->set('licenseTenantId', $tenantA->id)
            ->set('licenseEdition', 'enterprise_self_hosted')
            ->set('licenseDays', 365)
            ->call('issueLicense')
            ->assertDispatched('toast');

        $latestLicense = License::query()->latest('id')->firstOrFail();
        Livewire::test(PlatformTenantsManager::class)
            ->call('verifyLicense', $latestLicense->id)
            ->assertDispatched('toast');

        // Also test BranchesManager quota blocking when tenant A switched to starter with >1 branch
        $starter = SubscriptionPlan::query()->where('code', 'starter')->firstOrFail();
        Subscription::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenantA->id)
            ->latest('id')
            ->firstOrFail()
            ->forceFill(['subscription_plan_id' => $starter->id])
            ->save();

        $owner = User::query()->where('email', 'owner@demo.local')->firstOrFail();
        $tenantContext = app(TenantContext::class);
        $ownerMemA = $tenantContext->runWithoutTenantScope(fn () => TenantMembership::query()
            ->where('tenant_id', $tenantA->id)
            ->where('user_id', $owner->id)
            ->firstOrFail());
        $tenantContext->bind($tenantA, $ownerMemA);

        Livewire::actingAs($owner)->test(BranchesManager::class)
            ->set('branchCode', 'BLOCKED-BR')
            ->set('branchName', 'Blocked Branch')
            ->set('branchCity', 'Riyadh')
            ->call('saveBranch')
            ->assertHasErrors(['branchCode']);

        $this->assertDatabaseMissing('branches', [
            'tenant_id' => $tenantA->id,
            'code' => 'BLOCKED-BR',
        ]);
    }

    public function test_platform_admin_can_create_tenant_with_owner_assign_owner_and_edit_tenant_and_owner(): void
    {
        $admin = User::query()->where('email', 'admin@platform.local')->firstOrFail();
        $nonAdmin = User::query()->where('email', 'owner@demo.local')->firstOrFail();

        // Non-platform-admin receives 403
        $this->actingAs($nonAdmin)->get('/platform/tenants')->assertForbidden();
        Livewire::actingAs($nonAdmin)->test(PlatformTenantsManager::class)->assertForbidden();

        // 1. Create Tenant WITH an initial owner and initial branch
        $this->actingAs($admin);
        Livewire::test(PlatformTenantsManager::class)
            ->call('openCreateTenant')
            ->set('tenantName', 'شركة المستقبل التجارية')
            ->set('tenantSlug', 'future-trading-co')
            ->set('defaultCurrency', 'YER')
            ->set('defaultLocale', 'ar')
            ->set('initialBranchName', 'الفرع الرئيسي')
            ->set('initialBranchCity', 'صنعاء')
            ->set('initialOwnerName', 'عمر المالك الأول')
            ->set('initialOwnerEmail', 'omar.owner@future.ye')
            ->set('initialOwnerPassword', 'StrongPass@2026')
            ->call('createTenant')
            ->assertDispatched('toast');

        $tenant1 = app(TenantContext::class)->runWithoutTenantScope(
            fn () => Tenant::query()->where('slug', 'future-trading-co')->firstOrFail()
        );
        $user1 = User::query()->where('email', 'omar.owner@future.ye')->firstOrFail();
        $this->assertDatabaseHas('tenant_memberships', [
            'tenant_id' => $tenant1->id,
            'user_id' => $user1->id,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'platform.tenant_owner_assigned',
            'tenant_id' => $tenant1->id,
        ]);

        // 2. Create a 0-member tenant, then assign owner via Assign Owner modal & verify login to /dashboard
        Livewire::test(PlatformTenantsManager::class)
            ->call('openCreateTenant')
            ->set('tenantName', 'منشأة بدون مالك')
            ->set('tenantSlug', 'zero-member-co')
            ->set('defaultCurrency', 'YER')
            ->set('defaultLocale', 'ar')
            ->set('initialBranchName', 'فرع إب')
            ->set('initialBranchCity', 'إب')
            ->call('createTenant')
            ->assertDispatched('toast');

        $zeroTenant = app(TenantContext::class)->runWithoutTenantScope(
            fn () => Tenant::query()->where('slug', 'zero-member-co')->firstOrFail()
        );
        $this->assertSame(0, TenantMembership::query()->withoutGlobalScopes()->where('tenant_id', $zeroTenant->id)->count());

        Livewire::test(PlatformTenantsManager::class)
            ->call('openAssignOwner', $zeroTenant->id)
            ->set('assignOwnerName', 'سالم مدير سواجر')
            ->set('assignOwnerEmail', 'salem@zero-member.ye')
            ->set('assignOwnerPassword', 'InitialPass!99')
            ->call('saveAssignedOwner')
            ->assertDispatched('toast');

        $assignedUser = User::query()->where('email', 'salem@zero-member.ye')->firstOrFail();
        $this->assertDatabaseHas('user_branch_access', [
            'access_level' => 'manage',
        ]);

        // Log in as newly assigned owner and verify /dashboard access
        $this->post('/logout');
        app('auth')->forgetGuards();
        $this->post('/login', [
            'email' => 'salem@zero-member.ye',
            'password' => 'InitialPass!99',
        ])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk();
        $this->post('/logout');
        app('auth')->forgetGuards();

        // 3. Platform Admin edits tenant name/currency AND owner email + resets password
        $this->actingAs($admin);
        Livewire::test(PlatformTenantsManager::class)
            ->call('openEditTenant', $zeroTenant->id)
            ->set('editTenantName', 'منشأة محدثة')
            ->set('editDefaultCurrency', 'USD')
            ->set('editDefaultLocale', 'en')
            ->set('editDefaultTimezone', 'Asia/Aden')
            ->set('editOwnerName', 'سالم المحدّث')
            ->set('editOwnerEmail', 'salem.new@zero-member.ye')
            ->set('editOwnerNewPassword', 'UpdatedPass!2026')
            ->call('saveEditedTenant')
            ->assertDispatched('toast');

        $zeroTenant->refresh();
        $assignedUser->refresh();
        $this->assertSame('منشأة محدثة', $zeroTenant->name);
        $this->assertSame('USD', $zeroTenant->default_currency);
        $this->assertSame('salem.new@zero-member.ye', $assignedUser->email);

        // Old password / email MUST fail; new email + new password MUST succeed
        $this->post('/logout');
        app('auth')->forgetGuards();
        $this->post('/login', [
            'email' => 'salem.new@zero-member.ye',
            'password' => 'InitialPass!99',
        ])->assertSessionHasErrors('email');

        $this->post('/login', [
            'email' => 'salem.new@zero-member.ye',
            'password' => 'UpdatedPass!2026',
        ])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk();
    }

    public function test_vendor_exports_signed_license_json_and_self_hosted_imports_and_rejects_tampering(): void
    {
        $keys = app(Ed25519LicenseService::class)->generateKeyPair();
        config([
            'platform.deployment_mode' => 'saas',
            'platform.license_private_key' => $keys['secret_key'],
            'platform.license_public_key' => $keys['public_key'],
        ]);

        $admin = User::query()->where('email', 'admin@platform.local')->firstOrFail();
        $tenantA = app(TenantContext::class)->runWithoutTenantScope(
            fn () => Tenant::query()->where('slug', 'al-noor-trading')->firstOrFail()
        );

        // 1. Vendor issues license & exports JSON bundle
        $this->actingAs($admin);
        Livewire::test(PlatformTenantsManager::class)
            ->set('licenseTenantId', $tenantA->id)
            ->set('licenseEdition', 'enterprise_self_hosted')
            ->set('licenseDays', 365)
            ->call('issueLicense')
            ->assertDispatched('toast');

        $issued = License::query()->latest('id')->firstOrFail();

        $exportResponse = Livewire::test(PlatformTenantsManager::class)
            ->call('exportLicense', $issued->id)
            ->assertFileDownloaded($issued->license_key_id.'.json');

        $exportedContent = $exportResponse->effects['download']['content'] ?? null;
        if (is_string($exportedContent) && base64_decode($exportedContent, true) !== false && ! str_starts_with(trim($exportedContent), '{')) {
            $exportedContent = base64_decode($exportedContent, true);
        }
        $this->assertIsString($exportedContent);

        $bundle = json_decode($exportedContent, true, 16, JSON_THROW_ON_ERROR);
        $this->assertSame($issued->license_key_id, $bundle['license_key_id']);
        $this->assertSame('enterprise_self_hosted', $bundle['edition']);
        $this->assertArrayHasKey('payload', $bundle);
        $this->assertArrayHasKey('signature', $bundle);
        $this->assertArrayHasKey('issued_at', $bundle);
        $this->assertArrayHasKey('expires_at', $bundle);

        // 2. Simulate isolated Self-Hosted server with PUBLIC key ONLY (empty private key)
        $issued->delete();
        $this->assertDatabaseMissing('licenses', ['license_key_id' => $bundle['license_key_id']]);

        config([
            'platform.deployment_mode' => 'self_hosted',
            'platform.license_private_key' => '',
            'platform.license_public_key' => $keys['public_key'],
        ]);

        // 2a. Tampering 1 character in payload.edition MUST be rejected
        $tamperedEdition = $bundle;
        $tamperedEdition['edition'] = 'enterprise_self_hostee';
        $tamperedEdition['payload']['edition'] = 'enterprise_self_hostee';

        Livewire::test(PlatformTenantsManager::class)
            ->set('importLicenseJson', json_encode($tamperedEdition, JSON_THROW_ON_ERROR))
            ->call('importLicense')
            ->assertHasErrors('importLicenseJson');

        $this->assertDatabaseMissing('licenses', ['license_key_id' => $bundle['license_key_id']]);

        // 2b. Tampering 1 character in expires_at (both outer and payload) MUST be rejected
        $tamperedExpiry = $bundle;
        $origExpiry = (string) $tamperedExpiry['payload']['expires_at'];
        $mutatedExpiry = substr_replace($origExpiry, str_starts_with($origExpiry, '202') ? '209' : '202', 0, 3);
        $tamperedExpiry['expires_at'] = $mutatedExpiry;
        $tamperedExpiry['payload']['expires_at'] = $mutatedExpiry;

        Livewire::test(PlatformTenantsManager::class)
            ->set('importLicenseJson', json_encode($tamperedExpiry, JSON_THROW_ON_ERROR))
            ->call('importLicense')
            ->assertHasErrors('importLicenseJson');

        $this->assertDatabaseMissing('licenses', ['license_key_id' => $bundle['license_key_id']]);

        // 3. Valid exported JSON bundle activates cleanly using ONLY Public Key
        Livewire::test(PlatformTenantsManager::class)
            ->set('importLicenseJson', $exportedContent)
            ->call('importLicense')
            ->assertHasNoErrors()
            ->assertDispatched('toast');

        $this->assertDatabaseHas('licenses', [
            'license_key_id' => $bundle['license_key_id'],
            'tenant_id' => $tenantA->id,
            'edition' => 'enterprise_self_hosted',
            'status' => 'active',
        ]);
    }

    public function test_self_hosted_mode_enforces_403_lockdown_while_allowing_edit_and_license_import(): void
    {
        $keys = app(Ed25519LicenseService::class)->generateKeyPair();
        config([
            'platform.deployment_mode' => 'saas',
            'platform.license_private_key' => $keys['secret_key'],
            'platform.license_public_key' => $keys['public_key'],
        ]);

        $admin = User::query()->where('email', 'admin@platform.local')->firstOrFail();
        $owner = User::query()->where('email', 'owner@demo.local')->firstOrFail();
        $tenantA = app(TenantContext::class)->runWithoutTenantScope(
            fn () => Tenant::query()->where('slug', 'al-noor-trading')->firstOrFail()
        );

        // Issue a license in SaaS mode to test revocation/deletion guards while locked down
        $this->actingAs($admin);
        Livewire::test(PlatformTenantsManager::class)
            ->set('licenseTenantId', $tenantA->id)
            ->set('licenseeName', 'أنا وأنت للأحذية')
            ->set('licenseEdition', 'enterprise_self_hosted')
            ->set('licenseDays', 365)
            ->call('issueLicense')
            ->assertDispatched('toast');
        $license = License::query()->latest('id')->firstOrFail();

        // Switch to Self-Hosted mode (public key only)
        config([
            'platform.deployment_mode' => 'self_hosted',
            'platform.license_private_key' => '',
            'platform.license_public_key' => $keys['public_key'],
        ]);

        // UI cleanup check
        $this->actingAs($admin)
            ->get('/platform/tenants')
            ->assertOk()
            ->assertSee('data-testid="import-license-panel"', false)
            ->assertDontSee('data-testid="create-tenant-btn"', false)
            ->assertDontSee('data-testid="issue-license-btn"', false);

        // Backend 403 lockdown on SaaS-only mutations
        Livewire::test(PlatformTenantsManager::class)->call('openCreateTenant')->assertForbidden();
        Livewire::test(PlatformTenantsManager::class)
            ->set('tenantName', 'Blocked Co')
            ->set('tenantSlug', 'blocked-co')
            ->call('createTenant')
            ->assertForbidden();
        Livewire::test(PlatformTenantsManager::class)->call('updatePlan', $tenantA->id)->assertForbidden();
        Livewire::test(PlatformTenantsManager::class)->call('toggleSubscriptionSuspension', $tenantA->id)->assertForbidden();
        Livewire::test(PlatformTenantsManager::class)->call('toggleTenantStatus', $tenantA->id)->assertForbidden();
        Livewire::test(PlatformTenantsManager::class)->call('deleteTenant', $tenantA->id, $tenantA->slug)->assertForbidden();
        Livewire::test(PlatformTenantsManager::class)->call('toggleLicenseRevocation', $license->id)->assertForbidden();
        Livewire::test(PlatformTenantsManager::class)->call('deleteLicense', $license->id)->assertForbidden();
        Livewire::test(PlatformTenantsManager::class)->call('issueLicense')->assertForbidden();

        // Editing the single tenant remains allowed in self_hosted mode
        Livewire::test(PlatformTenantsManager::class)
            ->call('openEditTenant', $tenantA->id)
            ->set('editTenantName', 'شركة النور المحدثة')
            ->call('saveEditedTenant')
            ->assertHasNoErrors();
        $this->assertDatabaseHas('tenants', ['id' => $tenantA->id, 'name' => 'شركة النور المحدثة']);

        // /billing hides manual plan upgrades & blocks changePlan with 403 in self_hosted mode
        $this->actingAs($owner)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->get('/billing')
            ->assertOk()
            ->assertSee('data-testid="selfhosted-license-plan-note"', false)
            ->assertDontSee('data-testid="billing-change-plan-btn"', false);

        $this->actingAs($owner)
            ->withSession(['active_tenant_id' => $tenantA->id]);

        Livewire::test(BillingAndUsageWorkspace::class)
            ->set('selectedPlanCode', 'starter')
            ->call('changePlan')
            ->assertForbidden();
    }

    public function test_saas_confirmed_tenant_deletion_requires_exact_slug_and_audits(): void
    {
        config(['platform.deployment_mode' => 'saas']);
        $admin = User::query()->where('email', 'admin@platform.local')->firstOrFail();
        $this->actingAs($admin);

        Livewire::test(PlatformTenantsManager::class)
            ->call('openCreateTenant')
            ->set('tenantName', 'منشأة مؤقتة للحذف')
            ->set('tenantSlug', 'temp-delete-store')
            ->set('defaultCurrency', 'YER')
            ->set('defaultLocale', 'ar')
            ->set('initialBranchName', 'فرع تجريبي')
            ->call('createTenant')
            ->assertHasNoErrors();

        $tempTenant = app(TenantContext::class)->runWithoutTenantScope(
            fn () => Tenant::query()->where('slug', 'temp-delete-store')->firstOrFail()
        );

        // Wrong confirmation slug MUST fail validation and preserve tenant
        Livewire::test(PlatformTenantsManager::class)
            ->call('openDeleteTenant', $tempTenant->id)
            ->set('deleteTenantConfirmSlug', 'wrong-slug')
            ->call('deleteTenant')
            ->assertHasErrors('deleteTenantConfirmSlug');

        $this->assertDatabaseHas('tenants', ['id' => $tempTenant->id, 'slug' => 'temp-delete-store']);

        // Exact slug match deletes tenant & logs platform-level audit record
        Livewire::test(PlatformTenantsManager::class)
            ->call('openDeleteTenant', $tempTenant->id)
            ->set('deleteTenantConfirmSlug', 'temp-delete-store')
            ->call('deleteTenant')
            ->assertHasNoErrors()
            ->assertDispatched('toast');

        $this->assertDatabaseMissing('tenants', ['id' => $tempTenant->id]);
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => null,
            'action' => 'platform.tenant.deleted',
            'entity_type' => 'tenant',
            'entity_id' => (string) $tempTenant->id,
        ]);
    }

    public function test_ed25519_license_licensee_name_revocation_and_deletion_in_saas_mode(): void
    {
        $keys = app(Ed25519LicenseService::class)->generateKeyPair();
        config([
            'platform.deployment_mode' => 'saas',
            'platform.license_private_key' => $keys['secret_key'],
            'platform.license_public_key' => $keys['public_key'],
        ]);

        $admin = User::query()->where('email', 'admin@platform.local')->firstOrFail();
        $this->actingAs($admin);

        // Issue license with explicit licensee_name and NO tenant_id (standalone customer)
        Livewire::test(PlatformTenantsManager::class)
            ->set('licenseTenantId', null)
            ->set('licenseeName', 'أنا وأنت للأحذية — فرع التحرير')
            ->set('licenseEdition', 'enterprise_self_hosted')
            ->set('licenseDays', 365)
            ->call('issueLicense')
            ->assertHasNoErrors()
            ->assertDispatched('toast');

        $license = License::query()->latest('id')->firstOrFail();
        $this->assertSame('أنا وأنت للأحذية — فرع التحرير', $license->payload_json['licensee_name'] ?? null);

        // Tampering licensee_name inside exported JSON MUST be rejected
        $exportRes = Livewire::test(PlatformTenantsManager::class)
            ->call('exportLicense', $license->id)
            ->assertFileDownloaded($license->license_key_id.'.json');

        $exportedRaw = $exportRes->effects['download']['content'] ?? '';
        if (is_string($exportedRaw) && base64_decode($exportedRaw, true) !== false && ! str_starts_with(trim($exportedRaw), '{')) {
            $exportedRaw = base64_decode($exportedRaw, true);
        }
        $tamperedBundle = json_decode((string) $exportedRaw, true, 16, JSON_THROW_ON_ERROR);
        $tamperedBundle['payload']['licensee_name'] = 'متجر مزيف';

        Livewire::test(PlatformTenantsManager::class)
            ->set('importLicenseJson', json_encode($tamperedBundle, JSON_THROW_ON_ERROR))
            ->call('importLicense')
            ->assertHasErrors('importLicenseJson');

        // Revoking blocks export & fails verifyLicense
        Livewire::test(PlatformTenantsManager::class)
            ->call('toggleLicenseRevocation', $license->id)
            ->assertDispatched('toast');

        $license->refresh();
        $this->assertSame('revoked', $license->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'platform.license.revoked', 'entity_id' => (string) $license->id]);

        Livewire::test(PlatformTenantsManager::class)
            ->call('exportLicense', $license->id)
            ->assertNoFileDownloaded()
            ->assertDispatched('toast');

        $verifyResult = app(Ed25519LicenseService::class)->verifyLicenseRecord($license);
        $this->assertFalse($verifyResult['valid']);
        $this->assertSame('License is revoked.', $verifyResult['reason']);

        // Reactivating restores active status & export
        Livewire::test(PlatformTenantsManager::class)
            ->call('toggleLicenseRevocation', $license->id)
            ->assertDispatched('toast');
        $license->refresh();
        $this->assertSame('active', $license->status);

        Livewire::test(PlatformTenantsManager::class)
            ->call('exportLicense', $license->id)
            ->assertFileDownloaded($license->license_key_id.'.json');

        // CLI --licensee option embeds licensee_name in signed payload
        $this->artisan('platform:license:issue', [
            '--licensee' => 'عميل تجريبي CLI',
            '--edition' => 'enterprise_self_hosted',
            '--days' => 90,
        ])->assertSuccessful();
        $cliLicense = License::query()->latest('id')->firstOrFail();
        $this->assertSame('عميل تجريبي CLI', $cliLicense->payload_json['licensee_name'] ?? null);

        // Confirmed delete removes license & logs audit entry
        Livewire::test(PlatformTenantsManager::class)
            ->call('openDeleteLicense', $license->id)
            ->call('deleteLicense')
            ->assertDispatched('toast');

        $this->assertDatabaseMissing('licenses', ['id' => $license->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'platform.license.deleted', 'entity_id' => (string) $license->id]);
    }
}
