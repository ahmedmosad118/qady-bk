<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LogsModelActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;

#[Fillable([
    'name',
    'code',
    'phone',
    'email',
    'contact_person',
    'receivable_account_id',
    'default_commission_rate',
    'is_active',
    'notes',
])]
class ShippingCompany extends Model
{
    use LogsModelActivity, SoftDeletes;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('shipping_company');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'receivable_account_id' => 'integer',
            'default_commission_rate' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function receivableAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'receivable_account_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(StoreOrder::class, 'shipping_company_id');
    }

    public function remittances(): HasMany
    {
        return $this->hasMany(ShippingRemittance::class, 'shipping_company_id');
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);
        if ($term === '') {
            return $query;
        }
        $like = '%'.addcslashes($term, '%_\\').'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->where('name', 'like', $like)
                ->orWhere('code', 'like', $like)
                ->orWhere('phone', 'like', $like)
                ->orWhere('contact_person', 'like', $like);
        });
    }
}
