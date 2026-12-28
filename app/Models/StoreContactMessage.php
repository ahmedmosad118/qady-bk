<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Store\StoreContactMessageStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'name',
    'email',
    'phone',
    'subject',
    'message',
    'status',
    'admin_notes',
    'read_at',
    'handled_by',
    'ip_address',
])]
class StoreContactMessage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => StoreContactMessageStatus::class,
            'read_at' => 'datetime',
        ];
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
