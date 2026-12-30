<?php

namespace App\Services\Dashboard;

use Feeder\Core\Enums\OrderStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SupplierDashboardSalesService
{
    public const PERIODS = ['today', 'month', 'year', 'all'];

    public function forSupplier(int $supplierId, string $period): array
    {
        $period = in_array($period, self::PERIODS, true) ? $period : 'year';
        $now = Carbon::now(config('app.timezone'));
        $start = match ($period) {
            'today' => $now->copy()->startOfDay(),
            'month' => $now->copy()->startOfMonth(),
            'year' => $now->copy()->startOfYear(),
            default => null,
        };
        $end = match ($period) {
            'today' => $now->copy()->addDay()->startOfDay(),
            'month' => $now->copy()->addMonthNoOverflow()->startOfMonth(),
            'year' => $now->copy()->addYear()->startOfYear(),
            default => null,
        };
        $format = match ($period) {
            'today' => '%Y-%m-%d %H:00',
            'month' => '%Y-%m-%d',
            default => '%Y-%m',
        };

        $driver = DB::connection()->getDriverName();
        $bucket = match ($driver) {
            'mysql', 'mariadb' => "DATE_FORMAT(orders.delivered_at, '$format')",
            'sqlite' => "strftime('$format', orders.delivered_at)",
            default => throw new RuntimeException("Unsupported dashboard database driver: $driver"),
        };

        $rows = DB::table('orders')
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->where('orders.supplier_id', $supplierId)
            ->where('products.supplier_id', $supplierId)
            ->where('orders.status', OrderStatus::DELIVERED->value)
            ->where('orders.market_code_snapshot', 'lk')
            ->where('orders.currency_code_snapshot', 'LKR')
            ->whereNotNull('orders.delivered_at')
            ->when($start, fn ($query) => $query->where('orders.delivered_at', '>=', $start))
            ->when($end, fn ($query) => $query->where('orders.delivered_at', '<', $end))
            ->selectRaw("$bucket as period, COUNT(DISTINCT orders.id) as order_count, SUM(order_items.unit_cost_snapshot * order_items.quantity) as sales_amount")
            ->groupByRaw($bucket)
            ->orderBy('period')
            ->get()
            ->keyBy('period');

        $labels = [];
        if ($start !== null && $end !== null) {
            for ($date = $start->copy(); $date->lt($end);) {
                $key = match ($period) {
                    'today' => $date->format('Y-m-d H:00'),
                    'month' => $date->format('Y-m-d'),
                    default => $date->format('Y-m'),
                };
                $labels[$key] = match ($period) {
                    'today' => $date->format('H:i'),
                    'month' => $date->format('d M'),
                    default => $date->format('M'),
                };
                match ($period) {
                    'today' => $date->addHour(),
                    'month' => $date->addDay(),
                    default => $date->addMonth(),
                };
            }
        } else {
            foreach ($rows as $row) {
                $labels[$row->period] = $row->period;
            }
        }

        $orders = [];
        $sales = [];
        foreach ($labels as $key => $label) {
            $orders[] = (int) ($rows[$key]->order_count ?? 0);
            $sales[] = (float) ($rows[$key]->sales_amount ?? 0);
        }

        return ['period' => $period, 'labels' => array_values($labels), 'orders' => $orders, 'sales' => $sales];
    }
}
