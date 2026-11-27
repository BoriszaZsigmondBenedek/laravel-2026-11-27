<?php

namespace Database\Factories;

use App\Models\Registration;
use App\Models\Training;
use Illuminate\Database\Eloquent\Factories\Factory;

class RegistrationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'training_id' => Training::query()->inRandomOrder()->value('id') ?? Training::factory(),
            'member_name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'persons' => fake()->numberBetween(1, 3),
        ];
    }
}
