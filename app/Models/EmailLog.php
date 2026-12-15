<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Mail\EmailLogStatus;
use App\Enums\Mail\EmailType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable([
    'idempotency_key',
    'email_type',
    'recipient_email',
    'subject',
    'payload',
    'status',
    'attempts',
    'max_attempts',
    'last_attempted_at',
    'sent_at',
    'failed_at',
    'failure_reason',
    'source_type',
    'source_id',
])]
class EmailLog extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_type' => EmailType::class,
            'payload' => 'array',
            'status' => EmailLogStatus::class,
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'last_attempted_at' => 'datetime',
            'sent_at' => 'datetime',
            'failed_at' => 'datetime',
            'source_id' => 'integer',
        ];
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
