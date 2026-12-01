<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Shapes the array built by ReportService (today + ownerDashboard) for the API.
 */
class DashboardSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->resource;

        return [
            'days' => (int) $data['days'],
            'today' => $data['today'],
            'cancelled' => (int) $data['cancelled'],
            'shifts_with_difference' => (int) $data['shiftsWithDifference'],
            'channels' => $data['channels'],
            'payment_methods' => $data['paymentMethods']->values()->all(),
            'top_products' => $data['topProducts']->map(fn ($row) => [
                'id' => (int) $row->id,
                'product_name' => $row->product_name,
                'total_qty' => (int) $row->total_qty,
                'total_revenue' => (int) $row->total_revenue,
            ])->values()->all(),
            'recent_orders' => OrderResource::collection($data['recentOrders']),
            'successful_orders' => (int) $data['successfulOrders'],
        ];
    }
}
