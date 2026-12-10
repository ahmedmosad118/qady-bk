<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Enums\DiscountType;
use App\Models\Governorate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GovernorateAndCouponCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_store_governorates_returns_only_active_governorates(): void
    {
        Governorate::create([
            'name' => 'القاهرة',
            'name_en' => 'Cairo',
            'shipping_fee' => 45.50,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        Governorate::create([
            'name' => 'محافظة موقوفة',
            'shipping_fee' => 100,
            'is_active' => false,
            'sort_order' => 2,
        ]);

        $this->getJson('/api/store/governorates')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'القاهرة')
            ->assertJsonPath('data.0.shipping_fee', '45.50');
    }

    public function test_admin_can_crud_governorates_with_permissions(): void
    {
        $this->actingAsUserWithPermissions([
            'governorates.view',
            'governorates.create',
            'governorates.update',
            'governorates.delete',
        ]);

        $create = $this->postJson('/api/governorates', [
            'name' => 'الإسكندرية',
            'name_en' => 'Alexandria',
            'shipping_fee' => 65,
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.name', 'الإسكندرية')
            ->assertJsonPath('data.shipping_fee', '65.00');

        $id = $create->json('data.id');

        $this->getJson('/api/governorates')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->putJson("/api/governorates/{$id}", [
            'shipping_fee' => 70.25,
        ])->assertOk()
            ->assertJsonPath('data.shipping_fee', '70.25');

        $this->deleteJson("/api/governorates/{$id}")
            ->assertOk();

        $this->assertSoftDeleted('governorates', ['id' => $id]);
    }

    public function test_unauthorized_user_cannot_manage_governorates_or_coupons(): void
    {
        $this->actingAsUserWithPermissions([]);

        $this->getJson('/api/governorates')->assertStatus(403);
        $this->postJson('/api/governorates', ['name' => 'Test', 'shipping_fee' => 10])->assertStatus(403);
        $this->getJson('/api/coupons')->assertStatus(403);
        $this->postJson('/api/coupons', [
            'code' => 'TEST',
            'discount_type' => DiscountType::FIXED->value,
            'discount_value' => 10,
        ])->assertStatus(403);
    }

    public function test_admin_can_crud_coupons_and_validates_percentage_and_dates(): void
    {
        $this->actingAsUserWithPermissions([
            'coupons.view',
            'coupons.create',
            'coupons.update',
            'coupons.delete',
        ]);

        // Invalid percentage > 100 and ends_at before starts_at
        $this->postJson('/api/coupons', [
            'code' => 'bad',
            'discount_type' => DiscountType::PERCENTAGE->value,
            'discount_value' => 120,
            'starts_at' => '2026-12-10 10:00:00',
            'ends_at' => '2026-12-01 10:00:00',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['discount_value', 'ends_at']);

        $create = $this->postJson('/api/coupons', [
            'code' => 'qady15',
            'name' => 'خصم خاص',
            'discount_type' => DiscountType::PERCENTAGE->value,
            'discount_value' => 15,
            'min_order_amount' => 200,
            'starts_at' => '2026-12-01 00:00:00',
            'ends_at' => '2026-12-31 23:59:59',
            'usage_limit_per_customer' => 1,
            'is_active' => true,
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.code', 'QADY15')
            ->assertJsonPath('data.discount_value', '15.00');

        $id = $create->json('data.id');

        $this->getJson("/api/coupons/{$id}")
            ->assertOk()
            ->assertJsonPath('data.code', 'QADY15');

        $this->putJson("/api/coupons/{$id}", [
            'discount_value' => 20,
        ])->assertOk()
            ->assertJsonPath('data.discount_value', '20.00');

        $this->deleteJson("/api/coupons/{$id}")
            ->assertOk();

        $this->assertSoftDeleted('coupons', ['id' => $id]);
    }
}
