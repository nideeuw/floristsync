<?php

namespace App\Http\Controllers\Admin;

use App\Exports\SalesCsvExport;
use App\Http\Controllers\Controller;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesCsvExportController extends Controller
{
    public function __invoke(Request $request, SalesCsvExport $export): StreamedResponse
    {
        $f = $this->filters($request);

        return response()->streamDownload(function () use ($export, $f) {
            $out = fopen('php://output', 'w');
            $export->write($out, $f);
            fclose($out);
        }, $export->filename($f), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Same date rules as the reports page: last 30 days unless from/to or days is given. */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'days' => ['nullable', 'integer', 'in:7,30,90'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'type' => ['nullable', Rule::in([Transaction::TYPE_POS, Transaction::TYPE_ONLINE])],
        ]);

        if (empty($data['from']) && empty($data['to'])) {
            $days = (int) ($data['days'] ?? 30);
            $from = now()->subDays($days - 1)->startOfDay();
            $to = now()->endOfDay();
        } else {
            $to = ! empty($data['to']) ? Carbon::parse($data['to'])->endOfDay() : now()->endOfDay();
            $from = ! empty($data['from'])
                ? Carbon::parse($data['from'])->startOfDay()
                : $to->copy()->subDays(29)->startOfDay();
        }

        return [
            'tab' => 'sales',
            'from' => $from,
            'to' => $to,
            'type' => $data['type'] ?? null,
        ];
    }
}
