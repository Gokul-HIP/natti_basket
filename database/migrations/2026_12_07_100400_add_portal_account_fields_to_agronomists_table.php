<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agronomists', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->after('id')->unique()->constrained('users')->nullOnDelete();
            $table->boolean('portal_access_enabled')->default(false)->after('is_active');
            $table->timestamp('account_invited_at')->nullable()->after('portal_access_enabled');
            $table->timestamp('account_suspended_at')->nullable()->after('account_invited_at');
        });
    }

    public function down(): void
    {
        Schema::table('agronomists', function (Blueprint $table): void {
            $table->dropForeign(['user_id']);
            $table->dropUnique(['user_id']);
            $table->dropColumn([
                'user_id',
                'portal_access_enabled',
                'account_invited_at',
                'account_suspended_at',
            ]);
        });
    }
};
