<?php

namespace App\Services\Dashboard;

use Feeder\Core\Enums\OrderPaymentMethod;
use Feeder\Core\Enums\OrderPaymentReviewStatus;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Models\SupplierPayment;
use Feeder\Core\Models\SupplierSettlementBatch;
use Feeder\Core\Models\SupplierSettlementInvoice;
use Feeder\Core\Models\SupplierSettlementInvoiceLine;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SupplierDashboardSummaryService
{
    /**
     * Read-only dashboard totals for the supplier's LKR settlements and orders.
     *
     * @return array{
     *     today_cod: string,
     *     today_supplier_cost: string,
     *     previous_day_cod: string,
     *     cod_change_percent: float|null,
     *     latest_settlement_amount: string,
     *     cumulative_settled_amount: string,
     *     latest_paid_order_count: int,
     *     all_time_paid_order_count: int,
     *     current_month_paid_order_count: int
     * }
     */
    public function forSupplier(int $supplierId, int $supplierCompanyId): array
    {
        $empty = $this->emptySummary();
        if ($supplierId <= 0 || $supplierCompanyId <= 0) {
            return $empty;
        }

        $now = Carbon::now(config('app.timezone'));
        $todayStart = $now->copy()->startOfDay();
        $tomorrowStart = $todayStart->copy()->addDay();
        $yesterdayStart = $todayStart->copy()->subDay();

        $orderTotals = $this->eligibleCodOrders($supplierId)
            ->where('orders.created_at', '>=', $yesterdayStart)
            ->where('orders.created_at', '<', $tomorrowStart)
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN orders.created_at >= ? AND orders.created_at < ? THEN orders.customer_payable_amount ELSE 0 END), 0) as today_cod',
                [$todayStart, $tomorrowStart],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN orders.created_at >= ? AND orders.created_at < ? THEN supplier_order_items.supplier_cost ELSE 0 END), 0) as today_supplier_cost',
                [$todayStart, $tomorrowStart],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN orders.created_at >= ? AND orders.created_at < ? THEN orders.customer_payable_amount ELSE 0 END), 0) as previous_day_cod',
                [$yesterdayStart, $todayStart],
            )
            ->first();

        $todayCod = (string) ($orderTotals->today_cod ?? '0.00');
        $previousDayCod = (string) ($orderTotals->previous_day_cod ?? '0.00');
        $codChangePercent = $this->percentageChange($todayCod, $previousDayCod);

        $completedPayments = $this->completedPayments($supplierCompanyId);
        $latestPayment = (clone $completedPayments)
            ->orderByDesc('payments.confirmed_at')
            ->orderByDesc('payments.id')
            ->select([
                'payments.id as payment_id',
                'payments.amount',
                'invoices.id as invoice_id',
            ])
            ->first();

        $cumulativeSettledAmount = (string) ((clone $completedPayments)->sum('payments.amount') ?? '0.00');
        $latestPaidOrderCount = $latestPayment === null
            ? 0
            : $this->paidOrderLines($supplierId, $supplierCompanyId)
                ->where('invoices.id', $latestPayment->invoice_id)
                ->distinct()
                ->count('lines.order_id');

        $allTimePaidOrderCount = $this->paidOrderLines($supplierId, $supplierCompanyId)
            ->distinct()
            ->count('lines.order_id');

        $monthStart = $now->copy()->startOfMonth();
        $nextMonthStart = $monthStart->copy()->addMonthNoOverflow();
        $currentMonthPaidOrderCount = $this->paidOrderLines($supplierId, $supplierCompanyId)
            ->where('payments.confirmed_at', '>=', $monthStart)
            ->where('payments.confirmed_at', '<', $nextMonthStart)
            ->distinct()
            ->count('lines.order_id');

        return [
            'today_cod' => $todayCod,
            'today_supplier_cost' => (string) ($orderTotals->today_supplier_cost ?? '0.00'),
            'previous_day_cod' => $previousDayCod,
            'cod_change_percent' => $codChangePercent,
            'latest_settlement_amount' => (string) ($latestPayment->amount ?? '0.00'),
            'cumulative_settled_amount' => $cumulativeSettledAmount,
            'latest_paid_order_count' => (int) $latestPaidOrderCount,
            'all_time_paid_order_count' => (int) $allTimePaidOrderCount,
            'current_month_paid_order_count' => (int) $currentMonthPaidOrderCount,
        ];
    }

    /**
     * @return array{
     *     today_cod: string,
     *     today_supplier_cost: string,
     *     previous_day_cod: string,
     *     cod_change_percent: float|null,
     *     latest_settlement_amount: string,
     *     cumulative_settled_amount: string,
     *     latest_paid_order_count: int,
     *     all_time_paid_order_count: int,
     *     current_month_paid_order_count: int
     * }
     */
    public function emptySummary(): array
    {
        return [
            'today_cod' => '0.00',
            'today_supplier_cost' => '0.00',
            'previous_day_cod' => '0.00',
            'cod_change_percent' => 0.0,
            'latest_settlement_amount' => '0.00',
            'cumulative_settled_amount' => '0.00',
            'latest_paid_order_count' => 0,
            'all_time_paid_order_count' => 0,
            'current_month_paid_order_count' => 0,
        ];
    }

    private function eligibleCodOrders(int $supplierId): Builder
    {
        $supplierOrderItems = DB::table('order_items as items')
            ->leftJoin('products', 'products.id', '=', 'items.product_id')
            ->select('items.order_id')
            ->selectRaw('COUNT(*) as item_count')
            ->selectRaw(
                'SUM(CASE WHEN products.id IS NOT NULL AND products.supplier_id = ? AND items.unit_cost_snapshot > 0 AND items.quantity > 0 THEN 1 ELSE 0 END) as eligible_item_count',
                [$supplierId],
            )
            ->selectRaw(
                'SUM(CASE WHEN products.id IS NOT NULL AND products.supplier_id = ? AND items.unit_cost_snapshot > 0 AND items.quantity > 0 THEN items.unit_cost_snapshot * items.quantity ELSE 0 END) as supplier_cost',
                [$supplierId],
            )
            ->groupBy('items.order_id');

        return DB::table('orders')
            ->joinSub($supplierOrderItems, 'supplier_order_items', function ($join): void {
                $join->on('supplier_order_items.order_id', '=', 'orders.id');
            })
            ->where('orders.supplier_id', $supplierId)
            ->where('supplier_order_items.item_count', '>', 0)
            ->whereColumn('supplier_order_items.item_count', 'supplier_order_items.eligible_item_count')
            ->where('orders.status', '<>', OrderStatus::CANCELLED->value)
            ->where('orders.market_code_snapshot', 'lk')
            ->where('orders.currency_code_snapshot', 'LKR')
            ->whereNotNull('orders.customer_payable_amount')
            ->whereNotExists(function (Builder $query): void {
                $query->selectRaw('1')
                    ->from('order_payment_submissions as bank_transfers')
                    ->whereColumn('bank_transfers.order_id', 'orders.id')
                    ->where('bank_transfers.method', OrderPaymentMethod::BANK_TRANSFER->value)
                    ->where('bank_transfers.review_status', OrderPaymentReviewStatus::APPROVED->value);
            });
    }

    private function completedPayments(int $supplierCompanyId): Builder
    {
        return DB::table('supplier_settlement_invoices as invoices')
            ->join('supplier_payments as payments', 'payments.id', '=', 'invoices.effective_payment_id')
            ->join('supplier_settlement_batches as batches', 'batches.id', '=', 'invoices.batch_id')
            ->where('invoices.supplier_company_id', $supplierCompanyId)
            ->where('payments.supplier_company_id', $supplierCompanyId)
            ->where('invoices.currency_code_snapshot', 'LKR')
            ->where('payments.currency_code_snapshot', 'LKR')
            ->where('invoices.payment_status', SupplierSettlementInvoice::PAYMENT_STATUS_PAID)
            ->where('invoices.instruction_status', SupplierSettlementInvoice::INSTRUCTION_STATUS_ACTIVE)
            ->whereIn('batches.status', [
                SupplierSettlementBatch::STATUS_LOCKED,
                SupplierSettlementBatch::STATUS_CLOSED,
            ])
            ->whereNull('invoices.voided_at')
            ->whereNull('batches.voided_at')
            ->where('payments.entry_type', SupplierPayment::ENTRY_TYPE_PAYMENT)
            ->whereNotNull('payments.confirmed_at');
    }

    private function paidOrderLines(int $supplierId, int $supplierCompanyId): Builder
    {
        return DB::table('supplier_settlement_invoice_lines as lines')
            ->join('supplier_settlement_invoices as invoices', 'invoices.id', '=', 'lines.invoice_id')
            ->join('supplier_payments as payments', 'payments.id', '=', 'invoices.effective_payment_id')
            ->join('supplier_settlement_batches as batches', 'batches.id', '=', 'invoices.batch_id')
            ->leftJoin('products', 'products.id', '=', 'lines.product_id')
            ->where('lines.supplier_user_id', $supplierId)
            ->where('invoices.supplier_company_id', $supplierCompanyId)
            ->where('payments.supplier_company_id', $supplierCompanyId)
            ->where('invoices.currency_code_snapshot', 'LKR')
            ->where('payments.currency_code_snapshot', 'LKR')
            ->where('invoices.payment_status', SupplierSettlementInvoice::PAYMENT_STATUS_PAID)
            ->where('invoices.instruction_status', SupplierSettlementInvoice::INSTRUCTION_STATUS_ACTIVE)
            ->whereIn('batches.status', [
                SupplierSettlementBatch::STATUS_LOCKED,
                SupplierSettlementBatch::STATUS_CLOSED,
            ])
            ->whereNull('invoices.voided_at')
            ->whereNull('batches.voided_at')
            ->where('payments.entry_type', SupplierPayment::ENTRY_TYPE_PAYMENT)
            ->whereNotNull('payments.confirmed_at')
            ->where('lines.line_payment_status', SupplierSettlementInvoiceLine::LINE_PAYMENT_STATUS_PAID)
            ->where(function (Builder $ownership) use ($supplierId): void {
                $ownership->whereNull('products.id')
                    ->orWhereNotNull('products.deleted_at')
                    ->orWhereNull('products.supplier_id')
                    ->orWhere('products.supplier_id', $supplierId);
            });
    }

    private function percentageChange(string $current, string $previous): ?float
    {
        $previousAmount = (float) $previous;
        $currentAmount = (float) $current;
        if ($previousAmount === 0.0) {
            return $currentAmount === 0.0 ? 0.0 : null;
        }

        return round((($currentAmount - $previousAmount) / $previousAmount) * 100, 2);
    }
}
