<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\PaginatesWithCap;
use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class NotificationController extends Controller
{
    use PaginatesWithCap;

    public function __construct(private NotificationService $notifications) {}

    /** The caller's own notifications, newest first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['read', 'unread'])],
            'per_page' => ['nullable', 'integer', 'min:1'],
        ]);

        $user = $request->user();
        $status = $filters['status'] ?? null;

        $list = $user->appNotifications()
            ->when($status === 'unread', fn ($q) => $q->where('is_read', false))
            ->when($status === 'read', fn ($q) => $q->where('is_read', true))
            ->latest('created_on')
            ->latest('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return NotificationResource::collection($list)->additional([
            'meta' => ['unread_count' => $this->notifications->unreadCount($user)],
        ]);
    }

    /** Someone else's notification and a missing one both answer 404. */
    public function markRead(Request $request, string $notification): NotificationResource
    {
        $user = $request->user();

        $found = $user->appNotifications()->whereKey((int) $notification)->first();

        abort_if($found === null, 404);

        if (! $found->is_read) {
            // The audit trait reads the web guard, which is empty on a token request.
            $found->update(['is_read' => true, 'modified_by' => $user->id]);
        }

        return new NotificationResource($found);
    }
}
