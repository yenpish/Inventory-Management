<?php

namespace App\Http\Controllers;

use App\InventoryPurger;
use App\LocalMaintenance;
use App\RecordBatchManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LocalMaintenanceController extends Controller
{
    public function index(LocalMaintenance $maintenance): View
    {
        $identity = $maintenance->identity();
        $enabled = false;
        if ($maintenance->candidate()) {
            $maintenance->assertSafe();
            $enabled = true;
        }

        return view('inventory.local-maintenance', compact('identity', 'enabled') + ['plan' => null]);
    }

    public function preview(Request $request, LocalMaintenance $maintenance, InventoryPurger $purger, RecordBatchManager $operations): View
    {
        $maintenance->assertSafe();
        $data = $request->validate(['action' => ['required', Rule::in(['purge', 'clear'])], 'kind' => ['exclude_unless:action,purge', 'required_if:action,purge', Rule::in(['categories', 'items', 'locations', 'equipment'])], 'ids' => ['exclude_unless:action,purge', 'required_if:action,purge', 'array', 'min:1', 'max:100'], 'ids.*' => ['required', 'integer', 'min:1', 'distinct']]);

        return $maintenance->withLock(function () use ($request, $data, $maintenance, $purger, $operations): View {
            return DB::transaction(function () use ($request, $data, $maintenance, $purger, $operations): View {
                $identity = $maintenance->assertSafe();
                $plan = $purger->plan($data['action'] === 'clear' ? null : $data['kind'], $data['action'] === 'clear' ? [] : array_map('intval', $data['ids']));
                $token = $operations->seal($request->user(), [...$plan, 'grant' => $identity]);

                return view('inventory.local-maintenance', compact('identity', 'plan', 'token') + ['enabled' => true]);
            });
        });
    }

    public function store(Request $request, LocalMaintenance $maintenance, InventoryPurger $purger, RecordBatchManager $operations): RedirectResponse
    {
        $maintenance->assertSafe();
        $request->validate(['token' => ['required', 'string']]);
        $scope = $operations->open($request->user(), $request->string('token')->toString());
        abort_unless(($scope['purpose'] ?? null) === 'local-maintenance', 422);
        $expected = $scope['kind'] === null ? $scope['database'] : 'PURGE '.$scope['database'];
        $request->validate(['confirmation' => ['required', Rule::in([$expected])], 'history' => ['accepted']], ['confirmation.in' => 'Database confirmation did not match.', 'history.accepted' => 'Confirm permanent removal of the listed history.']);
        $result = $purger->perform($request->user(), $scope, $operations, $maintenance);

        return to_route('local-maintenance.index')->with('status', $result['replayed'] ? 'Already completed. Nothing changed.' : $result['count'].' records permanently deleted from '.$scope['database'].'.');
    }

    public function export(Request $request, LocalMaintenance $maintenance, InventoryPurger $purger, RecordBatchManager $operations): Response
    {
        $maintenance->assertSafe();
        $request->validate(['token' => ['required', 'string']]);
        $scope = $operations->open($request->user(), $request->string('token')->toString());
        abort_unless(($scope['purpose'] ?? null) === 'local-maintenance' && $scope['grant'] === $maintenance->assertSafe(), 403);
        $json = $maintenance->withLock(fn (): string => DB::transaction(fn (): string => json_encode($purger->export($scope), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)));

        return response($json, 200, ['Content-Type' => 'application/json', 'Content-Disposition' => 'attachment; filename="inventory-affected-data.json"', 'Cache-Control' => 'no-store, private']);
    }
}
