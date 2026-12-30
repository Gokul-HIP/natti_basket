<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'is_subscription')) {
                $table->boolean('is_subscription')->default(false)->index()->after('source_channel');
            }
            if (! Schema::hasColumn('orders', 'subscription_pack_id')) {
                $table->foreignId('subscription_pack_id')->nullable()->after('is_subscription')->constrained('subscription_packs')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            if (Schema::hasColumn('orders', 'subscription_pack_id')) {
                $table->dropConstrainedForeignId('subscription_pack_id');
            }
            if (Schema::hasColumn('orders', 'is_subscription')) {
                $table->dropColumn('is_subscription');
            }
        });
    }
};
