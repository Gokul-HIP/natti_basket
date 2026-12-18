<?php

namespace App\Models;

use App\Enums\AdminNotificationType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationSetting extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'type_key',
        'enabled',
        'channels',
        'recipient_roles',
        'email_enabled',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'channels' => 'array',
            'recipient_roles' => 'array',
            'email_enabled' => 'boolean',
            'type_key' => AdminNotificationType::class,
        ];
    }

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function type(): AdminNotificationType
    {
        return $this->type_key instanceof AdminNotificationType
            ? $this->type_key
            : AdminNotificationType::from((string) $this->type_key);
    }
}
