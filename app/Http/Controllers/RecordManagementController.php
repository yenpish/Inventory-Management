<?php

namespace App\Http\Controllers;

use App\RecordManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RecordManagementController extends Controller
{
    public function show(string $kind, int $record, RecordManager $manager): View
    {
        $model = $manager->find($kind, $record);

        return view('inventory.manage-record', ['record' => $model, 'kind' => $kind, 'deleteReason' => $manager->deleteReason($model), 'archiveReason' => $manager->archiveReason($model)]);
    }

    public function update(Request $request, string $kind, int $record, RecordManager $manager): RedirectResponse
    {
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
