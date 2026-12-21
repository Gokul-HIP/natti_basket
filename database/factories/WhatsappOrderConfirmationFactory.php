<?php

namespace Database\Factories;

use App\Models\WhatsappOrderConfirmation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Callers supply order_id and customer_profile_id (there is no Order factory).
 *
 * @extends Factory<WhatsappOrderConfirmation>
 */
class WhatsappOrderConfirmationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'phone' => '919876543210',
            'status' => WhatsappOrderConfirmation::STATUS_PENDING,
            'attempts' => 0,
        ];
    }

    public function sent(): static
    {
        return $this->state(fn (): array => [
            'status' => WhatsappOrderConfirmation::STATUS_SENT,
            'attempts' => 1,
            'sent_at' => now(),
        ]);
    }
}
