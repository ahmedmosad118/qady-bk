<?php

declare(strict_types=1);

namespace Tests\Feature\Expense;

use App\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ExpenseSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_expenses_table_matches_target_schema_and_has_no_legacy_category_column(): void
    {
        $this->assertTrue(Schema::hasColumns('expenses', [
            'id',
            'expense_number',
            'contact_id',
            'journal_id',
            'expense_date',
            'subtotal',
            'total',
            'status',
            'notes',
            'created_by',
            'posted_by',
            'posted_at',
            'created_at',
            'updated_at',
        ]));

        $this->assertFalse(Schema::hasColumn('expenses', 'expense_category_id'));

        $foreignKeys = Schema::getForeignKeys('expenses');
        $fkColumns = collect($foreignKeys)->flatMap(fn (array $fk): array => $fk['columns'])->all();
        $this->assertContains('contact_id', $fkColumns);
        $this->assertContains('journal_id', $fkColumns);
        $this->assertContains('created_by', $fkColumns);
        $this->assertContains('posted_by', $fkColumns);

        $indexes = Schema::getIndexes('expenses');
        foreach (['expense_date', 'status', 'contact_id', 'journal_id', 'created_by', 'posted_by'] as $col) {
            $this->assertTrue(
                collect($indexes)->contains(fn (array $idx): bool => in_array($col, $idx['columns'], true)),
                "Missing index for expenses.{$col}"
            );
        }

        $user = User::factory()->create();

        $id = DB::table('expenses')->insertGetId([
            'expense_number' => 'EXP-20261126-0001',
            'contact_id' => null,
            'journal_id' => null,
            'expense_date' => '2026-11-26',
            'subtotal' => 100.00,
            'total' => 100.00,
            'status' => 'cancelled',
            'notes' => null,
            'created_by' => $user->id,
            'posted_by' => null,
            'posted_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertDatabaseHas('expenses', [
            'id' => $id,
            'status' => 'cancelled',
        ]);
    }

    public function test_expense_items_table_matches_target_schema_and_has_no_legacy_name_column(): void
    {
        $this->assertTrue(Schema::hasColumns('expense_items', [
            'id',
            'expense_id',
            'account_id',
            'expense_category_id',
            'reference_number',
            'description',
            'amount',
            'created_at',
            'updated_at',
        ]));

        $this->assertFalse(Schema::hasColumn('expense_items', 'name'));

        $foreignKeys = Schema::getForeignKeys('expense_items');
        $fkColumns = collect($foreignKeys)->flatMap(fn (array $fk): array => $fk['columns'])->all();
        $this->assertContains('expense_id', $fkColumns);
        $this->assertContains('account_id', $fkColumns);
        $this->assertContains('expense_category_id', $fkColumns);

        $indexes = Schema::getIndexes('expense_items');
        foreach (['expense_id', 'account_id', 'expense_category_id'] as $col) {
            $this->assertTrue(
                collect($indexes)->contains(fn (array $idx): bool => in_array($col, $idx['columns'], true)),
                "Missing index for expense_items.{$col}"
            );
        }

        $user = User::factory()->create();
        $category = ExpenseCategory::factory()->create();

        $expenseId = DB::table('expenses')->insertGetId([
            'expense_number' => 'EXP-20261126-0002',
            'expense_date' => '2026-11-26',
            'subtotal' => 250.00,
            'total' => 250.00,
            'status' => 'draft',
            'created_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $itemId = DB::table('expense_items')->insertGetId([
            'expense_id' => $expenseId,
            'account_id' => null,
            'expense_category_id' => $category->id,
            'reference_number' => 'REF-1001',
            'description' => 'Electricity bill',
            'amount' => 250.00,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertDatabaseHas('expense_items', [
            'id' => $itemId,
            'expense_category_id' => $category->id,
            'reference_number' => 'REF-1001',
        ]);
    }

    public function test_expense_items_foreign_keys_reject_invalid_account_or_category(): void
    {
        $user = User::factory()->create();

        $expenseId = DB::table('expenses')->insertGetId([
            'expense_number' => 'EXP-20261126-0003',
            'expense_date' => '2026-11-26',
            'subtotal' => 50.00,
            'total' => 50.00,
            'status' => 'draft',
            'created_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        DB::table('expense_items')->insert([
            'expense_id' => $expenseId,
            'account_id' => 999999,
            'expense_category_id' => 999999,
            'amount' => 50.00,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_sync_migration_upgrades_legacy_expense_schema_and_backfills_categories(): void
    {
        $user = User::factory()->create();
        $category = ExpenseCategory::factory()->create();

        Schema::withoutForeignKeyConstraints(function (): void {
            Schema::dropIfExists('expense_item_attachments');
            Schema::dropIfExists('expense_items');
            Schema::dropIfExists('expenses');

            Schema::create('expenses', function (Blueprint $table): void {
                $table->id();
                $table->string('expense_number', 100)->unique();
                $table->foreignId('expense_category_id')
                    ->constrained('expense_categories')
                    ->restrictOnDelete();
                $table->foreignId('contact_id')
                    ->nullable()
                    ->constrained('contacts')
                    ->restrictOnDelete();
                $table->date('expense_date');
                $table->decimal('subtotal', 15, 2)->default(0);
                $table->decimal('total', 15, 2)->default(0);
                $table->enum('status', ['draft', 'posted', 'cancelled'])->default('draft');
                $table->text('notes')->nullable();
                $table->foreignId('created_by')
                    ->constrained('users')
                    ->restrictOnDelete();
                $table->timestamps();
            });

            Schema::create('expense_items', function (Blueprint $table): void {
                $table->id();
                // Omit FK constraint in SQLite test setup so dropColumn() on `expenses` inside RefreshDatabase's transaction does not cascade-delete or block SQLite's table rebuild.
                $table->unsignedBigInteger('expense_id');
                $table->string('name', 255);
                $table->text('description')->nullable();
                $table->decimal('amount', 15, 2);
                $table->timestamps();
            });
        });

        $expenseId = DB::table('expenses')->insertGetId([
            'expense_number' => 'EXP-LEGACY-0001',
            'expense_category_id' => $category->id,
            'contact_id' => null,
            'expense_date' => '2026-12-10',
            'subtotal' => 150.00,
            'total' => 150.00,
            'status' => 'posted',
            'notes' => null,
            'created_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $itemId = DB::table('expense_items')->insertGetId([
            'expense_id' => $expenseId,
            'name' => 'Legacy internet bill',
            'description' => null,
            'amount' => 150.00,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_14_000001_sync_expenses_and_expense_items_to_target_schema.php');
        $migration->up();

        $this->assertFalse(Schema::hasColumn('expenses', 'expense_category_id'));
        $this->assertTrue(Schema::hasColumns('expenses', ['journal_id', 'posted_by', 'posted_at']));

        $this->assertFalse(Schema::hasColumn('expense_items', 'name'));
        $this->assertTrue(Schema::hasColumns('expense_items', ['account_id', 'expense_category_id', 'reference_number']));

        $this->assertDatabaseHas('expense_items', [
            'id' => $itemId,
            'expense_category_id' => $category->id,
            'description' => 'Legacy internet bill',
        ]);
    }
}
