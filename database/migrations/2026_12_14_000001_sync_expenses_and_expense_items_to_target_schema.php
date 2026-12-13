<?php

declare(strict_types=1);

use App\Enums\ExpenseStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('expenses')) {
            Schema::table('expenses', function (Blueprint $table): void {
                if (! Schema::hasColumn('expenses', 'journal_id')) {
                    $table->foreignId('journal_id')
                        ->nullable()
                        ->after('contact_id')
                        ->constrained('journals')
                        ->restrictOnDelete();

                    $table->index('journal_id');
                }

                if (! Schema::hasColumn('expenses', 'posted_by')) {
                    $table->foreignId('posted_by')
                        ->nullable()
                        ->after('created_by')
                        ->constrained('users')
                        ->restrictOnDelete();

                    $table->index('posted_by');
                }

                if (! Schema::hasColumn('expenses', 'posted_at')) {
                    $table->timestamp('posted_at')
                        ->nullable()
                        ->after('posted_by');
                }
            });

            if (DB::connection()->getDriverName() === 'mysql') {
                $statusColumn = DB::selectOne("SHOW COLUMNS FROM `expenses` WHERE Field = 'status'");
                if ($statusColumn !== null && str_starts_with(strtolower((string) $statusColumn->Type), 'enum(')) {
                    Schema::table('expenses', function (Blueprint $table): void {
                        $table->string('status', 20)->default(ExpenseStatus::DRAFT->value)->change();
                    });
                }
            }
        }

        if (Schema::hasTable('expense_items')) {
            Schema::table('expense_items', function (Blueprint $table): void {
                if (! Schema::hasColumn('expense_items', 'account_id')) {
                    $table->foreignId('account_id')
                        ->nullable()
                        ->after('expense_id')
                        ->constrained('accounts')
                        ->restrictOnDelete();

                    $table->index('account_id');
                }
            });

            if (! Schema::hasColumn('expense_items', 'expense_category_id')) {
                Schema::table('expense_items', function (Blueprint $table): void {
                    $table->unsignedBigInteger('expense_category_id')
                        ->nullable()
                        ->after('account_id');
                });

                if (Schema::hasTable('expenses') && Schema::hasColumn('expenses', 'expense_category_id')) {
                    DB::statement('
                        UPDATE expense_items
                        SET expense_category_id = (
                            SELECT expenses.expense_category_id
                            FROM expenses
                            WHERE expenses.id = expense_items.expense_id
                        )
                        WHERE expense_category_id IS NULL
                    ');
                }

                $hasNullCategories = DB::table('expense_items')
                    ->whereNull('expense_category_id')
                    ->exists();

                if (! $hasNullCategories) {
                    Schema::table('expense_items', function (Blueprint $table): void {
                        $table->unsignedBigInteger('expense_category_id')
                            ->nullable(false)
                            ->change();
                    });
                }

                Schema::table('expense_items', function (Blueprint $table): void {
                    $table->foreign('expense_category_id')
                        ->references('id')
                        ->on('expense_categories')
                        ->restrictOnDelete();

                    $table->index('expense_category_id');
                });
            }

            Schema::table('expense_items', function (Blueprint $table): void {
                if (! Schema::hasColumn('expense_items', 'reference_number')) {
                    $table->string('reference_number', 100)
                        ->nullable()
                        ->after('expense_category_id');
                }
            });

            if (Schema::hasColumn('expense_items', 'name')) {
                DB::table('expense_items')
                    ->where(function ($query): void {
                        $query->whereNull('description')->orWhere('description', '');
                    })
                    ->whereNotNull('name')
                    ->update(['description' => DB::raw('name')]);

                $this->dropColumnsSafely('expense_items', ['name']);
            }
        }

        if (Schema::hasTable('expenses') && Schema::hasColumn('expenses', 'expense_category_id')) {
            Schema::withoutForeignKeyConstraints(function (): void {
                $this->dropColumnsSafely('expenses', ['expense_category_id']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Intentional no-op: this migration repairs databases that ran legacy
        // expense migrations prior to the target accounting schema refactor.
    }

    /**
     * Drop foreign keys, single-column indexes, and columns safely across MySQL and SQLite.
     *
     * @param  list<string>  $columns
     */
    private function dropColumnsSafely(string $tableName, array $columns): void
    {
        if (! Schema::hasTable($tableName)) {
            return;
        }

        $existingColumns = array_values(array_filter(
            $columns,
            static fn (string $column): bool => Schema::hasColumn($tableName, $column)
        ));

        if ($existingColumns === []) {
            return;
        }

        $foreignKeys = Schema::getForeignKeys($tableName);
        foreach ($foreignKeys as $fk) {
            if (array_intersect($existingColumns, $fk['columns']) !== []) {
                Schema::table($tableName, static function (Blueprint $table) use ($fk): void {
                    $table->dropForeign($fk['columns']);
                });
            }
        }

        $indexes = Schema::getIndexes($tableName);
        foreach ($indexes as $index) {
            if ($index['primary']) {
                continue;
            }

            if (count($index['columns']) === 1 && in_array($index['columns'][0], $existingColumns, true)) {
                Schema::table($tableName, static function (Blueprint $table) use ($index): void {
                    $table->dropIndex($index['name']);
                });
            }
        }

        Schema::table($tableName, static function (Blueprint $table) use ($existingColumns): void {
            $table->dropColumn($existingColumns);
        });
    }
};
