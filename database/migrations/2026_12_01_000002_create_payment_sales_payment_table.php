<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_sales_payment', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('pos_sale_id')
                ->constrained('pos_sales')
                ->cascadeOnDelete();

            $table->foreignId('payment_method_id')
                ->constrained('payment_methods')
                ->restrictOnDelete();

            $table->decimal('amount', 20, 6);
            $table->decimal('tendered_amount', 20, 6);
            $table->decimal('change_amount', 20, 6)->default(0);
            $table->string('reference', 255)->nullable();
            $table->timestamps();

            $table->index('pos_sale_id', 'idx_psp_sale');
            $table->index('payment_method_id', 'idx_psp_payment_method');
            $table->index(['pos_sale_id', 'payment_method_id'], 'idx_psp_sale_method');
        });

        // Make pos_sales.payment_method_id nullable for multi-payment sales while preserving legacy data.
        if (Schema::hasColumn('pos_sales', 'payment_method_id')) {
            Schema::table('pos_sales', function (Blueprint $table): void {
                $table->unsignedBigInteger('payment_method_id')->nullable()->change();
            });
        }

        // Backfill existing pos_sales rows into payment_sales_payment without discarding historical data.
        $now = Carbon::now();
        DB::table('pos_sales')
            ->whereNotNull('payment_method_id')
            ->orderBy('id')
            ->chunkById(500, function ($sales) use ($now): void {
                $rows = [];
                foreach ($sales as $sale) {
                    $rows[] = [
                        'pos_sale_id' => $sale->id,
                        'payment_method_id' => $sale->payment_method_id,
                        'amount' => $sale->grand_total,
                        'tendered_amount' => $sale->grand_total,
                        'change_amount' => '0.000000',
                        'reference' => null,
                        'created_at' => $sale->sold_at ?? $sale->created_at ?? $now,
                        'updated_at' => $sale->updated_at ?? $now,
                    ];
                }

                if ($rows !== []) {
                    DB::table('payment_sales_payment')->insert($rows);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_sales_payment');
    }
};
