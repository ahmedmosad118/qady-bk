<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Adds optional website authentication columns to contacts.
     * Email and password remain nullable in the database so ERP-created contacts
     * do not require credentials, while website registration enforces them in requests.
     */
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            if (! Schema::hasColumn('contacts', 'password')) {
                $table->string('password', 255)->nullable()->after('email');
            }
            if (! Schema::hasColumn('contacts', 'is_from_website')) {
                $table->boolean('is_from_website')->default(false)->after('is_active');
                $table->index('is_from_website');
            }
            if (! Schema::hasColumn('contacts', 'last_login_at')) {
                $table->timestamp('last_login_at')->nullable()->after('is_from_website');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            if (Schema::hasColumn('contacts', 'is_from_website')) {
                $table->dropIndex(['is_from_website']);
            }
            $columns = array_values(array_filter(
                ['password', 'is_from_website', 'last_login_at'],
                fn (string $col): bool => Schema::hasColumn('contacts', $col)
            ));
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
