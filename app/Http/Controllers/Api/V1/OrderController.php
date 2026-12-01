<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\PaginatesWithCap;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Transaction;
use App\Services\TransactionHistoryService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    use PaginatesWithCap;

    public function __construct(private TransactionHistoryService $history) {}

    /** Staff (admin_order, owner): every online order. */
    public function index(Request $request): AnonymousResourceCollection
    {
        return OrderResource::collection($this->paginate($request));
    }

    public function show(string $order): OrderResource
    {
        $transaction = $this->find($order);

        abort_if($transaction === null, 404);

        return new OrderResource($transaction->load('details.product:id,product_name', 'payment', 'user:id,name'));
    }

    /** Member: own orders only (the user id comes from the token, never from the query). */
    public function mine(Request $request): AnonymousResourceCollection
    {
        return OrderResource::collection($this->paginate($request, $request->user()->id));
    }

    /** Someone else's order and a missing one both answer 404. */
    public function showMine(Request $request, string $order): OrderResource
    {
        $transaction = $this->find($order);

        abort_if($transaction === null, 404, 'Not Found');
        Gate::authorize('view', $transaction);

        return new OrderResource($transaction->load('details.product:id,product_name', 'payment'));
    }

    private function paginate(Request $request, ?int $userId = null)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys($this->history->statuses()))],
            'per_page' => ['nullable', 'integer', 'min:1'],
        ]);

        return $this->history->paginate([
            'type' => Transaction::TYPE_ONLINE,
            'status' => $filters['status'] ?? null,
            'q' => $filters['search'] ?? null,
            'user_id' => $userId,
        ], $this->perPage($request));
    }

    /** By id or order number (same rule as the website), online orders only. */
    private function find(string $key): ?Transaction
    {
        $transaction = (new Transaction)->resolveRouteBinding($key);

        return $transaction?->transaction_type === Transaction::TYPE_ONLINE ? $transaction : null;
    }
}
