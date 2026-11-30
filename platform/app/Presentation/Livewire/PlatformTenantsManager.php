<?php

declare(strict_types=1);

namespace App\Presentation\Livewire;

use App\Application\Services\AuditLogger;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\SubscriptionPlan;
use App\Domain\Organizations\Models\Branch;
use App\Domain\Organizations\Models\Warehouse;
use App\Domain\Tenants\Models\License;
use App\Domain\Tenants\Models\Tenant;
use App\Domain\Tenants\Services\Ed25519LicenseService;
use App\Domain\Tenants\Services\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

final class PlatformTenantsManager extends Component
{
    public bool $showCreateModal = false;

    public string $tenantName = '';

    public string $tenantSlug = '';

    public string $defaultCurrency = 'SAR';

    public string $defaultLocale = 'ar';

    public string $initialBranchName = '';

    public string $initialBranchCity = '';

    public ?int $licenseTenantId = null;

    public string $licenseEdition = 'enterprise_self_hosted';

    public int $licenseDays = 365;

    /** @var array<int, string> */
    public array $tenantPlans = [];

    public function mount(): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);
    }

    public function openCreateTenant(): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);

        $this->resetValidation();
        $this->tenantName = '';
        $this->tenantSlug = '';
        $this->defaultCurrency = 'SAR';
        $this->defaultLocale = 'ar';
        $this->initialBranchName = '';
        $this->initialBranchCity = '';
        $this->showCreateModal = true;
    }

    public function createTenant(TenantContext $tenantContext, AuditLogger $audit): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);

        $validated = $this->validate([
            'tenantName' => ['required', 'string', 'max:160'],
            'tenantSlug' => ['required', 'string', 'max:120', 'alpha_dash', Rule::unique('tenants', 'slug')],
            'defaultCurrency' => ['required', 'string', 'size:3'],
            'defaultLocale' => ['required', 'in:ar,en'],
            'initialBranchName' => ['nullable', 'string', 'max:150'],
            'initialBranchCity' => ['nullable', 'string', 'max:80'],
        ]);

        $tenant = $tenantContext->runWithoutTenantScope(function () use ($validated): Tenant {
            return DB::transaction(function () use ($validated): Tenant {
                $tenant = Tenant::query()->create([
                    'name' => trim($validated['tenantName']),
                    'slug' => Str::lower(trim($validated['tenantSlug'])),
                    'status' => 'active',
                    'default_currency' => strtoupper($validated['defaultCurrency']),
                    'default_timezone' => 'Asia/Riyadh',
                    'default_locale' => $validated['defaultLocale'],
                ]);

                if (! empty($validated['initialBranchName'])) {
                    $branch = Branch::query()->create([
                        'tenant_id' => $tenant->id,
                        'code' => 'BR-MAIN',
                        'name' => trim($validated['initialBranchName']),
                        'city' => trim((string) ($validated['initialBranchCity'] ?: 'Riyadh')),
                        'status' => 'active',
                    ]);

                    Warehouse::query()->create([
                        'tenant_id' => $tenant->id,
                        'branch_id' => $branch->id,
                        'code' => 'WH-MAIN',
                        'name' => 'Main Warehouse',
                        'is_default' => true,
                        'status' => 'active',
                    ]);
                }

                return $tenant;
            });
        });

        $audit->log('platform.tenant_created', 'tenant', $tenant->id, ['slug' => $tenant->slug], tenantId: null);

        $this->showCreateModal = false;
        $this->dispatch('toast', message: __('ui.created_successfully'), type: 'success');
    }

    public function toggleTenantStatus(int $tenantId, TenantContext $tenantContext, AuditLogger $audit): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);

        $tenant = $tenantContext->runWithoutTenantScope(fn () => Tenant::query()->findOrFail($tenantId));
        $newStatus = $tenant->status === 'active' ? 'suspended' : 'active';
        $tenant->update(['status' => $newStatus]);

        $audit->log('platform.tenant_status_toggled', 'tenant', $tenant->id, ['status' => $newStatus], tenantId: null);
        $this->dispatch('toast', message: __('ui.saved_successfully'), type: 'success');
    }

    public function changeTenantPlan(int $tenantId, TenantContext $tenantContext, AuditLogger $audit): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);

        $planCode = $this->tenantPlans[$tenantId] ?? '';
        $plan = SubscriptionPlan::query()->where('code', $planCode)->where('is_active', true)->firstOrFail();

        $tenant = $tenantContext->runWithoutTenantScope(fn () => Tenant::query()->findOrFail($tenantId));
        $sub = $tenantContext->runWithoutTenantScope(
            fn () => Subscription::query()->where('tenant_id', $tenant->id)->latest('id')->first()
        );

        if ($sub === null) {
            $sub = Subscription::query()->create([
                'tenant_id' => $tenant->id,
                'subscription_plan_id' => $plan->id,
                'status' => 'active',
                'starts_at' => now(),
            ]);
        } else {
            $sub->update(['subscription_plan_id' => $plan->id]);
        }

        $audit->log('platform.tenant_plan_changed', 'subscription', $sub->id, ['plan_code' => $plan->code], tenantId: $tenant->id);
        $this->dispatch('toast', message: __('ui.saved_successfully'), type: 'success');
    }

    public function toggleSubscriptionStatus(int $tenantId, TenantContext $tenantContext, AuditLogger $audit): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);

        $sub = $tenantContext->runWithoutTenantScope(
            fn () => Subscription::query()->where('tenant_id', $tenantId)->latest('id')->first()
        );

        if ($sub === null) {
            $defaultPlan = SubscriptionPlan::query()->orderBy('sort_order')->first();
            if ($defaultPlan === null) {
                $this->dispatch('toast', message: __('ui.no_plans_available'), type: 'error');

                return;
            }
            $sub = Subscription::query()->create([
                'tenant_id' => $tenantId,
                'subscription_plan_id' => $defaultPlan->id,
                'status' => 'suspended',
                'starts_at' => now(),
            ]);
        } else {
            $nextStatus = $sub->status === 'suspended' ? 'active' : 'suspended';
            $sub->update(['status' => $nextStatus]);
        }

        $audit->log('platform.subscription_status_toggled', 'subscription', $sub->id, ['status' => $sub->status], tenantId: $tenantId);
        $this->dispatch('toast', message: __('ui.saved_successfully'), type: 'success');
    }

    public function issueLicense(
        TenantContext $tenantContext,
        Ed25519LicenseService $licenseService,
        AuditLogger $audit,
    ): void {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);

        $privateKey = (string) config('platform.license_private_key', '');
        if ($privateKey === '') {
            $this->dispatch('toast', message: __('ui.license_private_key_missing'), type: 'error');

            return;
        }

        $this->validate([
            'licenseEdition' => ['required', 'string', 'max:60'],
            'licenseDays' => ['required', 'integer', 'min:1', 'max:3650'],
        ]);

        $tenant = $this->licenseTenantId
            ? $tenantContext->runWithoutTenantScope(fn () => Tenant::query()->find($this->licenseTenantId))
            : null;

        $issuedAt = now()->utc()->toImmutable();
        $expiresAt = $issuedAt->addDays($this->licenseDays);
        $keyId = 'LIC-'.now()->format('Y').'-'.strtoupper(Str::random(8));

        $payload = [
            'license_key_id' => $keyId,
            'edition' => trim($this->licenseEdition),
            'tenant_slug' => $tenant?->slug ?? 'instance-wide',
            'issued_at' => $issuedAt->toIso8601String(),
            'expires_at' => $expiresAt->toIso8601String(),
        ];

        $signature = $licenseService->signPayload($payload, $privateKey);

        $license = License::query()->create([
            'tenant_id' => $tenant?->id,
            'license_key_id' => $keyId,
            'edition' => trim($this->licenseEdition),
            'payload_json' => $payload,
            'signature' => $signature,
            'status' => 'active',
            'issued_at' => $issuedAt,
            'expires_at' => $expiresAt,
            'verified_at' => now(),
        ]);

        $audit->log('license.issued', 'license', $license->id, [
            'license_key_id' => $keyId,
            'edition' => $license->edition,
        ], tenantId: $tenant?->id);

        $this->dispatch('toast', message: __('ui.license_issued_toast', ['key' => $keyId]), type: 'success');
    }

    public function verifyLicense(int $licenseId, Ed25519LicenseService $licenseService, AuditLogger $audit): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);

        $license = License::query()->findOrFail($licenseId);
        $result = $licenseService->verifyLicenseRecord($license);

        if ($result['valid']) {
            $license->update(['verified_at' => now()]);
            $audit->log('license.verified', 'license', $license->id, ['valid' => true], tenantId: $license->tenant_id);
            $this->dispatch('toast', message: __('ui.license_valid_toast', ['key' => $license->license_key_id]), type: 'success');
        } else {
            $audit->log('license.verification_failed', 'license', $license->id, ['reason' => $result['reason']], tenantId: $license->tenant_id);
            $this->dispatch('toast', message: __('ui.license_invalid_toast', ['reason' => (string) $result['reason']]), type: 'error');
        }
    }

    public function render(TenantContext $tenantContext, Ed25519LicenseService $licenseService): View
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);

        $tenants = $tenantContext->runWithoutTenantScope(fn () => Tenant::query()
            ->withCount(['branches', 'memberships'])
            ->with(['licenses' => fn ($q) => $q->latest('id')])
            ->orderBy('id')
            ->get());

        $subscriptionsByTenant = $tenantContext->runWithoutTenantScope(
            fn () => Subscription::query()
                ->with('plan')
                ->orderByDesc('id')
                ->get()
                ->unique('tenant_id')
                ->keyBy('tenant_id')
        );

        foreach ($tenants as $t) {
            if (! isset($this->tenantPlans[$t->id])) {
                $this->tenantPlans[$t->id] = $subscriptionsByTenant->get($t->id)?->plan?->code ?? 'enterprise';
            }
        }

        $plans = SubscriptionPlan::query()->where('is_active', true)->orderBy('sort_order')->get();
        $licenses = License::query()->with('tenant:id,name,slug')->latest('id')->get();

        return view('livewire.platform-tenants-manager', [
            'tenants' => $tenants,
            'subscriptionsByTenant' => $subscriptionsByTenant,
            'plans' => $plans,
            'licenses' => $licenses,
            'deploymentMode' => (string) config('platform.deployment_mode', 'saas'),
            'hasLicenseKeyConfigured' => (string) config('platform.license_public_key', '') !== '',
            'canIssueLicense' => (string) config('platform.license_private_key', '') !== '',
            'licenseService' => $licenseService,
        ]);
    }
}
