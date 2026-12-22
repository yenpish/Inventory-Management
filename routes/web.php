<?php

use App\Http\Controllers\AssetLabelController;
use App\Http\Controllers\BulkReceiptController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\DeletedRecordController;
use App\Http\Controllers\EquipmentActionController;
use App\Http\Controllers\EquipmentAssignmentController;
use App\Http\Controllers\EquipmentController;
use App\Http\Controllers\EquipmentReplacementController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\OperationalDetailController;
use App\Http\Controllers\QuickFindController;
use App\Http\Controllers\RecordBatchController;
use App\Http\Controllers\RecordManagementController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\StockCountController;
use App\Http\Controllers\StockIssueBatchController;
use App\Http\Controllers\StockMinimumController;
use App\Http\Controllers\StocktakeController;
use App\Http\Controllers\StockTransferController;
use Illuminate\Support\Facades\Route;

Route::middleware(['guest', 'cache.headers:no_store;private'])->group(function (): void {
    Route::get('/', [SessionController::class, 'create'])->name('home');
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:30,1')->name('login.store');
});

Route::middleware(['auth', 'cache.headers:no_store;private'])->group(function (): void {
    Route::get('/find', [QuickFindController::class, 'index'])->name('find.index');
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
    Route::get('/equipment-labels', [AssetLabelController::class, 'index'])->name('labels.index');
    Route::get('/equipment/{equipment}/label', [AssetLabelController::class, 'show'])->whereNumber('equipment')->withTrashed()->name('labels.show');
    Route::get('/replacements', [EquipmentReplacementController::class, 'index'])->name('replacements.index');
    Route::get('/replacements/{replacement}', [EquipmentReplacementController::class, 'show'])->whereNumber('replacement')->name('replacements.show');
    Route::get('/stocktakes', [StocktakeController::class, 'index'])->name('stocktakes.index');
    Route::get('/stocktakes/{stocktake}', [StocktakeController::class, 'show'])->whereNumber('stocktake')->name('stocktakes.show');
    Route::get('/dashboard', [InventoryController::class, 'dashboard'])->name('dashboard');
    Route::get('/items', [InventoryController::class, 'items'])->name('items.index');
    Route::get('/categories', [InventoryController::class, 'categories'])->name('categories.index');
    Route::get('/locations/{location}/inventory', [OperationalDetailController::class, 'snapshot'])->whereNumber('location')->withTrashed()->name('locations.snapshot');
    Route::get('/locations', [InventoryController::class, 'locations'])->name('locations.index');
    Route::get('/stock-balances', [InventoryController::class, 'balances'])->name('balances.index');
    Route::get('/stock-balances/export', [InventoryController::class, 'exportBalances'])->name('balances.export');
    Route::get('/movements', [InventoryController::class, 'movements'])->name('movements.index');
    Route::get('/movements/export', [InventoryController::class, 'exportMovements'])->name('movements.export');
    Route::get('/equipment', [EquipmentController::class, 'index'])->name('equipment.index');
    Route::get('/stock-counts', [StockCountController::class, 'index'])->name('counts.index');
});

