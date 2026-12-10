<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Enums\ContactType;
use App\Enums\DiscountType;
use App\Models\Contact;
use App\Models\Coupon;
use App\Models\CouponUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_register_as_website_contact_with_required_request_fields(): void
    {
        $coupon = Coupon::create([
            'code' => 'WELCOME10',
            'name' => 'Welcome 10%',
            'discount_type' => DiscountType::PERCENTAGE->value,
            'discount_value' => 10,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(30),
            'usage_limit_per_customer' => 1,
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/store/auth/register', [
            'name' => 'أحمد مسعود',
            'email' => 'Ahmed@Example.com',
            'phone' => '٠١٠١٢٣٤٥٦٧٨',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.customer.email', 'ahmed@example.com')
            ->assertJsonPath('data.customer.phone', '01012345678')
            ->assertJsonPath('data.customer.is_customer', true)
            ->assertJsonPath('data.customer.is_from_website', true)
            ->assertJsonMissingPath('data.customer.password')
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'customer' => ['id', 'name', 'email', 'phone', 'is_customer', 'is_from_website', 'is_active'],
                    'token',
                    'available_coupons',
                ],
            ]);

        $this->assertDatabaseHas('contacts', [
            'email' => 'ahmed@example.com',
            'is_customer' => true,
            'is_from_website' => true,
        ]);

        $this->assertCount(1, $response->json('data.available_coupons'));
        $this->assertSame($coupon->code, $response->json('data.available_coupons.0.code'));
    }

    public function test_customer_registration_requires_email_and_password_even_though_nullable_in_db(): void
    {
        $response = $this->postJson('/api/store/auth/register', [
            'name' => 'Test Customer',
            'phone' => '01012345678',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_erp_customer_contact_can_exist_without_email_or_password_and_is_not_from_website(): void
    {
        $contact = Contact::create([
            'type' => ContactType::INDIVIDUAL->value,
            'name' => 'Walk-in Customer',
            'phone' => '01099887766',
            'email' => null,
            'password' => null,
            'is_customer' => true,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('contacts', [
            'id' => $contact->id,
            'email' => null,
            'password' => null,
            'is_from_website' => false,
        ]);

        // Attempting login against a passwordless contact returns generic auth failure
        $this->postJson('/api/store/auth/login', [
            'phone' => '01099887766',
            'password' => 'any-password',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);
    }

    public function test_customer_login_returns_only_active_in_window_unused_coupons(): void
    {
        $contact = Contact::create([
            'type' => ContactType::INDIVIDUAL->value,
            'name' => 'Customer One',
            'email' => 'customer@example.com',
            'phone' => '01011112222',
            'password' => Hash::make('Password123!'),
            'is_customer' => true,
            'is_from_website' => true,
            'is_active' => true,
        ]);

        $validUnused = Coupon::create([
            'code' => 'ACTIVE20',
            'discount_type' => DiscountType::FIXED->value,
            'discount_value' => 20,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(5),
            'usage_limit_per_customer' => 1,
            'is_active' => true,
        ]);

        $alreadyUsed = Coupon::create([
            'code' => 'USED10',
            'discount_type' => DiscountType::PERCENTAGE->value,
            'discount_value' => 10,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(5),
            'usage_limit_per_customer' => 1,
            'is_active' => true,
        ]);

        CouponUsage::create([
            'coupon_id' => $alreadyUsed->id,
            'contact_id' => $contact->id,
            'discount_amount' => 15,
            'used_at' => now()->subHour(),
        ]);

        // Expired coupon
        Coupon::create([
            'code' => 'EXPIRED',
            'discount_type' => DiscountType::FIXED->value,
            'discount_value' => 50,
            'starts_at' => now()->subDays(10),
            'ends_at' => now()->subDay(),
            'is_active' => true,
        ]);

        // Future coupon
        Coupon::create([
            'code' => 'FUTURE',
            'discount_type' => DiscountType::FIXED->value,
            'discount_value' => 50,
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(10),
            'is_active' => true,
        ]);

        // Inactive coupon
        Coupon::create([
            'code' => 'INACTIVE',
            'discount_type' => DiscountType::FIXED->value,
            'discount_value' => 50,
            'is_active' => false,
        ]);

        $response = $this->postJson('/api/store/auth/login', [
            'email' => 'customer@example.com',
            'password' => 'Password123!',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data.available_coupons')
            ->assertJsonPath('data.available_coupons.0.code', $validUnused->code);
    }

    public function test_inactive_customer_cannot_login(): void
    {
        Contact::create([
            'type' => ContactType::INDIVIDUAL->value,
            'name' => 'Inactive Customer',
            'email' => 'inactive@example.com',
            'phone' => '01033334444',
            'password' => Hash::make('Password123!'),
            'is_customer' => true,
            'is_from_website' => true,
            'is_active' => false,
        ]);

        $this->postJson('/api/store/auth/login', [
            'email' => 'inactive@example.com',
            'password' => 'Password123!',
        ])->assertStatus(403)
            ->assertJsonPath('success', false);
    }

    public function test_customer_contact_and_erp_user_tokens_are_strictly_isolated(): void
    {
        $contact = Contact::create([
            'type' => ContactType::INDIVIDUAL->value,
            'name' => 'Store Customer',
            'email' => 'store@example.com',
            'phone' => '01055556666',
            'password' => Hash::make('Password123!'),
            'is_customer' => true,
            'is_from_website' => true,
            'is_active' => true,
        ]);

        $customerToken = $contact->createToken('customer-web', ['customer'])->plainTextToken;

        // Customer token must NOT access ERP routes
        $this->withToken($customerToken)
            ->getJson('/api/auth/me')
            ->assertStatus(403);

        // ERP User token must NOT access customer store routes
        $this->actingAsSuperAdmin();
        $this->getJson('/api/store/auth/me')
            ->assertStatus(401);
    }

    public function test_customer_can_view_me_update_profile_and_logout(): void
    {
        $contact = Contact::create([
            'type' => ContactType::INDIVIDUAL->value,
            'name' => 'Profile Customer',
            'email' => 'profile@example.com',
            'phone' => '01077778888',
            'password' => Hash::make('Password123!'),
            'is_customer' => true,
            'is_from_website' => true,
            'is_active' => true,
        ]);

        Sanctum::actingAs($contact, ['customer']);

        $this->getJson('/api/store/auth/me')
            ->assertOk()
            ->assertJsonPath('data.customer.id', $contact->id);

        $this->putJson('/api/store/auth/profile', [
            'name' => 'Updated Name',
            'phone' => '01099990000',
        ])->assertOk()
            ->assertJsonPath('data.customer.name', 'Updated Name')
            ->assertJsonPath('data.customer.phone', '01099990000')
            ->assertJsonStructure(['data' => ['customer' => ['addresses'], 'available_coupons']]);

        // Wrong current password rejected
        $this->postJson('/api/store/auth/change-password', [
            'current_password' => 'WrongPassword!',
            'password' => 'NewSecret123!',
            'password_confirmation' => 'NewSecret123!',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['current_password']);

        // Valid password change succeeds and returns customer + available_coupons
        $this->postJson('/api/store/auth/change-password', [
            'current_password' => 'Password123!',
            'password' => 'NewSecret123!',
            'password_confirmation' => 'NewSecret123!',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['customer' => ['addresses'], 'available_coupons']]);

        $this->postJson('/api/store/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true);

        // Login with new password succeeds
        $this->postJson('/api/store/auth/login', [
            'email' => 'profile@example.com',
            'password' => 'NewSecret123!',
        ])->assertOk()
            ->assertJsonStructure(['data' => ['customer' => ['addresses'], 'available_coupons', 'token']]);
    }
}
