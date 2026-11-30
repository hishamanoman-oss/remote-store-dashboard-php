<?php

declare(strict_types=1);

namespace App\Domain\Billing\Policies;

use App\Domain\Billing\Models\BillingRecord;
use App\Domain\Tenants\Services\TenantContext;
use App\Models\User;

final class BillingRecordPolicy
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->tenantContext->id() !== null
            && $this->tenantContext->hasPermission('settings.manage');
    }

    public function view(User $user, BillingRecord $record): bool
    {
        return (int) $record->tenant_id === $this->tenantContext->id()
            && $this->tenantContext->hasPermission('settings.manage');
    }
}
