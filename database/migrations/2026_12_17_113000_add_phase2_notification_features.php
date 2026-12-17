<?php

use App\Enums\AdminNotificationType;
use App\Enums\AdminRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('notification_sound_enabled')->default(true)->after('terms_version');
        });

        $now = now();
        $types = [
            AdminNotificationType::StoreOrderAssigned,
            AdminNotificationType::DeliveryAssigned,
        ];

        foreach ($types as $type) {
            DB::table('notification_settings')->insertOrIgnore([
                'type_key' => $type->value,
                'enabled' => true,
                'channels' => json_encode($type->defaultChannels(), JSON_THROW_ON_ERROR),
                'recipient_roles' => json_encode(
                    array_map(static fn (AdminRole $role): string => $role->value, $type->defaultRecipientRoles()),
                    JSON_THROW_ON_ERROR,
                ),
                'email_enabled' => in_array('mail', $type->defaultChannels(), true),
                'updated_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('notification_settings')->whereIn('type_key', [
            AdminNotificationType::StoreOrderAssigned->value,
            AdminNotificationType::DeliveryAssigned->value,
        ])->delete();

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('notification_sound_enabled');
        });
    }
};
