<?php

namespace Database\Factories;

use App\Models\DeliveryInstructionOption;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<DeliveryInstructionOption>
 */
class DeliveryInstructionOptionFactory extends Factory
{
    protected $model = DeliveryInstructionOption::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $label = fake()->unique()->words(3, true);

        return [
            'label' => $label,
            'code' => Str::snake($label).'_'.fake()->unique()->numerify('##'),
            'display_order' => 0,
            'is_active' => true,
            'allows_custom_text' => false,
        ];
    }
}
