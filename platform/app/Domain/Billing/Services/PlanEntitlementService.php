<?php

declare(strict_types=1);

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Models\Subscription;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Integrations\Models\DataSource;
use App\Domain\Organizations\Models\Branch;
use App\Domain\Organizations\Models\Warehouse;
use App\Domain\Tenants\Services\TenantContext;
use DomainException;

final class PlanEntitlementService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function latestSubscription(?int $tenantId = null): ?Subscription
    {
        $resolvedTenantId = $tenantId ?? $this->tenantContext->id();
        if ($resolvedTenantId === null) {
            return null;
        }

        return $this->tenantContext->runWithoutTenantScope(fn () => Subscription::query()
            ->with('plan')
            ->where('tenant_id', $resolvedTenantId)
            ->latest('id')
            ->first());
    }

    public function isSubscriptionSuspended(?int $tenantId = null): bool
    {
        $subscription = $this->latestSubscription($tenantId);

        return $subscription !== null && ! $subscription->isOperational();
    }

    public function assertSubscriptionActive(?int $tenantId = null): void
    {
        if ($this->isSubscriptionSuspended($tenantId)) {
            throw new DomainException(__('ui.subscription_suspended_notice'));
        }
    }

    public function assertQuota(string $resource, ?int $tenantId = null): void
    {
        $resolvedTenantId = $tenantId ?? $this->tenantContext->id();
        if ($resolvedTenantId === null) {
            throw new DomainException('Active tenant context is required.');
        }

        $subscription = $this->latestSubscription($resolvedTenantId);
        if ($subscription === null) {
            return;
        }

        if (! $subscription->isOperational()) {
            throw new DomainException(__('ui.subscription_suspended_notice'));
        }

        $plan = $subscription->plan;
        if ($plan === null) {
            return;
        }

        $counts = $this->resourceCounts($resolvedTenantId);
        $limit = match ($resource) {
            'users' => (int) $plan->max_users,
            'branches' => (int) $plan->max_branches,
            'warehouses' => (int) $plan->max_warehouses,
            'data_sources' => (int) $plan->max_data_sources,
            default => throw new DomainException("Unknown quota resource [{$resource}]."),
        };

        $current = $counts[$resource] ?? 0;
        if ($current >= $limit) {
            throw new DomainException(__('ui.plan_quota_exceeded', [
                'resource' => __('ui.quota_'.$resource),
                'current' => $current,
                'limit' => $limit,
                'plan' => app()->getLocale() === 'ar' ? $plan->name_ar : $plan->name_en,
            ]));
        }
    }

    public function assertFeature(string $feature, ?int $tenantId = null): void
    {
        $resolvedTenantId = $tenantId ?? $this->tenantContext->id();
        if ($resolvedTenantId === null) {
            return;
        }

        $subscription = $this->latestSubscription($resolvedTenantId);
        if ($subscription === null) {
            return;
        }

        if (! $subscription->isOperational()) {
            throw new DomainException(__('ui.subscription_suspended_notice'));
        }

        $plan = $subscription->plan;
        if ($plan !== null && ! $plan->hasFeature($feature)) {
            throw new DomainException(__('ui.plan_feature_unavailable', [
                'feature' => $feature,
                'plan' => app()->getLocale() === 'ar' ? $plan->name_ar : $plan->name_en,
            ]));
        }
    }

    /**
     * @return array{
     *     subscription: Subscription|null,
     *     is_suspended: bool,
     *     counts: array{users: int, branches: int, warehouses: int, data_sources: int},
     *     limits: array{users: int|null, branches: int|null, warehouses: int|null, data_sources: int|null}
     * }
     */
    public function usageSummary(?int $tenantId = null): array
    {
        $resolvedTenantId = $tenantId ?? $this->tenantContext->id();
        $subscription = $this->latestSubscription($resolvedTenantId);
        $plan = $subscription?->plan;
        $counts = $resolvedTenantId !== null
            ? $this->resourceCounts($resolvedTenantId)
            : ['users' => 0, 'branches' => 0, 'warehouses' => 0, 'data_sources' => 0];

        return [
            'subscription' => $subscription,
            'is_suspended' => $subscription !== null && ! $subscription->isOperational(),
            'counts' => $counts,
            'limits' => [
                'users' => $plan ? (int) $plan->max_users : null,
                'branches' => $plan ? (int) $plan->max_branches : null,
                'warehouses' => $plan ? (int) $plan->max_warehouses : null,
                'data_sources' => $plan ? (int) $plan->max_data_sources : null,
            ],
        ];
    }

    /**
     * @return array{users: int, branches: int, warehouses: int, data_sources: int}
     */
    private function resourceCounts(int $tenantId): array
    {
        return $this->tenantContext->runWithoutTenantScope(fn (): array => [
            'users' => TenantMembership::query()->where('tenant_id', $tenantId)->where('status', 'active')->count(),
            'branches' => Branch::query()->where('tenant_id', $tenantId)->count(),
            'warehouses' => Warehouse::query()->where('tenant_id', $tenantId)->count(),
            'data_sources' => DataSource::query()->where('tenant_id', $tenantId)->count(),
        ]);
    }
}
