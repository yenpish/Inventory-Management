<?php

namespace App;

use App\Models\StockBalance;
use App\Models\StockMovement;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\Common\Entity\Sheet;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryReport
{
    private const array QuantityColumns = ['Recorded quantity', 'Minimum quantity', 'Quantity to minimum', 'Quantity change', 'Quantity before', 'Quantity after'];

    /**
     * @param  array<string, int>  $columns  Column headings and widths in characters.
     * @param  Closure(StockBalance|StockMovement): list<string|int|DateTimeInterface|null>  $row
     */
    public function download(string $name, array $columns, Builder $query, Closure $row, string $format): StreamedResponse
    {
        return response()->streamDownload(function () use ($name, $columns, $query, $row, $format): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                throw new RuntimeException('Unable to open report output.');
            }
            $rows = $query->lazy(500)->map($row);
            try {
                if ($format === 'xlsx') {
                    $this->writeExcel($output, $name, $columns, $rows);
                } else {
                    $headings = array_keys($columns);
                    fwrite($output, "\xEF\xBB\xBF");
                    fputcsv($output, $headings, ',', '"', '', "\r\n");
                    foreach ($rows as $values) {
                        $fields = [];
                        foreach ($values as $index => $value) {
                            $fields[] = $value instanceof DateTimeInterface ? $value->format('Y-m-d H:i:s') : (in_array($headings[$index], self::QuantityColumns, true) ? $value : $this->spreadsheetText($value === null ? null : (string) $value));
                        }
                        fputcsv($output, $fields, ',', '"', '', "\r\n");
                    }
                }
            } finally {
                fclose($output);
            }
        }, $name.'-'.now('Asia/Kuala_Lumpur')->format('Ymd-His').'.'.$format, [
            'Content-Type' => $format === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * @param  resource  $output
     * @param  array<string, int>  $columns
     * @param  iterable<list<string|int|DateTimeInterface|null>>  $rows
     */
    private function writeExcel($output, string $name, array $columns, iterable $rows): void
    {
        $textStyle = new Style(fontName: 'Calibri', fontSize: 10, cellAlignment: CellAlignment::LEFT, cellVerticalAlignment: CellVerticalAlignment::CENTER, shouldWrapText: true, format: '@');
        $quantityStyle = $textStyle->withCellAlignment(CellAlignment::RIGHT)->withShouldWrapText(false);
        $dateStyle = $textStyle->withShouldWrapText(false)->withFormat('dd mmm yyyy, hh:mm:ss');
        $writer = new Writer(new Options(FALLBACK_STYLE: $textStyle, SHOULD_CREATE_NEW_SHEETS_AUTOMATICALLY: false));
        $writer->openToStream($output);
        try {
            $part = 1;
            $sheet = $this->prepareSheet($writer, $name, $columns, $part);
            foreach ($rows as $values) {
                if ($sheet->getWrittenRowCount() === 1048576) {
                    $sheet->setAutoFilter(new AutoFilter(0, 1, count($columns) - 1, $sheet->getWrittenRowCount()));
                    $writer->addNewSheetAndMakeItCurrent();
                    $sheet = $this->prepareSheet($writer, $name, $columns, ++$part);
                }
                $cells = [];
                $height = 15;
                foreach (array_keys($columns) as $index => $heading) {
                    $value = $values[$index];
                    if ($value instanceof DateTimeInterface) {
                        $cells[] = new DateTimeCell($value, $dateStyle);
                    } elseif ($value === null) {
                        $cells[] = new EmptyCell(null);
                    } else {
                        $quantity = in_array($heading, self::QuantityColumns, true);
                        $cells[] = new StringCell((string) $value, $quantity ? $quantityStyle : $textStyle);
                        if (! $quantity) {
                            $height = max($height, min(45, 15 * max(substr_count((string) $value, "\n") + 1, (int) ceil(mb_strlen((string) $value) / $columns[$heading]))));
                        }
                    }
                }
                $writer->addRow(new Row($cells, height: $height));
            }
            $sheet->setAutoFilter(new AutoFilter(0, 1, count($columns) - 1, $sheet->getWrittenRowCount()));
        } finally {
            $writer->close();
        }
    }

    /** @param array<string, int> $columns */
    private function prepareSheet(Writer $writer, string $name, array $columns, int $part): Sheet
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName(($name === 'current-stock' ? 'Current Stock' : 'Stock History').($part === 1 ? '' : ' '.$part));
        $sheet->setSheetView(new SheetView(freezeRow: 2));
        $style = new Style(fontBold: true, fontName: 'Calibri', fontSize: 10, fontColor: 'FFFFFF', backgroundColor: '1E293B', cellVerticalAlignment: CellVerticalAlignment::CENTER, shouldWrapText: true);
        $cells = [];
        foreach (array_keys($columns) as $index => $heading) {
            $sheet->setColumnWidth($columns[$heading], $index + 1);
            $cells[] = new StringCell($heading, $style->withCellAlignment(in_array($heading, self::QuantityColumns, true) ? CellAlignment::RIGHT : CellAlignment::LEFT));
        }
        $writer->addRow(new Row($cells, height: 32));

        return $sheet;
    }

    private function spreadsheetText(?string $value): string
    {
        $value ??= '';

        return preg_match('/\A[\p{Z}\p{Cf}\x00-\x20]*[=+\-@\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}\t\r\n]/u', $value) === 1 ? "\t".$value : $value;
    }
}
