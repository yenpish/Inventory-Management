<?php

use App\Models\Equipment;
use App\Models\EquipmentAssignment;
use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class);

test('authenticated MariaDB equipment registration assignment and return leave no fictional records', function () {
    if (getenv('M3_MARIADB_VERIFY') !== '1') {
        $this->markTestSkipped('Explicit opt-in required for the rollback-only Inventory smoke check.');
    }
    $source = (require base_path('config/database.php'))['connections']['mysql'];
    unset($source['url']);
    $source['database'] = 'inventory_management';
    $source['timezone'] = '+00:00';
    DB::purge();
    config(['database.default' => 'mysql', 'database.connections' => ['mysql' => $source], 'session.driver' => 'array', 'cache.default' => 'array']);
    expect(DB::selectOne('SELECT DATABASE() AS name')->name)->toBe('inventory_management');
    expect(DB::selectOne('SELECT @@session.time_zone AS timezone')->timezone)->toBe('+00:00');
    $tables = ['users', 'item_categories', 'items', 'locations', 'equipment', 'equipment_assignments', 'equipment_submissions', 'stock_balances', 'stock_movements'];
    $snapshot = fn (): array => collect($tables)->mapWithKeys(fn (string $table): array => [$table => hash('sha256', serialize(DB::table($table)->orderBy('id')->get()->all()))])->all();
    $before = $snapshot();
    DB::beginTransaction();
    try {
        $admin = User::where('is_admin', true)->firstOrFail();
        $this->actingAs($admin);
        $item = Item::factory()->create(['tracking_type' => 'asset', 'name' => 'Fictional rollback-only equipment']);
        $location = Location::factory()->create(['name' => 'Fictional rollback-only location']);
        $tag = 'DEMO-ROLLBACK-'.strtoupper(bin2hex(random_bytes(6)));
        $data = ['item_id' => $item->id, 'location_id' => $location->id, 'asset_tag' => $tag, 'brand' => 'Fictional', 'model' => 'Demo', 'status' => 'available'];
        $this->get(route('equipment.create'))->assertOk();
        $this->post(route('equipment.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
        $unit = Equipment::where('asset_tag', $tag)->sole();
        $this->post(route('equipment.store'), $data)->assertSessionHasErrors('asset_tag');
        $this->get(route('equipment.index', ['q' => $tag, 'status' => 'available', 'item' => $item->id, 'location' => $location->id]))->assertOk()->assertSee($tag);
        $this->post(route('equipment.assign', $unit), ['submission_key' => (string) Str::uuid(), 'recipient_name' => 'Fictional Demo Recipient'])->assertSessionHasNoErrors();
        $record = EquipmentAssignment::where('equipment_id', $unit->id)->sole();
        $this->post(route('equipment.assign', $unit), ['submission_key' => (string) Str::uuid(), 'recipient_name' => 'Fictional Other Recipient'])->assertSessionHasErrors('equipment');
        $this->get(route('equipment.show', $unit))->assertOk()->assertSee('Fictional Demo Recipient');
        $this->post(route('equipment.return', [$unit, $record]), ['submission_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        expect($unit->fresh()->status)->toBe('available')->and($record->fresh()->returned_by)->toBe($admin->id);
        $viewer = User::factory()->create();
        $this->actingAs($viewer)->get(route('equipment.show', $unit))->assertOk()->assertDontSee('Assign equipment');
        $this->post(route('equipment.assign', $unit), ['submission_key' => (string) Str::uuid(), 'recipient_name' => 'Fictional Viewer'])->assertForbidden();
    } finally {
        DB::rollBack();
        expect($snapshot())->toBe($before);
        DB::purge('mysql');
    }
});
