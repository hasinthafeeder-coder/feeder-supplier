<?php

namespace Tests\Feature\Dashboard;

use App\Services\Dashboard\SupplierDashboardSummaryService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class SupplierDashboardSummaryTest extends TestCase
{
    use UsesMysqlTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMysqlTestDatabase();
        config(['app.timezone' => 'Asia/Colombo']);

        DB::unprepared('CREATE TEMPORARY TABLE orders (
            id BIGINT UNSIGNED PRIMARY KEY,
            supplier_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(30) NOT NULL,
            market_code_snapshot VARCHAR(10) NOT NULL,
            currency_code_snapshot VARCHAR(3) NOT NULL,
            customer_payable_amount DECIMAL(15, 2) NULL,
            created_at DATETIME NULL
        )');
        DB::unprepared('CREATE TEMPORARY TABLE products (
            id BIGINT UNSIGNED PRIMARY KEY,
            supplier_id BIGINT UNSIGNED NULL,
            deleted_at DATETIME NULL
        )');
        DB::unprepared('CREATE TEMPORARY TABLE order_items (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            order_id BIGINT UNSIGNED NOT NULL,
            product_id BIGINT UNSIGNED NOT NULL,
            quantity INT UNSIGNED NOT NULL,
            unit_cost_snapshot DECIMAL(15, 2) NULL,
            unit_selling_price DECIMAL(15, 2) NULL
        )');
        DB::unprepared('CREATE TEMPORARY TABLE order_payment_submissions (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            order_id BIGINT UNSIGNED NOT NULL,
            method VARCHAR(30) NOT NULL,
            review_status VARCHAR(30) NOT NULL
        )');
        DB::unprepared('CREATE TEMPORARY TABLE supplier_settlement_batches (
            id BIGINT UNSIGNED PRIMARY KEY,
            status VARCHAR(20) NOT NULL,
            voided_at DATETIME NULL
        )');
        DB::unprepared('CREATE TEMPORARY TABLE supplier_settlement_invoices (
            id BIGINT UNSIGNED PRIMARY KEY,
            batch_id BIGINT UNSIGNED NOT NULL,
            supplier_company_id BIGINT UNSIGNED NOT NULL,
            currency_code_snapshot VARCHAR(3) NOT NULL,
            payment_status VARCHAR(20) NOT NULL,
            instruction_status VARCHAR(20) NOT NULL,
            effective_payment_id BIGINT UNSIGNED NULL,
            voided_at DATETIME NULL
        )');
        DB::unprepared('CREATE TEMPORARY TABLE supplier_payments (
            id BIGINT UNSIGNED PRIMARY KEY,
            supplier_company_id BIGINT UNSIGNED NOT NULL,
            currency_code_snapshot VARCHAR(3) NOT NULL,
            entry_type VARCHAR(20) NOT NULL,
            amount DECIMAL(15, 2) NOT NULL,
            confirmed_at DATETIME NULL,
            reverses_payment_id BIGINT UNSIGNED NULL
        )');
        DB::unprepared('CREATE TEMPORARY TABLE supplier_settlement_invoice_lines (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            invoice_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED NOT NULL,
            order_item_id BIGINT UNSIGNED NOT NULL,
            supplier_user_id BIGINT UNSIGNED NOT NULL,
            product_id BIGINT UNSIGNED NOT NULL,
            line_payment_status VARCHAR(20) NOT NULL
        )');

        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'Asia/Colombo'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        foreach ([
            'supplier_settlement_invoice_lines',
            'supplier_payments',
            'supplier_settlement_invoices',
            'supplier_settlement_batches',
            'order_payment_submissions',
            'order_items',
            'products',
            'orders',
        ] as $table) {
            DB::statement("DROP TEMPORARY TABLE IF EXISTS `{$table}`");
        }
        $this->tearDownMysqlTestDatabase();
        parent::tearDown();
    }

    public function test_cod_today_and_supplier_cost_use_order_snapshots_and_exclude_other_sales(): void
    {
        DB::table('products')->insert([
            ['id' => 1, 'supplier_id' => 10],
            ['id' => 2, 'supplier_id' => 20],
            ['id' => 3, 'supplier_id' => 10],
        ]);
        $this->order(1, 10, '2026-06-15 08:00:00', 100);
        $this->item(1, 1, 2, 12, 999);
        $this->item(1, 3, 1, 10, 1500);
        $this->order(2, 10, '2026-06-15 10:00:00', 80, 'CONFIRMED');
        $this->item(2, 1, 1, 10, 1000);
        $this->order(3, 10, '2026-06-14 08:00:00', 40);
        $this->item(3, 1, 1, 7, 900);
        $this->order(4, 10, '2026-06-15 09:00:00', 500);
        $this->item(4, 1, 1, 5, 800);
        DB::table('order_payment_submissions')->insert([
            'order_id' => 4,
            'method' => 'BANK_TRANSFER',
            'review_status' => 'APPROVED',
        ]);
        $this->order(5, 10, '2026-06-15 09:00:00', 900, 'CANCELLED');
        $this->item(5, 1, 1, 5, 800);
        $this->order(7, 20, '2026-06-15 09:00:00', 800);
        $this->item(7, 2, 1, 5, 800);
        $this->order(8, 10, '2026-06-15 09:00:00', 400);
        $this->item(8, 1, 1, 5, 800);
        $this->item(8, 2, 1, 50, 900);
        $this->order(9, 10, '2026-06-15 09:00:00', 1000, 'PENDING', 'my', 'MYR');
        $this->item(9, 1, 1, 5, 800);

        $summary = app(SupplierDashboardSummaryService::class)->forSupplier(10, 100);

        $this->assertSame('180.00', $summary['today_cod']);
        $this->assertSame('44.00', $summary['today_supplier_cost']);
        $this->assertSame('40.00', $summary['previous_day_cod']);
        $this->assertSame(350.0, $summary['cod_change_percent']);
    }

    public function test_zero_previous_day_sales_do_not_produce_a_percentage_or_invalid_number(): void
    {
        DB::table('products')->insert(['id' => 1, 'supplier_id' => 10]);
        $this->order(1, 10, '2026-06-15 09:00:00', 100);
        $this->item(1, 1, 1, 10, 100);

        $summary = app(SupplierDashboardSummaryService::class)->forSupplier(10, 100);
        $empty = app(SupplierDashboardSummaryService::class)->forSupplier(20, 200);

        $this->assertNull($summary['cod_change_percent']);
        $this->assertSame('0.00', $summary['previous_day_cod']);
        $this->assertSame('0.00', $empty['today_cod']);
        $this->assertSame('0.00', $empty['today_supplier_cost']);
        $this->assertSame(0.0, $empty['cod_change_percent']);
    }

    public function test_only_effective_lkr_payments_count_and_order_counts_are_distinct(): void
    {
        DB::table('products')->insert([
            ['id' => 1, 'supplier_id' => 10],
            ['id' => 2, 'supplier_id' => 20],
        ]);
        $this->settlement(1, 100, 100, 80, '2026-05-30 12:00:00', [[101, 10, 1], [100, 10, 1]]);
        $this->settlement(2, 100, 101, 150, '2026-06-15 11:00:00', [[101, 10, 1], [101, 10, 1], [102, 10, 1]]);
        DB::table('supplier_settlement_batches')->where('id', 1)->update(['status' => 'CLOSED']);
        $this->invoice(3, 100, 'UNPAID', 'ACTIVE', null);
        $this->payment(3, 100, 300, '2026-06-15 11:30:00');
        $this->invoice(4, 100, 'UNPAID', 'ACTIVE', null);
        $this->payment(4, 100, 400, '2026-06-15 11:45:00');
        $this->invoice(8, 100, 'UNPAID', 'ACTIVE', null);
        $this->invoice(9, 100, 'PAID', 'ACTIVE', 9);
        $this->payment(9, 100, 900, '2026-06-15 11:58:00');
        DB::table('supplier_settlement_batches')->where('id', 9)->update(['status' => 'OPEN']);
        DB::table('supplier_settlement_invoice_lines')->insert([
            'invoice_id' => 9,
            'order_id' => 103,
            'order_item_id' => 10301,
            'supplier_user_id' => 10,
            'product_id' => 1,
            'line_payment_status' => 'PAID',
        ]);
        $this->invoice(5, 100, 'PAID', 'VOIDED', null);
        $this->payment(5, 100, 500, '2026-06-15 11:50:00');
        $this->invoice(6, 200, 'PAID', 'ACTIVE', null);
        $this->payment(6, 200, 600, '2026-06-15 11:55:00');
        $this->invoice(7, 100, 'PAID', 'ACTIVE', null, 'MYR');
        $this->payment(7, 100, 700, '2026-06-15 11:56:00', 'MYR');
        DB::table('supplier_payments')->insert([
            'id' => 8,
            'supplier_company_id' => 100,
            'currency_code_snapshot' => 'LKR',
            'entry_type' => 'REVERSAL',
            'amount' => 400,
            'confirmed_at' => '2026-06-15 11:57:00',
            'reverses_payment_id' => 4,
        ]);

        $summary = app(SupplierDashboardSummaryService::class)->forSupplier(10, 100);

        $this->assertSame('150.00', $summary['latest_settlement_amount']);
        $this->assertSame('230.00', $summary['cumulative_settled_amount']);
        $this->assertSame(2, $summary['latest_paid_order_count']);
        $this->assertSame(3, $summary['all_time_paid_order_count']);
        $this->assertSame(2, $summary['current_month_paid_order_count']);
    }

    public function test_dashboard_cards_render_live_amounts_counts_and_truthful_comparison_text(): void
    {
        $blade = file_get_contents(resource_path('views/pages/main/dashboard.blade.php'));
        $summaryStart = strpos($blade, '$dashboardSummary = $dashboardSummary ?? [];');
        $this->assertNotFalse($summaryStart);
        $start = strrpos(substr($blade, 0, $summaryStart), '@php');
        $end = strpos($blade, '        <div class="row">'."\n".'            <div class="col-xxl-12 col-xxxl-12">', $summaryStart);
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);

        $html = Blade::render(substr($blade, $start, $end - $start), [
            'dashboardSummary' => [
                'today_cod' => '1234.50',
                'today_supplier_cost' => '120.00',
                'cod_change_percent' => 25.0,
                'latest_settlement_amount' => '70.50',
                'cumulative_settled_amount' => '1000.00',
                'latest_paid_order_count' => 2,
                'all_time_paid_order_count' => 5,
                'current_month_paid_order_count' => 1,
            ],
        ]);

        $this->assertStringContainsString('LKR 1,234.50', $html);
        $this->assertStringContainsString('Supplier cost: LKR 120.00', $html);
        $this->assertStringContainsString('trending_up', $html);
        $this->assertStringContainsString('25.00%', $html);
        $this->assertStringContainsString('LKR 70.50', $html);
        $this->assertStringContainsString('LKR 1,000.00', $html);
        $this->assertStringContainsString('All-time distinct paid orders', $html);
        $this->assertStringNotContainsString('Revenue increases this month', $html);
        $this->assertStringNotContainsString('84,127', $html);
        $this->assertStringNotContainsString('20,705', $html);
        $this->assertStringNotContainsString('278</h2>', $html);
        $this->assertStringNotContainsString('15,278', $html);

        $emptyHtml = Blade::render(substr($blade, $start, $end - $start), [
            'dashboardSummary' => app(SupplierDashboardSummaryService::class)->emptySummary(),
        ]);
        $this->assertStringContainsString('LKR 0.00', $emptyHtml);
        $this->assertStringContainsString('COD sales unchanged vs yesterday', $emptyHtml);
        $this->assertStringContainsString('0.00%', $emptyHtml);
        $this->assertStringNotContainsString('trending_up', $emptyHtml);
        $this->assertStringNotContainsString('trending_down', $emptyHtml);
        $this->assertStringNotContainsString('NaN', $emptyHtml);
        $this->assertStringNotContainsString('Infinity', $emptyHtml);

        $zeroPreviousDay = app(SupplierDashboardSummaryService::class)->emptySummary();
        $zeroPreviousDay['today_cod'] = '100.00';
        $zeroPreviousDay['cod_change_percent'] = null;
        $zeroPreviousDayHtml = Blade::render(substr($blade, $start, $end - $start), [
            'dashboardSummary' => $zeroPreviousDay,
        ]);
        $this->assertStringContainsString('No previous-day COD sales', $zeroPreviousDayHtml);
        $this->assertStringContainsString('—', $zeroPreviousDayHtml);
        $this->assertStringNotContainsString('trending_up', $zeroPreviousDayHtml);
        $this->assertStringNotContainsString('trending_down', $zeroPreviousDayHtml);
    }

    private function order(
        int $id,
        int $supplierId,
        string $createdAt,
        int $codAmount,
        string $status = 'PENDING',
        string $market = 'lk',
        string $currency = 'LKR',
    ): void {
        DB::table('orders')->insert([
            'id' => $id,
            'supplier_id' => $supplierId,
            'status' => $status,
            'market_code_snapshot' => $market,
            'currency_code_snapshot' => $currency,
            'customer_payable_amount' => $codAmount,
            'created_at' => $createdAt,
        ]);
    }

    private function item(int $orderId, int $productId, int $quantity, int $cost, int $sellingPrice): void
    {
        DB::table('order_items')->insert([
            'order_id' => $orderId,
            'product_id' => $productId,
            'quantity' => $quantity,
            'unit_cost_snapshot' => $cost,
            'unit_selling_price' => $sellingPrice,
        ]);
    }

    /**
     * @param  list<array{0: int, 1: int, 2: int}>  $orders
     */
    private function settlement(
        int $invoiceId,
        int $supplierCompanyId,
        int $paymentId,
        int $amount,
        string $confirmedAt,
        array $orders,
    ): void {
        $this->invoice($invoiceId, $supplierCompanyId, 'PAID', 'ACTIVE', $paymentId);
        $this->payment($paymentId, $supplierCompanyId, $amount, $confirmedAt);
        foreach ($orders as [$orderId, $supplierUserId, $productId]) {
            DB::table('supplier_settlement_invoice_lines')->insert([
                'invoice_id' => $invoiceId,
                'order_id' => $orderId,
                'order_item_id' => $orderId * 100 + $productId,
                'supplier_user_id' => $supplierUserId,
                'product_id' => $productId,
                'line_payment_status' => 'PAID',
            ]);
        }
    }

    private function invoice(
        int $invoiceId,
        int $supplierCompanyId,
        string $paymentStatus,
        string $instructionStatus,
        ?int $paymentId,
        string $currency = 'LKR',
    ): void {
        DB::table('supplier_settlement_batches')->insertOrIgnore([
            'id' => $invoiceId,
            'status' => 'LOCKED',
            'voided_at' => null,
        ]);
        DB::table('supplier_settlement_invoices')->insert([
            'id' => $invoiceId,
            'batch_id' => $invoiceId,
            'supplier_company_id' => $supplierCompanyId,
            'currency_code_snapshot' => $currency,
            'payment_status' => $paymentStatus,
            'instruction_status' => $instructionStatus,
            'effective_payment_id' => $paymentId,
        ]);
    }

    private function payment(
        int $paymentId,
        int $supplierCompanyId,
        int $amount,
        string $confirmedAt,
        string $currency = 'LKR',
    ): void {
        DB::table('supplier_payments')->insert([
            'id' => $paymentId,
            'supplier_company_id' => $supplierCompanyId,
            'currency_code_snapshot' => $currency,
            'entry_type' => 'PAYMENT',
            'amount' => $amount,
            'confirmed_at' => $confirmedAt,
        ]);
    }
}
