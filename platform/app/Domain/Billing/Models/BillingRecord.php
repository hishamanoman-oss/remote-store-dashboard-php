<?php

declare(strict_types=1);

namespace App\Domain\Billing\Models;

use App\Domain\Tenants\Traits\BelongsToTenant;
use Database\Factories\BillingRecordFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class BillingRecord extends Model
{
    /** @use HasFactory<BillingRecordFactory> */
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'subscription_id',
        'invoice_number',
        'amount',
        'currency_code',
        'status',
        'period_start',
        'period_end',
        'issued_at',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'period_start' => 'date',
            'period_end' => 'date',
            'issued_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    protected static function newFactory(): BillingRecordFactory
    {
        return BillingRecordFactory::new();
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
