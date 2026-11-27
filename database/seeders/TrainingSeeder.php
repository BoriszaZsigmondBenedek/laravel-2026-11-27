<?php

namespace Database\Seeders;

use App\Models\Training;
use Illuminate\Database\Seeder;

class TrainingSeeder extends Seeder
{
    public function run(): void
    {
        Training::factory()->count(15)->create();
        Training::factory()->count(3)->full()->create();
        Training::factory()->count(2)->past()->create();
    }
}
