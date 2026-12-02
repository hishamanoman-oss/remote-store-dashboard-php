<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Services\AuditLogger;
use App\Domain\Tenants\Models\License;
use App\Domain\Tenants\Models\Tenant;
use App\Domain\Tenants\Services\Ed25519LicenseService;
use App\Domain\Tenants\Services\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class LicenseIssueCommand extends Command
{
    protected $signature = 'platform:license:issue
        {--tenant= : Optional tenant slug}
        {--licensee= : Optional licensee or customer organization name}
        {--edition=enterprise_self_hosted : License edition}
        {--days=365 : Validity in days}';

    protected $description = 'Issue a cryptographically signed Ed25519 Self-Hosted license and persist it in licenses.';

    public function handle(
        Ed25519LicenseService $licenseService,
        TenantContext $tenantContext,
        AuditLogger $audit,
    ): int {
        $privateKey = (string) config('platform.license_private_key', '');
        if ($privateKey === '') {
            $this->error('PLATFORM_LICENSE_PRIVATE_KEY is not configured.');

            return self::FAILURE;
        }

        $tenantSlug = $this->option('tenant');
        $tenant = null;
        if (is_string($tenantSlug) && trim($tenantSlug) !== '') {
            $tenant = $tenantContext->runWithoutTenantScope(
                fn () => Tenant::query()->where('slug', trim($tenantSlug))->first()
            );

            if ($tenant === null) {
                $this->error("Tenant with slug [{$tenantSlug}] not found.");

                return self::FAILURE;
            }
        }

        $edition = trim((string) $this->option('edition')) ?: 'enterprise_self_hosted';
        $licenseeOption = trim((string) ($this->option('licensee') ?? ''));
        $licenseeName = $licenseeOption !== '' ? $licenseeOption : ($tenant?->name ?? 'Instance-Wide');
        $days = max(1, (int) $this->option('days'));
        $issuedAt = now()->utc()->toImmutable();
        $expiresAt = $issuedAt->addDays($days);
        $keyId = 'LIC-'.now()->format('Y').'-'.strtoupper(Str::random(8));

        $payload = [
            'license_key_id' => $keyId,
            'edition' => $edition,
            'tenant_slug' => $tenant?->slug ?? 'instance-wide',
            'licensee_name' => $licenseeName,
            'issued_at' => $issuedAt->toIso8601String(),
            'expires_at' => $expiresAt->toIso8601String(),
        ];

        $signature = $licenseService->signPayload($payload, $privateKey);

        $license = License::query()->create([
            'tenant_id' => $tenant?->id,
            'license_key_id' => $keyId,
            'edition' => $edition,
            'payload_json' => $payload,
            'signature' => $signature,
            'status' => 'active',
            'issued_at' => $issuedAt,
            'expires_at' => $expiresAt,
            'verified_at' => now(),
        ]);

        $audit->log('license.issued', 'license', $license->id, [
            'license_key_id' => $keyId,
            'edition' => $edition,
            'expires_at' => $expiresAt->toIso8601String(),
        ], tenantId: $tenant?->id);

        $this->line((string) json_encode([
            'license_key_id' => $keyId,
            'payload' => $payload,
            'signature' => $signature,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
