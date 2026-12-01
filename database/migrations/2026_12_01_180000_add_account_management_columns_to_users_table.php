<?php

use App\Enums\AccountStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('mobile_number', 20)->nullable()->unique()->after('email');
            $table->string('account_status', 32)->default(AccountStatus::Active->value)->index()->after('password');
            $table->timestamp('mobile_verified_at')->nullable()->after('email_verified_at');
            $table->timestamp('last_login_at')->nullable()->after('remember_token');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
            $table->timestamp('password_changed_at')->nullable()->after('last_login_ip');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['mobile_number']);
            $table->dropIndex(['account_status']);
            $table->dropColumn([
                'mobile_number',
                'account_status',
                'mobile_verified_at',
                'last_login_at',
                'last_login_ip',
                'password_changed_at',
            ]);
        });
    }
};
