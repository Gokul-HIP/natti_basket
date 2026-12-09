<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_failure_refund_policies', function (Blueprint $table): void {
            $table->id();
            $table->string('failure_reason', 40)->unique();
            $table->string('label', 100);
            $table->unsignedTinyInteger('refund_percentage');
            $table->boolean('is_active')->default(true);
            $table->string('notes', 255)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE delivery_failure_refund_policies ADD CONSTRAINT chk_dfrp_pct CHECK (refund_percentage <= 100)');

        $now = now();

        DB::table('delivery_failure_refund_policies')->insertOrIgnore([
            [
                'failure_reason' => 'customer_unavailable',
                'label' => 'Customer Unavailable',
                'refund_percentage' => 100,
                'is_active' => true,
                'notes' => 'Default full refund when customer was unavailable.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'failure_reason' => 'customer_rejected_at_door',
                'label' => 'Customer Rejected at Door',
                'refund_percentage' => 0,
                'is_active' => true,
                'notes' => 'Default non-refundable when customer rejects order at doorstep.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'failure_reason' => 'wrong_address',
                'label' => 'Wrong / Unreachable Address',
                'refund_percentage' => 100,
                'is_active' => true,
                'notes' => 'Default full refund when delivery address cannot be reached.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'failure_reason' => 'partner_unable_to_deliver',
                'label' => 'Partner Unable to Deliver',
                'refund_percentage' => 100,
                'is_active' => true,
                'notes' => 'Default full refund when delivery partner cannot complete delivery.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_failure_refund_policies');
    }
};
