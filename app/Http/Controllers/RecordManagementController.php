<?php

namespace App\Http\Controllers;

use App\RecordBatchManager;
use App\RecordManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RecordManagementController extends Controller
{
    public function show(Request $request, string $kind, int $record, RecordBatchManager $manager): View
    {
        return view('inventory.confirm-records', $manager->review($request->user(), $kind, [$record], 'delete'));
    }

    public function update(Request $request, string $kind, int $record, RecordManager $manager, RecordBatchManager $batches): RedirectResponse
    {
        if ($request->input('action') === 'delete') {
            $data = $request->validate(['token' => ['required', 'string']], ['token.required' => 'Open Delete again.', 'token.string' => 'Invalid confirmation.']);
            $scope = $batches->open($request->user(), $data['token']);
            abort_unless(($scope['purpose'] ?? null) === 'records' && $scope['action'] === 'delete' && $scope['kind'] === $kind && array_column($scope['rows'], 'id') === [$record], 422);
            $batches->confirm($request->user(), $scope);

            return to_route($kind.'.index')->with('status', 'Record deleted.');
        }
        $data = $request->validate(['action' => ['required', Rule::in(['archive', 'restore', 'delete'])], 'confirmation' => [Rule::requiredIf($request->input('action') === 'delete'), 'nullable', Rule::in(['DELETE'])]]);
        $manager->change($kind, $record, $data['action']);
        $route = match ($kind) {
            'categories' => 'categories.index', 'items' => 'items.index', 'locations' => 'locations.index', 'equipment' => 'equipment.index'
        };

        return to_route($route)->with('status', match ($data['action']) {
            'archive' => 'Record archived. History preserved.', 'restore' => 'Record restored.', 'delete' => 'Unused record permanently deleted.'
        });
    }
}
