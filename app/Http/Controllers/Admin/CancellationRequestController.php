<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApproveCancellationRequest;
use App\Http\Requests\Admin\RejectCancellationRequest;
use App\Models\PosCancellationRequest;
use App\Services\PosCancellationRequestService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CancellationRequestController extends Controller
{
    public function __construct(private PosCancellationRequestService $service) {}

    public function index(Request $request): View
    {
        $status = $request->query('status', PosCancellationRequest::PENDING);

        if (! in_array($status, [...PosCancellationRequest::STATUSES, 'all'], true)) {
            $status = PosCancellationRequest::PENDING;
        }

        return view('admin.cancellation-requests.index', [
            'requests' => $this->service->paginate($status === 'all' ? null : $status),
            'status' => $status,
        ]);
    }

    public function show(PosCancellationRequest $cancellationRequest): View
    {
        Gate::authorize('view', $cancellationRequest);

        $cancellationRequest->load([
            'transaction.details.product',
            'transaction.payment',
            'transaction.shift',
            'requester',
            'decider',
        ]);

        return view('admin.cancellation-requests.show', ['cancellation' => $cancellationRequest]);
    }

    public function approve(ApproveCancellationRequest $request, PosCancellationRequest $cancellationRequest): RedirectResponse
    {
        try {
            $this->service->approve($cancellationRequest, $request->user(), $request->validated('decision_note'));
        } catch (DomainException $e) {
            return $this->toDetail($cancellationRequest)->with('error', $e->getMessage());
        }

        return $this->toDetail($cancellationRequest)
            ->with('success', 'Request approved. The transaction was cancelled and the stock returned.');
    }

    public function reject(RejectCancellationRequest $request, PosCancellationRequest $cancellationRequest): RedirectResponse
    {
        try {
            $this->service->reject($cancellationRequest, $request->user(), $request->validated('decision_note'));
        } catch (DomainException $e) {
            return $this->toDetail($cancellationRequest)->with('error', $e->getMessage());
        }

        return $this->toDetail($cancellationRequest)
            ->with('success', 'Request rejected. The transaction was not changed.');
    }

    private function toDetail(PosCancellationRequest $cancellationRequest): RedirectResponse
    {
        return redirect()->route('admin.cancellation-requests.show', $cancellationRequest);
    }
}
