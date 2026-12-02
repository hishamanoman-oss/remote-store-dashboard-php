<?php

declare(strict_types=1);

namespace App\Presentation\Livewire;

use App\Application\Services\AuditLogger;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\SubscriptionPlan;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Organizations\Models\Branch;
use App\Domain\Organizations\Models\UserBranchAccess;
use App\Domain\Organizations\Models\Warehouse;
use App\Domain\Tenants\Models\License;
use App\Domain\Tenants\Models\Tenant;
use App\Domain\Tenants\Services\Ed25519LicenseService;
use App\Domain\Tenants\Services\TenantContext;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class PlatformTenantsManager extends Component
{
    use WithFileUploads;
    public bool $showCreateModal = false;

    public string $tenantName = '';

    public string $tenantSlug = '';

    public string $defaultCurrency = 'SAR';

    public string $defaultLocale = 'ar';

    public string $initialBranchName = '';

    public string $initialBranchCity = '';

    public string $initialOwnerName = '';

    public string $initialOwnerEmail = '';

    public string $initialOwnerPassword = '';

    // Assign Owner modal
    public bool $showAssignOwnerModal = false;

    public ?int $assignOwnerTenantId = null;

    public string $assignOwnerTenantName = '';

    public string $assignOwnerName = '';

    public string $assignOwnerEmail = '';

    public string $assignOwnerPassword = '';

    // Edit Tenant & Primary Owner modal
    public bool $showEditModal = false;

    public ?int $editTenantId = null;

    public string $editTenantName = '';

    public string $editDefaultCurrency = 'SAR';

    public string $editDefaultLocale = 'ar';

    public string $editDefaultTimezone = 'Asia/Riyadh';

    public ?int $editOwnerUserId = null;

    public string $editOwnerName = '';

    public string $editOwnerEmail = '';

    public string $editOwnerNewPassword = '';

    public ?int $licenseTenantId = null;

    public string $licenseeName = '';

    public string $licenseEdition = 'enterprise_self_hosted';

    public int $licenseDays = 365;

    // Delete Tenant confirmation modal (SaaS only)
    public bool $showDeleteTenantModal = false;

    public ?int $deleteTenantId = null;

    public string $deleteTenantName = '';

    public string $deleteTenantSlug = '';

    public string $deleteTenantConfirmSlug = '';

    // Delete License confirmation modal (SaaS only)
    public bool $showDeleteLicenseModal = false;

    public ?int $deleteLicenseId = null;

    public string $deleteLicenseKeyId = '';

    public string $importLicenseJson = '';

    /** @var mixed */
    public $importLicenseFile = null;

    public bool $showLicenseJsonModal = false;

    public string $previewLicenseKeyId = '';

    public string $previewLicenseJsonText = '';

    /** @var array<int, string> */
    public array $tenantPlans = [];

    private function isSelfHosted(): bool
    {
        return (string) config('platform.deployment_mode', 'saas') === 'self_hosted';
    }

    public function mount(): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);
    }

    public function openCreateTenant(): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);
        abort_if($this->isSelfHosted(), 403);

        $this->resetValidation();
        $this->tenantName = '';
        $this->tenantSlug = '';
        $this->defaultCurrency = 'SAR';
        $this->defaultLocale = 'ar';
        $this->initialBranchName = '';
        $this->initialBranchCity = '';
        $this->initialOwnerName = '';
        $this->initialOwnerEmail = '';
        $this->initialOwnerPassword = '';
        $this->showCreateModal = true;
    }

    public function createTenant(TenantContext $tenantContext, AuditLogger $audit): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);
        abort_if($this->isSelfHosted(), 403);

        $hasOwnerInput = trim($this->initialOwnerName) !== ''
            || trim($this->initialOwnerEmail) !== ''
            || $this->initialOwnerPassword !== '';

        $rules = [
            'tenantName' => ['required', 'string', 'max:160'],
            'tenantSlug' => ['required', 'string', 'max:120', 'alpha_dash', Rule::unique('tenants', 'slug')],
            'defaultCurrency' => ['required', 'string', 'size:3'],
            'defaultLocale' => ['required', 'in:ar,en'],
            'initialBranchName' => ['nullable', 'string', 'max:150'],
            'initialBranchCity' => ['nullable', 'string', 'max:80'],
        ];

        if ($hasOwnerInput) {
            $normalizedEmail = strtolower(trim($this->initialOwnerEmail));
            $userExists = $normalizedEmail !== '' && User::query()->where('email', $normalizedEmail)->exists();
            $rules['initialOwnerName'] = ['required', 'string', 'max:120'];
            $rules['initialOwnerEmail'] = ['required', 'email', 'max:160'];
            $rules['initialOwnerPassword'] = $userExists
                ? ['nullable', 'string', 'min:8']
                : ['required', 'string', 'min:8'];
        }

        $validated = $this->validate($rules);

        $result = $tenantContext->runWithoutTenantScope(function () use ($validated, $hasOwnerInput): array {
            return DB::transaction(function () use ($validated, $hasOwnerInput): array {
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

                $ownerInfo = null;
                if ($hasOwnerInput) {
                    $ownerInfo = $this->assignOwnerRecord(
                        $tenant,
                        (string) $validated['initialOwnerName'],
                        (string) $validated['initialOwnerEmail'],
                        $validated['initialOwnerPassword'] ?? null,
                    );
                }

                return ['tenant' => $tenant, 'owner' => $ownerInfo];
            });
        });

        /** @var Tenant $tenant */
        $tenant = $result['tenant'];
        $audit->log('platform.tenant_created', 'tenant', $tenant->id, ['slug' => $tenant->slug], tenantId: null);

        if ($result['owner'] !== null) {
            $audit->log('platform.tenant_owner_assigned', 'tenant_membership', $result['owner']['membership']->id, [
                'tenant_id' => $tenant->id,
                'owner_email' => $result['owner']['user']->email,
                'created_user' => $result['owner']['created_user'],
            ], tenantId: $tenant->id);
        }

        $this->showCreateModal = false;
        $this->initialOwnerPassword = '';
        $this->dispatch('toast', message: __('ui.created_successfully'), type: 'success');
    }

    public function openAssignOwner(int $tenantId, TenantContext $tenantContext): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);
        abort_if($this->isSelfHosted(), 403);

        $tenant = $tenantContext->runWithoutTenantScope(fn () => Tenant::query()->findOrFail($tenantId));

        $this->resetValidation();
        $this->assignOwnerTenantId = $tenant->id;
        $this->assignOwnerTenantName = $tenant->name;
        $this->assignOwnerName = '';
        $this->assignOwnerEmail = '';
        $this->assignOwnerPassword = '';
        $this->showAssignOwnerModal = true;
    }

    public function saveAssignedOwner(TenantContext $tenantContext, AuditLogger $audit): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);
        abort_if($this->isSelfHosted(), 403);

        $tenant = $tenantContext->runWithoutTenantScope(
            fn () => Tenant::query()->findOrFail((int) $this->assignOwnerTenantId)
        );

        $normalizedEmail = strtolower(trim($this->assignOwnerEmail));
        $userExists = $normalizedEmail !== '' && User::query()->where('email', $normalizedEmail)->exists();

        $validated = $this->validate([
            'assignOwnerName' => [$userExists ? 'nullable' : 'required', 'string', 'max:120'],
            'assignOwnerEmail' => ['required', 'email', 'max:160'],
            'assignOwnerPassword' => [$userExists ? 'nullable' : 'required', 'string', 'min:8'],
        ]);

        $assigned = $tenantContext->runWithoutTenantScope(
            fn () => DB::transaction(fn () => $this->assignOwnerRecord(
                $tenant,
                (string) ($validated['assignOwnerName'] ?? ''),
                (string) $validated['assignOwnerEmail'],
                $validated['assignOwnerPassword'] ?? null,
            ))
        );

        $audit->log('platform.tenant_owner_assigned', 'tenant_membership', $assigned['membership']->id, [
            'tenant_id' => $tenant->id,
            'owner_email' => $assigned['user']->email,
            'created_user' => $assigned['created_user'],
        ], tenantId: $tenant->id);

        $this->showAssignOwnerModal = false;
        $this->assignOwnerPassword = '';
        $this->dispatch('toast', message: __('ui.saved_successfully'), type: 'success');
    }

    public function openEditTenant(int $tenantId, TenantContext $tenantContext): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);

        $tenant = $tenantContext->runWithoutTenantScope(fn () => Tenant::query()->findOrFail($tenantId));
        $primaryOwnerMembership = $this->findPrimaryOwnerMembership($tenantContext, $tenant->id);

        $this->resetValidation();
        $this->editTenantId = $tenant->id;
        $this->editTenantName = $tenant->name;
        $this->editDefaultCurrency = $tenant->default_currency;
        $this->editDefaultLocale = $tenant->default_locale;
        $this->editDefaultTimezone = $tenant->default_timezone;

        if ($primaryOwnerMembership?->user !== null) {
            $this->editOwnerUserId = $primaryOwnerMembership->user->id;
            $this->editOwnerName = $primaryOwnerMembership->user->name;
            $this->editOwnerEmail = $primaryOwnerMembership->user->email;
        } else {
            $this->editOwnerUserId = null;
            $this->editOwnerName = '';
            $this->editOwnerEmail = '';
        }

        $this->editOwnerNewPassword = '';
        $this->showEditModal = true;
    }

    public function saveEditedTenant(TenantContext $tenantContext, AuditLogger $audit): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);

        $tenant = $tenantContext->runWithoutTenantScope(
            fn () => Tenant::query()->findOrFail((int) $this->editTenantId)
        );

        $rules = [
            'editTenantName' => ['required', 'string', 'max:160'],
            'editDefaultCurrency' => ['required', 'string', 'size:3'],
            'editDefaultLocale' => ['required', 'in:ar,en'],
            'editDefaultTimezone' => ['required', 'string', 'max:64'],
        ];

        if ($this->editOwnerUserId !== null) {
            $rules['editOwnerName'] = ['required', 'string', 'max:120'];
            $rules['editOwnerEmail'] = [
                'required',
                'email',
                'max:160',
                Rule::unique('users', 'email')->ignore($this->editOwnerUserId),
            ];
            $rules['editOwnerNewPassword'] = ['nullable', 'string', 'min:8'];
        }

        $validated = $this->validate($rules);
        $passwordReset = false;

        $tenantContext->runWithoutTenantScope(function () use ($tenant, $validated, &$passwordReset): void {
            DB::transaction(function () use ($tenant, $validated, &$passwordReset): void {
                $tenant->forceFill([
                    'name' => trim($validated['editTenantName']),
                    'default_currency' => strtoupper($validated['editDefaultCurrency']),
                    'default_locale' => $validated['editDefaultLocale'],
                    'default_timezone' => trim($validated['editDefaultTimezone']),
                ])->save();

                if ($this->editOwnerUserId !== null) {
                    $ownerUser = User::query()->findOrFail($this->editOwnerUserId);
                    $ownerUpdates = [
                        'name' => trim($validated['editOwnerName']),
                        'email' => strtolower(trim($validated['editOwnerEmail'])),
                    ];
                    if (! empty($validated['editOwnerNewPassword'])) {
                        $ownerUpdates['password'] = Hash::make((string) $validated['editOwnerNewPassword']);
                        $passwordReset = true;
                    }
                    $ownerUser->forceFill($ownerUpdates)->save();
                }
            });
        });

        $audit->log('platform.tenant_updated', 'tenant', $tenant->id, [
            'name' => $tenant->name,
            'default_currency' => $tenant->default_currency,
            'default_locale' => $tenant->default_locale,
            'owner_user_id' => $this->editOwnerUserId,
            'password_reset' => $passwordReset,
        ], tenantId: $tenant->id);

        $this->showEditModal = false;
        $this->editOwnerNewPassword = '';
        $this->dispatch('toast', message: __('ui.saved_successfully'), type: 'success');
    }

    /**
     * @return array{user: User, membership: TenantMembership, created_user: bool}
     */
    private function assignOwnerRecord(Tenant $tenant, string $name, string $email, ?string $password): array
    {
        $normalizedEmail = strtolower(trim($email));
        $user = User::query()->where('email', $normalizedEmail)->first();
        $createdUser = false;

        if ($user === null) {
            $user = User::query()->create([
                'name' => trim($name) !== '' ? trim($name) : $normalizedEmail,
                'email' => $normalizedEmail,
                'password' => Hash::make((string) ($password ?: bin2hex(random_bytes(16)))),
                'is_platform_admin' => false,
                'is_active' => true,
                'preferred_locale' => $tenant->default_locale ?: 'ar',
                'preferred_theme' => 'light',
            ]);
            $createdUser = true;
        }

        $hasOtherDefault = TenantMembership::query()
            ->where('user_id', $user->id)
            ->where('tenant_id', '!=', $tenant->id)
            ->where('is_default', true)
            ->exists();

        $membership = TenantMembership::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'user_id' => $user->id],
            [
                'status' => 'active',
                'is_default' => ! $hasOtherDefault,
                'joined_at' => now(),
            ]
        );

        $ownerRole = Role::query()->whereNull('tenant_id')->where('slug', 'tenant_owner')->firstOrFail();
        $membership->roles()->sync([$ownerRole->id]);

        $branchIds = Branch::query()->where('tenant_id', $tenant->id)->pluck('id');
        UserBranchAccess::query()->where('tenant_membership_id', $membership->id)->delete();
        foreach ($branchIds as $branchId) {
            UserBranchAccess::query()->create([
                'tenant_membership_id' => $membership->id,
                'branch_id' => (int) $branchId,
                'access_level' => 'manage',
            ]);
        }

        return ['user' => $user, 'membership' => $membership, 'created_user' => $createdUser];
    }

    private function findPrimaryOwnerMembership(TenantContext $tenantContext, int $tenantId): ?TenantMembership
    {
        return $tenantContext->runWithoutTenantScope(fn () => TenantMembership::query()
            ->where('tenant_id', $tenantId)
            ->whereHas('roles', fn ($q) => $q->where('slug', 'tenant_owner'))
            ->with('user')
            ->orderBy('id')
            ->first());
    }

    public function toggleTenantStatus(int $tenantId, TenantContext $tenantContext, AuditLogger $audit): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);
        abort_if($this->isSelfHosted(), 403);

        $tenant = $tenantContext->runWithoutTenantScope(fn () => Tenant::query()->findOrFail($tenantId));
        $newStatus = $tenant->status === 'active' ? 'suspended' : 'active';
        $tenant->update(['status' => $newStatus]);

        $audit->log('platform.tenant_status_toggled', 'tenant', $tenant->id, ['status' => $newStatus], tenantId: null);
        $this->dispatch('toast', message: __('ui.saved_successfully'), type: 'success');
    }

    public function changeTenantPlan(int $tenantId, TenantContext $tenantContext, AuditLogger $audit): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);
        abort_if($this->isSelfHosted(), 403);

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

    public function updatePlan(int $tenantId, TenantContext $tenantContext, AuditLogger $audit): void
    {
        $this->changeTenantPlan($tenantId, $tenantContext, $audit);
    }

    public function toggleSubscriptionStatus(int $tenantId, TenantContext $tenantContext, AuditLogger $audit): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);
        abort_if($this->isSelfHosted(), 403);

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

    public function toggleSubscriptionSuspension(int $tenantId, TenantContext $tenantContext, AuditLogger $audit): void
    {
        $this->toggleSubscriptionStatus($tenantId, $tenantContext, $audit);
    }

    public function openDeleteTenant(int $tenantId, TenantContext $tenantContext): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);
        abort_if($this->isSelfHosted(), 403);

        $tenant = $tenantContext->runWithoutTenantScope(fn () => Tenant::query()->findOrFail($tenantId));

        $this->resetValidation();
        $this->deleteTenantId = $tenant->id;
        $this->deleteTenantName = $tenant->name;
        $this->deleteTenantSlug = $tenant->slug;
        $this->deleteTenantConfirmSlug = '';
        $this->showDeleteTenantModal = true;
    }

    public function deleteTenant(
        TenantContext $tenantContext,
        AuditLogger $audit,
        ?int $tenantId = null,
        ?string $confirmSlug = null,
    ): void {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);
        abort_if($this->isSelfHosted(), 403);

        $targetId = $tenantId ?? $this->deleteTenantId;
        if ($targetId === null) {
            return;
        }

        $tenant = $tenantContext->runWithoutTenantScope(fn () => Tenant::query()->findOrFail($targetId));
        $typedSlug = trim((string) ($confirmSlug ?? $this->deleteTenantConfirmSlug));

        if ($typedSlug !== $tenant->slug) {
            $this->addError('deleteTenantConfirmSlug', __('ui.delete_tenant_slug_mismatch'));
            $this->dispatch('toast', message: __('ui.delete_tenant_slug_mismatch'), type: 'error');

            return;
        }

        $deletedId = $tenant->id;
        $deletedName = $tenant->name;
        $deletedSlug = $tenant->slug;

        $tenantContext->runWithoutTenantScope(function () use ($tenant): void {
            DB::transaction(function () use ($tenant): void {
                $tenant->delete();
            });
        });

        if (session('active_tenant_id') === $deletedId) {
            session()->forget('active_tenant_id');
        }
        unset($this->tenantPlans[$deletedId]);

        $audit->log('platform.tenant.deleted', 'tenant', $deletedId, [
            'name' => $deletedName,
            'slug' => $deletedSlug,
        ], tenantId: null);

        $this->showDeleteTenantModal = false;
        $this->deleteTenantId = null;
        $this->deleteTenantName = '';
        $this->deleteTenantSlug = '';
        $this->deleteTenantConfirmSlug = '';
        $this->dispatch('toast', message: __('ui.tenant_deleted_toast', ['slug' => $deletedSlug]), type: 'success');
    }

    public function issueLicense(
        TenantContext $tenantContext,
        Ed25519LicenseService $licenseService,
        AuditLogger $audit,
    ): void {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);
        abort_if($this->isSelfHosted(), 403);

        $privateKey = (string) config('platform.license_private_key', '');
        if ($privateKey === '') {
            $this->dispatch('toast', message: __('ui.license_private_key_missing'), type: 'error');

            return;
        }

        $this->validate([
            'licenseeName' => ['nullable', 'string', 'max:160'],
            'licenseEdition' => ['required', 'string', 'max:60'],
            'licenseDays' => ['required', 'integer', 'min:1', 'max:3650'],
        ]);

        $tenant = $this->licenseTenantId
            ? $tenantContext->runWithoutTenantScope(fn () => Tenant::query()->find($this->licenseTenantId))
            : null;

        $resolvedLicensee = trim($this->licenseeName) !== ''
            ? trim($this->licenseeName)
            : ($tenant?->name ?? 'Instance-Wide');

        $issuedAt = now()->utc()->toImmutable();
        $expiresAt = $issuedAt->addDays($this->licenseDays);
        $keyId = 'LIC-'.now()->format('Y').'-'.strtoupper(Str::random(8));

        $payload = [
            'license_key_id' => $keyId,
            'edition' => trim($this->licenseEdition),
            'tenant_slug' => $tenant?->slug ?? 'instance-wide',
            'licensee_name' => $resolvedLicensee,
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
            'licensee_name' => $resolvedLicensee,
        ], tenantId: $tenant?->id);

        $this->licenseeName = '';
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

    public function toggleLicenseRevocation(int $licenseId, AuditLogger $audit): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);
        abort_if($this->isSelfHosted(), 403);

        $license = License::query()->findOrFail($licenseId);
        $nextStatus = $license->status === 'revoked' ? 'active' : 'revoked';

        $license->forceFill(['status' => $nextStatus])->save();

        $audit->log(
            $nextStatus === 'revoked' ? 'platform.license.revoked' : 'platform.license.reactivated',
            'license',
            $license->id,
            ['license_key_id' => $license->license_key_id, 'status' => $nextStatus],
            tenantId: $license->tenant_id
        );

        $toastKey = $nextStatus === 'revoked' ? 'ui.license_revoked_toast' : 'ui.license_reactivated_toast';
        $this->dispatch('toast', message: __($toastKey, ['key' => $license->license_key_id]), type: 'success');
    }

    public function openDeleteLicense(int $licenseId): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);
        abort_if($this->isSelfHosted(), 403);

        $license = License::query()->findOrFail($licenseId);
        $this->deleteLicenseId = $license->id;
        $this->deleteLicenseKeyId = $license->license_key_id;
        $this->showDeleteLicenseModal = true;
    }

    public function deleteLicense(AuditLogger $audit, ?int $licenseId = null): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);
        abort_if($this->isSelfHosted(), 403);

        $targetId = $licenseId ?? $this->deleteLicenseId;
        if ($targetId === null) {
            return;
        }

        $license = License::query()->findOrFail($targetId);
        $deletedId = $license->id;
        $deletedKey = $license->license_key_id;
        $deletedTenantId = $license->tenant_id;

        $license->delete();

        $audit->log('platform.license.deleted', 'license', $deletedId, [
            'license_key_id' => $deletedKey,
        ], tenantId: $deletedTenantId);

        $this->showDeleteLicenseModal = false;
        $this->deleteLicenseId = null;
        $this->deleteLicenseKeyId = '';
        $this->dispatch('toast', message: __('ui.license_deleted_toast', ['key' => $deletedKey]), type: 'success');
    }

    public function updatedImportLicenseFile(): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);

        if ($this->importLicenseFile !== null && method_exists($this->importLicenseFile, 'get')) {
            $this->importLicenseJson = (string) $this->importLicenseFile->get();
        }
    }

    public function exportLicense(int $licenseId, AuditLogger $audit): ?StreamedResponse
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);
        abort_if($this->isSelfHosted(), 403);

        $license = License::query()->findOrFail($licenseId);
        if ($license->status === 'revoked') {
            $this->dispatch('toast', message: __('ui.license_revoked_export_blocked'), type: 'error');

            return null;
        }

        $bundle = $this->buildLicenseBundle($license);

        $audit->log('license.exported', 'license', $license->id, [
            'license_key_id' => $license->license_key_id,
        ], tenantId: $license->tenant_id);

        $json = json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return response()->streamDownload(static function () use ($json): void {
            echo $json;
        }, $license->license_key_id.'.json', [
            'Content-Type' => 'application/json; charset=utf-8',
        ]);
    }

    public function openPreviewLicense(int $licenseId): void
    {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);

        $license = License::query()->findOrFail($licenseId);
        $this->previewLicenseKeyId = $license->license_key_id;
        $this->previewLicenseJsonText = json_encode(
            $this->buildLicenseBundle($license),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
        $this->showLicenseJsonModal = true;
    }

    public function importLicense(
        TenantContext $tenantContext,
        Ed25519LicenseService $licenseService,
        AuditLogger $audit,
    ): void {
        abort_unless(Auth::user()?->is_platform_admin === true, 403);

        $this->resetValidation();

        if ($this->importLicenseFile !== null) {
            $this->validate([
                'importLicenseFile' => ['nullable', 'file', 'max:256'],
            ]);
            if (trim($this->importLicenseJson) === '' && method_exists($this->importLicenseFile, 'get')) {
                $this->importLicenseJson = (string) $this->importLicenseFile->get();
            }
        }

        $raw = trim($this->importLicenseJson);
        if ($raw === '') {
            $this->addError('importLicenseJson', __('ui.license_json_invalid'));
            $this->dispatch('toast', message: __('ui.license_json_invalid'), type: 'error');

            return;
        }

        try {
            $decoded = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            $this->addError('importLicenseJson', __('ui.license_json_invalid'));
            $this->dispatch('toast', message: __('ui.license_json_invalid'), type: 'error');

            return;
        }

        if (! is_array($decoded) || ! is_array($decoded['payload'] ?? null) || ! is_string($decoded['signature'] ?? null)) {
            $this->addError('importLicenseJson', __('ui.license_json_invalid'));
            $this->dispatch('toast', message: __('ui.license_json_invalid'), type: 'error');

            return;
        }

        /** @var array<string, mixed> $payload */
        $payload = $decoded['payload'];
        $signature = trim((string) $decoded['signature']);

        // Reject mismatches between outer wrapper fields and signed payload fields.
        if (isset($decoded['license_key_id']) && (string) $decoded['license_key_id'] !== (string) ($payload['license_key_id'] ?? '')) {
            $this->rejectLicenseImport($audit, __('ui.license_payload_mismatch'));

            return;
        }
        if (isset($decoded['edition']) && (string) $decoded['edition'] !== (string) ($payload['edition'] ?? '')) {
            $this->rejectLicenseImport($audit, __('ui.license_payload_mismatch'));

            return;
        }
        if (isset($decoded['licensee_name']) && (string) $decoded['licensee_name'] !== (string) ($payload['licensee_name'] ?? '')) {
            $this->rejectLicenseImport($audit, __('ui.license_payload_mismatch'));

            return;
        }
        if (isset($decoded['expires_at']) && isset($payload['expires_at'])) {
            try {
                if (CarbonImmutable::parse((string) $decoded['expires_at'])->ne(CarbonImmutable::parse((string) $payload['expires_at']))) {
                    $this->rejectLicenseImport($audit, __('ui.license_payload_mismatch'));

                    return;
                }
            } catch (Throwable) {
                $this->rejectLicenseImport($audit, __('ui.license_payload_mismatch'));

                return;
            }
        }

        $verify = $licenseService->verify($payload, $signature);
        if (! $verify['valid']) {
            $reason = (string) ($verify['reason'] ?? 'Invalid signature');
            $this->rejectLicenseImport($audit, __('ui.license_invalid_toast', ['reason' => $reason]), [
                'license_key_id' => $payload['license_key_id'] ?? null,
                'reason' => $reason,
            ]);

            return;
        }

        $keyId = trim((string) $payload['license_key_id']);
        $edition = trim((string) $payload['edition']);
        $tenantSlug = trim((string) ($payload['tenant_slug'] ?? 'instance-wide'));

        $tenant = ($tenantSlug !== '' && $tenantSlug !== 'instance-wide')
            ? $tenantContext->runWithoutTenantScope(fn () => Tenant::query()->where('slug', $tenantSlug)->first())
            : null;

        try {
            $issuedAt = isset($payload['issued_at'])
                ? CarbonImmutable::parse((string) $payload['issued_at'])
                : now()->utc()->toImmutable();
            $expiresAt = CarbonImmutable::parse((string) $payload['expires_at']);
        } catch (Throwable) {
            $this->rejectLicenseImport($audit, __('ui.license_json_invalid'));

            return;
        }

        $license = License::query()->updateOrCreate(
            ['license_key_id' => $keyId],
            [
                'tenant_id' => $tenant?->id,
                'edition' => $edition,
                'payload_json' => $payload,
                'signature' => $signature,
                'status' => 'active',
                'issued_at' => $issuedAt,
                'expires_at' => $expiresAt,
                'verified_at' => now(),
            ]
        );

        $audit->log('license.imported', 'license', $license->id, [
            'license_key_id' => $license->license_key_id,
            'edition' => $license->edition,
            'tenant_slug' => $tenantSlug,
        ], tenantId: $tenant?->id);

        $this->importLicenseJson = '';
        $this->importLicenseFile = null;
        $this->dispatch('toast', message: __('ui.license_imported_toast', ['key' => $license->license_key_id]), type: 'success');
    }

    /**
     * @return array<string, mixed>
     */
    private function buildLicenseBundle(License $license): array
    {
        return [
            'license_key_id' => $license->license_key_id,
            'edition' => $license->edition,
            'payload' => is_array($license->payload_json) ? $license->payload_json : [],
            'signature' => $license->signature,
            'issued_at' => $license->issued_at?->toIso8601String(),
            'expires_at' => $license->expires_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function rejectLicenseImport(AuditLogger $audit, string $message, array $meta = []): void
    {
        $audit->log('license.import_rejected', 'license', null, array_merge(['error' => $message], $meta), tenantId: null);
        $this->addError('importLicenseJson', $message);
        $this->dispatch('toast', message: $message, type: 'error');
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
