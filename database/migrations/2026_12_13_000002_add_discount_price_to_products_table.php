<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasColumn('products', 'discount_price')) {
            return;
        }

        Schema::table('products', function (Blueprint $table): void {
            $table->decimal('discount_price', 12, 2)->nullable()->after('selling_price');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('products', 'discount_price')) {
            return;
        }

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('discount_price');
        });
    }
};
