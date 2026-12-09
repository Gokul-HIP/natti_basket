<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_code', 32)->unique();
            $table->foreignId('customer_profile_id')->constrained('customer_profiles')->restrictOnDelete();
            $table->foreignId('customer_address_id')->constrained('customer_addresses')->restrictOnDelete();
            $table->foreignId('service_area_id')->constrained('service_areas')->restrictOnDelete();
            $table->json('delivery_address_snapshot');

            $table->string('order_status', 32)->default('pending_payment');
            $table->string('payment_status', 32)->default('unpaid');
            $table->string('reservation_status', 32)->default('unreserved');
            $table->string('delivery_status', 32)->default('unassigned');

            $table->foreignId('assigned_store_id')->nullable()->constrained('local_stores')->nullOnDelete();
            $table->foreignId('assigned_delivery_partner_id')->nullable()->constrained('delivery_partners')->nullOnDelete();
            $table->string('store_assignment_mode', 16)->nullable();
            $table->string('partner_assignment_mode', 16)->nullable();

            $table->unsignedBigInteger('subtotal_paise');
            $table->unsignedBigInteger('discount_paise')->default(0);
            $table->unsignedBigInteger('delivery_charge_paise')->default(0);
            $table->unsignedBigInteger('payable_amount_paise');
            $table->char('currency', 3)->default('INR');

            $table->date('scheduled_delivery_date')->nullable();
            $table->string('delivery_slot', 40)->nullable();
            $table->text('delivery_instructions')->nullable();
            $table->text('admin_notes')->nullable();
            $table->string('source_channel', 24)->default('admin');

            $table->timestamp('placed_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('packed_at')->nullable();
            $table->timestamp('ready_for_dispatch_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('inventory_deducted_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 255)->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['order_status', 'scheduled_delivery_date'], 'orders_status_date_idx');
            $table->index(['assigned_store_id', 'order_status'], 'orders_store_status_idx');
            $table->index(['assigned_delivery_partner_id', 'delivery_status'], 'orders_partner_delivery_idx');
            $table->index(['customer_profile_id', 'created_at'], 'orders_customer_created_idx');
        });

        DB::statement('ALTER TABLE orders ADD CONSTRAINT chk_orders_discount CHECK (discount_paise <= subtotal_paise)');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT chk_orders_min_subtotal CHECK ((subtotal_paise - discount_paise) >= 100000)');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT chk_orders_payable CHECK (payable_amount_paise = ((subtotal_paise - discount_paise) + delivery_charge_paise))');
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
