<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\SubscriptionPlan;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Identity\Services\RbacCatalog;
use App\Domain\Tenants\Models\Tenant;
use App\Domain\Tenants\Services\TenantContext;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class BootstrapProductionCommand extends Command
{
    protected $signature = 'platform:bootstrap
        {--tenant-name= : Initial standalone tenant display name}
        {--tenant-slug= : Initial tenant slug (optional)}
        {--currency=YER : Default ISO currency code (e.g. YER, SAR, USD)}
        {--locale=ar : Default UI locale (ar or en)}
        {--admin-name=Platform Administrator : Initial admin display name}
        {--admin-email= : Initial Platform Admin & Owner email}
        {--admin-password= : Initial admin password}';

    protected $description = 'Seed mandatory RBAC permissions/roles, default subscription plans, and optional initial tenant/admin without demo data.';

    public function handle(TenantContext $tenantContext): int
    {
        RbacCatalog::seed();

        $tenantContext->runWithoutTenantScope(function (): void {
            $this->ensureDefaultPlans();

            $adminEmail = trim((string) $this->option('admin-email'));
            $adminPassword = (string) $this->option('admin-password');
            $adminName = trim((string) $this->option('admin-name')) ?: 'Platform Administrator';
            $tenantName = trim((string) $this->option('tenant-name'));
            $tenantSlugInput = trim((string) $this->option('tenant-slug'));
            $currency = strtoupper(trim((string) $this->option('currency')) ?: 'YER');
            $locale = in_array(strtolower(trim((string) $this->option('locale'))), ['ar', 'en'], true)
                ? strtolower(trim((string) $this->option('locale')))
                : 'ar';

            $adminUser = null;
            if ($adminEmail !== '' && $adminPassword !== '') {
                $adminUser = User::query()->updateOrCreate(
                    ['email' => strtolower($adminEmail)],
                    [
                        'name' => $adminName,
                        'password' => Hash::make($adminPassword),
                        'is_platform_admin' => true,
                        'is_active' => true,
                        'preferred_locale' => $locale,
                        'preferred_theme' => 'light',
                    ]
                );
                $this->info("Bootstrapped Platform Admin account: {$adminUser->email}");
            }

            if ($tenantName !== '') {
                $slug = $tenantSlugInput !== '' ? Str::slug($tenantSlugInput) : Str::slug($tenantName);
                if ($slug === '') {
                    $slug = 'primary-tenant';
                }

                $tenant = Tenant::query()->updateOrCreate(
                    ['slug' => $slug],
                    [
                        'name' => $tenantName,
                        'status' => 'active',
                        'default_currency' => $currency,
                        'default_timezone' => 'Asia/Aden',
                        'default_locale' => $locale,
                    ]
                );

                $enterprisePlan = SubscriptionPlan::query()->where('code', 'enterprise')->first();
                if ($enterprisePlan && Subscription::query()->where('tenant_id', $tenant->id)->doesntExist()) {
                    Subscription::query()->create([
                        'tenant_id' => $tenant->id,
                        'subscription_plan_id' => $enterprisePlan->id,
                        'status' => 'active',
                        'starts_at' => now(),
                        'ends_at' => now()->addYear(),
                    ]);
                }

                if ($adminUser !== null) {
                    $ownerRole = Role::query()->whereNull('tenant_id')->where('slug', 'tenant_owner')->first();
                    $membership = TenantMembership::query()->updateOrCreate(
                        ['tenant_id' => $tenant->id, 'user_id' => $adminUser->id],
                        ['status' => 'active', 'is_default' => true, 'joined_at' => now()]
                    );
                    if ($ownerRole !== null) {
                        $membership->roles()->syncWithoutDetaching([$ownerRole->id]);
                    }
                }

                $this->info("Bootstrapped Tenant: {$tenant->name} ({$tenant->slug})");
            }
        });

        $this->info('PLATFORM_BOOTSTRAP_READY');

        return self::SUCCESS;
    }

    private function ensureDefaultPlans(): void
    {
        $plans = [
            [
                'code' => 'starter',
                'name_en' => 'Starter',
                'name_ar' => 'الباقة الأساسية',
                'description_en' => 'Single-branch POS analytics for small retail.',
                'description_ar' => 'تحليلات فرع واحد لمتاجر التجزئة الناشئة.',
                'monthly_price_reference' => '299.0000',
                'currency_code' => 'SAR',
                'max_users' => 3,
                'max_branches' => 1,
                'max_warehouses' => 1,
                'max_data_sources' => 1,
                'features_json' => ['dashboard_realtime', 'csv_exports'],
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'code' => 'business',
                'name_en' => 'Business',
                'name_ar' => 'باقة الأعمال',
                'description_en' => 'Multi-branch synchronization, alerts, and scheduled reports.',
                'description_ar' => 'ربط متعدد الفروع وتنبيهات وتقارير مجدولة وأوامر عن بُعد.',
                'monthly_price_reference' => '799.0000',
                'currency_code' => 'SAR',
                'max_users' => 15,
                'max_branches' => 5,
                'max_warehouses' => 10,
                'max_data_sources' => 5,
                'features_json' => ['dashboard_realtime', 'csv_exports', 'remote_commands', 'scheduled_reports'],
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'code' => 'enterprise',
                'name_en' => 'Enterprise',
                'name_ar' => 'باقة المؤسسات',
                'description_en' => 'High-volume multi-warehouse BI, CDC ready & custom RBAC.',
                'description_ar' => 'تحليلات ومستودعات موسعة مع دعم CDC وصلاحيات مخصصة.',
                'monthly_price_reference' => '1999.0000',
                'currency_code' => 'SAR',
                'max_users' => 100,
                'max_branches' => 50,
                'max_warehouses' => 100,
                'max_data_sources' => 25,
                'features_json' => ['dashboard_realtime', 'csv_exports', 'remote_commands', 'scheduled_reports', 'cdc_binlog', 'custom_roles'],
                'is_active' => true,
                'sort_order' => 3,
            ],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::query()->updateOrCreate(
                ['code' => $plan['code']],
                $plan
            );
        }
    }
}
