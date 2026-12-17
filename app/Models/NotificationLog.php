<?php

namespace App\Models;

use App\Enums\NotificationDeliveryStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class NotificationLog extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'notification_type',
        'notifiable_type',
        'notifiable_id',
        'channel',
        'status',
        'provider_message_id',
        'error',
        'payload',
        'related_type',
        'related_id',
        'dedupe_key',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => NotificationDeliveryStatus::class,
        ];
    }

    public function notifiable(): MorphTo
    {
        return $this->morphTo();
    }

    public function related(): MorphTo
    {
        return $this->morphTo();
    }
}
