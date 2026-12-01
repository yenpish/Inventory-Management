<?php

namespace App\Http\Controllers;

use App\DeletedRecordManager;
use App\RecordBatchManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DeletedRecordController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'kind' => ['nullable', Rule::in(array_keys(DeletedRecordManager::TABLES))]]);
        $union = null;
        foreach (DeletedRecordManager::TABLES as $kind => $table) {
            $label = $kind === 'equipment' ? 'asset_tag' : 'name';
            $code = $kind === 'equipment' ? 'asset_tag' : 'code';
            $query = DB::table($table)->select(['id', $label.' as name', $code.' as code', 'removed_at', 'archived_before_removal'])->selectRaw('? AS kind', [$kind])->whereNotNull('removed_at');
            if (! empty($data['kind']) && $data['kind'] !== $kind) {
                $query->whereRaw('1 = 0');
            }
            if (! empty($data['q'])) {
                $query->where(fn ($q) => $q->where($label, 'like', '%'.$data['q'].'%')->orWhere($code, 'like', '%'.$data['q'].'%'));
            }
            $union = $union === null ? $query : $union->unionAll($query);
        }
        $records = DB::query()->fromSub($union, 'removed')->orderByDesc('removed_at')->orderBy('kind')->orderBy('id')->paginate(20)->withQueryString();

        return view('inventory.deleted-records', compact('records'));
    }

    public function preview(Request $request, DeletedRecordManager $manager, RecordBatchManager $operations): View
    {
        $data = $request->validate(['action' => ['required', Rule::in(['recover', 'permanent'])], 'records' => ['required', 'array', 'min:1', 'max:100'], 'records.*' => ['required', 'string', 'distinct', 'regex:/^(categories|items|locations|equipment):[1-9][0-9]*$/']]);

        return view('inventory.confirm-records', $manager->review($request->user(), $data['records'], $data['action'], $operations));
    }

    public function store(Request $request, DeletedRecordManager $manager, RecordBatchManager $operations): RedirectResponse
    {
        $request->validate(['token' => ['required', 'string']]);
        $scope = $operations->open($request->user(), $request->string('token')->toString());
        abort_unless(($scope['purpose'] ?? null) === 'deleted-records' && in_array($scope['action'] ?? null, ['recover', 'permanent'], true), 422);
        if ($scope['action'] === 'permanent' && array_sum($scope['deletion']['counts']) > count($scope['rows'])) {
            $request->validate(['erase_history' => ['accepted']], ['erase_history.accepted' => 'Confirm permanent removal of the related history.']);
        }
        $result = $manager->confirm($request->user(), $scope, $operations);

        return to_route('deleted-records.index')->with('status', $result['replayed'] ? 'Already completed. Nothing changed.' : $result['count'].' '.($result['count'] === 1 ? 'record ' : 'records ').($scope['action'] === 'recover' ? 'restored.' : 'permanently deleted.'));
    }
}
