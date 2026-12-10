<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\CancelPosTransactionRequest;
use App\Models\PosCancellationRequest;
use App\Models\Transaction;
use App\Services\PosCancellationRequestService;
use App\Services\PosCancellationService;
use App\Services\ShiftService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Throwable;

class CancelTransactionController extends Controller
{
    public function __construct(
        private PosCancellationService $cancellationService,
        private PosCancellationRequestService $requests,
        private ShiftService $shifts,
    ) {}

    public function index(Request $request): View
    {
        $cashier = $request->user();
        $shift = $this->shifts->current($cashier);
        $date = $this->date($request->query('date'));

        $transactions = Transaction::where('transaction_type', Transaction::TYPE_POS)
            ->where('cashier_id', $cashier->id)
            ->whereBetween('created_on', [$date, $date->copy()->endOfDay()])
            ->with(['payment', 'details.product', 'cancelledBy', 'shift', 'cancellationRequest'])
            ->withCount('details')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('cashier.cancel', [
            'transactions' => $transactions,
            'shift' => $shift,
            'date' => $date,
            'requests' => $this->requests->forCashier($cashier),
        ]);
    }

    public function store(CancelPosTransactionRequest $request, Transaction $transaction): RedirectResponse
    {
        $data = $request->validated();

        try {
            $this->cancellationService->cancel(
                $transaction,
                $request->user(),
                $data['reason'],
                $data['refund_method']
            );
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Could not cancel the transaction. Please try again.');
        }

        return redirect()->route('cashier.cancel')
            ->with('success', "Transaction {$transaction->order_number} has been cancelled and stock has been returned.");
    }

    /** For a sale that can no longer be cancelled directly. The owner decides. */
    public function requestCancellation(CancelPosTransactionRequest $request, Transaction $transaction): RedirectResponse
    {
        Gate::authorize('create', [PosCancellationRequest::class, $transaction]);

        $data = $request->validated();

        try {
            $this->requests->submit($transaction, $request->user(), $data['reason'], $data['refund_method']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Cancellation request for {$transaction->order_number} was sent to the owner.");
    }

    private function date(mixed $value): Carbon
    {
        return is_string($value) && Carbon::hasFormat($value, 'Y-m-d')
            ? Carbon::createFromFormat('Y-m-d', $value)->startOfDay()
            : today();
    }
}
