<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Billing\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionPlan>
 */
final class SubscriptionPlanFactory extends Factory
{
    protected $model = SubscriptionPlan::class;

    public function definition(): array
    {
        return [
            'code' => 'plan-'.$this->faker->unique()->lexify('????'),
            'name_en' => 'Business Plan',
            'name_ar' => 'باقة الأعمال',
            'description_en' => 'Commercial business subscription tier.',
            'description_ar' => 'باقة اشتراك الأعمال التجارية.',
            'monthly_price_reference' => '499.0000',
            'currency_code' => 'SAR',
            'max_users' => 15,
            'max_branches' => 5,
            'max_warehouses' => 10,
            'max_data_sources' => 3,
            'features_json' => ['remote_commands', 'scheduled_reports', 'cdc_binlog'],
            'is_active' => true,
            'sort_order' => 1,
        ];
    }
}
