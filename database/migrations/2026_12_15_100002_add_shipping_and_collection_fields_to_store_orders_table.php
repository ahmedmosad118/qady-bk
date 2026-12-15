<?php

declare(strict_types=1);

use App\Enums\Store\ShippingCollectionStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_orders', function (Blueprint $table): void {
            $table->foreignId('shipping_company_id')
                ->nullable()
                ->after('governorate_name')
                ->constrained('shipping_companies')
                ->nullOnDelete();
            $table->string('tracking_number', 100)
                ->nullable()
                ->after('shipping_company_id')
                ->index();
            $table->decimal('actual_shipping_cost', 12, 2)
                ->nullable()
                ->after('shipping_fee');
            $table->string('collection_status', 40)
                ->default(ShippingCollectionStatus::NotApplicable->value)
                ->after('status')
                ->index();
            $table->decimal('cod_due_amount', 12, 2)
                ->default(0)
                ->after('collection_status');
            $table->decimal('remitted_amount', 12, 2)
                ->default(0)
                ->after('cod_due_amount');
            $table->decimal('deducted_amount', 12, 2)
                ->default(0)
                ->after('remitted_amount');
            $table->timestamp('delivered_at')
                ->nullable()
                ->after('notes');
            $table->timestamp('returned_at')
                ->nullable()
                ->after('delivered_at');
        });
    }

    public function down(): void
    {
        Schema::table('store_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('shipping_company_id');
            $table->dropColumn([
                'tracking_number',
                'actual_shipping_cost',
                'collection_status',
                'cod_due_amount',
                'remitted_amount',
                'deducted_amount',
                'delivered_at',
                'returned_at',
            ]);
        });
    }
};
