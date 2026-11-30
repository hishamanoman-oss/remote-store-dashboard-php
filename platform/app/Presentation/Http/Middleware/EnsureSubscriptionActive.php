<?php

declare(strict_types=1);

namespace App\Presentation\Http\Middleware;

use App\Domain\Billing\Services\PlanEntitlementService;
use App\Domain\Tenants\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureSubscriptionActive
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly PlanEntitlementService $entitlements,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = $this->tenantContext->id();
        if ($tenantId === null) {
            return $next($request);
        }

        // Always allow billing/notice/logout/context-switching/platform-admin routes so suspended tenants
        // see a clear notice or can switch to another non-suspended tenant cleanly.
        if (
            $request->routeIs('billing.*')
            || $request->routeIs('logout')
            || $request->routeIs('context.*')
            || $request->routeIs('preferences.*')
            || $request->routeIs('platform.*')
            || $request->routeIs('system.status')
        ) {
            return $next($request);
        }

        if ($this->entitlements->isSubscriptionSuspended($tenantId)) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => __('ui.subscription_suspended_notice'),
                ], 403);
            }

            if ($this->tenantContext->hasPermission('settings.manage')) {
                return redirect()->route('billing.index')->with('error', __('ui.subscription_suspended_notice'));
            }

            abort(403, __('ui.subscription_suspended_notice'));
        }

        return $next($request);
    }
}
