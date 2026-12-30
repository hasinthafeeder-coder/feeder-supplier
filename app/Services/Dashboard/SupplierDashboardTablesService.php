<?php

namespace App\Services\Dashboard;

use Carbon\CarbonImmutable;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\ShipmentStatus;
use Feeder\Core\Models\Product;
use Feeder\Core\Services\Courier\Performance\CourierOutcomeClassification;
use Feeder\Core\Services\Courier\Performance\CourierPerformanceScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SupplierDashboardTablesService
{
    private const PRODUCT_PAGE_SIZE = 5;

    /**
     * @return LengthAwarePaginator<int, Product>
     */
    public function topSellingProducts(
        int $supplierId,
        ?string $dateFrom = null,
        ?string $dateTo = null,
        ?string $search = null,
        int $page = 1,
    ): LengthAwarePaginator {
        $timezone = (string) config('app.timezone');
        $from = $dateFrom === null ? null : CarbonImmutable::parse($dateFrom, $timezone)->startOfDay();
        $to = $dateTo === null ? null : CarbonImmutable::parse($dateTo, $timezone)->startOfDay()->addDay();

        $salesByProduct = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.supplier_id', $supplierId)
            ->where('orders.market_code_snapshot', 'lk')
            ->where('orders.currency_code_snapshot', 'LKR')
            ->where('order_items.quantity', '>', 0)
            ->where(function (Builder $outcomes) use ($from, $to): void {
                $outcomes->where(function (Builder $delivered) use ($from, $to): void {
                    $delivered->where('orders.status', OrderStatus::DELIVERED->value);
                    $this->applyDateRange($delivered, 'orders.delivered_at', $from, $to);
                })->orWhere(function (Builder $returned) use ($from, $to): void {
                    $returned->where('orders.status', OrderStatus::RETURNED->value);
                    $this->applyDateRange($returned, 'orders.returned_at', $from, $to);
                });
            })
            ->select('order_items.product_id')
            ->selectRaw(
                'SUM(CASE WHEN orders.status = ? THEN order_items.quantity ELSE 0 END) AS delivered_quantity',
                [OrderStatus::DELIVERED->value],
            )
            ->selectRaw(
                'SUM(CASE WHEN orders.status = ? THEN order_items.quantity ELSE 0 END) AS returned_quantity',
                [OrderStatus::RETURNED->value],
            )
            ->selectRaw(
                'SUM(CASE WHEN orders.status = ? THEN COALESCE(order_items.line_selling_total, order_items.unit_selling_price * order_items.quantity, 0) ELSE 0 END) AS revenue',
                [OrderStatus::DELIVERED->value],
            )
            ->groupBy('order_items.product_id')
            ->havingRaw(
                'SUM(CASE WHEN orders.status = ? THEN order_items.quantity ELSE 0 END) > 0',
                [OrderStatus::DELIVERED->value],
            );

        $query = Product::query()
            ->select([
                'products.*',
                'product_sales.delivered_quantity',
                'product_sales.returned_quantity',
                'product_sales.revenue',
            ])
            ->joinSub($salesByProduct, 'product_sales', function ($join): void {
                $join->on('product_sales.product_id', '=', 'products.id');
            })
            ->where('products.supplier_id', $supplierId)
            ->with(['images.file']);

        if (filled($search)) {
            $query->where('products.name', 'like', '%'.trim((string) $search).'%');
        }

        return $query
            ->orderByDesc('product_sales.delivered_quantity')
            ->orderByDesc('product_sales.revenue')
            ->orderBy('products.name')
            ->paginate(self::PRODUCT_PAGE_SIZE, ['*'], 'page', max(1, $page));
    }

    /**
     * @return Collection<int, array{
     *     id: int,
     *     code: string,
     *     name: string,
     *     dispatch_count: int,
     *     delivered_count: int,
     *     returned_count: int,
     *     success_rate: float|null
     * }>
     */
    public function couriersForSupplier(int $supplierId): Collection
    {
        if ($supplierId <= 0) {
            return collect();
        }

        $couriers = DB::table('supplier_courier_accounts as accounts')
            ->join('couriers', 'couriers.id', '=', 'accounts.courier_id')
            ->where('accounts.supplier_id', $supplierId)
            ->where('accounts.is_active', true)
            ->where('couriers.is_active', true)
            ->whereNull('couriers.deleted_at')
            ->select('couriers.id', 'couriers.code', 'couriers.name')
            ->distinct()
            ->orderBy('couriers.name')
            ->get()
            ->keyBy('id');

        if ($couriers->isEmpty()) {
            return collect();
        }

        $now = CarbonImmutable::now((string) config('app.timezone'));
        $windowStart = $now->subDays(CourierPerformanceScope::WINDOW_DAYS);
        $window = [
            $windowStart->toDateTimeString(),
            $now->toDateTimeString(),
        ];
        $deliveredStatus = OrderStatus::DELIVERED->value;
        $returnedStatus = OrderStatus::RETURNED->value;
        $classification = CourierOutcomeClassification::aggregateSelectSql('orders');

        $outcomes = DB::table('orders')
            ->join('shipments', 'shipments.order_id', '=', 'orders.id')
            ->join('supplier_courier_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'shipments.supplier_courier_account_id')
                    ->on('accounts.courier_id', '=', 'shipments.courier_id');
            })
            ->where('orders.supplier_id', $supplierId)
            ->where('shipments.supplier_id', $supplierId)
            ->where('accounts.supplier_id', $supplierId)
            ->where('accounts.is_active', true)
            ->where('shipments.status', '<>', ShipmentStatus::CANCELLED->value)
            ->where(function (Builder $outcomeWindow) use ($window, $deliveredStatus, $returnedStatus): void {
                $outcomeWindow->where(function (Builder $delivered) use ($window, $deliveredStatus): void {
                    $delivered->where('orders.status', $deliveredStatus)
                        ->whereBetween('orders.delivered_at', $window);
                })->orWhere(function (Builder $returned) use ($window, $returnedStatus): void {
                    $returned->where('orders.status', $returnedStatus)
                        ->whereBetween('orders.returned_at', $window);
                });
            })
            ->select('shipments.courier_id')
            ->selectRaw(
                'COUNT(DISTINCT CASE WHEN orders.status = ? THEN shipments.id END) AS delivered_shipments, '
                .'COUNT(DISTINCT CASE WHEN orders.status = ? THEN shipments.id END) AS returned_shipments',
                [$deliveredStatus, $returnedStatus],
            )
            ->selectRaw($classification['sql'], $classification['bindings'])
            ->groupBy('shipments.courier_id')
            ->get()
            ->keyBy('courier_id');

        $dispatches = DB::table('order_status_histories as histories')
            ->join('orders', 'orders.id', '=', 'histories.order_id')
            ->join('shipments', 'shipments.order_id', '=', 'orders.id')
            ->join('supplier_courier_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'shipments.supplier_courier_account_id')
                    ->on('accounts.courier_id', '=', 'shipments.courier_id');
            })
            ->where('orders.supplier_id', $supplierId)
            ->where('shipments.supplier_id', $supplierId)
            ->where('accounts.supplier_id', $supplierId)
            ->where('accounts.is_active', true)
            ->where('shipments.status', '<>', ShipmentStatus::CANCELLED->value)
            ->whereIn('orders.status', [
                OrderStatus::DISPATCHED->value,
                OrderStatus::DELIVERED->value,
                OrderStatus::RETURNED->value,
            ])
            ->where('histories.to_status', OrderStatus::DISPATCHED->value)
            ->whereBetween('histories.created_at', $window)
            ->select('shipments.courier_id')
            ->selectRaw('COUNT(DISTINCT shipments.id) AS dispatch_count')
            ->groupBy('shipments.courier_id')
            ->get()
            ->keyBy('courier_id');

        return $couriers->map(function (object $courier) use ($dispatches, $outcomes): array {
            $outcome = $outcomes->get($courier->id);
            $delivered = (int) ($outcome->delivered_count ?? 0);
            $failed = (int) ($outcome->failed_count ?? 0);
            $eligible = $delivered + $failed;

            return [
                'id' => (int) $courier->id,
                'code' => (string) $courier->code,
                'name' => (string) $courier->name,
                'dispatch_count' => (int) ($dispatches->get($courier->id)->dispatch_count ?? 0),
                'delivered_count' => (int) ($outcome->delivered_shipments ?? 0),
                'returned_count' => (int) ($outcome->returned_shipments ?? 0),
                'success_rate' => $eligible > 0 ? round(($delivered / $eligible) * 100, 1) : null,
            ];
        })->values();
    }

    private function applyDateRange(
        Builder $query,
        string $column,
        ?CarbonImmutable $from,
        ?CarbonImmutable $to,
    ): void {
        if ($from !== null) {
            $query->where($column, '>=', $from);
        }

        if ($to !== null) {
            $query->where($column, '<', $to);
        }
    }
}
