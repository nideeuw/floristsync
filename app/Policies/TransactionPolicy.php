<?php

namespace App\Policies;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Enforces that a member can only view or act on their own online orders.
 */
class TransactionPolicy
{
    public function view(User $user, Transaction $transaction): Response
    {
        return $this->ownsOnlineOrder($user, $transaction);
    }

    public function pay(User $user, Transaction $transaction): Response
    {
        return $this->ownsOnlineOrder($user, $transaction);
    }

    public function cancel(User $user, Transaction $transaction): Response
    {
        return $this->ownsOnlineOrder($user, $transaction);
    }

    public function invoice(User $user, Transaction $transaction): Response
    {
        return $this->ownsOnlineOrder($user, $transaction);
    }

    private function ownsOnlineOrder(User $user, Transaction $transaction): Response
    {
        return $transaction->transaction_type === Transaction::TYPE_ONLINE
            && (int) $transaction->user_id === (int) $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
