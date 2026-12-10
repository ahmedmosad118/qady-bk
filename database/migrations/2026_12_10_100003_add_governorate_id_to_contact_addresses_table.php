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
        Schema::table('contact_addresses', function (Blueprint $table) {
            if (! Schema::hasColumn('contact_addresses', 'governorate_id')) {
                $table->foreignId('governorate_id')
                    ->nullable()
                    ->after('contact_id')
                    ->constrained('governorates')
                    ->nullOnDelete();
                $table->index('governorate_id');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('contact_addresses', function (Blueprint $table) {
            if (Schema::hasColumn('contact_addresses', 'governorate_id')) {
                $table->dropConstrainedForeignId('governorate_id');
            }
        });
    }
};
