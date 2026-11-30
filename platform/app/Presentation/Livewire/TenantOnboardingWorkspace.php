<?php

declare(strict_types=1);

namespace App\Presentation\Livewire;

use App\Application\Services\AuditLogger;
use App\Domain\Billing\Models\BillingRecord;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\SubscriptionPlan;
use App\Domain\Billing\Services\PlanEntitlementService;
use App\Domain\Organizations\Models\Branch;
use App\Domain\Organizations\Models\Warehouse;
use App\Domain\Tenants\Services\TenantContext;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

final class TenantOnboardingWorkspace extends Component
{
    public int $step = 1;

    // Step 1: Organization Profile
    public string $orgName = '';

    public string $currency = 'SAR';

    public string $timezone = 'Asia/Riyadh';

    public string $locale = 'ar';

    // Step 2: First Branch & Warehouse
    public string $branchCode = '';

    public string $branchName = '';

    public string $branchCity = 'الرياض';

    public string $warehouseName = '';

    // Step 3: Plan selection
    public string $selectedPlanCode = 'business';

    public function mount(TenantContext $tenantContext, PlanEntitlementService $entitlements): void
    {
        abort_unless($tenantContext->id() !== null && $tenantContext->hasPermission('settings.manage'), 403);

        $tenant = $tenantContext->tenant();
        if ($tenant !== null) {
            $this->orgName = $tenant->name;
            $this->currency = $tenant->default_currency;
            $this->timezone = $tenant->default_timezone;
            $this->locale = $tenant->default_locale;
        }

        $sub = $entitlements->latestSubscription();
        if ($sub?->plan !== null) {
            $this->selectedPlanCode = $sub->plan->code;
        }
    }

    public function goToStep(int $target): void
    {
        if ($target >= 1 && $target <= 4) {
            $this->step = $target;
        }
    }

    public function saveOrganizationStep(TenantContext $tenantContext, AuditLogger $audit): void
    {
        abort_unless($tenantContext->hasPermission('settings.manage'), 403);

        $validated = $this->validate([
            'orgName' => ['required', 'string', 'max:160'],
            'currency' => ['required', 'string', 'size:3'],
            'timezone' => ['required', 'string', 'max:64'],
            'locale' => ['required', 'in:ar,en'],
        ]);

        $tenant = $tenantContext->tenant();
        if ($tenant !== null) {
            $tenant->forceFill([
                'name' => trim($validated['orgName']),
                'default_currency' => strtoupper($validated['currency']),
                'default_timezone' => trim($validated['timezone']),
                'default_locale' => $validated['locale'],
            ])->save();

            $audit->log('onboarding.organization_updated', 'tenant', $tenant->id, [
                'currency' => $tenant->default_currency,
            ], tenantId: $tenant->id);
        }

        $this->step = 2;
        $this->dispatch('toast', message: __('ui.saved_successfully'), type: 'success');
    }

    public function saveBranchStep(TenantContext $tenantContext, PlanEntitlementService $entitlements, AuditLogger $audit): void
    {
        abort_unless($tenantContext->hasPermission('settings.manage'), 403);
        $tenantId = $tenantContext->id();

        if (trim($this->branchCode) === '' && Branch::query()->exists()) {
            $this->step = 3;

            return;
        }

        $validated = $this->validate([
            'branchCode' => [
                'required',
                'string',
                'max:40',
                Rule::unique('branches', 'code')->where(fn ($q) => $q->where('tenant_id', $tenantId)),
            ],
            'branchName' => ['required', 'string', 'max:150'],
            'branchCity' => ['required', 'string', 'max:80'],
            'warehouseName' => ['required', 'string', 'max:150'],
        ]);

        try {
            $entitlements->assertQuota('branches', $tenantId);
            $entitlements->assertQuota('warehouses', $tenantId);
        } catch (DomainException $e) {
            $this->addError('branchCode', $e->getMessage());

            return;
        }

        DB::transaction(function () use ($validated, $audit): void {
            $branch = Branch::query()->create([
                'code' => strtoupper(trim($validated['branchCode'])),
                'name' => trim($validated['branchName']),
                'city' => trim($validated['branchCity']),
                'status' => 'active',
                'timezone' => $this->timezone,
            ]);

            $warehouse = Warehouse::query()->create([
                'branch_id' => $branch->id,
                'code' => 'WH-'.strtoupper(Str::random(4)),
                'name' => trim($validated['warehouseName']),
                'is_default' => true,
                'status' => 'active',
            ]);

            $audit->log('onboarding.branch_created', 'branch', $branch->id, [
                'warehouse_id' => $warehouse->id,
            ]);
        });

        $this->branchCode = '';
        $this->branchName = '';
        $this->warehouseName = '';
        $this->step = 3;
        $this->dispatch('toast', message: __('ui.created_successfully'), type: 'success');
    }

    public function savePlanStep(TenantContext $tenantContext, AuditLogger $audit): void
    {
        abort_unless($tenantContext->hasPermission('settings.manage'), 403);
        $tenantId = $tenantContext->id();

        $plan = SubscriptionPlan::query()
            ->where('code', $this->selectedPlanCode)
            ->where('is_active', true)
            ->firstOrFail();

        $subscription = DB::transaction(function () use ($tenantId, $plan): Subscription {
            $existing = Subscription::query()
                ->where('tenant_id', $tenantId)
                ->latest('id')
                ->first();

            if ($existing !== null) {
                $existing->forceFill([
                    'subscription_plan_id' => $plan->id,
                    'status' => $existing->isOperational() ? $existing->status : 'active',
                ])->save();

                return $existing->fresh();
            }

            $sub = Subscription::query()->create([
                'subscription_plan_id' => $plan->id,
                'status' => 'active',
                'starts_at' => now(),
                'ends_at' => now()->addYear(),
            ]);

            BillingRecord::query()->create([
                'subscription_id' => $sub->id,
                'invoice_number' => 'INV-SUB-'.now()->format('Ymd').'-'.strtoupper(Str::random(5)),
                'amount' => $plan->monthly_price_reference,
                'currency_code' => $plan->currency_code,
                'status' => 'issued',
                'period_start' => now()->startOfMonth()->toDateString(),
                'period_end' => now()->endOfMonth()->toDateString(),
                'issued_at' => now(),
            ]);

            return $sub;
        });

        $audit->log('onboarding.plan_selected', 'subscription', $subscription->id, [
            'plan_code' => $plan->code,
        ], tenantId: $tenantId);

        $this->step = 4;
        $this->dispatch('toast', message: __('ui.saved_successfully'), type: 'success');
    }

    public function render(TenantContext $tenantContext): View
    {
        abort_unless($tenantContext->hasPermission('settings.manage'), 403);

        return view('livewire.tenant-onboarding-workspace', [
            'plans' => SubscriptionPlan::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'branchesCount' => Branch::query()->count(),
        ]);
    }
}
