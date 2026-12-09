<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\PurchaseInvoice;
use App\Services\Support\DocumentSequenceGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DocumentSequenceGeneratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_cold_start_generates_sequential_numbers_from_one(): void
    {
        $generator = app(DocumentSequenceGenerator::class);

        $first = $generator->next(Expense::class, 'expense_number', 'EXP-2026-', 5);
        $second = $generator->next(Expense::class, 'expense_number', 'EXP-2026-', 5);

        $this->assertSame('EXP-2026-00001', $first);
        $this->assertSame('EXP-2026-00002', $second);

        $this->assertDatabaseHas('document_sequences', [
            'prefix' => 'EXP-2026-',
            'last_value' => 2,
        ]);
    }

    public function test_initializes_from_existing_records_including_soft_deleted_without_collision(): void
    {
        $active = PurchaseInvoice::factory()->create([
            'invoice_number' => 'PI-2026-00015',
        ]);
        $deleted = PurchaseInvoice::factory()->create([
            'invoice_number' => 'PI-2026-00042',
        ]);
        $deleted->delete();

        $generator = app(DocumentSequenceGenerator::class);

        $next = $generator->next(PurchaseInvoice::class, 'invoice_number', 'PI-2026-', 5);
        $after = $generator->next(PurchaseInvoice::class, 'invoice_number', 'PI-2026-', 5);

        $this->assertSame('PI-2026-00043', $next);
        $this->assertSame('PI-2026-00044', $after);

        $this->assertDatabaseHas('document_sequences', [
            'prefix' => 'PI-2026-',
            'last_value' => 44,
        ]);

        $this->assertNotNull($active->id);
    }

    public function test_subsequent_calls_increment_sequence_row_directly_in_o1(): void
    {
        $generator = app(DocumentSequenceGenerator::class);

        $this->assertSame('EXP-2026-00001', $generator->next(Expense::class, 'expense_number', 'EXP-2026-', 5));

        DB::enableQueryLog();
        DB::flushQueryLog();

        $second = $generator->next(Expense::class, 'expense_number', 'EXP-2026-', 5);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame('EXP-2026-00002', $second);

        $touchedExpensesTable = collect($queries)->contains(
            static fn (array $q): bool => str_contains(strtolower($q['query']), 'expenses')
        );
        $this->assertFalse($touchedExpensesTable);
    }

    public function test_prefixes_are_isolated_from_each_other(): void
    {
        $generator = app(DocumentSequenceGenerator::class);

        $this->assertSame('EXP-2026-00001', $generator->next(Expense::class, 'expense_number', 'EXP-2026-', 5));
        $this->assertSame('EXP-2027-00001', $generator->next(Expense::class, 'expense_number', 'EXP-2027-', 5));
        $this->assertSame('EXP-2026-00002', $generator->next(Expense::class, 'expense_number', 'EXP-2026-', 5));
    }
}
