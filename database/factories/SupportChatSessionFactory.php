<?php

namespace Database\Factories;

use App\Models\SupportChatSession;
use App\Models\SupportTicket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportChatSession>
 */
class SupportChatSessionFactory extends Factory
{
    protected $model = SupportChatSession::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'support_ticket_id' => SupportTicket::factory(),
            'started_at' => now(),
            'expires_at' => now()->addMinutes(60),
            'extension_count' => 0,
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'started_at' => now()->subMinutes(120),
            'expires_at' => now()->subMinutes(5),
        ]);
    }

    public function ended(string $reason = 'closed'): static
    {
        return $this->state(fn (): array => [
            'ended_at' => now(),
            'ended_reason' => $reason,
        ]);
    }
}
