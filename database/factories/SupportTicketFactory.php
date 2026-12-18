<?php

namespace Database\Factories;

use App\Enums\SupportTicketCategory;
use App\Enums\SupportTicketPriority;
use App\Enums\SupportTicketStatus;
use App\Models\SupportTicket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportTicket>
 */
class SupportTicketFactory extends Factory
{
    protected $model = SupportTicket::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ticket_code' => 'NB-TKT-'.str_pad((string) fake()->unique()->numberBetween(1, 99999), 5, '0', STR_PAD_LEFT),
            'order_id' => null,
            'category' => SupportTicketCategory::Other,
            'subject' => fake()->sentence(6),
            'priority' => SupportTicketPriority::Normal,
            'status' => SupportTicketStatus::Open,
            'assigned_to' => null,
            'assigned_by' => null,
            'assigned_at' => null,
            'last_customer_reply_at' => now(),
            'last_staff_reply_at' => null,
            'resolved_at' => null,
            'closed_at' => null,
            'created_by' => null,
        ];
    }

    public function resolved(): static
    {
        return $this->state(fn (): array => [
            'status' => SupportTicketStatus::Resolved,
            'resolved_at' => now(),
        ]);
    }

    public function closed(): static
    {
        return $this->state(fn (): array => [
            'status' => SupportTicketStatus::Closed,
            'closed_at' => now(),
            'resolved_at' => now(),
        ]);
    }
}
