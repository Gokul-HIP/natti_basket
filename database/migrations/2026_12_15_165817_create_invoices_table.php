<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S5 invoices: one per order, generated only after successful delivery.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('invoice_number', 40);
            $table->date('invoice_date');
            $table->string('status', 32)->default('issued');
            $table->string('currency', 3)->default('INR');
            $table->json('customer_snapshot');
            $table->json('billing_address_snapshot')->nullable();
            $table->json('delivery_address_snapshot');
            $table->unsignedBigInteger('subtotal_paise');
            $table->unsignedBigInteger('delivery_charge_paise')->default(0);
            $table->unsignedBigInteger('discount_paise')->default(0);
            $table->unsignedBigInteger('tax_paise')->default(0);
            $table->unsignedBigInteger('total_paise');
            $table->json('line_items_snapshot');
            $table->string('pdf_path', 500)->nullable();
            $table->timestamp('generated_at');
            $table->timestamps();

            $table->unique('order_id', 'invoices_order_unique');
            $table->unique('invoice_number', 'invoices_number_unique');
            $table->index(['status', 'invoice_date'], 'invoices_status_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
