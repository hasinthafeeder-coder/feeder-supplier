<?php

namespace App\Http\Controllers\Order;

use App\Http\Controllers\Controller;
use Feeder\Core\Exceptions\CourierTrackingException;
use Feeder\Core\Models\Order;
use Feeder\Core\Services\Courier\OrderTrackingService;
use Feeder\Core\Services\Order\SupplierOrderAuthorizationGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class OrderTrackingController extends Controller
{
    public function __construct(
        private readonly SupplierOrderAuthorizationGuard $authorizationGuard,
        private readonly OrderTrackingService $orderTrackingService,
    ) {
    }

    public function show(string $order): JsonResponse
    {
        $supplierId = (int) Auth::id();

        try {
            $this->authorizationGuard->assertSupplierActor($supplierId);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?: 'Unauthorized supplier account.',
                'retryable' => false,
            ], 403);
        }

        $found = Order::query()
            ->where('uuid', $order)
            ->where('supplier_id', $supplierId)
            ->where(function (Builder $ownership) use ($supplierId): void {
                $ownership->whereHas('items.product', function (Builder $product) use ($supplierId): void {
                    $product->where('supplier_id', $supplierId);
                })->orWhereDoesntHave('items.product');
            })
            ->with(['shipment.courier', 'shipment.service'])
            ->first();

        if ($found === null) {
            return response()->json([
                'message' => 'Order not found.',
                'retryable' => false,
            ], 404);
        }

        try {
            $payload = $this->orderTrackingService->trackOrder($found);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?: 'Order tracking is not available.',
                'errors' => $e->errors(),
                'retryable' => false,
            ], 422);
        } catch (CourierTrackingException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'category' => $e->category,
                'retryable' => $e->retryable,
            ], $e->httpStatus);
        }

        return response()->json([
            'data' => $payload,
        ]);
    }
}
