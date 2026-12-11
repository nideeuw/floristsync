<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\CloseShiftRequest;
use App\Http\Requests\Pos\OpeningCashRequest;
use App\Http\Requests\Pos\PosTransactionStoreRequest;
use App\Models\Product;
use App\Models\Role;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CategoryService;
use App\Services\ShiftService;
use App\Services\TransactionService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PosController extends Controller
{
    /** Polled by the POS page to refresh stock without reloading. */
    public function products(CategoryService $categories): JsonResponse
    {
        return response()->json([
            'categories' => $categories->options(),
            'data' => Product::available()->join('view_stock', 'view_stock.product_id', '=', 'products.id')->orderBy('products.product_name')
                ->get(['products.id', 'products.category_id', 'products.product_name', 'products.price', 'products.image', 'view_stock.stock']),
        ]);
    }

    /** Small search endpoint for members only (by phone, ID, or name). */
    public function members(Request $request): JsonResponse
    {
        $raw = (string) $request->input('q', '');
        $q = trim($raw);

        $query = User::query()
            ->whereHas('role', fn ($r) => $r->where('role_name', Role::MEMBER))
            ->where('is_active', true);

        if ($q !== '') {
            $escaped = escape_like($q);
            $query->where(function ($sub) use ($q, $escaped) {
                // If prefixed with '#' -> Member ID
                if (str_starts_with($q, '#')) {
                    $cleanId = ltrim($q, '#');
                    if (ctype_digit($cleanId)) {
                        $sub->where('id', (int) $cleanId);

                        return;
                    }
                }

                // If starts with '0' or '+', it's a phone search
                if (str_starts_with($q, '0') || str_starts_with($q, '+')) {
                    $sub->where('phone', 'ilike', "%{$escaped}%");

                    return;
                }

                // Numeric without leading 0: search by ID (and phone if 4+ digits)
                if (ctype_digit($q)) {
                    $sub->where('id', (int) $q);
                    if (strlen($q) >= 4) {
                        $sub->orWhere('phone', 'ilike', "%{$escaped}%");
                    }

                    return;
                }

                // Otherwise, search by name or phone
                $sub->where('phone', 'ilike', "%{$escaped}%")
                    ->orWhere('name', 'ilike', "%{$escaped}%");
            });
        }

        // No search term, no list: the member list cannot be browsed.
        $members = $q === '' ? collect() : $query->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'phone']);

        return response()->json([
            'data' => $members,
        ]);
    }

    public function store(PosTransactionStoreRequest $request, TransactionService $service): JsonResponse
    {
        $data = $request->validated();

        $userId = $data['user_id'] ?? null;

        $notes = $data['notes'] ?? null;
        if ($notes !== null) {
            $notes = trim($notes);
            if ($notes === '') {
                $notes = null;
            }
        }

        $paid = $data['paid_amount'] ?? 0;

        try {
            $transaction = $service->createPosTransaction(
                $data['items'],
                $request->user()->id,
                $data['payment_method'],
                $paid,
                $userId,
                $notes
            );
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => $transaction->status === Transaction::PENDING_PAYMENT
                ? 'Transaction created, awaiting QRIS payment.'
                : 'Transaction successful.',
            'data' => [
                'id' => $transaction->id,
                'status' => $transaction->status,
                'payment_method' => $data['payment_method'],
                'user_id' => $transaction->user_id,
                'member' => $transaction->user ? [
                    'id' => $transaction->user->id,
                    'name' => $transaction->user->name,
                    'phone' => $transaction->user->phone,
                ] : null,
                'notes' => $transaction->notes,
                'total' => $transaction->total,
                'change' => max(0, $paid - $transaction->total),
                'receipt_url' => route('cashier.receipt', $transaction),
            ],
        ], 201);
    }

    public function updateOpeningCash(OpeningCashRequest $request, ShiftService $shifts): JsonResponse
    {
        $data = $request->validated();

        $cashier = $request->user();
        $shift = $shifts->current($cashier);

        if (! $shift) {
            return response()->json(['message' => 'No active shift found.'], 404);
        }

        $shifts->setOpeningCash($shift, (int) $data['opening_cash']);

        return response()->json([
            'message' => 'Opening cash updated.',
            'opening_cash' => $shift->opening_cash,
        ]);
    }

    public function closeShift(CloseShiftRequest $request, ShiftService $shifts): JsonResponse
    {
        $data = $request->validated();

        $cashier = $request->user();
        $shift = $shifts->current($cashier);

        if (! $shift) {
            return response()->json(['message' => 'No active shift found.'], 404);
        }

        $shifts->close($shift, (int) $data['closing_cash_counted']);
        $reconciliation = $shifts->getCashReconciliation($shift);

        return response()->json([
            'message' => 'Shift closed.',
            'data' => [
                'shift_id' => $shift->id,
                'opened_at' => $shift->opened_at,
                'closed_at' => $shift->closed_at,
                'opening_cash' => $shift->opening_cash,
                'closing_cash_counted' => $shift->closing_cash_counted,
                'cash_difference' => $shift->cash_difference,
                'reconciliation' => $reconciliation,
            ],
        ]);
    }
}
