<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function __construct(private InventoryService $inventory) {}

    public function orderSummary(int $recentLimit = 10): array
    {
        $online = fn () => Transaction::where('transaction_type', Transaction::TYPE_ONLINE);

        // Counted in SQL: this page used to load every online order ever made.
        $byPaymentStatus = DB::table('transactions as t')
            ->leftJoin('payments as p', 'p.id', '=', DB::raw('(SELECT MAX(lp.id) FROM payments lp WHERE lp.transaction_id = t.id)'))
            ->where('t.transaction_type', Transaction::TYPE_ONLINE)
            ->selectRaw("COALESCE(p.payment_status, 'unknown') as payment_status, COUNT(*) as orders")
            ->groupByRaw("COALESCE(p.payment_status, 'unknown')")
            ->orderByDesc('orders')
            ->pluck('orders', 'payment_status')
            ->map(fn ($count) => (int) $count);

        return [
            'total' => $byPaymentStatus->sum(),
            'byPaymentStatus' => $byPaymentStatus,
            'recentOrders' => $online()
                ->with('payment', 'user:id,name')
                ->latest('id')
                ->take($recentLimit)
                ->get(),
        ];
    }

    public function inventorySummary(): array
    {
        return [
            'totalProducts' => Product::count(),
            'outOfStock' => Product::outOfStock()->count(),
            'lowStock' => $this->inventory->lowStock(),
        ];
    }
}
