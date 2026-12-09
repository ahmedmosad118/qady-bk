<?php

declare(strict_types=1);

namespace Tests\Feature\Pos;

use App\Enums\Accounting\AccountingPeriodStatus;
use App\Enums\Accounting\FiscalYearStatus;
use App\Enums\PaymentMethodType;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\FiscalYear;
use App\Models\Journal;
use App\Models\PaymentMethod;
use App\Models\PosShift;
use App\Models\PosShiftTransaction;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\Accounting\AccountingSettingService;
use App\Services\Pos\PosReturnService;
use App\Services\Pos\PosSaleService;
use App\Services\Pos\PosShiftService;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\TestCase;

class PosShiftTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected PosShiftService $shiftService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->actingAsSuperAdmin();

        $this->seed(AccountingSeeder::class);
        $this->seed(PaymentMethodSeeder::class);
        $this->seed(WarehouseSeeder::class);

        $fiscalYear = FiscalYear::query()->create([
            'code' => 'FY-TEST',
            'name' => 'السنة المالية الاختبارية',
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(),
            'status' => FiscalYearStatus::Open,
        ]);

        AccountingPeriod::query()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'period_number' => 1,
            'name' => 'الفترة الاختبارية',
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(),
            'status' => AccountingPeriodStatus::Open,
        ]);

        $salesJournal = Journal::query()->where('code', 'SAL')->firstOrFail();
        $salesRevenue = Account::query()->where('code', '4101')->firstOrFail();
        $shortageAccount = Account::query()->where('code', '5210')->firstOrFail();
        $overageAccount = Account::query()->where('code', '4201')->firstOrFail();

        $cashAccount = Account::query()->where('code', '1101')->firstOrFail();
        $bankAccount = Account::query()->where('code', '1102')->firstOrFail();
        PaymentMethod::query()->where('type', PaymentMethodType::CASH)->update(['account_id' => $cashAccount->id]);
        PaymentMethod::query()->where('type', '!=', PaymentMethodType::CASH)->update(['account_id' => $bankAccount->id]);

        app(AccountingSettingService::class)->updateSettings([
            'pos_sales_journal_id' => $salesJournal->id,
            'pos_sales_revenue_account_id' => $salesRevenue->id,
            'pos_cash_shortage_account_id' => $shortageAccount->id,
            'pos_cash_overage_account_id' => $overageAccount->id,
        ]);

        $this->shiftService = app(PosShiftService::class);
    }

    public function test_can_open_shift(): void
    {
        $response = $this->postJson('/api/pos/shifts', [
            'opening_balance' => 500.00,
            'notes' => 'وردية الصباح',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.opening_balance', '500.00');
        $response->assertJsonPath('data.expected_cash', '500.00');
        $this->assertNull($response->json('data.closed_at'));

        $this->assertDatabaseHas('pos_shifts', [
            'opened_by' => $this->user->id,
            'opening_balance' => '500.00',
            'closed_at' => null,
        ]);
    }

    public function test_same_user_cannot_open_second_shift_while_another_user_can_open_their_own_shift(): void
    {
        $shift1 = $this->shiftService->openShift($this->user, 200.00);
        $this->assertTrue($shift1->isOpen());

        // Same user attempting to open a second shift while first is open -> 422
        $dupResponse = $this->postJson('/api/pos/shifts', [
            'opening_balance' => 300.00,
        ]);
        $dupResponse->assertStatus(422)
            ->assertJsonValidationErrors(['shift']);

        // Another user can open their own shift simultaneously
        $otherUser = $this->createSuperAdmin();

        Sanctum::actingAs($otherUser);
        $otherShiftResp = $this->postJson('/api/pos/shifts', [
            'opening_balance' => 400.00,
        ]);
        $otherShiftResp->assertCreated();
        $otherShiftId = $otherShiftResp->json('data.id');

        // /api/pos/shifts/open returns strictly the authenticated user's own open shift
        $otherOpenResp = $this->getJson('/api/pos/shifts/open');
        $otherOpenResp->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $otherShiftId);

        // Switching back to original user (e.g. re-login / another device) resumes strictly their own open shift
        Sanctum::actingAs($this->user);
        $myOpenResp = $this->getJson('/api/pos/shifts/open');
        $myOpenResp->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $shift1->id);

        // After closing their shift, the user can open a new shift
        $this->shiftService->closeShift($shift1, $this->user, 200.00);
        $newShiftResp = $this->postJson('/api/pos/shifts', [
            'opening_balance' => 150.00,
        ]);
        $newShiftResp->assertCreated();
    }

    public function test_user_cannot_sell_record_movements_or_close_another_users_shift(): void
    {
        $shiftA = $this->shiftService->openShift($this->user, 500.00);

        $warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $cashMethod = PaymentMethod::query()->where('type', PaymentMethodType::CASH)->firstOrFail();
        $product = Product::factory()->create(['selling_price' => 100.00]);
        WarehouseStock::query()->create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => '10.000',
        ]);

        $otherUser = $this->createSuperAdmin();
        Sanctum::actingAs($otherUser);

        // Other user cannot sell on shiftA
        $this->postJson('/api/pos/sales', [
            'shift_id' => $shiftA->id,
            'payment_method_id' => $cashMethod->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['shift_id']);

        // Other user cannot record cash-in on shiftA
        $this->postJson("/api/pos/shifts/{$shiftA->id}/cash-in", [
            'amount' => 20.00,
            'name' => 'إيداع غير مصرح',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['shift']);

        // Other user cannot record cash-out on shiftA
        $this->postJson("/api/pos/shifts/{$shiftA->id}/cash-out", [
            'amount' => 50.00,
            'name' => 'سحب غير مصرح',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['shift']);

        // Other user cannot close shiftA
        $this->postJson("/api/pos/shifts/{$shiftA->id}/close", [
            'actual_cash' => 500.00,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['shift']);
    }

    public function test_can_record_cash_in_and_cash_out_and_opening_balance_transaction(): void
    {
        $zeroShift = $this->shiftService->openShift($this->actingAsSuperAdmin(), 0.00);
        $this->assertDatabaseHas('pos_shift_transactions', [
            'shift_id' => $zeroShift->id,
            'type' => 'opening_balance',
            'amount' => '0.00',
        ]);

        Sanctum::actingAs($this->user);
        $shift = $this->shiftService->openShift($this->user, 1000.00);

        $this->assertDatabaseHas('pos_shift_transactions', [
            'shift_id' => $shift->id,
            'type' => 'opening_balance',
            'amount' => '1000.00',
        ]);
        $this->assertSame(1, PosShiftTransaction::query()->where('shift_id', $shift->id)->where('type', 'opening_balance')->count());

        // Cash In
        $inResponse = $this->postJson("/api/pos/shifts/{$shift->id}/cash-in", [
            'amount' => 250.00,
            'name' => 'إيداع فكة',
            'description' => 'تغذية الدرج',
        ]);
        $inResponse->assertCreated();
        $this->assertDatabaseHas('pos_shift_transactions', [
            'shift_id' => $shift->id,
            'type' => 'cash_in',
            'amount' => '250.00',
            'name' => 'إيداع فكة',
        ]);

        // Cash Out
        $outResponse = $this->postJson("/api/pos/shifts/{$shift->id}/cash-out", [
            'amount' => 150.00,
            'name' => 'سحب نقدي للخزينة',
            'description' => 'توريد جزئي',
        ]);
        $outResponse->assertCreated();
        $this->assertDatabaseHas('pos_shift_transactions', [
            'shift_id' => $shift->id,
            'type' => 'cash_out',
            'amount' => '150.00',
            'name' => 'سحب نقدي للخزينة',
        ]);

        // Expected cash should be: 1000 + 250 - 150 = 1100.00 (opening_balance not double-counted)
        $shift->refresh();
        $this->assertEquals('1100.00', $shift->expected_cash);
    }

    public function test_calculates_expected_cash_and_difference_upon_close(): void
    {
        $shift = $this->shiftService->openShift($this->user, 1000.00);

        // Record cash_in 100 and cash_out 300 => expected = 800
        $this->shiftService->recordCashIn($shift, $this->user, 100.00, 'تغذية');
        $this->shiftService->recordCashOut($shift, $this->user, 300.00, 'سحب');

        // Close with actual cash = 750 (Shortage of 50 => difference = -50.00)
        $response = $this->postJson("/api/pos/shifts/{$shift->id}/close", [
            'actual_cash' => 750.00,
            'notes' => 'عجز 50 جنيه',
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.expected_cash', '800.00');
        $response->assertJsonPath('data.actual_cash', '750.00');
        $response->assertJsonPath('data.difference', '-50.00');

        $shift->refresh();
        $this->assertTrue($shift->isClosed());
        $this->assertEquals('800.00', (string) $shift->expected_cash);
        $this->assertEquals('750.00', (string) $shift->actual_cash);
        $this->assertEquals('-50.00', (string) $shift->difference);
        $this->assertNotNull($shift->closed_at);
        $this->assertEquals($this->user->id, $shift->closed_by);
        $this->assertDatabaseHas('pos_shift_transactions', [
            'shift_id' => $shift->id,
            'type' => 'closing_balance',
            'amount' => '750.00',
        ]);
    }

    public function test_cannot_record_operations_on_closed_shift(): void
    {
        $shift = $this->shiftService->openShift($this->user, 500.00);
        $this->shiftService->closeShift($shift, $this->user, 500.00);

        // Attempt cash_out on closed shift
        $response = $this->postJson("/api/pos/shifts/{$shift->id}/cash-out", [
            'amount' => 50.00,
            'name' => 'حركة بعد الإغلاق',
        ]);
        $response->assertStatus(422);

        // Attempt closing again
        $closeAgain = $this->postJson("/api/pos/shifts/{$shift->id}/close", [
            'actual_cash' => 500.00,
        ]);
        $closeAgain->assertStatus(422);
    }

    public function test_shift_transactions_are_immutable(): void
    {
        $shift = $this->shiftService->openShift($this->user, 500.00);
        $tx = $this->shiftService->recordCashOut($shift, $this->user, 40.00, 'فاتورة كهرباء');

        $this->expectException(LogicException::class);
        $tx->update(['amount' => '60.00']);
    }

    public function test_shift_transactions_cannot_be_deleted(): void
    {
        $shift = $this->shiftService->openShift($this->user, 500.00);
        $tx = $this->shiftService->recordCashOut($shift, $this->user, 40.00, 'فاتورة مياه');

        $this->expectException(LogicException::class);
        $tx->delete();
    }

    public function test_shift_balances_cash_in_cash_out_and_sales_summary_use_exact_decimal_precision(): void
    {
        $warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $cashMethod = PaymentMethod::query()->where('type', PaymentMethodType::CASH)->firstOrFail();
        $visaMethod = PaymentMethod::query()->where('type', PaymentMethodType::VISA)->firstOrFail();
        /** @var PosSaleService $saleService */
        $saleService = app(PosSaleService::class);

        $product = Product::factory()->create([
            'name' => 'شرح الورقات',
            'selling_price' => 33.33,
        ]);

        WarehouseStock::query()->create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => '20.000',
        ]);

        // Open shift with string decimal '1000.55'
        $shift = $this->shiftService->openShift($this->user, '1000.55');
        $this->assertSame('1000.55', (string) $shift->opening_balance);

        // Cash sale: 1 * 19.99 = 19.99 -> expected_cash = 1000.55 + 19.99 = 1020.54
        $saleService->createSale([
            'shift_id' => $shift->id,
            'payment_method_id' => $cashMethod->id,
            'items' => [['product_id' => $product->id, 'quantity' => '1.000', 'unit_price' => '19.99']],
        ], $this->user);

        // Visa sale: 1 * 33.33 = 33.33 -> does not affect cash, total_sales_amount = 19.99 + 33.33 = 53.32
        $saleService->createSale([
            'shift_id' => $shift->id,
            'payment_method_id' => $visaMethod->id,
            'items' => [['product_id' => $product->id, 'quantity' => '1.000', 'unit_price' => '33.33']],
        ], $this->user);

        // Cash In: '10.15', Cash Out: '25.25' -> expected_cash = 1020.54 + 10.15 - 25.25 = 1005.44
        $this->shiftService->recordCashIn($shift, $this->user, '10.15', 'إيداع');
        $this->shiftService->recordCashOut($shift, $this->user, '25.25', 'توريد جزئي');

        // Close with actual_cash = '1005.40' -> difference = 1005.40 - 1005.44 = -0.04
        $closed = $this->shiftService->closeShift($shift, $this->user, '1005.40');
        $summary = $this->shiftService->getShiftSummary($closed);

        $this->assertSame('1005.44', $summary['expected_cash']);
        $this->assertSame('1005.40', $summary['actual_cash']);
        $this->assertSame('-0.04', $summary['difference']);
        $this->assertSame('19.99', $summary['cash_sales']);
        $this->assertSame('33.33', $summary['visa_sales']);
        $this->assertSame('53.32', $summary['total_sales_amount']);
        $this->assertSame('10.15', $summary['cash_in']);
        $this->assertSame('25.25', $summary['cash_out']);
    }

    public function test_shift_summary_query_count_remains_constant_for_1_10_and_50_sales(): void
    {
        $warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $cashMethod = PaymentMethod::query()->where('type', PaymentMethodType::CASH)->firstOrFail();
        $visaMethod = PaymentMethod::query()->where('type', PaymentMethodType::VISA)->firstOrFail();
        $bankMethod = PaymentMethod::query()->where('type', PaymentMethodType::BANK_TRANSFER)->firstOrFail();
        /** @var PosSaleService $saleService */
        $saleService = app(PosSaleService::class);

        $product = Product::factory()->create([
            'name' => 'أصول الفقه',
            'selling_price' => 25.50,
        ]);

        WarehouseStock::query()->create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => '1000.000',
        ]);

        $shift = $this->shiftService->openShift($this->user, '500.00');
        $queryCounts = [];

        foreach ([1, 10, 50, 100] as $targetSales) {
            $existingCount = $shift->sales()->count();
            $toAdd = $targetSales - $existingCount;

            for ($i = 0; $i < $toAdd; $i++) {
                $method = match ($i % 3) {
                    0 => $cashMethod,
                    1 => $visaMethod,
                    default => $bankMethod,
                };

                $saleService->createSale([
                    'shift_id' => $shift->id,
                    'payment_method_id' => $method->id,
                    'items' => [['product_id' => $product->id, 'quantity' => '1.000', 'unit_price' => '25.50']],
                ], $this->user);
            }

            $freshShift = PosShift::query()->findOrFail($shift->id);

            DB::flushQueryLog();
            DB::enableQueryLog();

            $summary = $this->shiftService->getShiftSummary($freshShift);

            $queries = DB::getQueryLog();
            DB::disableQueryLog();

            $this->assertSame($targetSales, $summary['sales_count']);
            $queryCounts[$targetSales] = count($queries);
        }

        $this->assertSame(
            $queryCounts[1],
            $queryCounts[10],
            'getShiftSummary query count must not grow between 1 and 10 sales.'
        );
        $this->assertSame(
            $queryCounts[10],
            $queryCounts[50],
            'getShiftSummary query count must not grow between 10 and 50 sales.'
        );
        $this->assertSame(
            $queryCounts[50],
            $queryCounts[100],
            'getShiftSummary query count must not grow between 50 and 100 sales.'
        );
    }

    public function test_shift_summary_loads_successfully_with_empty_and_non_empty_returns(): void
    {
        $warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $cashMethod = PaymentMethod::query()->where('type', PaymentMethodType::CASH)->firstOrFail();
        /** @var PosSaleService $saleService */
        $saleService = app(PosSaleService::class);
        /** @var PosReturnService $returnService */
        $returnService = app(PosReturnService::class);

        $product = Product::factory()->create([
            'name' => 'Summary Return Book',
            'selling_price' => 50.00,
        ]);

        WarehouseStock::query()->create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => '10.000',
        ]);

        $shift = $this->shiftService->openShift($this->user, '100.00');

        // 1. Empty return collection
        $emptyResp = $this->getJson("/api/pos/shifts/{$shift->id}");
        $emptyResp->assertOk();
        $this->assertSame('0.00', $emptyResp->json('data.cash_returns'));

        // 2. Non-empty return collection (triggers transactions.return eager loading with total_returned)
        $sale = $saleService->createSale([
            'shift_id' => $shift->id,
            'payment_method_id' => $cashMethod->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 50.00]],
        ], $this->user);

        $saleItem = $sale->items()->firstOrFail();

        $returnService->processReturn([
            'shift_id' => $shift->id,
            'pos_sale_id' => $sale->id,
            'items' => [['pos_sale_item_id' => $saleItem->id, 'quantity' => 1]],
        ], $this->user);

        $withReturnResp = $this->getJson("/api/pos/shifts/{$shift->id}");
        $withReturnResp->assertOk();
        $this->assertSame('50.00', $withReturnResp->json('data.cash_returns'));
        $this->assertSame('150.00', $withReturnResp->json('data.expected_cash'));

        $txWithReturn = collect($withReturnResp->json('data.shift.transactions'))
            ->firstWhere('type', PosShiftTransaction::TYPE_CASH_RETURN);
        $this->assertNotNull($txWithReturn);
        $this->assertSame('50.00', (string) data_get($txWithReturn, 'return.total_returned'));
    }
}
