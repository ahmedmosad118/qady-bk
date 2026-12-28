<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Enums\Store\StoreContactMessageStatus;
use App\Models\StoreContactMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreContactMessageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_submit_contact_message_and_admin_receives_it(): void
    {
        $response = $this->postJson('/api/store/contact-messages', [
            'name' => 'أحمد علي',
            'phone' => '01012345678',
            'email' => 'ahmed@example.com',
            'subject' => 'استفسار عن موسوعة القانون المدني',
            'message' => 'هل الموسوعة متوفرة في الفرع الرئيسي حالياً؟',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'أحمد علي');

        $this->assertDatabaseHas('store_contact_messages', [
            'name' => 'أحمد علي',
            'phone' => '01012345678',
            'email' => 'ahmed@example.com',
            'status' => StoreContactMessageStatus::New->value,
        ]);

        $this->actingAsUserWithPermissions([
            'governorates.view',
            'governorates.update',
        ]);

        $list = $this->getJson('/api/store/contact-messages')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.new_count', 1);

        $id = $list->json('data.0.id');

        $this->patchJson("/api/store/contact-messages/{$id}", [
            'status' => StoreContactMessageStatus::Replied->value,
            'admin_notes' => 'تم التواصل مع العميل هاتفياً وتأكيد التوفر.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'replied')
            ->assertJsonPath('data.admin_notes', 'تم التواصل مع العميل هاتفياً وتأكيد التوفر.');

        $this->getJson('/api/store/contact-messages')
            ->assertOk()
            ->assertJsonPath('meta.new_count', 0);

        $this->deleteJson("/api/store/contact-messages/{$id}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('store_contact_messages', ['id' => $id]);
    }

    public function test_contact_message_requires_phone_or_email_and_valid_message(): void
    {
        $this->postJson('/api/store/contact-messages', [
            'name' => 'عميل',
            'message' => 'رسالة بدون رقم أو بريد',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'phone']);
    }

    public function test_unauthorized_user_cannot_view_or_manage_contact_messages(): void
    {
        $message = StoreContactMessage::query()->create([
            'name' => 'زائر',
            'phone' => '01200000000',
            'message' => 'استفسار تجريبي',
            'status' => StoreContactMessageStatus::New,
        ]);

        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum');

        $this->getJson('/api/store/contact-messages')->assertForbidden();
        $this->patchJson("/api/store/contact-messages/{$message->id}", ['status' => 'read'])->assertForbidden();
        $this->deleteJson("/api/store/contact-messages/{$message->id}")->assertForbidden();
    }
}
