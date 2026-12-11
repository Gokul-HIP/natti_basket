<?php

namespace Database\Factories;

use App\Models\LastMinuteAddition;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LastMinuteAddition>
 */
class LastMinuteAdditionFactory extends Factory
{
    protected $model = LastMinuteAddition::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'display_order' => 0,
            'is_active' => true,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
            'created_by' => User::factory(),
            'updated_by' => null,
        ];
    }
}
