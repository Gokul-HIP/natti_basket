<?php

namespace Database\Factories;

use App\Models\DealCampaign;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DealCampaign>
 */
class DealCampaignFactory extends Factory
{
    protected $model = DealCampaign::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startsAt = now()->subHour();

        return [
            'title' => fake()->unique()->words(3, true),
            'description' => fake()->optional()->sentence(),
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addDay(),
            'is_active' => true,
            'display_order' => 0,
            'created_by' => User::factory(),
            'updated_by' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    public function upcoming(): static
    {
        return $this->state(fn (): array => [
            'starts_at' => now()->addHour(),
            'ends_at' => now()->addDay(),
        ]);
    }

    public function ended(): static
    {
        return $this->state(fn (): array => [
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subHour(),
        ]);
    }

    public function window(mixed $startsAt, mixed $endsAt): static
    {
        return $this->state(fn (): array => [
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);
    }
}
