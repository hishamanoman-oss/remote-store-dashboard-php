<?php

declare(strict_types=1);

namespace App\Presentation\Http\Middleware;

use App\Domain\Tenants\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class CheckPermission
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $candidates = array_values(array_filter(array_map('trim', explode('|', $permission))));

        if (! $this->tenantContext->hasAnyPermission($candidates)) {
            $user = $request->user();
            if (
                $user !== null
                && $user->is_platform_admin
                && $this->tenantContext->membership() === null
                && in_array('dashboard.view', $candidates, true)
            ) {
                return redirect()->route('platform.tenants');
            }

            abort(403, "Missing required permission [{$permission}].");
        }

        return $next($request);
    }
}
