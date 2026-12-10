<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\CloseShiftRequest;
use App\Http\Requests\Pos\OpeningCashRequest;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Transaction;
use App\Services\SettingService;
use App\Services\ShiftService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public function __construct(private ShiftService $shifts) {}

    public function index(Request $request): View
    {
        $cashier = $request->user();
        // Without an active shift: the one that was just closed, otherwise the last one of today.
        $shift = $this->shifts->current($cashier)
            ?? Shift::where('cashier_id', $cashier->id)->find(session('closed_shift_id'))
            ?? Shift::where('cashier_id', $cashier->id)->whereDate('opened_at', today())->latest('id')->first();
        $data = $this->shifts->getShiftSummary($shift, $cashier);

        $recentShifts = Shift::where('cashier_id', $cashier->id)
            ->whereNotNull('closed_at')
            ->latest('opened_at')
            ->take(5)
            ->get();

        return view('cashier.history', array_merge($data, [
            'shift' => $shift,
            'recentShifts' => $recentShifts,
        ]));
    }

    public function openShift(OpeningCashRequest $request): RedirectResponse
    {
        $cashier = $request->user();

        if ($this->shifts->current($cashier)) {
            return redirect()->route('cashier.pos')->with('error', 'You already have an active shift.');
        }

        $this->shifts->open($cashier, (int) $request->validated('opening_cash'));

        return redirect()->route('cashier.pos');
    }

    public function updateOpeningCash(OpeningCashRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $cashier = $request->user();
        $shift = $this->shifts->current($cashier);

        if (! $shift) {
            return redirect()->route('cashier.pos')->with('error', 'No active shift found.');
        }

        $this->shifts->setOpeningCash($shift, (int) $data['opening_cash']);

        return back()->with('success', 'Opening cash updated.');
    }

    public function closeShift(CloseShiftRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $cashier = $request->user();
        $shift = $this->shifts->current($cashier);

        if (! $shift) {
            return redirect()->route('cashier.history')->with('error', 'No active shift found.');
        }

        $this->shifts->close($shift, (int) $data['closing_cash_counted']);

        return redirect()->route('cashier.history')
            ->with('shift_closed', true)
            ->with('closed_shift_id', $shift->id);
    }

    public function receipt(Request $request, Transaction $transaction, SettingService $settings): View
    {
        abort_unless($request->user()?->hasRole(Role::CASHIER), 403, 'Only cashiers can access receipts.');

        abort_unless($transaction->transaction_type === Transaction::TYPE_POS, 404);

        // A cashier may only print the receipts of their own sales (same rule as POS cancellation).
        abort_unless((int) $transaction->cashier_id === (int) $request->user()->id, 404);

        $transaction->loadMissing('details.product', 'payment', 'cashier', 'user');

        $payment = $transaction->payment;
        $isValidPayment = $transaction->status === Transaction::COMPLETED
            && $payment !== null
            && $payment->payment_status === 'settlement';

        $message = null;
        if (! $isValidPayment) {
            if ($transaction->status === Transaction::CANCELLED || $payment?->payment_status === 'cancel') {
                $message = 'This sale was cancelled. Receipt cannot be printed.';
            } else {
                $message = 'This sale is pending payment. Receipt cannot be printed until payment is settled.';
            }
        }

        return view('cashier.receipt', [
            'transaction' => $transaction,
            'isValid' => $isValidPayment,
            'message' => $message,
            'storeName' => $settings->get('store_name', config('app.name', 'FloristSync')),
            'storeAddress' => $settings->get('address'),
            'storePhone' => $settings->get('phone'),
        ]);
    }
}
