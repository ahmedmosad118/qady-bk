<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pos_shift_transactions')) {
            return;
        }

        // Legacy 'expense' and 'withdrawal' records are both manual cash outflows and map unambiguously to 'cash_out'.
        DB::table('pos_shift_transactions')
            ->whereIn('type', ['expense', 'withdrawal'])
            ->update(['type' => 'cash_out']);
    }

    public function down(): void
    {
        // Intentionally left empty: 'cash_out' unifies legacy 'expense' and 'withdrawal' records.
    }
};
