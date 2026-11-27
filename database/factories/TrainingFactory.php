<?php

namespace Database\Factories;

use App\Models\Training;
use Illuminate\Database\Eloquent\Factories\Factory;

class TrainingFactory extends Factory
{
    private const NAMES = [
        'Jóga', 'Spinning', 'Pilates', 'Zumba', 'CrossFit', 'Body Pump',
        'TRX', 'Kangoo Jumps', 'Hot Jóga', 'Funkcionális edzés', 'Boksz', 'Aerobik',
    ];

    public function definition(): array
    {
        return [
            'name' => fake()->randomElement(self::NAMES),
            'trainer' => fake()->name(),
            'starts_at' => now()
                ->addDays(fake()->numberBetween(0, 13))
                ->setTime(fake()->numberBetween(7, 20), fake()->randomElement([0, 30])),
            'duration' => fake()->randomElement([45, 60, 90]),
            'price' => fake()->randomElement([1500, 2000, 2500, 3000]),
            'free_spots' => fake()->numberBetween(1, 20),
        ];
    }

    public function full(): static
    {
        return $this->state(['free_spots' => 0]);
    }

    public function past(): static
    {
        return $this->state(fn () => [
            'starts_at' => now()
                ->subDays(fake()->numberBetween(1, 7))
                ->setTime(fake()->numberBetween(7, 20), fake()->randomElement([0, 30])),
        ]);
    }
}
