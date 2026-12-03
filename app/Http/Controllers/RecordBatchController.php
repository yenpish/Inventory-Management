<?php

namespace App\Http\Controllers;

use App\RecordBatchManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RecordBatchController extends Controller
{
    public function recover(Request $request, RecordBatchManager $manager): RedirectResponse
    {
        $kind = $request->old('kind', 'items');
        if (is_string($request->old('token'))) {
            try {
                $scope = $manager->open($request->user(), $request->old('token'));
                $kind = ($scope['purpose'] ?? null) === 'records' ? $scope['kind'] : 'items';
            } catch (ValidationException $exception) {
                $kind = 'items';
            }
        }
        if (! in_array($kind, ['categories', 'items', 'locations', 'equipment'], true)) {
            $kind = 'items';
        }

        return to_route($kind.'.index')->withErrors($request->session()->get('errors')?->getBag('default') ?? [])
            ->with('status', 'Select records and open the confirmation again.');
    }

    public function preview(Request $request, RecordBatchManager $manager): View|RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(['categories', 'items', 'locations', 'equipment'])], 'action' => ['required', Rule::in(['delete', 'archive', 'restore', 'labels'])], 'origin' => ['nullable', Rule::in(['listing', 'detail'])], 'return_filters' => ['nullable', 'array:q,status,records,item,location,category,tracking_type,page'], 'return_filters.*' => ['nullable', 'string', 'max:100'], 'ids' => ['required', 'array', 'min:1', 'max:100'], 'ids.*' => ['required', 'integer', 'min:1', 'distinct']]);
        if ($data['action'] === 'labels') {
            abort_unless($data['kind'] === 'equipment', 422);

            return to_route('labels.index', ['ids' => $data['ids']]);
        }

        return view('inventory.confirm-records', [...$manager->review($request->user(), $data['kind'], $data['ids'], $data['action']), 'origin' => $data['origin'] ?? null, 'returnFilters' => $data['return_filters'] ?? []]);
    }

    public function store(Request $request, RecordBatchManager $manager): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'string']], ['token.required' => 'Open the confirmation again.', 'token.string' => 'Invalid confirmation.']);
        $scope = $manager->open($request->user(), $data['token']);
        abort_unless(($scope['purpose'] ?? null) === 'records', 422);
        $result = $manager->confirm($request->user(), $scope);
        $route = $scope['kind'] === 'equipment' ? 'equipment.index' : $scope['kind'].'.index';

        return to_route($route)->with('status', $result['replayed'] ? 'Already completed. Nothing changed.' : $result['count'].' '.($result['count'] === 1 ? 'record ' : 'records ').match ($scope['action']) {
            'delete' => 'moved to Deleted Items.', 'archive' => 'archived.', 'restore' => 'restored.'
        });
    }
}
