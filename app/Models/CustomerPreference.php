<?php

namespace App\Models;

use App\Enums\ContactChannel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'customer_profile_id',
    'preferred_channel',
    'order_updates_email',
    'order_updates_sms',
    'order_updates_whatsapp',
    'marketing_email_consent',
    'marketing_sms_consent',
    'marketing_whatsapp_consent',
    'marketing_consent_updated_at',
    'default_delivery_instructions',
    'preferences_meta',
])]
class CustomerPreference extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'preferred_channel' => ContactChannel::class,
            'order_updates_email' => 'boolean',
            'order_updates_sms' => 'boolean',
            'order_updates_whatsapp' => 'boolean',
            'marketing_email_consent' => 'boolean',
            'marketing_sms_consent' => 'boolean',
            'marketing_whatsapp_consent' => 'boolean',
            'marketing_consent_updated_at' => 'datetime',
            'preferences_meta' => 'array',
        ];
    }

    public function customerProfile(): BelongsTo
    {
        return $this->belongsTo(CustomerProfile::class);
    }
}
