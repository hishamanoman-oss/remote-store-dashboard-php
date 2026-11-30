<?php

declare(strict_types=1);

namespace App\Domain\Billing\Policies;

use App\Domain\Billing\Models\Subscription;
use App\Domain\Tenants\Services\TenantContext;
use App\Models\User;

final class SubscriptionPolicy
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function viewAny(User $user): bool
    {
        if ($user->is_platform_admin) {
            return true;
        }

        return $this->tenantContext->id() !== null
            && $this->tenantContext->hasPermission('settings.manage');
    }

    public function view(User $user, Subscription $subscription): bool
    {
        if ($user->is_platform_admin) {
            return true;
        }

        return (int) $subscription->tenant_id === $this->tenantContext->id()
            && $this->tenantContext->hasPermission('settings.manage');
    }
}
