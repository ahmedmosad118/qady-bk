<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_companies', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('code', 40)->unique();
            $table->string('phone', 40)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('contact_person', 150)->nullable();
            $table->foreignId('receivable_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->decimal('default_commission_rate', 5, 2)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_companies');
    }
};
