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
        Schema::table('products', function (Blueprint $table): void {
            $table->index(['is_active', 'show_in_shop', 'publication_year'], 'products_shop_year_idx');
            $table->index(['is_active', 'show_in_shop', 'publisher'], 'products_shop_publisher_idx');
            $table->index(['is_active', 'show_in_shop', 'author'], 'products_shop_author_idx');
            $table->index(['is_active', 'show_in_shop', 'category_id'], 'products_shop_category_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex('products_shop_year_idx');
            $table->dropIndex('products_shop_publisher_idx');
            $table->dropIndex('products_shop_author_idx');
            $table->dropIndex('products_shop_category_idx');
        });
    }
};
