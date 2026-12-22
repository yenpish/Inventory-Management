<?php

use App\InventoryReport;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\StockManager;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;

beforeEach(function () {
    expect(array_keys(config('database.connections')))->toBe(['sqlite']);
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--database' => 'sqlite', '--no-interaction' => true])->assertSuccessful();
});

/** @return array{rows: list<array<string, mixed>>, sheet: DOMDocument, styles: DOMDocument} */
function inventoryExcelContents(TestResponse $response): array
{
    $response->assertOk()->assertStreamed()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
    $filename = tempnam(sys_get_temp_dir(), 'inventory-report-test-');
    $reader = new Reader;
    try {
        file_put_contents($filename, $response->streamedContent());
        $zip = new ZipArchive;
        expect($zip->open($filename, ZipArchive::CHECKCONS))->toBeTrue();
        $sheet = new DOMDocument;
        $styles = new DOMDocument;
        expect($sheet->loadXML($zip->getFromName('xl/worksheets/sheet1.xml')))->toBeTrue();
        expect($styles->loadXML($zip->getFromName('xl/styles.xml')))->toBeTrue();
        expect($zip->getFromName('[Content_Types].xml'))->toContain('spreadsheetml');
        $zip->close();
        $reader->open($filename);
        $rows = [];
        foreach ($reader->getSheetIterator() as $worksheet) {
            $headings = null;
            foreach ($worksheet->getRowIterator() as $row) {
                $values = $row->toArray();
                if ($headings === null) {
                    $headings = $values;
                } else {
                    $rows[] = array_combine($headings, array_pad($values, count($headings), null));
                }
            }
        }

        return ['rows' => $rows, 'sheet' => $sheet, 'styles' => $styles];
    } finally {
        $reader->close();
        unlink($filename);
    }
}

/** @return list<array<string, mixed>> */
function inventoryReportRows(TestResponse $response, string $format): array
{
    if ($format === 'xlsx') {
        return inventoryExcelContents($response)['rows'];
    }
    $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    $stream = fopen('php://temp', 'w+');
    fwrite($stream, substr($response->streamedContent(), 3));
    rewind($stream);
    $headings = fgetcsv($stream, escape: '');
    $rows = [];
    while (($row = fgetcsv($stream, escape: '')) !== false) {
        $rows[] = array_combine($headings, $row);
    }
    fclose($stream);

    return $rows;
}

test('Excel exports remain protected and both roles can read empty reports', function (string $route, bool $administrator) {
    $this->get(route($route, ['format' => 'xlsx']))->assertRedirectToRoute('login');
    $this->travelTo(CarbonImmutable::parse('2026-12-16 18:03:04', 'UTC'));
    $this->actingAs(User::factory()->create(['is_admin' => $administrator]));
    $name = $route === 'balances.export' ? 'current-stock' : 'stock-history';
    $contents = inventoryExcelContents($this->get(route($route, ['format' => 'xlsx']))->assertDownload($name.'-20261217-020304.xlsx'));
    expect($contents['rows'])->toBe([]);
    expect($contents['sheet']->getElementsByTagName('f')->length)->toBe(0);
    expect($contents['sheet']->getElementsByTagName('pane')->item(0)->getAttribute('topLeftCell'))->toBe('A2');
    expect($contents['sheet']->getElementsByTagName('autoFilter')->item(0)->getAttribute('ref'))->toBe($route === 'balances.export' ? 'A1:K1' : 'A1:X1');
})->with([['balances.export', false], ['balances.export', true], ['movements.export', false], ['movements.export', true]]);

