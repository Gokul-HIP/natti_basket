<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_deliveries', function (Blueprint $table): void {
            if (! Schema::hasColumn('subscription_deliveries', 'updated_date')) {
                $table->date('updated_date')->nullable()->after('delivery_date');
            }
            if (! Schema::hasColumn('subscription_deliveries', 'extension_for_delivery_id')) {
                $table->unsignedBigInteger('extension_for_delivery_id')->nullable()->after('updated_date');
                $table->foreign('extension_for_delivery_id', 'sub_del_ext_for_fk')
                    ->references('id')
                    ->on('subscription_deliveries')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('subscription_deliveries', function (Blueprint $table): void {
            if (Schema::hasColumn('subscription_deliveries', 'extension_for_delivery_id')) {
                $table->dropForeign('sub_del_ext_for_fk');
                $table->dropColumn('extension_for_delivery_id');
            }
            if (Schema::hasColumn('subscription_deliveries', 'updated_date')) {
                $table->dropColumn('updated_date');
            }
        });
    }
};
