<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DashboardSummaryResource;
use App\Models\Transaction;
use App\Services\ReportService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function summary(Request $request, ReportService $reports): DashboardSummaryResource
    {
        $data = $request->validate([
            'days' => ['nullable', 'integer', 'min:1', 'max:90'],
        ]);

        return new DashboardSummaryResource([
            ...$reports->ownerDashboard((int) ($data['days'] ?? 30)),
            'today' => $reports->today(),
            'successfulOrders' => Transaction::successful()->count(),
        ]);
    }
}