test('Excel retains exact text identifiers quantities notes and Malaysian dates', function () {
    $actor = User::factory()->create(['name' => '=HYPERLINK("https://example.test","fictional")']);
    $item = Item::factory()->create(['tracking_type' => 'stock', 'code' => '000123456789012345678', 'name' => 'Fictional, "用品"', 'unit_of_measure' => 'metre']);
    $location = Location::factory()->create(['code' => '000045']);
    StockBalance::factory()->create(['item_id' => $item->id, 'location_id' => $location->id, 'quantity' => '2.1234', 'minimum_quantity' => '10']);
    StockMovement::factory()->create(['item_id' => $item->id, 'location_id' => $location->id, 'user_id' => $actor->id, 'type' => 'issue', 'quantity_change' => '-2.1234', 'quantity_before' => '10.5000', 'quantity_after' => '8.3766', 'reference' => '0000012345678901234567', 'reason' => "=1+2\nFictional \"notes\", 用品", 'occurred_at' => '2026-12-16 16:03:04']);
    $this->actingAs($actor);
    $stock = inventoryExcelContents($this->get(route('balances.export', ['format' => 'xlsx'])))['rows'][0];
    expect($stock['Item code'])->toBe('000123456789012345678');
    expect($stock['Recorded quantity'])->toBe('2.1234');
    expect($stock['Minimum quantity'])->toBe('10.0000');
    $history = inventoryExcelContents($this->get(route('movements.export', ['format' => 'xlsx'])));
    $row = $history['rows'][0];
    expect($row['Movement ID'])->toBe('#000001');
    expect($row['Date and time (MYT)']->format('Y-m-d H:i:s'))->toBe('2026-12-17 00:03:04');
    expect($row['Reference'])->toBe('0000012345678901234567');
    expect($row['Reason'])->toBe("=1+2\nFictional \"notes\", 用品");
    expect($row['Handled by'])->toBe($actor->name);
    expect($row['Quantity change'])->toBe('-2.1234');
    expect($row['Quantity before'])->toBe('10.5000');
    expect($row['Quantity after'])->toBe('8.3766');
    expect($history['sheet']->getElementsByTagName('f')->length)->toBe(0);
    expect($history['sheet']->getElementsByTagName('hyperlink')->length)->toBe(0);
    expect($history['styles']->saveXML())->toContain('dd mmm yyyy, hh:mm:ss')->toContain('wrapText="1"')->toContain('horizontal="right"');
    expect($history['sheet']->getElementsByTagName('col')->length)->toBeGreaterThan(0);
    expect($history['sheet']->getElementsByTagName('autoFilter')->item(0)->getAttribute('ref'))->toBe('A1:X2');
    expect(StockMovement::sole()->reason)->toBe($row['Reason']);
});

test('Excel headings leave room for filter arrows while quantities stay right aligned', function (string $route, string $headerCell, string $quantityCell) {
    $this->actingAs(User::factory()->create());
    if ($route === 'balances.export') {
        StockBalance::factory()->create();
    } else {
        StockMovement::factory()->create();
    }
    $file = inventoryExcelContents($this->get(route($route, ['format' => 'xlsx'])));
    $sheet = new DOMXPath($file['sheet']);
    $styles = new DOMXPath($file['styles']);
    foreach ([$sheet, $styles] as $xpath) {
        $xpath->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    }
    $headerStyle = (int) $sheet->evaluate('string(//s:c[@r="'.$headerCell.'"]/@s)');
    $quantityStyle = (int) $sheet->evaluate('string(//s:c[@r="'.$quantityCell.'"]/@s)');
    expect($styles->evaluate('string(//s:cellXfs/s:xf['.($headerStyle + 1).']/s:alignment/@horizontal)'))->toBe('left');
    expect($styles->evaluate('string(//s:cellXfs/s:xf['.($quantityStyle + 1).']/s:alignment/@horizontal)'))->toBe('right');
    expect($file['sheet']->getElementsByTagName('autoFilter')->length)->toBe(1);
})->with([['balances.export', 'H1', 'H2'], ['movements.export', 'L1', 'L2']]);

