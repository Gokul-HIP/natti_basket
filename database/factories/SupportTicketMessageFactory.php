<?php

namespace Database\Factories;

use App\Enums\SupportTicketAuthorSide;
use App\Models\SupportTicketMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportTicketMessage>
 */
class SupportTicketMessageFactory extends Factory
{
    protected $model = SupportTicketMessage::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'author_user_id' => null,
            'author_side' => SupportTicketAuthorSide::Customer,
            'body' => fake()->paragraph(),
            'is_internal' => false,
        ];
    }

    public function internal(): static
    {
        return $this->state(fn (): array => [
            'author_side' => SupportTicketAuthorSide::Staff,
            'is_internal' => true,
        ]);
    }

    public function staff(): static
    {
        return $this->state(fn (): array => [
            'author_side' => SupportTicketAuthorSide::Staff,
            'is_internal' => false,
        ]);
    }
}
