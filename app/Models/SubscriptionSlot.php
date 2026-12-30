<?php

namespace App\Models;

use App\Enums\DeliverySlot;
use App\Support\Time12h;
use Illuminate\Database\Eloquent\Model;

class SubscriptionSlot extends Model
{
    protected $fillable = [
        'name',
        'order_slot',
        'starts_at',
        'ends_at',
        'is_active',
        'capacity',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'capacity' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Customer-facing delivery window. Mapped slots use the canonical App\Enums\DeliverySlot window.
     */
    public function displayWindow(): string
    {
        if ($this->order_slot !== null && $this->order_slot !== '') {
            $enum = DeliverySlot::tryFrom($this->order_slot);
            if ($enum !== null) {
                return $enum->window();
            }
        }

        $start = Time12h::format((string) $this->starts_at);
        $end = Time12h::format((string) $this->ends_at);

        return trim($start.($start !== '' && $end !== '' ? ' – ' : '').$end);
    }
}
