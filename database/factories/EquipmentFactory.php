<?php

namespace Database\Factories;

use App\Models\Equipment;
use App\Models\Item;
use App\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Equipment> */
class EquipmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'item_id' => Item::factory()->state(['tracking_type' => 'asset', 'unit_of_measure' => 'piece']),
            'asset_tag' => fake()->unique()->bothify('FIC-EQ-########'),
            'serial_number' => fake()->optional()->bothify('FIC-SN-########'),
            'brand' => 'Fictional brand',
            'model' => fake()->bothify('Model-####'),
            'location_id' => Location::factory(),
            'status' => 'available',
        ];
    }
}
