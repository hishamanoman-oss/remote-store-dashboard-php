<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Billing\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subscription>
 */
final class SubscriptionFactory extends Factory
{
    protected $model = Subscription::class;

    public function definition(): array
    {
        return [
            'status' => 'active',
            'starts_at' => now()->subDays(5),
            'ends_at' => now()->addYear(),
            'trial_ends_at' => null,
            'notes' => null,
        ];
    }
}