test('both formats separate real operation metadata from reasons without rewriting history', function (string $format) {
    $actor = User::factory()->administrator()->create();
    $item = Item::factory()->create(['tracking_type' => 'stock', 'code' => 'FIC-PAPER']);
    $location = Location::factory()->create(['code' => 'FIC-OFFICE']);
    $destination = Location::factory()->create();
    $this->actingAs($actor);
    $manager = app(StockManager::class);
    $ordinaryReason = 'Fictional notes mention Multiple-item issue '.Str::uuid()."\nKeep all of this.";
    $ordinary = $manager->receive($item, $location, '30.5', $actor, $ordinaryReason, '00001');
    $batch = (string) Str::uuid();
    $notes = "Fictional paper request\nSecond line, \"quoted\"\nThird line";
    $issueReview = $this->post(route('issue-batches.preview'), ['location_id' => $location->id, 'submission_key' => $batch, 'reference' => '00002', 'reason' => $notes, 'rows' => [['item_id' => $item->id, 'quantity' => '2.1234']]])->assertOk();
    $this->post(route('issue-batches.store'), ['token' => $issueReview->viewData('token')])->assertSessionHasNoErrors()->assertRedirect();
    $issue = StockMovement::where('type', 'issue')->sole();
    $receiptBatch = (string) Str::uuid();
    $receiptReview = $this->post(route('bulk-receipts.preview'), ['submission_key' => $receiptBatch, 'csv' => UploadedFile::fake()->createWithContent('fictional.csv', "item_code,location_code,quantity,reference\nFIC-PAPER,FIC-OFFICE,3.25,00003\n")])->assertOk()->viewData('review');
    $this->post(route('bulk-receipts.store'), ['token' => $receiptReview['token']])->assertSessionHasNoErrors()->assertRedirect();
    $bulk = StockMovement::where('reference', '00003')->sole();
    $transfer = $manager->transfer($item, $location, $destination, '1.25', 'Fictional transfer notes', '00004', $actor, (string) Str::uuid());
    $adjustment = $manager->adjust($item, $location, '-1', $actor, 'Fictional correction');
    $current = $item->stockBalances()->where('location_id', $location->id)->sole()->quantity;
    $count = $manager->count($item, $location, '20', $current, null, 'Fictional independent count', $actor, (string) Str::uuid());
    $review = $this->post(route('stocktakes.preview'), ['location_id' => $location->id, 'counts' => [$item->id => '19'], 'reason' => "Fictional stocktake\nCounted shelf one"])->assertOk();
    $this->post(route('stocktakes.store'), ['token' => $review->viewData('token')])->assertSessionHasNoErrors()->assertRedirect();
    $before = DB::table('stock_movements')->orderBy('id')->get()->toJson();
    $rows = collect(inventoryReportRows($this->get(route('movements.export', ['format' => $format, 'item' => $item->id])), $format))->keyBy('Movement ID');
    expect($rows)->toHaveCount(8);
    expect($rows[$issue->displayId()]['Operation'])->toBe('Batch issue');
    expect($rows[$issue->displayId()]['Batch ID'])->toBe($batch);
    expect($rows[$issue->displayId()]['Reference'])->toBe('00002');
    expect($rows[$issue->displayId()]['Reason'])->toBe($notes);
    expect($rows[$bulk->displayId()]['Operation'])->toBe('Bulk receipt');
    expect($rows[$bulk->displayId()]['Batch ID'])->toBe($receiptBatch);
    expect($rows[$bulk->displayId()]['Reason'] ?? '')->toBe('');
    expect($rows[$ordinary->displayId()]['Reason'])->toBe($ordinaryReason);
    expect($rows[$ordinary->displayId()]['Operation'] ?? '')->toBe('');
    expect($rows[$adjustment->displayId()]['Transaction'])->toBe('Adjusted');
    expect($rows[$adjustment->displayId()]['Reason'])->toBe('Fictional correction');
    expect($rows[$count->movement->displayId()]['Operation'])->toBe('Physical count');
    $stocktake = $rows->firstWhere('Operation', 'Stocktake');
    expect($stocktake['Stocktake ID'])->toBe('#1');
    expect($stocktake['Reason'])->toBe("Fictional stocktake\nCounted shelf one");
    $transferRows = $rows->where('Operation', 'Transfer')->values();
    expect($transferRows->pluck('Transaction')->all())->toBe(['Transfer in', 'Transfer out']);
    expect($transferRows->pluck('Transfer ID')->unique()->all())->toBe(['#'.$transfer->id]);
    expect($transferRows->pluck('Reason')->unique()->all())->toBe(['Fictional transfer notes']);
    $page = $this->get(route('movements.index'))->assertOk()->assertSee($issue->displayId())->assertSee('Batch issue')->assertSee('Physical count')->assertSee('Stocktake')->assertSee(route('stocktakes.show', 1));
    $page->assertDontSee('@endif')->assertDontSee('Multiple-item issue '.$batch)->assertDontSee('Bulk CSV receipt '.$receiptBatch);
    expect(DB::table('stock_movements')->orderBy('id')->get()->toJson())->toBe($before);
})->with(['csv', 'xlsx']);

