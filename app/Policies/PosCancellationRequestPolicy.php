<?php

namespace App\Policies;

use App\Models\PosCancellationRequest;
use App\Models\Transaction;
use App\Models\User;
use App\Services\MenuPermissionService;
use Illuminate\Auth\Access\Response;

/**
 * A cashier works with their own requests only. Who may review them comes from menu_permissions.
 */
class PosCancellationRequestPolicy
{
    private const MENU = 'admin.cancellation-requests';

    public function __construct(private MenuPermissionService $menus) {}

    public function view(User $user, PosCancellationRequest $request): Response
    {
        return $this->isRequester($user, $request) || $this->menus->can((int) $user->role_id, self::MENU, 'view')
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user, Transaction $transaction): Response
    {
        return $transaction->transaction_type === Transaction::TYPE_POS
            && (int) $transaction->cashier_id === (int) $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /** Nobody decides on their own request, whatever rights their role has. */
    public function decide(User $user, PosCancellationRequest $request): bool
    {
        return ! $this->isRequester($user, $request)
            && $this->menus->can((int) $user->role_id, self::MENU, 'approve');
    }

    private function isRequester(User $user, PosCancellationRequest $request): bool
    {
        return (int) $request->requested_by === (int) $user->id;
    }
}
