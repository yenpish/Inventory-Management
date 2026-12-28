<?php

namespace Database\Seeders;

use App\Models\Equipment;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Location;
use App\Models\User;
use App\RecordBatchManager;
use App\StockIssueBatchManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class RailwayDemoSeeder extends DemoInventorySeeder
{
    public function run(): void
    {
        $this->assertRailwayTarget();
        DB::transaction(function (): void {
            $actor = User::where('email', (string) getenv('INVENTORY_DEMO_ADMIN_EMAIL'))->where('is_admin', true)->lockForUpdate()->first();
            if ($actor === null) {
                throw new RuntimeException('Supply an existing administrator email. Accounts will not be created or changed.');
            }
            foreach ([ItemCategory::class, Item::class, Location::class, Equipment::class] as $model) {
                $field = $model === Equipment::class ? 'asset_tag' : 'code';
                if ($model::withTrashed()->where($field, 'like', 'DEMO-%')->exists()) {
                    throw new RuntimeException('Demo codes already exist. Nothing added. Do not delete existing records to retry.');
                }
            }
            $this->seedInventory($actor, false);
            $manager = app(StockIssueBatchManager::class);
            $preview = $manager->preview($actor, [
                'submission_key' => (string) Str::uuid(),
                'location_id' => Location::where('code', 'DEMO-STORE')->sole()->id,
                'reference' => 'DEMO-DEPARTMENT-001',
                'reason' => 'Fictional department supplies',
                'rows' => [
                    ['item_id' => Item::where('code', 'DEMO-PAPER')->sole()->id, 'quantity' => '1'],
                    ['item_id' => Item::where('code', 'DEMO-TONER')->sole()->id, 'quantity' => '1'],
                ],
            ]);
            $manager->confirm($actor, app(RecordBatchManager::class)->open($actor, $preview['token']));
        });
    }

    protected function assertRailwayTarget(): void
    {
        if (! app()->environment('production') || ! getenv('RAILWAY_ENVIRONMENT_ID') || ! getenv('RAILWAY_SERVICE_ID')) {
            throw new RuntimeException('Run only inside the deployed production Railway application container.');
        }
        $connection = DB::connection();
        $host = $connection->getConfig('host');
        $database = (string) getenv('INVENTORY_DEMO_DATABASE');
        if ($connection->getDriverName() !== 'mysql' || ! is_string($host) || ! str_ends_with($host, '.railway.internal')
            || $host !== getenv('INVENTORY_DEMO_HOST') || $database === ''
            || in_array(strtolower($database), ['helpdesk', 'attendance', 'inventory_demo'], true)
            || $connection->selectOne('SELECT DATABASE() AS name')->name !== $database) {
            throw new RuntimeException('Railway private host and actual database must match the explicitly approved target.');
        }
    }
}
