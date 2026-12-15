<?php

declare(strict_types=1);

namespace App\Services\Mail;

use App\Enums\Mail\EmailLogStatus;
use App\Enums\Mail\EmailType;
use App\Jobs\SendTrackedEmailJob;
use App\Mail\NewOrderNotificationMail;
use App\Mail\PasswordResetMail;
use App\Mail\VerificationCodeMail;
use App\Models\EmailLog;
use App\Models\EmailVerificationCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class EmailDeliveryService
{
    /**
     * Schedule an email for asynchronous delivery after any active DB transaction commits.
     * Never throws to callers: email transport/queue failures are logged and tracked safely.
     *
     * @param  array<string, mixed>  $payload
     */
    public function schedule(
        EmailType $type,
        string $recipientEmail,
        string $subject,
        array $payload,
        string $idempotencyKey,
        ?Model $source = null,
        int $maxAttempts = 3,
    ): ?EmailLog {
        try {
            $existing = EmailLog::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null && in_array($existing->status, [EmailLogStatus::Queued, EmailLogStatus::Sent], true)) {
                return $existing;
            }

            $emailLog = $existing ?? EmailLog::query()->create([
                'idempotency_key' => $idempotencyKey,
                'email_type' => $type->value,
                'recipient_email' => strtolower(trim($recipientEmail)),
                'subject' => $subject,
                'payload' => $payload,
                'status' => EmailLogStatus::Queued->value,
                'attempts' => 0,
                'max_attempts' => max(1, $maxAttempts),
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
            ]);

            if ($existing !== null && $existing->status === EmailLogStatus::Failed) {
                $existing->update([
                    'status' => EmailLogStatus::Queued->value,
                    'failed_at' => null,
                    'max_attempts' => max($existing->max_attempts, $existing->attempts + 1),
                ]);
            }

            $this->dispatchJobSafely($emailLog);

            return $emailLog->fresh();
        } catch (Throwable $e) {
            Log::warning('Email scheduling failed without blocking business operation.', [
                'email_type' => $type->value,
                'recipient_email' => $recipientEmail,
                'idempotency_key' => $idempotencyKey,
                'reason' => $this->sanitizeErrorMessage($e),
            ]);

            return null;
        }
    }

    /**
     * Execute delivery for a tracked EmailLog row idempotently and safely.
     */
    public function deliverById(int $emailLogId, ?SendTrackedEmailJob $job = null): ?EmailLog
    {
        /** @var EmailLog|null $emailLog */
        $emailLog = DB::transaction(function () use ($emailLogId): ?EmailLog {
            /** @var EmailLog|null $locked */
            $locked = EmailLog::query()->lockForUpdate()->find($emailLogId);

            if (! $locked) {
                return null;
            }

            if ($locked->status === EmailLogStatus::Sent) {
                return null;
            }

            if ($locked->attempts >= $locked->max_attempts) {
                return null;
            }

            $locked->update([
                'attempts' => $locked->attempts + 1,
                'last_attempted_at' => now(),
            ]);

            return $locked;
        });

        if ($emailLog === null) {
            return EmailLog::query()->find($emailLogId);
        }

        try {
            $mailable = $this->buildMailable($emailLog);
            Mail::to($emailLog->recipient_email)->send($mailable);

            $emailLog->update([
                'status' => EmailLogStatus::Sent->value,
                'sent_at' => now(),
                'failed_at' => null,
                'failure_reason' => null,
            ]);
        } catch (Throwable $e) {
            $sanitized = $this->sanitizeErrorMessage($e);

            $emailLog->update([
                'status' => EmailLogStatus::Failed->value,
                'failed_at' => now(),
                'failure_reason' => $sanitized,
            ]);

            Log::warning('Email delivery failed.', [
                'email_log_id' => $emailLog->id,
                'email_type' => $emailLog->email_type instanceof EmailType ? $emailLog->email_type->value : $emailLog->email_type,
                'recipient_email' => $emailLog->recipient_email,
                'attempt' => $emailLog->attempts,
                'reason' => $sanitized,
            ]);

            if (
                $job !== null
                && $job->job !== null
                && ! ($job->job instanceof SyncJob)
                && $emailLog->attempts < $emailLog->max_attempts
            ) {
                $job->release(60 * $emailLog->attempts);
            }
        }

        return $emailLog->fresh();
    }

    /**
     * Manually retry a failed email log without duplicating the originating business record.
     */
    public function retry(EmailLog $emailLog): EmailLog
    {
        if ($emailLog->status === EmailLogStatus::Sent) {
            throw ValidationException::withMessages([
                'email_log' => [(string) __('store.errors.email_already_sent')],
            ]);
        }

        $emailLog->update([
            'status' => EmailLogStatus::Queued->value,
            'failed_at' => null,
            'max_attempts' => max($emailLog->max_attempts, $emailLog->attempts + 1),
        ]);

        $this->dispatchJobSafely($emailLog);

        return $emailLog->fresh();
    }

    private function dispatchJobSafely(EmailLog $emailLog): void
    {
        try {
            SendTrackedEmailJob::dispatch($emailLog->id)->afterCommit();
        } catch (Throwable $e) {
            $sanitized = $this->sanitizeErrorMessage($e);

            $emailLog->update([
                'status' => EmailLogStatus::Failed->value,
                'failed_at' => now(),
                'failure_reason' => $sanitized,
            ]);

            Log::warning('Queue dispatch failed for email log.', [
                'email_log_id' => $emailLog->id,
                'email_type' => $emailLog->email_type instanceof EmailType ? $emailLog->email_type->value : $emailLog->email_type,
                'recipient_email' => $emailLog->recipient_email,
                'reason' => $sanitized,
            ]);
        }
    }

    private function buildMailable(EmailLog $emailLog): Mailable
    {
        $type = $emailLog->email_type instanceof EmailType
            ? $emailLog->email_type
            : EmailType::from((string) $emailLog->email_type);

        $payload = is_array($emailLog->payload) ? $emailLog->payload : [];

        return match ($type) {
            EmailType::VerificationCode => $this->buildVerificationCodeMailable($payload),
            EmailType::PasswordReset => new PasswordResetMail(
                customerName: (string) ($payload['customer_name'] ?? ''),
                token: (string) ($payload['token'] ?? ''),
                email: $emailLog->recipient_email,
            ),
            EmailType::NewOrderNotification => new NewOrderNotificationMail($payload),
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function buildVerificationCodeMailable(array $payload): VerificationCodeMail
    {
        $codeId = (int) ($payload['verification_code_id'] ?? 0);
        /** @var EmailVerificationCode|null $codeRecord */
        $codeRecord = EmailVerificationCode::query()->find($codeId);

        if (! $codeRecord || $codeRecord->consumed_at !== null || $codeRecord->expires_at->isPast()) {
            throw new RuntimeException('Verification code is no longer active.');
        }

        $plainCode = Crypt::decryptString($codeRecord->encrypted_code);

        return new VerificationCodeMail(
            customerName: (string) ($payload['customer_name'] ?? ''),
            code: $plainCode,
            expiresInMinutes: (int) ($payload['expires_in_minutes'] ?? 30),
        );
    }

    private function sanitizeErrorMessage(Throwable $e): string
    {
        $message = $e->getMessage();

        $secrets = array_filter([
            config('mail.mailers.smtp.password'),
            config('mail.mailers.smtp.username'),
            config('services.brevo.key'),
            config('services.resend.key'),
        ], static fn ($s): bool => is_string($s) && $s !== '');

        if ($secrets !== []) {
            $message = str_replace($secrets, '[REDACTED]', $message);
        }

        $message = (string) preg_replace('/(Bearer\s+|xkeysib-|password[=:]\s*|pass[=:]\s*|api[_-]?key[=:]\s*)[^\s,;]+/i', '$1[REDACTED]', $message);
        $message = (string) preg_replace('/(smtp|smtps|https?):\/\/[^:\s]+:[^@\s]+@/i', '$1://[REDACTED]:[REDACTED]@', $message);

        return mb_substr(trim($message), 0, 1000);
    }
}
