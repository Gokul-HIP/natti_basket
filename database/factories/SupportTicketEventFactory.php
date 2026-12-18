<?php

namespace Database\Factories;

use App\Enums\SupportTicketEventType;
use App\Models\SupportTicketEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportTicketEvent>
 */
class SupportTicketEventFactory extends Factory
{
    protected $model = SupportTicketEvent::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_type' => SupportTicketEventType::Created,
            'from_value' => null,
            'to_value' => 'open',
            'actor_user_id' => null,
            'reason' => null,
            'metadata' => null,
        ];
    }
}
