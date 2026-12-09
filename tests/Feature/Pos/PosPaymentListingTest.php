<?php

declare(strict_types=1);

namespace Tests\Feature\Pos;

use App\Enums\Payment\PaymentRelatedType;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Payment\PaymentType;
use App\Enums\PaymentMethodType;
use App\Models\Account;
use App\Models\Contact;
use App\Models\Journal;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentSalesPayment;
use App\Models\PosShift;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Pos\PosSaleService;
use App\Services\Pos\PosShiftService;
use Database\Seeders\AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class PosPaymentListingTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Warehouse $warehouse;

    protected PaymentMethod $cashMethod;

    protected PaymentMethod $visaMethod;

    protected Product $product;

    protected Contact $customer;

    protected PosShift $shift;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->actingAsSuperAdmin(['name' => 'POS Admin']);

        $this->warehouse = Warehouse::create([
            'name' => 'Main Warehouse',
            'code' => 'WH-01',
            'address' => 'Cairo, Egypt',
            'is_default' => true,
        ]);

        $this->cashMethod = PaymentMethod::create([
            'name' => 'نقدي',
            'type' => PaymentMethodType::CASH,
        ]);

        $this->visaMethod = PaymentMethod::create([
            'name' => 'فيزا',
            'type' => PaymentMethodType::VISA,
        ]);

        $category = ProductCategory::create([
            'name' => 'Legal Books',
        ]);

        $this->product = Product::create([
            'name' => 'Civil Code Commentary',
            'barcode' => '6220001112223',
            'category_id' => $category->id,
            'purchase_price' => 300.00,
            'selling_price' => 500.00,
        ]);

        $this->warehouse->stocks()->create([
            'product_id' => $this->product->id,
            'quantity' => 100,
        ]);

        $this->customer = Contact::create([
            'name' => 'Counselor Tariq',
            'phone' => '01099887766',
            'is_customer' => true,
            'is_supplier' => false,
        ]);

        /** @var PosShiftService $shiftService */
        $shiftService = app(PosShiftService::class);
        $this->shift = $shiftService->openShift($this->user, 500.0, 'Main Shift');
    }

    public function test_displays_split_payments_as_separate_records_with_sale_customer_and_method(): void
    {
        /** @var PosSaleService $saleService */
        $saleService = app(PosSaleService::class);

        $saleWithCustomer = $saleService->createSale([
            'shift_id' => $this->shift->id,
            'customer_id' => $this->customer->id,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 2],
            ],
            'payments' => [
                [
                    'payment_method_id' => $this->cashMethod->id,
                    'amount' => 600,
                    'tendered_amount' => 650,
                    'change_amount' => 50,
                ],
                [
                    'payment_method_id' => $this->visaMethod->id,
                    'amount' => 400,
                    'tendered_amount' => 400,
                    'change_amount' => 0,
                    'reference' => 'VISA-AUTH-991',
                ],
            ],
        ], $this->user);

        $walkInSale = $saleService->createSale([
            'shift_id' => $this->shift->id,
            'customer_id' => null,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1],
            ],
            'payments' => [
                [
                    'payment_method_id' => $this->cashMethod->id,
                    'amount' => 500,
                    'tendered_amount' => 500,
                    'change_amount' => 0,
                ],
            ],
        ], $this->user);

        $response = $this->getJson('/api/pos/payments');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 3);

        $rows = collect($response->json('data'));
        $this->assertCount(3, $rows);

        $visaLine = $rows->firstWhere('reference', 'VISA-AUTH-991');
        $this->assertNotNull($visaLine);
        $this->assertSame($saleWithCustomer->id, $visaLine['pos_sale_id']);
        $this->assertSame($saleWithCustomer->invoice_number, $visaLine['sale']['invoice_number']);
        $this->assertSame('Counselor Tariq', $visaLine['sale']['customer']['name']);
        $this->assertSame('فيزا', $visaLine['payment_method']['name']);
        $this->assertSame('400.000000', $visaLine['amount']);
        $this->assertSame('400.000000', $visaLine['tendered_amount']);
        $this->assertSame('0.000000', $visaLine['change_amount']);

        $walkInLine = $rows->firstWhere('pos_sale_id', $walkInSale->id);
        $this->assertNotNull($walkInLine);
        $this->assertNull($walkInLine['sale']['customer']);
        $this->assertSame($walkInSale->invoice_number, $walkInLine['sale']['invoice_number']);
    }

    public function test_can_search_by_invoice_number_and_payment_id_and_filter_by_method_customer_and_date(): void
    {
        /** @var PosSaleService $saleService */
        $saleService = app(PosSaleService::class);

        $sale1 = $saleService->createSale([
            'shift_id' => $this->shift->id,
            'customer_id' => $this->customer->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [
                [
                    'payment_method_id' => $this->visaMethod->id,
                    'amount' => 500,
                    'tendered_amount' => 500,
                    'change_amount' => 0,
                    'reference' => 'REF-SALE-1',
                ],
            ],
        ], $this->user);

        $sale2 = $saleService->createSale([
            'shift_id' => $this->shift->id,
            'customer_id' => null,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [
                [
                    'payment_method_id' => $this->cashMethod->id,
                    'amount' => 500,
                    'tendered_amount' => 500,
                    'change_amount' => 0,
                ],
            ],
        ], $this->user);

        /** @var PaymentSalesPayment $payment1 */
        $payment1 = PaymentSalesPayment::query()->where('pos_sale_id', $sale1->id)->firstOrFail();
        /** @var PaymentSalesPayment $payment2 */
        $payment2 = PaymentSalesPayment::query()->where('pos_sale_id', $sale2->id)->firstOrFail();

        // Backdate payment1 for date range filtering
        DB::table('payment_sales_payment')
            ->where('id', $payment1->id)
            ->update(['created_at' => '2026-01-10 10:00:00']);

        // Search by invoice number
        $this->getJson('/api/pos/payments?invoice_number='.urlencode($sale1->invoice_number))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $payment1->id);

        // Search by payment ID
        $this->getJson('/api/pos/payments?payment_id='.$payment2->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $payment2->id);

        // General search by payment ID
        $this->getJson('/api/pos/payments?search='.$payment1->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $payment1->id);

        // Filter by payment method
        $this->getJson('/api/pos/payments?payment_method_id='.$this->visaMethod->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $payment1->id);

        // Filter by customer
        $this->getJson('/api/pos/payments?customer_id='.$this->customer->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $payment1->id);

        // Filter by date range
        $this->getJson('/api/pos/payments?date_from=2026-01-01&date_to=2026-01-31')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $payment1->id);
    }

    public function test_paginates_accurately_and_excludes_general_payments_table_records(): void
    {
        /** @var PosSaleService $saleService */
        $saleService = app(PosSaleService::class);

        $sale = $saleService->createSale([
            'shift_id' => $this->shift->id,
            'customer_id' => $this->customer->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            'payments' => [
                ['payment_method_id' => $this->cashMethod->id, 'amount' => 300, 'tendered_amount' => 300, 'change_amount' => 0],
                ['payment_method_id' => $this->visaMethod->id, 'amount' => 700, 'tendered_amount' => 700, 'change_amount' => 0],
            ],
        ], $this->user);

        // Seed an unrelated record in general payments table to ensure zero cross-leakage
        $this->seed(AccountingSeeder::class);
        $account = Account::query()->firstOrFail();
        $journal = Journal::query()->firstOrFail();
        Payment::create([
            'payment_number' => 'PAY-GENERAL-001',
            'payment_type' => PaymentType::RECEIVE->value,
            'related_type' => PaymentRelatedType::CUSTOMER->value,
            'contact_id' => $this->customer->id,
            'account_id' => $account->id,
            'payment_method_id' => $this->cashMethod->id,
            'journal_id' => $journal->id,
            'payment_date' => '2026-02-01',
            'amount' => 999.00,
            'status' => PaymentStatus::DRAFT->value,
            'created_by' => $this->user->id,
        ]);

        $page1 = $this->getJson('/api/pos/payments?per_page=1&page=1');
        $page1->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonCount(1, 'data');

        $page2 = $this->getJson('/api/pos/payments?per_page=1&page=2');
        $page2->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonCount(1, 'data');

        $this->assertNotSame($page1->json('data.0.id'), $page2->json('data.0.id'));
        $this->assertSame($sale->id, $page1->json('data.0.pos_sale_id'));
    }

    public function test_enforces_pos_sales_permissions_on_payments_and_related_sale_details(): void
    {
        /** @var PosSaleService $saleService */
        $saleService = app(PosSaleService::class);
        $sale = $saleService->createSale([
            'shift_id' => $this->shift->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [
                ['payment_method_id' => $this->cashMethod->id, 'amount' => 500, 'tendered_amount' => 500, 'change_amount' => 0],
            ],
        ], $this->user);

        // Unauthorized user (no pos_sales.view or pos.sell)
        $unauthorized = $this->actingAsUserWithPermissions([], ['name' => 'No Access User']);
        $this->actingAs($unauthorized);

        $this->getJson('/api/pos/payments')->assertForbidden();
        $this->getJson('/api/pos/sales/'.$sale->id)->assertForbidden();

        // Authorized user with pos_sales.view can view both payments and sale details
        $authorized = $this->actingAsUserWithPermissions(['pos_sales.view'], ['name' => 'Sales Viewer']);
        $this->actingAs($authorized);

        $this->getJson('/api/pos/payments')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->getJson('/api/pos/sales/'.$sale->id)
            ->assertOk()
            ->assertJsonPath('data.id', $sale->id);
    }

    public function test_pos_payment_records_are_immutable_and_have_no_edit_or_delete_endpoints(): void
    {
        /** @var PosSaleService $saleService */
        $saleService = app(PosSaleService::class);
        $sale = $saleService->createSale([
            'shift_id' => $this->shift->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [
                ['payment_method_id' => $this->cashMethod->id, 'amount' => 500, 'tendered_amount' => 500, 'change_amount' => 0],
            ],
        ], $this->user);

        /** @var PaymentSalesPayment $payment */
        $payment = PaymentSalesPayment::query()->where('pos_sale_id', $sale->id)->firstOrFail();

        // HTTP mutation routes must not exist
        $this->putJson('/api/pos/payments/'.$payment->id, ['amount' => 100])->assertStatus(404);
        $this->deleteJson('/api/pos/payments/'.$payment->id)->assertStatus(404);

        // Model-level immutability
        $this->expectException(LogicException::class);
        $payment->update(['amount' => 100]);
    }
}
