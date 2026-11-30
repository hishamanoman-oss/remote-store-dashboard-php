<?php

declare(strict_types=1);

namespace App\Domain\Billing\Models;

use Database\Factories\SubscriptionPlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class SubscriptionPlan extends Model
{
    /** @use HasFactory<SubscriptionPlanFactory> */
    use HasFactory;

    protected $fillable = [
        'code',
        'name_en',
        'name_ar',
        'description_en',
        'description_ar',
        'monthly_price_reference',
        'currency_code',
        'max_users',
        'max_branches',
        'max_warehouses',
        'max_data_sources',
        'features_json',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'monthly_price_reference' => 'decimal:4',
            'features_json' => 'array',
            'is_active' => 'boolean',
        ];
    }

    protected static function newFactory(): SubscriptionPlanFactory
    {
        return SubscriptionPlanFactory::new();
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function hasFeature(string $feature): bool
    {
        $features = is_array($this->features_json) ? $this->features_json : [];

        if (array_is_list($features)) {
            return in_array($feature, $features, true);
        }

        return ! empty($features[$feature]);
    }
}
