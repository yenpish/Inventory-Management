<?php

namespace App;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RecordBatchManager
{
    public function __construct(private RecordManager $records, private InventoryPurger $purger, private DeletedRecordManager $deleted) {}

    public function preview(string $kind, array $ids, string $action): array
    {
        $rows = [];
        sort($ids, SORT_NUMERIC);
        foreach ($ids as $id) {
            $record = $this->records->find($kind, (int) $id);
            $reason = match ($action) {
                'delete' => null,
                'archive' => $record->trashed() ? 'Already archived. Choose Restore instead.' : $this->records->archiveReason($record),
                'restore' => ! $record->trashed() ? 'Not archived. Choose Archive instead.' : $this->records->restoreReason($record),
            };
            $rows[] = ['id' => $record->id, 'name' => $record->name ?? $record->asset_tag, 'code' => $record->code ?? $record->asset_tag, 'snapshot' => hash('sha256', json_encode($record->getAttributes(), JSON_THROW_ON_ERROR)), 'reason' => $reason];
        }

        return $rows;
    }

    public function review(User $user, string $kind, array $ids, string $action): array
    {
        return DB::transaction(function () use ($user, $kind, $ids, $action): array {
            $ids = array_map('intval', $ids);
            sort($ids, SORT_NUMERIC);
            $rows = $this->preview($kind, $ids, $action);
            $deletion = $action === 'delete' ? $this->deleted->trashPlan($kind, $ids) : null;
            if ($deletion !== null) {
                $summaries = $this->purger->recordSummaries($kind, $ids);
                foreach ($rows as &$row) {
                    $row['summary'] = implode(' · ', $summaries[$row['id']]);
                }
                unset($row);
            }
            $token = $this->seal($user, ['purpose' => 'records', 'kind' => $kind, 'action' => $action, 'rows' => $rows, 'deletion' => $deletion]);

            return compact('kind', 'ids', 'action', 'rows', 'deletion', 'token');
        });
    }

    public function seal(User $user, array $details): string
    {
        return Crypt::encryptString(json_encode([...$details, 'key' => (string) Str::uuid(), 'user' => $user->id, 'database' => DB::connection()->getDatabaseName(), 'target' => $this->target(), 'expires' => now()->addMinutes(30)->timestamp], JSON_THROW_ON_ERROR));
    }

    public function open(User $user, string $token): array
    {
        try {
            $scope = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException $exception) {
            throw ValidationException::withMessages(['operation' => 'Invalid confirmation. Review the selection again.']);
        }
        if (($scope['user'] ?? null) !== $user->id || ($scope['database'] ?? null) !== DB::connection()->getDatabaseName() || ($scope['target'] ?? null) !== $this->target() || ($scope['expires'] ?? 0) < now()->timestamp) {
            throw ValidationException::withMessages(['operation' => 'Confirmation expired or belongs to another account/workspace. Review again.']);
        }

        return $scope;
    }

    private function target(): string
    {
        $connection = DB::connection();

        return hash('sha256', json_encode(['driver' => $connection->getDriverName(), 'database' => $connection->getDatabaseName(), 'host' => $connection->getConfig('host'), 'port' => (string) $connection->getConfig('port'), 'socket' => (string) $connection->getConfig('unix_socket')], JSON_THROW_ON_ERROR));
    }

    public function execute(User $user, array $scope, Closure $operation): array
    {
        abort_unless($user->can('manage-inventory'), 403);

        return DB::transaction(function () use ($user, $scope, $operation): array {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $hash = hash('sha256', json_encode($scope, JSON_THROW_ON_ERROR));
            $previous = DB::table('record_operations')->where('id', $scope['key'])->lockForUpdate()->first();
            if ($previous !== null) {
                if ($previous->payload_hash !== $hash || (int) $previous->user_id !== $user->id) {
                    throw ValidationException::withMessages(['operation' => 'This submission was already used with different details.']);
                }

                return ['count' => (int) $previous->record_count, 'replayed' => true];
            }
            $count = $operation();
            DB::table('record_operations')->insert(['id' => $scope['key'], 'user_id' => $user->id, 'payload_hash' => $hash, 'record_count' => $count, 'created_at' => now(), 'updated_at' => now()]);

            return ['count' => $count, 'replayed' => false];
        }, attempts: 3);
    }

    public function confirm(User $user, array $scope): array
    {
        if ($scope['action'] === 'delete') {
            if (($scope['deletion']['purpose'] ?? null) !== 'recoverable-delete' || $scope['deletion']['kind'] !== $scope['kind'] || $scope['deletion']['ids'] !== array_column($scope['rows'], 'id')) {
                throw ValidationException::withMessages(['operation' => 'Open Delete again.']);
            }
            try {
                return $this->execute($user, $scope, function () use ($scope): int {
                    $this->deleted->trash($scope['deletion']);

                    return count($scope['rows']);
                });
            } catch (QueryException $exception) {
                if ((string) $exception->getCode() !== '23000') {
                    throw $exception;
                }
                throw ValidationException::withMessages(['operation' => 'Related records changed. Open Delete again.']);
            }
        }

        return $this->execute($user, $scope, function () use ($scope): int {
            foreach ($scope['rows'] as $row) {
                $record = $this->records->find($scope['kind'], $row['id'], true);
                if (hash('sha256', json_encode($record->getAttributes(), JSON_THROW_ON_ERROR)) !== $row['snapshot']) {
                    throw ValidationException::withMessages(['operation' => $row['name'].' changed after review. Nothing was changed; review again.']);
                }
            }
            foreach ($scope['rows'] as $row) {
                $this->records->change($scope['kind'], $row['id'], $scope['action']);
            }

            return count($scope['rows']);
        });
    }
}
