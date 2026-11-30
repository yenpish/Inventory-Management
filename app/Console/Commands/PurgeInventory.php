<?php

namespace App\Console\Commands;

use App\InventoryPurger;
use App\LocalMaintenance;
use App\Models\User;
use App\RecordBatchManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

#[Signature('app:purge-inventory {administrator : Local administrator account ID} {kind? : categories, items, locations or equipment} {ids?* : Selected record IDs} {--clear : Clear all catalogue and operational data, retaining users and schema} {--export : Save affected data in private storage before deleting}')]
#[Description('Interactively purge fictional data in an explicitly enabled local Inventory database')]
class PurgeInventory extends Command
{
    public function handle(LocalMaintenance $maintenance, InventoryPurger $purger, RecordBatchManager $operations): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Run interactively; unattended deletion is refused.');

            return self::FAILURE;
        }
        $identity = $maintenance->assertSafe();
        $actor = User::findOrFail((int) $this->argument('administrator'));
        if (! $actor->can('manage-inventory')) {
            $this->error('An administrator account is required.');

            return self::FAILURE;
        }
        $clear = $this->option('clear');
        $kind = $this->argument('kind');
        $ids = $this->argument('ids');
        if (($clear && ($kind !== null || $ids !== [])) || (! $clear && (! in_array($kind, ['categories', 'items', 'locations', 'equipment'], true) || $ids === [] || count($ids) > 100 || array_filter($ids, fn (string $id): bool => ! ctype_digit($id) || (int) $id < 1) !== []))) {
            $this->error('Choose --clear alone, or one record type and up to 100 positive IDs.');

            return self::FAILURE;
        }
        $plan = $maintenance->withLock(fn (): array => $purger->plan($clear ? null : $kind, array_values(array_unique(array_map('intval', $ids)))));
        $scope = $operations->open($actor, $operations->seal($actor, [...$plan, 'grant' => $identity]));
        $this->warn($identity['database'].' on '.$identity['host'].':'.$identity['port'].' — permanent removal of fictional data.');
        foreach ($plan['records'] as $records) {
            foreach ($records as $record) {
                $this->line('#'.$record['id'].' '.$record['name']);
            }
        }
        $this->table(['Related records', 'Count'], collect($plan['counts'])->filter()->map(fn (int $count, string $table): array => [InventoryPurger::LABELS[$table], $count])->values()->all());
        if ($kind === 'locations') {
            $this->warn('Includes descendant locations, equipment with historical references and all stock histories of affected items across every location.');
        }
        if ($plan['counterparts'] !== []) {
            $this->line('Other equipment kept: '.implode(', ', $plan['counterparts']));
        }
        $expected = ($clear ? 'CLEAR ' : 'PURGE ').$identity['database'];
        if ($this->ask('Type '.$expected) !== $expected || ! $this->confirm('Permanently erase all listed records and history?', false)) {
            $this->info('Cancelled. Nothing deleted.');

            return self::SUCCESS;
        }
        if ($this->option('export')) {
            $data = $maintenance->withLock(fn (): array => $purger->export($scope));
            $path = storage_path('app/private/inventory-cleanup-'.Str::uuid().'.json');
            File::put($path, json_encode($data, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            $this->info('Affected-data snapshot: '.$path);
        }
        $result = $purger->perform($actor, $scope, $operations, $maintenance);
        $this->info($result['count'].' records deleted. Accounts and schema retained.');

        return self::SUCCESS;
    }
}
