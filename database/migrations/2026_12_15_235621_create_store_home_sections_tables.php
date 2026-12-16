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
        Schema::create('store_home_sections', function (Blueprint $table): void {
            $table->id();
            $table->string('section_type', 40);
            $table->string('title', 255);
            $table->string('subtitle', 500)->nullable();
            $table->string('headline', 255)->nullable();
            $table->string('cta_label', 100)->nullable();
            $table->string('media_type', 20)->default('image');
            $table->string('link_source', 30)->nullable();
            $table->foreignId('link_category_id')
                ->nullable()
                ->constrained('product_categories')
                ->nullOnDelete();
            $table->string('link_url', 500)->nullable();
            $table->string('collection_source', 30)->default('manual');
            $table->unsignedTinyInteger('items_limit')->default(8);
            $table->boolean('enable_category_filter')->default(false);
            $table->boolean('is_enabled')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_enabled', 'sort_order']);
        });

        Schema::create('store_home_section_category', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_home_section_id')
                ->constrained('store_home_sections')
                ->cascadeOnDelete();
            $table->foreignId('product_category_id')
                ->constrained('product_categories')
                ->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);

            $table->unique(['store_home_section_id', 'product_category_id'], 'shs_category_unique');
        });

        Schema::create('store_home_section_product', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_home_section_id')
                ->constrained('store_home_sections')
                ->cascadeOnDelete();
            $table->foreignId('product_id')
                ->constrained('products')
                ->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);

            $table->unique(['store_home_section_id', 'product_id'], 'shs_product_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('store_home_section_product');
        Schema::dropIfExists('store_home_section_category');
        Schema::dropIfExists('store_home_sections');
    }
};
