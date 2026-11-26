<?php

namespace App\Http\Controllers;

use App\DemoWorkspace;
use App\RecordBatchManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DemoDataController extends Controller
{
    public function index(DemoWorkspace $workspace): View
    {
        $workspace->assertSafe();

        return view('inventory.demo-data', ['items' => DB::table('items')->orderBy('code')->get(['id', 'code', 'name']), 'equipment' => DB::table('equipment')->orderBy('asset_tag')->get(['id', 'asset_tag']), 'plan' => null]);
    }

    public function preview(Request $request, DemoWorkspace $workspace, RecordBatchManager $operations): View
    {
        $workspace->assertSafe();
        $data = $request->validate(['action' => ['required', Rule::in(['clear', 'restore', 'reset-items', 'reset-equipment'])], 'ids' => [Rule::requiredIf(in_array($request->input('action'), ['reset-items', 'reset-equipment'], true)), 'array', 'min:1', 'max:100'], 'ids.*' => ['integer', 'min:1', 'distinct']]);
        $plan = $workspace->plan($data['action'], $data['ids'] ?? []);

        return view('inventory.demo-data', ['plan' => $plan, 'token' => $operations->seal($request->user(), $plan)]);
    }

    public function store(Request $request, DemoWorkspace $workspace, RecordBatchManager $operations): RedirectResponse
    {
        $workspace->assertSafe();
        $data = $request->validate(['token' => ['required', 'string'], 'confirmation' => ['required', Rule::in(['DEMO'])]]);
        $scope = $operations->open($request->user(), $data['token']);
        abort_unless(($scope['purpose'] ?? null) === 'demo', 422);
        $result = $workspace->perform($request->user(), $scope, $operations);

        return to_route('demo-data.index')->with('status', $result['replayed'] ? 'Already completed. Nothing changed.' : ($scope['action'] === 'restore' ? 'Sample demo restored.' : 'Demo cleanup completed. Accounts and schema preserved.'));
    }
}
