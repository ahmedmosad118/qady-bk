<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Book bibliographic / physical details added to products.
     *
     * @var list<string>
     */
    private array $columns = [
        'pages_count',
        'language',
        'volumes_count',
        'paper_type',
        'binding_type',
        'size',
        'table_of_contents',
        'description',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasColumn('products', 'pages_count')) {
            return;
        }

        Schema::table('products', function (Blueprint $table): void {
            $table->unsignedInteger('pages_count')->nullable()->after('publication_year');
            $table->string('language', 100)->nullable()->after('pages_count');
            $table->unsignedSmallInteger('volumes_count')->nullable()->after('language');
            $table->string('paper_type', 100)->nullable()->after('volumes_count');
            $table->string('binding_type', 100)->nullable()->after('paper_type');
            $table->string('size', 50)->nullable()->after('binding_type');
            $table->text('table_of_contents')->nullable()->after('size');
            $table->text('description')->nullable()->after('table_of_contents');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $existing = array_values(array_filter(
            $this->columns,
            static fn (string $column): bool => Schema::hasColumn('products', $column)
        ));

        if ($existing === []) {
            return;
        }

        Schema::table('products', function (Blueprint $table) use ($existing): void {
            $table->dropColumn($existing);
        });
    }
};