test('Excel exports all filtered rows across chunks and preserves zero versus missing values', function (string $route) {
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $location = Location::factory()->create();
    $other = Location::factory()->create();
    if ($route === 'balances.export') {
        $items = Item::factory()->count(525)->create(['tracking_type' => 'stock', 'name' => 'Fictional match']);
        foreach ($items as $record) {
            StockBalance::factory()->create(['item_id' => $record->id, 'location_id' => $location->id, 'quantity' => '0', 'minimum_quantity' => null]);
        }
        StockBalance::factory()->create(['item_id' => $items->first()->id, 'location_id' => $other->id]);
    } else {
        StockMovement::factory()->count(525)->create(['item_id' => $item->id, 'location_id' => $location->id, 'reference' => 'Fictional match']);
        StockMovement::factory()->create(['item_id' => $item->id, 'location_id' => $other->id, 'reference' => 'Fictional match']);
        $item->delete();
    }
    $this->actingAs(User::factory()->create());
    $rows = inventoryExcelContents($this->get(route($route, ['format' => 'xlsx', 'q' => 'Fictional match', 'location' => $location->id, 'page' => 2])))['rows'];
    expect($rows)->toHaveCount(525);
    expect(array_unique(array_column($rows, $route === 'balances.export' ? 'Item code' : 'Movement ID')))->toHaveCount(525);
    if ($route === 'balances.export') {
        expect($rows[0]['Recorded quantity'])->toBe('0.0000');
        expect($rows[0]['Minimum quantity'] ?? '')->toBe('');
        expect($rows[0]['Last physical count (MYT)'] ?? '')->toBe('');
    } else {
        expect($rows[0]['Item status'])->toBe('Archived');
    }
})->with(['balances.export', 'movements.export']);

test('Excel writes formula-like user text as literal cells', function (string $text) {
    $item = Item::factory()->create(['tracking_type' => 'stock', 'code' => $text, 'name' => $text, 'unit_of_measure' => $text]);
    $location = Location::factory()->create(['code' => $text, 'name' => $text]);
    StockMovement::factory()->create(['item_id' => $item->id, 'location_id' => $location->id, 'reference' => $text, 'reason' => $text]);
    StockBalance::factory()->create(['item_id' => $item->id, 'location_id' => $location->id]);
    $this->actingAs(User::factory()->create(['name' => $text]));
    foreach (['balances.export', 'movements.export'] as $route) {
        $file = inventoryExcelContents($this->get(route($route, ['format' => 'xlsx'])));
        $xmlText = str_replace(["\r\n", "\r"], "\n", $text);
        expect($file['rows'][0]['Item code'])->toBe($xmlText);
        expect($file['rows'][0]['Item name'])->toBe($xmlText);
        expect($file['rows'][0]['Location name'])->toBe($xmlText);
        expect($file['sheet']->getElementsByTagName('f')->length)->toBe(0);
        expect($file['sheet']->getElementsByTagName('hyperlink')->length)->toBe(0);
    }
})->with(['=1+2', '+1+2', '-1+2', '@SUM(1,2)', "\t=1", "\r=1", "\n=1", '  =1', '＝1+2', '＋1+2', '－1+2', '＠SUM(1,2)']);

test('the report writer preserves the full decimal range as text without floating point conversion', function (string $format) {
    StockBalance::factory()->create();
    $report = app(InventoryReport::class)->download('current-stock', ['Recorded quantity' => 24, 'Minimum quantity' => 24, 'Quantity change' => 24], StockBalance::query(), fn (): array => ['99999999999999.9999', '0.0000', '-99999999999999.9999'], $format);
    $contents = inventoryReportRows(TestResponse::fromBaseResponse($report), $format);
    expect($contents[0]['Recorded quantity'])->toBe('99999999999999.9999');
    expect($contents[0]['Minimum quantity'])->toBe('0.0000');
    expect($contents[0]['Quantity change'])->toBe('-99999999999999.9999');
})->with(['csv', 'xlsx']);

test('invalid export formats cannot select arbitrary file types', function (mixed $format) {
    $this->actingAs(User::factory()->create());
    foreach (['balances.export', 'movements.export'] as $route) {
        $this->getJson(route($route, ['format' => $format]))->assertUnprocessable()->assertJsonValidationErrors('format');
    }
})->with(['unknown' => ['html'], 'wrong case' => ['XLSX'], 'array' => [['xlsx']]]);

test('zero references and reasons remain visible in history and both report formats', function () {
    StockMovement::factory()->create(['reference' => '0', 'reason' => '0']);
    $this->actingAs(User::factory()->create());
    $response = $this->get(route('movements.index'))->assertOk();
    $document = new DOMDocument;
    @$document->loadHTML($response->getContent());
    $xpath = new DOMXPath($document);
    $reference = $xpath->query('//td[@data-label="Details"]//p[contains(@class,"font-medium")]');
    expect($reference->length)->toBe(1);
    expect($reference->item(0)->textContent)->toBe('0');
    foreach (['csv', 'xlsx'] as $format) {
        $row = inventoryReportRows($this->get(route('movements.export', ['format' => $format])), $format)[0];
        expect($row['Reference'])->toBe('0');
        expect($row['Reason'])->toBe('0');
    }
});
