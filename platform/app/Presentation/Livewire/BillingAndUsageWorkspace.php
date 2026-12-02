<?php

declare(strict_types=1);

namespace App\Presentation\Livewire;

use App\Application\Services\AuditLogger;
use App\Domain\Billing\Models\BillingRecord;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\SubscriptionPlan;
use App\Domain\Billing\Services\PlanEntitlementService;
use App\Domain\Tenants\Services\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

final class BillingAndUsageWorkspace extends Component
{
    public string $selectedPlanCode = '';

    public function mount(TenantContext $tenantContext, PlanEntitlementService $entitlements): void
    {
        Gate::authorize('viewAny', Subscription::class);

        $sub = $entitlements->latestSubscription($tenantContext->id());
        $this->selectedPlanCode = $sub?->plan?->code ?? 'enterprise';
    }

    public function changePlan(TenantContext $tenantContext, PlanEntitlementService $entitlements, AuditLogger $audit): void
    {
        Gate::authorize('viewAny', Subscription::class);
        abort_if((string) config('platform.deployment_mode', 'saas') === 'self_hosted', 403);
        $tenantId = $tenantContext->id();

        $plan = SubscriptionPlan::query()
            ->where('code', $this->selectedPlanCode)
            ->where('is_active', true)
            ->firstOrFail();

        $sub = $entitlements->latestSubscription($tenantId);
        if ($sub === null) {
            $sub = Subscription::query()->create([
                'subscription_plan_id' => $plan->id,
                'status' => 'active',
                'starts_at' => now(),
                'ends_at' => now()->addYear(),
            ]);
        } else {
            $sub->forceFill(['subscription_plan_id' => $plan->id])->save();
        }

        $audit->log('billing.plan_changed', 'subscription', $sub->id, ['plan_code' => $plan->code], tenantId: $tenantId);
        $this->dispatch('toast', message: __('ui.saved_successfully'), type: 'success');
    }

    public function render(TenantContext $tenantContext, PlanEntitlementService $entitlements): View
    {
        Gate::authorize('viewAny', Subscription::class);

        $usage = $entitlements->usageSummary($tenantContext->id());
        $plans = SubscriptionPlan::query()->where('is_active', true)->orderBy('sort_order')->get();
        $records = BillingRecord::query()->latest('id')->limit(20)->get();

        return view('livewire.billing-and-usage-workspace', [
            'usage' => $usage,
            'plans' => $plans,
            'records' => $records,
            'deploymentMode' => (string) config('platform.deployment_mode', 'saas'),
        ]);
    }
}
