<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\ShippingCostRequest;
use App\Http\Requests\Customer\ShippingDestinationsRequest;
use App\Services\ShippingService;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class ShippingController extends Controller
{
    public function __construct(private ShippingService $shipping) {}

    public function destinations(ShippingDestinationsRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            return $this->safely(
                fn () => $this->shipping->searchDestination($data['q']),
                'No destination found. Try another city or district name.'
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage() ?: 'Failed to search destinations.'], 502);
        }
    }

    public function cost(ShippingCostRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            return $this->safely(
                fn () => $this->shipping->calculateCost(
                    (int) $data['destination_id'],
                    $this->shipping->calculateWeight($data['items']),
                    $data['courier']
                ),
                'No shipping service is available for this courier and destination.'
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage() ?: 'Failed to calculate shipping cost.'], 502);
        }
    }

    private function safely(callable $action, string $emptyMessage): JsonResponse
    {
        try {
            $result = $action();
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage() ?: 'Shipping service unavailable.'], 502);
        }

        return response()->json(
            $result === [] ? ['data' => [], 'message' => $emptyMessage] : ['data' => $result]
        );
    }
}
