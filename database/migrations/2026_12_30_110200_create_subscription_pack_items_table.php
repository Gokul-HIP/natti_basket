<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_pack_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pack_id')->constrained('subscription_packs')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('product_package_id')->nullable()->constrained('product_packages')->nullOnDelete();
            $table->string('name_snapshot', 160);
            $table->string('variant_label_snapshot', 100)->nullable();
            $table->string('unit_snapshot', 40)->nullable();
            $table->decimal('quantity_per_person', 10, 3);
            $table->unsignedBigInteger('unit_price_paise_snapshot')->default(0);
            $table->unsignedBigInteger('mrp_paise_snapshot')->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['pack_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_pack_items');
    }
};
