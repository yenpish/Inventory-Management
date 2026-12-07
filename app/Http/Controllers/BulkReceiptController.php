<?php

namespace App\Http\Controllers;

use App\BulkReceiptManager;
use App\Http\Requests\ConfirmBulkReceiptRequest;
use App\Http\Requests\UploadBulkReceiptRequest;
use App\RecordBatchManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BulkReceiptController extends Controller
{
    public function create(): View
    {
        return view('inventory.bulk-receipt-upload', ['submissionKey' => (string) Str::uuid()]);
    }

    public function sample(): Response
    {
        return response(file_get_contents(resource_path('samples/stock-receipts.csv')), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="stock-receipts-sample.csv"']);
    }

    public function preview(UploadBulkReceiptRequest $request, BulkReceiptManager $receipts): View|RedirectResponse
    {
        $review = $receipts->preview($request->file('csv')->getContent(), $request->user(), $request->validated('submission_key'));
        if ($review['completedBatch'] !== null) {
            return to_route('bulk-receipts.show', $review['completedBatch'])->with('status', 'Already received. No stock changed.');
        }

        return view('inventory.bulk-receipt-review', ['review' => $review, 'failed' => false]);
    }

    public function recover(Request $request): RedirectResponse
    {
        return to_route('bulk-receipts.create')->withErrors($request->session()->get('errors')?->getBag('default') ?? [])->with('status', 'Upload the CSV to review it again.');
    }

    public function store(ConfirmBulkReceiptRequest $request, BulkReceiptManager $receipts, RecordBatchManager $operations): Response|RedirectResponse
    {
        try {
            $scope = $operations->open($request->user(), $request->validated('token'));
        } catch (ValidationException $exception) {
            return to_route('bulk-receipts.create')->withErrors($exception->errors());
        }
        try {
            $result = $receipts->confirm($request->user(), $scope);
        } catch (ValidationException $exception) {
            return response()->view('inventory.bulk-receipt-review', ['review' => $receipts->rejected($scope, $exception->errors()), 'failed' => true], 422);
        }

        return to_route('bulk-receipts.show', $scope['batch'])->with('status', $result['replayed'] ? 'Already received. No stock changed.' : $result['count'].' receipts recorded.');
    }

    public function show(string $batch, BulkReceiptManager $receipts): View
    {
        return view('inventory.bulk-receipt-summary', ['batch' => $batch, 'receipts' => $receipts->receipts($batch)]);
    }
}