Route::middleware(['auth', 'cache.headers:no_store;private', 'can:manage-inventory'])->group(function (): void {
    Route::get('/stock-receipts/create', [BulkReceiptController::class, 'create'])->name('bulk-receipts.create');
    Route::get('/stock-issues/create', [StockIssueBatchController::class, 'create'])->name('issue-batches.create');
    Route::get('/stock-issues/preview', [StockIssueBatchController::class, 'create']);
    Route::get('/stock-issues/edit', [StockIssueBatchController::class, 'create']);
    Route::post('/stock-issues/preview', [StockIssueBatchController::class, 'preview'])->name('issue-batches.preview');
    Route::post('/stock-issues/edit', [StockIssueBatchController::class, 'edit'])->name('issue-batches.edit');
    Route::post('/stock-issues', [StockIssueBatchController::class, 'store'])->name('issue-batches.store');
    Route::get('/stock-issues/{batch}', [StockIssueBatchController::class, 'show'])->whereUuid('batch')->name('issue-batches.show');
    Route::get('/stock-receipts/sample', [BulkReceiptController::class, 'sample'])->name('bulk-receipts.sample');
    Route::get('/stock-receipts/preview', [BulkReceiptController::class, 'recover'])->name('bulk-receipts.recover');
    Route::post('/stock-receipts/preview', [BulkReceiptController::class, 'preview'])->name('bulk-receipts.preview');
    Route::post('/stock-receipts', [BulkReceiptController::class, 'store'])->name('bulk-receipts.store');
    Route::get('/stock-receipts/{batch}', [BulkReceiptController::class, 'show'])->whereUuid('batch')->name('bulk-receipts.show');
    Route::get('/stock-minimums/edit', [StockMinimumController::class, 'edit'])->name('minimums.edit');
    Route::put('/stock-minimums', [StockMinimumController::class, 'update'])->name('minimums.update');
    Route::get('/equipment/{equipment}/replace', [EquipmentReplacementController::class, 'create'])->name('replacements.create');
    Route::post('/equipment/{equipment}/replace/preview', [EquipmentReplacementController::class, 'preview'])->name('replacements.preview');
    Route::post('/replacements', [EquipmentReplacementController::class, 'store'])->name('replacements.store');
    Route::get('/stocktakes/create', [StocktakeController::class, 'create'])->name('stocktakes.create');
    Route::get('/stocktakes/edit', [StocktakeController::class, 'recover']);
    Route::get('/stocktakes/preview', [StocktakeController::class, 'recover']);
    Route::post('/stocktakes/edit', [StocktakeController::class, 'edit'])->name('stocktakes.edit');
    Route::post('/stocktakes/preview', [StocktakeController::class, 'preview'])->name('stocktakes.preview');
    Route::post('/stocktakes', [StocktakeController::class, 'store'])->name('stocktakes.store');
    Route::get('/record-batches/preview', [RecordBatchController::class, 'recover'])->name('record-batches.recover');
    Route::get('/deleted-items', [DeletedRecordController::class, 'index'])->name('deleted-records.index');
    Route::get('/deleted-items/confirmation', [DeletedRecordController::class, 'index'])->name('deleted-records.recover');
    Route::post('/deleted-items/confirmation', [DeletedRecordController::class, 'preview'])->name('deleted-records.preview');
    Route::post('/deleted-items', [DeletedRecordController::class, 'store'])->name('deleted-records.store');
    Route::post('/record-batches/preview', [RecordBatchController::class, 'preview'])->name('record-batches.preview');
    Route::post('/record-batches', [RecordBatchController::class, 'store'])->name('record-batches.store');
    Route::get('/records/{kind}/{record}', [RecordManagementController::class, 'show'])->where('kind', 'categories|items|locations|equipment')->whereNumber('record')->name('records.show');
    Route::post('/records/{kind}/{record}', [RecordManagementController::class, 'update'])->where('kind', 'categories|items|locations|equipment')->whereNumber('record')->name('records.update');
    Route::get('/equipment/create', [EquipmentController::class, 'create'])->name('equipment.create');
    Route::post('/equipment', [EquipmentController::class, 'store'])->name('equipment.store');
    Route::get('/equipment/{equipment}/edit', [EquipmentController::class, 'edit'])->name('equipment.edit');
    Route::put('/equipment/{equipment}', [EquipmentController::class, 'update'])->name('equipment.update');
    Route::get('/stock-counts/create', [StockCountController::class, 'create'])->name('counts.create');
    Route::get('/stock-counts/edit', [StockCountController::class, 'create']);
    Route::get('/stock-counts/preview', [StockCountController::class, 'create']);
    Route::post('/stock-counts/edit', [StockCountController::class, 'edit'])->name('counts.edit');
    Route::post('/stock-counts/preview', [StockCountController::class, 'preview'])->name('counts.preview');
    Route::post('/stock-counts', [StockCountController::class, 'store'])->name('counts.store');
    Route::get('/stock-transfers/create', [StockTransferController::class, 'create'])->name('transfers.create');
    Route::post('/stock-transfers', [StockTransferController::class, 'store'])->name('transfers.store');
    Route::post('/equipment/{equipment}/assignments', [EquipmentAssignmentController::class, 'store'])->name('equipment.assign');
    Route::get('/equipment/{equipment}/assignments/{assignment}/return', [EquipmentAssignmentController::class, 'create'])->name('equipment.return.confirm');
    Route::post('/equipment/{equipment}/assignments/{assignment}/return', [EquipmentAssignmentController::class, 'update'])->name('equipment.return');
    Route::get('/equipment/{equipment}/actions/{action}', [EquipmentActionController::class, 'create'])->where('action', 'transfer|repair|complete-repair|retire|dispose|return-repair')->name('equipment.actions.create');
    Route::post('/equipment/{equipment}/actions/{action}', [EquipmentActionController::class, 'store'])->where('action', 'transfer|repair|complete-repair|retire|dispose|return-repair')->name('equipment.actions.store');
    Route::prefix('{kind}')->where(['kind' => 'categories|locations|items'])->group(function (): void {
        Route::get('/create', [CatalogController::class, 'create'])->name('catalog.create');
        Route::post('/', [CatalogController::class, 'store'])->name('catalog.store');
        Route::get('/{record}/edit', [CatalogController::class, 'edit'])->whereNumber('record')->name('catalog.edit');
        Route::put('/{record}', [CatalogController::class, 'update'])->whereNumber('record')->name('catalog.update');
    });
    Route::get('/stock/{operation}', [StockController::class, 'create'])->where('operation', 'receive|issue|adjust')->name('stock.create');
    Route::post('/stock/{operation}', [StockController::class, 'store'])->where('operation', 'receive|issue|adjust')->name('stock.store');
});

Route::get('/equipment/{equipment}', [EquipmentAssignmentController::class, 'show'])
    ->whereNumber('equipment')->withTrashed()->middleware(['auth', 'cache.headers:no_store;private'])->name('equipment.show');
Route::get('/items/{item}', [OperationalDetailController::class, 'item'])->whereNumber('item')->withTrashed()->middleware(['auth', 'cache.headers:no_store;private'])->name('items.show');
Route::get('/locations/{location}', [OperationalDetailController::class, 'location'])->whereNumber('location')->withTrashed()->middleware(['auth', 'cache.headers:no_store;private'])->name('locations.show');
