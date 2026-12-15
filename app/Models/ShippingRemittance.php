<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Store\ShippingRemittanceStatus;
use App\Models\Concerns\LogsModelActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\Activitylog\LogOptions;

#[Fillable([
    'remittance_number',
    'shipping_company_id',
    'payment_method_id',
    'remittance_date',
    'reference_number',
    'gross_settled_amount',
    'net_received_amount',
    'total_deductions_amount',
    'status',
    'notes',
    'idempotency_key',
    'created_by',
    'reversed_by',
    'reversed_at',
    'reversal_reason',
])]
class ShippingRemittance extends Model
{
    use LogsModelActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('shipping_remittance');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'shipping_company_id' => 'integer',
            'payment_method_id' => 'integer',
            'remittance_date' => 'date',
            'gross_settled_amount' => 'decimal:2',
            'net_received_amount' => 'decimal:2',
            'total_deductions_amount' => 'decimal:2',
            'status' => ShippingRemittanceStatus::class,
            'created_by' => 'integer',
            'reversed_by' => 'integer',
            'reversed_at' => 'datetime',
        ];
    }

    public function shippingCompany(): BelongsTo
    {
        return $this->belongsTo(ShippingCompany::class, 'shipping_company_id');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ShippingRemittanceItem::class, 'shipping_remittance_id');
    }

    public function deductions(): HasMany
    {
        return $this->hasMany(ShippingRemittanceDeduction::class, 'shipping_remittance_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    public function journalEntries(): MorphMany
    {
        return $this->morphMany(JournalEntry::class, 'source');
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);
        if ($term === '') {
            return $query;
        }
        $like = '%'.addcslashes($term, '%_\\').'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->where('remittance_number', 'like', $like)
                ->orWhere('reference_number', 'like', $like)
                ->orWhereHas('shippingCompany', fn (Builder $cq) => $cq->where('name', 'like', $like));
        });
    }
}
