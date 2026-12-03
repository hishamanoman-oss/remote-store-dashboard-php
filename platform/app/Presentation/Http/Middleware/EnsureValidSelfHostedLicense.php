<?php

declare(strict_types=1);

namespace App\Presentation\Http\Middleware;

use App\Domain\Tenants\Models\License;
use App\Domain\Tenants\Services\Ed25519LicenseService;
use App\Domain\Tenants\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureValidSelfHostedLicense
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly Ed25519LicenseService $licenseService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ((string) config('platform.deployment_mode', 'saas') !== 'self_hosted') {
            return $next($request);
        }

        $user = $request->user();
        if ($user === null) {
            return $next($request);
        }

        if (
            $request->routeIs('login')
            || $request->routeIs('login.attempt')
            || $request->routeIs('logout')
            || $request->routeIs('password.*')
            || $request->routeIs('system.status')
            || $request->routeIs('preferences.*')
            || $request->routeIs('platform.*')
            || $request->routeIs('license.required')
            || $request->is('up')
        ) {
            return $next($request);
        }

        // Allow Livewire XHR requests triggered from allowed pages (e.g. Platform Admin importing a license on /platform/tenants)
        if ($user->is_platform_admin && ($request->is('livewire/*') || $request->routeIs('livewire.*') || $request->routeIs('*.livewire.*'))) {
            return $next($request);
        }

        if ($this->hasValidActiveLicense()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('ui.license_required_banner'),
            ], 403);
        }

        if ($user->is_platform_admin) {
            return redirect()
                ->route('platform.tenants')
                ->with('error', __('ui.license_required_admin_banner'));
        }

        return redirect()->route('license.required');
    }

    public function hasValidActiveLicense(): bool
    {
        $licenses = $this->tenantContext->runWithoutTenantScope(
            fn () => License::query()
                ->where('status', 'active')
                ->orderByDesc('id')
                ->get()
        );

        foreach ($licenses as $license) {
            /** @var array<string, mixed> $payload */
            $payload = is_array($license->payload_json) ? $license->payload_json : [];
            $check = $this->licenseService->verify($payload, (string) $license->signature);

            if ($check['valid']) {
                return true;
            }
        }

        return false;
    }
}
