<?php

namespace Database\Factories;

use App\Models\ScreenSaverSlide;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScreenSaverSlide>
 */
class ScreenSaverSlideFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => 'reminder',
            'title' => fake()->sentence(4),
            'body' => fake()->sentence(),
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
