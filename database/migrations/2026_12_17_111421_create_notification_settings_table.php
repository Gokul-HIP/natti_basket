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
        Schema::create('notification_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type_key', 64)->unique();
            $table->boolean('enabled')->default(true);
            $table->json('channels');
            $table->json('recipient_roles');
            $table->boolean('email_enabled')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $now = now();

        foreach (AdminNotificationType::cases() as $type) {
            DB::table('notification_settings')->insert([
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
        Schema::dropIfExists('notification_settings');
    }
};
