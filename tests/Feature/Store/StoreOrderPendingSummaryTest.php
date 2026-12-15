<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Models\StoreOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreOrderPendingSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_summary_returns_only_pending_orders_for_authenticated_admin(): void
    {
        $this->getJson('/api/store/orders/pending-summary')->assertUnauthorized();

        $this->actingAsUserWithPermissions(['governorates.view']);

        StoreOrder::query()->create([
            'order_number' => 'ORD-1001',
            'customer_name' => 'أحمد علي',
            'phone' => '01000000001',
            'address' => 'القاهرة - مدينة نصر',
            'payment_method' => 'cash',
            'subtotal' => 200,
            'shipping_fee' => 50,
            'discount_amount' => 0,
            'total' => 250,
            'status' => 'pending',
        ]);

        StoreOrder::query()->create([
            'order_number' => 'ORD-1002',
            'customer_name' => 'محمود حسن',
            'phone' => '01000000002',
            'address' => 'الجيزة - الدقي',
            'payment_method' => 'cash',
            'subtotal' => 300,
            'shipping_fee' => 50,
            'discount_amount' => 0,
            'total' => 350,
            'status' => 'confirmed',
        ]);

        $this->getJson('/api/store/orders/pending-summary')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.pending_count', 1)
            ->assertJsonCount(1, 'data.orders')
            ->assertJsonPath('data.orders.0.order_number', 'ORD-1001')
            ->assertJsonPath('data.orders.0.customer_name', 'أحمد علي');
    }
}
