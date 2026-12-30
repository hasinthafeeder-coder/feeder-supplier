<?php

namespace App\Services\Dashboard;

use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\SupplierFulfillmentStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Order\SupplierFulfillmentQueryService;
use Feeder\Core\Services\Order\SupplierFulfillmentStockEvaluationService;
use Feeder\Core\Services\Order\SupplierOrderAuthorizationGuard;
use Illuminate\Validation\ValidationException;

/**
 * Supplier dashboard Orders Overview card counts.
 *
 * Every metric is scoped to the authenticated supplier company principal
 * (companies.owner_user_id), which is the existing orders.supplier_id /
 * products.supplier_id identity.
 *
 * Counting rules reuse current supplier workflow definitions:
 * - Pending: OrderStatus::PENDING
 * - Out Orders: New Orders Fresh tab — Fresh-eligible and in stock under FIFO
 * - Printing: Print queue (PRINT + PRINTED with active PRINT fulfillment)
 * - Packaging: Packing queue (PACKING with active PACKAGING fulfillment)
 * - Dispatch: OrderStatus::DISPATCHED
 * - Out of Stock: New Orders Out of Stock tab — Fresh-eligible and OOS under FIFO
 *
 * Counts are order-level. Fresh / Out of Stock reuse the existing FIFO
 * evaluation because those queues are derived from inventory availability,
 * not a stored fulfillment status.
 */
class SupplierDashboardOrdersOverviewService
{
    public function __construct(
        private readonly SupplierFulfillmentQueryService $queryService,
        private readonly SupplierFulfillmentStockEvaluationService $stockEvaluationService,
        private readonly SupplierOrderAuthorizationGuard $authorizationGuard,
    ) {}

    /**
     * @return array{
     *     pending: int,
     *     out_orders: int,
     *     printing: int,
     *     packaging: int,
     *     dispatch: int,
     *     out_of_stock: int
     * }
     */
    public function countsFor(User $actor): array
    {
        $empty = $this->emptyCounts();
        $supplierId = $this->supplierPrincipalIdFor($actor);
        if ($supplierId === 0) {
            return $empty;
        }

        $statusRows = Order::query()
            ->where('supplier_id', $supplierId)
            ->toBase()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $freshEvaluation = $this->stockEvaluationService->evaluateFreshOrdersForSupplier($supplierId);

        return [
            'pending' => (int) ($statusRows[OrderStatus::PENDING->value] ?? 0),
            'out_orders' => $freshEvaluation
                ->filter(fn (array $row) => ! (bool) $row['is_out_of_stock'])
                ->count(),
            'printing' => $this->queryService
                ->ordersInStatusQuery($supplierId, SupplierFulfillmentStatus::PRINT)
                ->count(),
            'packaging' => $this->queryService
                ->ordersInStatusQuery($supplierId, SupplierFulfillmentStatus::PACKAGING)
                ->count(),
            'dispatch' => (int) ($statusRows[OrderStatus::DISPATCHED->value] ?? 0),
            'out_of_stock' => $freshEvaluation
                ->filter(fn (array $row) => (bool) $row['is_out_of_stock'])
                ->count(),
        ];
    }

    /**
     * @return array{
     *     pending: int,
     *     out_orders: int,
     *     printing: int,
     *     packaging: int,
     *     dispatch: int,
     *     out_of_stock: int
     * }
     */
    public function emptyCounts(): array
    {
        return [
            'pending' => 0,
            'out_orders' => 0,
            'printing' => 0,
            'packaging' => 0,
            'dispatch' => 0,
            'out_of_stock' => 0,
        ];
    }

    public function supplierPrincipalIdFor(User $actor): int
    {
        $actor->loadMissing(['company.portal', 'company.owner']);

        $company = $actor->company;
        if ($company === null || ! $company->isSupplierCompany()) {
            return 0;
        }

        $owner = $company->owner;
        if ($owner !== null && (int) $owner->company_id === (int) $company->id) {
            $supplierId = (int) $owner->id;
        } else {
            $userType = $actor->user_type instanceof UserType
                ? $actor->user_type
                : UserType::tryFrom((string) $actor->user_type);
            $supplierId = $userType === UserType::OWNER ? (int) $actor->id : 0;
        }

        if ($supplierId <= 0) {
            return 0;
        }

        try {
            $this->authorizationGuard->assertSupplierActor($supplierId);
        } catch (ValidationException) {
            return 0;
        }

        return $supplierId;
    }
}
