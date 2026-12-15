<?php

declare(strict_types=1);

namespace Tests\Feature\Mail;

use App\Enums\ContactType;
use App\Enums\Mail\EmailLogStatus;
use App\Enums\Mail\EmailType;
use App\Jobs\SendTrackedEmailJob;
use App\Mail\NewOrderNotificationMail;
use App\Mail\PasswordResetMail;
use App\Mail\VerificationCodeMail;
use App\Models\Contact;
use App\Models\EmailLog;
use App\Models\EmailVerificationCode;
use App\Models\Product;
use App\Models\StoreOrder;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\Mail\EmailDeliveryService;
use App\Services\Store\StoreNotificationSettingService;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class NonBlockingEmailDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private function forceMailFailure(string $secretPassword = 'super-secret-smtp-pass'): void
    {
        config(['mail.mailers.smtp.password' => $secretPassword]);

        Mail::swap(new class($secretPassword)
        {
            public function __construct(private readonly string $secretPassword) {}

            public function to(mixed $users): never
            {
                throw new RuntimeException("SMTP auth failed with password={$this->secretPassword} xkeysib-secret123");
            }
        });
    }

    private function recoverMailFake(): void
    {
        Mail::clearResolvedInstances();
        $this->app->forgetInstance('mail.manager');
        $this->app->forgetInstance('mailer');
        Mail::fake();
    }

    public function test_registration_with_working_smtp_sends_verification_code_and_verifies_email(): void
    {
        Mail::fake();

        $res = $this->postJson('/api/store/auth/register', [
            'name' => 'أحمد القاضي',
            'email' => 'ahmed@example.com',
            'phone' => '01012345678',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
        ]);

        $res->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.email_verification.status', EmailLogStatus::Sent->value)
            ->assertJsonPath('data.email_verification.needs_resend', false);

        Mail::assertSent(VerificationCodeMail::class, static function (VerificationCodeMail $mail): bool {
            return $mail->hasTo('ahmed@example.com') && strlen($mail->code) === 6;
        });

        /** @var Contact $contact */
        $contact = Contact::query()->where('email', 'ahmed@example.com')->firstOrFail();
        $codeRecord = EmailVerificationCode::query()->where('contact_id', $contact->id)->firstOrFail();
        $plainCode = Crypt::decryptString($codeRecord->encrypted_code);

        $this->assertDatabaseHas('email_logs', [
            'email_type' => EmailType::VerificationCode->value,
            'recipient_email' => 'ahmed@example.com',
            'status' => EmailLogStatus::Sent->value,
            'attempts' => 1,
        ]);

        Sanctum::actingAs($contact, ['customer']);
        $this->postJson('/api/store/auth/verify-email', ['code' => $plainCode])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertNotNull($contact->fresh()->email_verified_at);
    }

    public function test_registration_succeeds_even_when_smtp_fails_and_redacts_credentials(): void
    {
        $this->forceMailFailure('my-brevo-secret-key-999');

        $res = $this->postJson('/api/store/auth/register', [
            'name' => 'عميل جديد',
            'email' => 'newuser@example.com',
            'phone' => '01099887766',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
        ]);

        $res->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.customer.email', 'newuser@example.com')
            ->assertJsonPath('data.email_verification.status', EmailLogStatus::Failed->value)
            ->assertJsonPath('data.email_verification.needs_resend', true);

        $this->assertDatabaseHas('contacts', [
            'email' => 'newuser@example.com',
            'is_customer' => true,
        ]);

        /** @var EmailLog $log */
        $log = EmailLog::query()->where('recipient_email', 'newuser@example.com')->firstOrFail();
        $this->assertSame(EmailLogStatus::Failed, $log->status);
        $this->assertStringNotContainsString('my-brevo-secret-key-999', (string) $log->failure_reason);
        $this->assertStringNotContainsString('xkeysib-secret123', (string) $log->failure_reason);
        $this->assertStringContainsString('[REDACTED]', (string) $log->failure_reason);
    }

    public function test_registration_succeeds_even_when_queue_dispatch_fails(): void
    {
        $failingDispatcher = Mockery::mock(Dispatcher::class);
        $failingDispatcher->shouldReceive('dispatch')->andThrow(new RuntimeException('Queue connection refused'));
        $this->app->instance(Dispatcher::class, $failingDispatcher);

        $res = $this->postJson('/api/store/auth/register', [
            'name' => 'سارة علي',
            'email' => 'sara@example.com',
            'phone' => '01055443322',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
        ]);

        $res->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.customer.email', 'sara@example.com')
            ->assertJsonPath('data.email_verification.status', EmailLogStatus::Failed->value)
            ->assertJsonPath('data.email_verification.needs_resend', true);

        $this->assertDatabaseHas('contacts', ['email' => 'sara@example.com']);
        $this->assertDatabaseHas('email_logs', [
            'recipient_email' => 'sara@example.com',
            'status' => EmailLogStatus::Failed->value,
        ]);
    }

    public function test_forgot_password_never_fails_on_smtp_error_and_does_not_reveal_account_existence(): void
    {
        $this->forceMailFailure();

        Contact::query()->create([
            'type' => ContactType::INDIVIDUAL->value,
            'name' => 'يوسف حسن',
            'email' => 'youssef@example.com',
            'phone' => '01022334455',
            'password' => Hash::make('OldPassword123!'),
            'is_customer' => true,
            'is_from_website' => true,
            'is_active' => true,
        ]);

        $registeredRes = $this->postJson('/api/store/auth/forgot-password', [
            'email' => 'youssef@example.com',
        ])->assertOk()->assertJsonPath('success', true);

        $unregisteredRes = $this->postJson('/api/store/auth/forgot-password', [
            'email' => 'nonexistent@example.com',
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertSame($registeredRes->json('message'), $unregisteredRes->json('message'));

        $this->assertDatabaseHas('password_reset_tokens', [
            'email' => 'youssef@example.com',
        ]);
        $this->assertDatabaseHas('email_logs', [
            'email_type' => EmailType::PasswordReset->value,
            'recipient_email' => 'youssef@example.com',
            'status' => EmailLogStatus::Failed->value,
        ]);

        /** @var EmailLog $resetLog */
        $resetLog = EmailLog::query()
            ->where('email_type', EmailType::PasswordReset->value)
            ->where('recipient_email', 'youssef@example.com')
            ->firstOrFail();

        $token = (string) ($resetLog->payload['token'] ?? '');
        $this->assertNotSame('', $token);

        // Customer can still reset password cleanly using the generated token
        $this->postJson('/api/store/auth/reset-password', [
            'email' => 'youssef@example.com',
            'token' => $token,
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewPassword123!', Contact::query()->where('email', 'youssef@example.com')->firstOrFail()->password));
    }

    public function test_order_creation_succeeds_when_smtp_fails_and_retry_does_not_duplicate_order(): void
    {
        $this->seed(WarehouseSeeder::class);
        $warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();

        $book = Product::factory()->visibleInShop()->create([
            'name' => 'القانون المدني',
            'selling_price' => 250.00,
        ]);

        WarehouseStock::query()->create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $book->id,
            'quantity' => '10.000',
        ]);

        app(StoreNotificationSettingService::class)->updateSettings('orders-admin@example.com');

        $this->forceMailFailure();

        $res = $this->postJson('/api/store/orders', [
            'customer_name' => 'خالد سمير',
            'phone' => '01077778888',
            'address' => 'القاهرة - المعادي - شارع 9',
            'payment_method' => 'cash',
            'items' => [
                ['id' => $book->id, 'qty' => 2],
            ],
        ]);

        $res->assertCreated()->assertJsonPath('success', true);

        $orderId = (int) $res->json('data.id');
        $this->assertSame(1, StoreOrder::query()->count());
        $this->assertDatabaseHas('warehouse_stocks', [
            'warehouse_id' => $warehouse->id,
            'product_id' => $book->id,
            'quantity' => '8.000',
        ]);

        /** @var EmailLog $orderLog */
        $orderLog = EmailLog::query()
            ->where('email_type', EmailType::NewOrderNotification->value)
            ->where('source_id', $orderId)
            ->firstOrFail();
        $this->assertSame(EmailLogStatus::Failed, $orderLog->status);

        // Recover SMTP and manually retry via admin API: email sends without duplicating the order
        $this->recoverMailFake();
        $this->actingAsSuperAdmin();

        $this->postJson("/api/email-logs/{$orderLog->id}/retry")
            ->assertOk()
            ->assertJsonPath('data.status', EmailLogStatus::Sent->value);

        Mail::assertSent(NewOrderNotificationMail::class, 1);
        $this->assertSame(1, StoreOrder::query()->count());
    }

    public function test_duplicate_queue_job_execution_never_sends_duplicate_emails(): void
    {
        Mail::fake();

        /** @var EmailDeliveryService $service */
        $service = app(EmailDeliveryService::class);

        $log = $service->schedule(
            type: EmailType::PasswordReset,
            recipientEmail: 'dedup@example.com',
            subject: 'استعادة كلمة المرور',
            payload: ['customer_name' => 'عميل', 'token' => 'tok-123'],
            idempotencyKey: 'dedup-test-1',
        );

        $this->assertNotNull($log);
        Mail::assertSent(PasswordResetMail::class, 1);

        // Simulate duplicate queue worker execution of the exact same job
        $job = new SendTrackedEmailJob($log->id);
        $job->handle($service);
        $job->handle($service);

        Mail::assertSent(PasswordResetMail::class, 1);
    }

    public function test_manual_retry_and_resend_preserve_valid_verification_code_and_enforce_rate_limit(): void
    {
        $this->forceMailFailure();

        $res = $this->postJson('/api/store/auth/register', [
            'name' => 'منى طارق',
            'email' => 'mona@example.com',
            'phone' => '01066554433',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
        ])->assertCreated();

        /** @var Contact $contact */
        $contact = Contact::query()->where('email', 'mona@example.com')->firstOrFail();
        $originalCodeRecord = EmailVerificationCode::query()->where('contact_id', $contact->id)->firstOrFail();
        $originalPlainCode = Crypt::decryptString($originalCodeRecord->encrypted_code);
        $emailLogId = (int) $res->json('data.email_verification.email_log_id');

        // Recover SMTP and retry the failed email log manually
        $this->recoverMailFake();
        $this->actingAsSuperAdmin();

        $this->postJson("/api/email-logs/{$emailLogId}/retry")
            ->assertOk()
            ->assertJsonPath('data.status', EmailLogStatus::Sent->value);

        Mail::assertSent(VerificationCodeMail::class, static function (VerificationCodeMail $mail) use ($originalPlainCode): bool {
            return $mail->code === $originalPlainCode;
        });

        // Customer resend preserves the same valid code and enforces cooldown on immediate second call
        Sanctum::actingAs($contact, ['customer']);
        $this->postJson('/api/store/auth/resend-verification')
            ->assertOk()
            ->assertJsonPath('data.status', EmailLogStatus::Sent->value);

        $this->assertSame(1, EmailVerificationCode::query()->where('contact_id', $contact->id)->count());

        $this->postJson('/api/store/auth/resend-verification')
            ->assertStatus(429);

        // Original code is still valid and verifies the customer's email
        $this->postJson('/api/store/auth/verify-email', ['code' => $originalPlainCode])
            ->assertOk();

        $this->assertNotNull($contact->fresh()->email_verified_at);
    }
}
