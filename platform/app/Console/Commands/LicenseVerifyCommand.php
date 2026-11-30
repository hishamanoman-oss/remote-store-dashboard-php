<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Tenants\Models\License;
use App\Domain\Tenants\Services\Ed25519LicenseService;
use Illuminate\Console\Command;

final class LicenseVerifyCommand extends Command
{
    protected $signature = 'platform:license:verify {--key-id= : License Key ID to verify}';

    protected $description = 'Verify the Ed25519 cryptographic signature and expiry of a stored license.';

    public function handle(Ed25519LicenseService $licenseService): int
    {
        $keyId = trim((string) $this->option('key-id'));
        if ($keyId === '') {
            $this->error('Option --key-id is required.');

            return self::FAILURE;
        }

        $license = License::query()->where('license_key_id', $keyId)->first();
        if ($license === null) {
            $this->error("License [{$keyId}] not found.");

            return self::FAILURE;
        }

        $result = $licenseService->verifyLicenseRecord($license);
        if (! $result['valid']) {
            $this->error("LICENSE_INVALID: {$result['reason']}");

            return self::FAILURE;
        }

        $this->info("LICENSE_VALID: {$license->license_key_id} ({$license->edition}) expires {$license->expires_at?->toIso8601String()}");

        return self::SUCCESS;
    }
}
