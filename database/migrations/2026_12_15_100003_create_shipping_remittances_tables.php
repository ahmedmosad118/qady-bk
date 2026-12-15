<?php

declare(strict_types=1);

use App\Enums\Store\ShippingRemittanceStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_remittances', function (Blueprint $table): void {
            $table->id();
            $table->string('remittance_number', 40)->unique();
            $table->foreignId('shipping_company_id')->constrained('shipping_companies')->restrictOnDelete();
            $table->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $table->date('remittance_date')->index();
            $table->string('reference_number', 100)->nullable()->index();
            $table->decimal('gross_settled_amount', 12, 2);
            $table->decimal('net_received_amount', 12, 2);
            $table->decimal('total_deductions_amount', 12, 2)->default(0);
            $table->string('status', 30)->default(ShippingRemittanceStatus::Posted->value)->index();
            $table->text('notes')->nullable();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('shipping_remittance_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shipping_remittance_id')->constrained('shipping_remittances')->cascadeOnDelete();
            $table->foreignId('store_order_id')->constrained('store_orders')->restrictOnDelete();
            $table->decimal('received_amount', 12, 2);
            $table->decimal('deducted_amount', 12, 2)->default(0);
            $table->decimal('settled_amount', 12, 2);
            $table->boolean('flag_reconciliation')->default(false);
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->unique(['shipping_remittance_id', 'store_order_id'], 'ship_remit_items_remit_order_unique');
        });

        Schema::create('shipping_remittance_deductions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shipping_remittance_id')->constrained('shipping_remittances')->cascadeOnDelete();
            $table->foreignId('store_order_id')->nullable()->constrained('store_orders')->nullOnDelete();
            $table->string('reason', 40);
            $table->decimal('amount', 12, 2);
            $table->foreignId('expense_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->string('description', 500)->nullable();
            $table->boolean('is_approved')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_remittance_deductions');
        Schema::dropIfExists('shipping_remittance_items');
        Schema::dropIfExists('shipping_remittances');
    }
};
