<?php

namespace App\Exports;

use App\Services\ReportService;
use Illuminate\Support\Carbon;

class SalesCsvExport
{
    public function __construct(private ReportService $reports) {}

    public function filename(array $f): string
    {
        return 'sales-'.$f['from']->format('Ymd').'-'.$f['to']->format('Ymd').'.csv';
    }

    /**
     * @param  resource  $handle
     * @return int Number of data rows written.
     */
    public function write($handle, array $f): int
    {
        // UTF-8 BOM so Excel shows the text correctly.
        fwrite($handle, "\xEF\xBB\xBF");

        $columns = ReportService::columns('sales');

        fputcsv($handle, array_column($columns, 'label'), ',', '"', '');

        $count = 0;

        foreach ($this->reports->query('sales', $f)->cursor() as $row) {
            fputcsv($handle, self::cells($columns, $row), ',', '"', '');
            $count++;
        }

        return $count;
    }

    /**
     * One CSV line. Numbers stay numbers (a negative amount must not get an apostrophe),
     * every text goes through the same formula guard as the Excel export.
     *
     * @return array<int, int|string>
     */
    public static function cells(array $columns, object $row): array
    {
        $cells = [];

        foreach ($columns as $column) {
            $value = $row->{$column['key']} ?? null;
            $empty = $value === null || $value === '';

            $cells[] = match ($column['type']) {
                'money', 'int' => (int) $value,
                'date' => $empty ? '' : Carbon::parse($value)->toDateString(),
                default => $empty ? '' : ReportExport::neutralize(ReportService::format($column['type'], $value)),
            };
        }

        return $cells;
    }
}
