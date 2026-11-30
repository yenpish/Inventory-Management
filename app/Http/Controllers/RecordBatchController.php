<?php

namespace App\Http\Controllers;

use App\RecordBatchManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RecordBatchController extends Controller
{
    public function recover(Request $request): RedirectResponse
    {
        return to_route('items.index')->withErrors($request->session()->get('errors')?->getBag('default') ?? [])
            ->with('status', 'Select records and review the operation again.');
    }

    public function preview(Request $request, RecordBatchManager $manager): View|RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(['categories', 'items', 'locations', 'equipment'])], 'action' => ['required', Rule::in(['delete', 'archive', 'restore', 'labels'])], 'ids' => ['required', 'array', 'min:1', 'max:100'], 'ids.*' => ['required', 'integer', 'min:1', 'distinct']]);
        if ($data['action'] === 'labels') {
            abort_unless($data['kind'] === 'equipment', 422);

            return to_route('labels.index', ['ids' => $data['ids']]);
        }
        $rows = $manager->preview($data['kind'], $data['ids'], $data['action']);
        $token = $manager->seal($request->user(), ['purpose' => 'records', 'kind' => $data['kind'], 'action' => $data['action'], 'rows' => $rows]);

        return view('inventory.confirm-records', [...$data, 'rows' => $rows, 'token' => $token]);
    }

    public function store(Request $request, RecordBatchManager $manager): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'string'], 'confirmation' => ['required', Rule::in(['CONFIRM'])]]);
        $scope = $manager->open($request->user(), $data['token']);
        abort_unless(($scope['purpose'] ?? null) === 'records', 422);
        $result = $manager->confirm($request->user(), $scope);
        $route = $scope['kind'] === 'equipment' ? 'equipment.index' : $scope['kind'].'.index';

        return to_route($route)->with('status', $result['replayed'] ? 'Already completed. Nothing changed.' : ucfirst($scope['action']).' completed for '.$result['count'].' selected '.($result['count'] === 1 ? 'record.' : 'records.'));
    }
}
