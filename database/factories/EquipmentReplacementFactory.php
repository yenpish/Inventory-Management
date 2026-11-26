<?php

namespace Database\Factories;

use App\EquipmentAssignmentManager;
use App\EquipmentLifecycleManager;
use App\Models\Equipment;
use App\Models\EquipmentAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class EquipmentReplacementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'submission_key' => (string) Str::uuid(),
            'user_id' => User::factory()->administrator(),
            'faulty_equipment_id' => Equipment::factory(),
            'spare_equipment_id' => fn (array $attributes): int => Equipment::factory()->create(['item_id' => Equipment::findOrFail($attributes['faulty_equipment_id'])->item_id])->id,
            'returned_assignment_id' => function (array $attributes): int {
                $manager = app(EquipmentAssignmentManager::class);
                $actor = User::findOrFail($attributes['user_id']);
                $unit = Equipment::findOrFail($attributes['faulty_equipment_id']);
                $assignment = $manager->assign($unit, 'Fictional recipient', 'Demo department', $actor, (string) Str::uuid());

                return $manager->returnEquipment($unit, $assignment, $actor, (string) Str::uuid())->id;
            },
            'replacement_assignment_id' => fn (array $attributes): int => app(EquipmentAssignmentManager::class)->assign(Equipment::findOrFail($attributes['spare_equipment_id']), EquipmentAssignment::findOrFail($attributes['returned_assignment_id'])->recipient_name, 'Demo department', User::findOrFail($attributes['user_id']), (string) Str::uuid())->id,
            'repair_event_id' => fn (array $attributes): int => app(EquipmentLifecycleManager::class)->record(Equipment::findOrFail($attributes['faulty_equipment_id']), 'repair', null, 'Fictional keyboard fault', User::findOrFail($attributes['user_id']), (string) Str::uuid())->id,
            'spare_transfer_event_id' => null,
            'problem' => 'Fictional keyboard fault',
            'reason' => 'Fictional replacement handover',
            'completed_at' => now(),
        ];
    }
}
