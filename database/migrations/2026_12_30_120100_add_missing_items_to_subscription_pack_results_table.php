<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_pack_results', function (Blueprint $table): void {
            if (! Schema::hasColumn('subscription_pack_results', 'missing_items')) {
                $table->json('missing_items')->nullable()->after('reason');
            }
            if (! Schema::hasColumn('subscription_pack_results', 'is_partial')) {
                $table->boolean('is_partial')->default(false)->after('missing_items');
            }
        });
    }

    public function down(): void
    {
        Schema::table('subscription_pack_results', function (Blueprint $table): void {
            foreach (['is_partial', 'missing_items'] as $col) {
                if (Schema::hasColumn('subscription_pack_results', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
