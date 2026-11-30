<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Billing\Models\BillingRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BillingRecord>
 */
final class BillingRecordFactory extends Factory
{
    protected $model = BillingRecord::class;

    public function definition(): array
    {
        return [
            'invoice_number' => 'INV-SUB-'.$this->faker->unique()->numerify('######'),
            'amount' => '499.0000',
            'currency_code' => 'SAR',
            'status' => 'paid',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'issued_at' => now(),
            'paid_at' => now(),
        ];
    }
}
