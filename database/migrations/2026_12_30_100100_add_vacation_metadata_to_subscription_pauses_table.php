<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_pauses', function (Blueprint $table): void {
            if (! Schema::hasColumn('subscription_pauses', 'channel')) {
                $table->string('channel', 24)->nullable()->after('requested_by');
            }
            if (! Schema::hasColumn('subscription_pauses', 'note')) {
                $table->string('note', 255)->nullable()->after('channel');
            }
            if (! Schema::hasColumn('subscription_pauses', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable()->after('requested_by_user_id');
            }
            if (! Schema::hasColumn('subscription_pauses', 'cancelled_by_user_id')) {
                $table->foreignId('cancelled_by_user_id')->nullable()->after('cancelled_at')->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('subscription_pauses', function (Blueprint $table): void {
            if (Schema::hasColumn('subscription_pauses', 'cancelled_by_user_id')) {
                $table->dropConstrainedForeignId('cancelled_by_user_id');
            }
            foreach (['cancelled_at', 'note', 'channel'] as $col) {
                if (Schema::hasColumn('subscription_pauses', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
