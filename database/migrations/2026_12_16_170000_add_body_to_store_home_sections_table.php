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
        if (Schema::hasColumn('store_home_sections', 'body')) {
            return;
        }

        Schema::table('store_home_sections', function (Blueprint $table): void {
            $table->text('body')->nullable()->after('subtitle');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('store_home_sections', 'body')) {
            return;
        }

        Schema::table('store_home_sections', function (Blueprint $table): void {
            $table->dropColumn('body');
        });
    }
};
