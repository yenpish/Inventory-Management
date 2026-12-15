<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConfirmStockIssueBatchRequest;
use App\Http\Requests\StockIssueBatchRequest;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\RecordBatchManager;
use App\StockIssueBatchManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;

class StockIssueBatchController extends Controller
{
    public function create(Request $request): View
    {
        $draft = $request->session()->getOldInput();
        if ($draft === []) {
            $draft = ['location_id' => filter_var($request->query('location'), FILTER_VALIDATE_INT) ?: null];
        }

        return view('inventory.issue-batch-form', $this->options($draft));
    }

    public function preview(StockIssueBatchRequest $request, StockIssueBatchManager $issues): View|RedirectResponse
    {
        $review = $issues->preview($request->user(), $request->validated());
        if ($review['completedBatch'] !== null) {
            return to_route('issue-batches.show', $review['completedBatch'])->with('status', 'Already issued. No stock changed.');
        }

        return view('inventory.issue-batch-review', $review);
    }

    public function edit(ConfirmStockIssueBatchRequest $request, RecordBatchManager $operations, StockIssueBatchManager $issues): View
    {
        $scope = $operations->open($request->user(), $request->validated('token'));
        $issues->assertPurpose($scope);

        return view('inventory.issue-batch-form', $this->options($scope['data']));
    }

    public function store(ConfirmStockIssueBatchRequest $request, RecordBatchManager $operations, StockIssueBatchManager $issues): Response|RedirectResponse
    {
        try {
            $scope = $operations->open($request->user(), $request->validated('token'));
        } catch (ValidationException $exception) {
            return to_route('issue-batches.create')->withErrors($exception->errors());
        }
        $issues->assertPurpose($scope);
        try {
            $result = $issues->confirm($request->user(), $scope);
        } catch (ValidationException $exception) {
            return response()->view('inventory.issue-batch-form', [
                ...$this->options($scope['data']),
                'errors' => (new ViewErrorBag)->put('default', new MessageBag($exception->errors())),
                'failed' => true,
            ], 422);
        }

        return to_route('issue-batches.show', $scope['batch'])->with('status', $result['replayed'] ? 'Already issued. No stock changed.' : $result['count'].' '.($result['count'] === 1 ? 'item' : 'items').' issued.');
    }

    public function show(string $batch, StockIssueBatchManager $issues): View
    {
        return view('inventory.issue-batch-summary', ['batch' => $batch, 'movements' => $issues->movements($batch)]);
    }

    private function options(array $draft): array
    {
        $locationId = filter_var($draft['location_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $location = Location::where('is_active', true)->find($locationId);
        $balances = $location === null ? collect() : StockBalance::with('item')->where('location_id', $location->id)->where('quantity', '>', '0')->whereHas('item', fn ($query) => $query->whereNull('items.deleted_at')->where('tracking_type', 'stock')->where('is_active', true))->get()->sortBy(fn (StockBalance $balance): string => $balance->item->name)->values();
        $rows = is_array($draft['rows'] ?? null) ? array_values($draft['rows']) : [];
        $rows = array_map(fn (mixed $row): array => is_array($row) ? ['item_id' => is_scalar($row['item_id'] ?? null) ? (string) $row['item_id'] : '', 'quantity' => is_scalar($row['quantity'] ?? null) ? (string) $row['quantity'] : ''] : ['item_id' => '', 'quantity' => ''], $rows);

        return [
            'draft' => [...$draft, 'location_id' => $locationId, 'rows' => $rows, 'reference' => is_scalar($draft['reference'] ?? null) ? (string) $draft['reference'] : '', 'reason' => is_scalar($draft['reason'] ?? null) ? (string) $draft['reason'] : ''],
            'submissionKey' => is_string($draft['submission_key'] ?? null) ? $draft['submission_key'] : (string) Str::uuid(),
            'locations' => Location::where('is_active', true)->orderBy('name')->get(),
            'location' => $location,
            'balances' => $balances,
            'selectedItems' => Item::withTrashed()->whereIn('id', array_filter(array_column($rows, 'item_id'), fn ($id) => ctype_digit((string) $id)))->get()->keyBy('id'),
            'failed' => false,
        ];
    }
}
