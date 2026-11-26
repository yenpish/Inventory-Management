<?php

namespace Database\Factories;

use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class StocktakeFactory extends Factory
{
    public function definition(): array
    {
        return ['submission_key' => (string) Str::uuid(), 'location_id' => Location::factory(), 'user_id' => User::factory()->administrator(), 'reason' => 'Fictional storeroom count', 'completed_at' => now()];
    }
}
