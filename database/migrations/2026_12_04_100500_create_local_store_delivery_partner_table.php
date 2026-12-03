<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('local_store_delivery_partner', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('local_store_id')->constrained('local_stores')->restrictOnDelete();
            $table->foreignId('delivery_partner_id')->constrained('delivery_partners')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('active_partner_id')->storedAs('CASE WHEN is_active = 1 THEN delivery_partner_id ELSE NULL END');
            $table->foreignId('linked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('unlinked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('linked_at');
            $table->timestamp('unlinked_at')->nullable();
            $table->string('unlink_reason', 255)->nullable();
            $table->timestamps();

            $table->unique('active_partner_id', 'lsdp_one_active_store_per_partner_unique');
            $table->index(['local_store_id', 'is_active'], 'lsdp_store_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('local_store_delivery_partner');
    }
};
