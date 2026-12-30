<?php

namespace Tests\Feature\Dashboard;

use App\Services\Dashboard\SupplierDashboardTablesService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class SupplierDashboardTablesTest extends TestCase
{
    use UsesMysqlTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMysqlTestDatabase();
        config(['app.timezone' => 'Asia/Colombo']);

        DB::unprepared('CREATE TEMPORARY TABLE products (
            id BIGINT UNSIGNED PRIMARY KEY,
            uuid VARCHAR(40) NOT NULL,
            supplier_id BIGINT UNSIGNED NOT NULL,
            name VARCHAR(255) NOT NULL,
            deleted_at DATETIME NULL
        )');
        DB::unprepared('CREATE TEMPORARY TABLE product_images (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            product_id BIGINT UNSIGNED NOT NULL,
            file_id BIGINT UNSIGNED NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_primary TINYINT(1) NOT NULL DEFAULT 0
        )');
        DB::unprepared('CREATE TEMPORARY TABLE files (
            id BIGINT UNSIGNED PRIMARY KEY,
            uuid VARCHAR(40) NOT NULL
        )');
        DB::unprepared('CREATE TEMPORARY TABLE orders (
            id BIGINT UNSIGNED PRIMARY KEY,
            supplier_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(30) NOT NULL,
            market_code_snapshot VARCHAR(10) NOT NULL,
            currency_code_snapshot VARCHAR(3) NOT NULL,
            delivered_at DATETIME NULL,
            returned_at DATETIME NULL,
            after_hours TINYINT(1) NOT NULL DEFAULT 0,
            duplicate_warning_overridden TINYINT(1) NOT NULL DEFAULT 0
        )');
        DB::unprepared('CREATE TEMPORARY TABLE order_items (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            order_id BIGINT UNSIGNED NOT NULL,
            product_id BIGINT UNSIGNED NOT NULL,
            quantity INT UNSIGNED NOT NULL,
            line_selling_total DECIMAL(15, 2) NULL,
            unit_selling_price DECIMAL(15, 2) NULL
        )');
        DB::unprepared('CREATE TEMPORARY TABLE couriers (
            id BIGINT UNSIGNED PRIMARY KEY,
            code VARCHAR(30) NOT NULL,
            name VARCHAR(255) NOT NULL,
            is_active TINYINT(1) NOT NULL,
            deleted_at DATETIME NULL
        )');
        DB::unprepared('CREATE TEMPORARY TABLE supplier_courier_accounts (
            id BIGINT UNSIGNED PRIMARY KEY,
            supplier_id BIGINT UNSIGNED NOT NULL,
            courier_id BIGINT UNSIGNED NOT NULL,
            is_active TINYINT(1) NOT NULL
        )');
        DB::unprepared('CREATE TEMPORARY TABLE shipments (
            id BIGINT UNSIGNED PRIMARY KEY,
            order_id BIGINT UNSIGNED NOT NULL,
            supplier_id BIGINT UNSIGNED NOT NULL,
            courier_id BIGINT UNSIGNED NOT NULL,
            supplier_courier_account_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(30) NOT NULL
        )');
        DB::unprepared('CREATE TEMPORARY TABLE order_status_histories (
            id BIGINT UNSIGNED PRIMARY KEY,
            order_id BIGINT UNSIGNED NOT NULL,
            to_status VARCHAR(30) NOT NULL,
            created_at DATETIME NOT NULL
        )');

        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'Asia/Colombo'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        foreach ([
            'order_status_histories',
            'shipments',
            'supplier_courier_accounts',
            'couriers',
            'order_items',
            'orders',
            'files',
            'product_images',
            'products',
        ] as $table) {
            DB::statement("DROP TEMPORARY TABLE IF EXISTS `{$table}`");
        }
        $this->tearDownMysqlTestDatabase();
        parent::tearDown();
    }

    public function test_top_products_are_supplier_scoped_ranked_by_delivered_quantity_and_respect_dates(): void
    {
        $this->product(1, 10, 'Alpha', 'alpha');
        $this->product(2, 10, 'Beta', 'beta');
        $this->product(3, 20, 'Other supplier product', 'other');
        $this->product(4, 10, 'Return-only product', 'return-only');

        $this->order(1, 10, 'DELIVERED', '2026-06-15 09:00:00');
        $this->item(1, 1, 3, 300);
        $this->item(1, 2, 2, 200);
        $this->order(2, 10, 'DELIVERED', '2026-06-10 09:00:00');
        $this->item(2, 1, 2, 200);
        $this->order(3, 10, 'RETURNED', null, '2026-06-15 10:00:00');
        $this->item(3, 2, 1, 100);
        $this->order(4, 10, 'CANCELLED', null, null);
        $this->item(4, 1, 100, 10000);
        $this->order(5, 20, 'DELIVERED', '2026-06-15 11:00:00');
        $this->item(5, 1, 50, 5000);
        $this->order(6, 10, 'DELIVERED', '2026-06-15 11:00:00', null, 'my', 'MYR');
        $this->item(6, 1, 50, 5000);
        $this->order(7, 10, 'PENDING');
        $this->item(7, 1, 20, 2000);
        $this->order(8, 10, 'RETURNED', null, '2026-06-15 11:30:00');
        $this->item(8, 4, 1, 100);

        $service = app(SupplierDashboardTablesService::class);
        $allTime = $service->topSellingProducts(10);
        $oneDay = $service->topSellingProducts(10, '2026-06-15', '2026-06-15');

        $this->assertSame(2, $allTime->total());
        $this->assertSame('Alpha', $allTime->items()[0]->name);
        $this->assertSame(5, (int) $allTime->items()[0]->delivered_quantity);
        $this->assertSame(500.0, (float) $allTime->items()[0]->revenue);
        $this->assertSame(2, (int) $allTime->items()[1]->delivered_quantity);
        $this->assertSame(1, (int) $allTime->items()[1]->returned_quantity);
        $this->assertSame(2, $oneDay->total());
        $this->assertSame(3, (int) $oneDay->items()[0]->delivered_quantity);
        $this->assertSame(300.0, (float) $oneDay->items()[0]->revenue);
        $this->assertSame(0, $service->topSellingProducts(99)->total());
    }

    public function test_missing_product_images_render_with_the_existing_safe_fallback(): void
    {
        $this->product(1, 10, 'Alpha', 'alpha');
        $this->order(1, 10, 'DELIVERED', '2026-06-15 09:00:00');
        $this->item(1, 1, 1, 100);

        $products = app(SupplierDashboardTablesService::class)->topSellingProducts(10);
        $html = Blade::render(
            file_get_contents(resource_path('views/pages/main/partials/top-selling-products-results.blade.php')),
            [
                'topProducts' => $products,
            ],
        );

        $this->assertStringContainsString('assets/images/product1.png', $html);
        $this->assertStringContainsString('Alpha', $html);
    }

    public function test_courier_delivery_and_returns_render_in_separate_aligned_columns(): void
    {
        $dashboard = file_get_contents(resource_path('views/pages/main/dashboard.blade.php'));
        $searchPosition = strpos($dashboard, 'id="couriers-search"');
        $tableStart = strpos($dashboard, '<table class="table align-middle">', $searchPosition);
        $tableEnd = strpos($dashboard, '</table>', $tableStart);

        $this->assertNotFalse($searchPosition);
        $this->assertNotFalse($tableStart);
        $this->assertNotFalse($tableEnd);

        $table = substr($dashboard, $tableStart, $tableEnd - $tableStart + strlen('</table>'));
        $html = Blade::render($table, [
            'couriers' => collect([[
                'name' => 'Courier One',
                'dispatch_count' => 5,
                'success_rate' => 66.7,
                'returned_count' => 2,
            ]]),
        ]);
        $document = new \DOMDocument;
        $document->loadHTML($html);
        $xpath = new \DOMXPath($document);
        $headers = $xpath->query('//table/thead/tr/th');
        $headerLabels = [];
        foreach ($headers as $header) {
            $headerLabels[] = trim($header->textContent);
        }

        $cells = $xpath->query('//table/tbody/tr[@data-courier-row]/td');

        $this->assertSame(['Name', 'Dispatch', 'Delivery', 'Returns'], $headerLabels);
        $this->assertSame(4, $cells->length);
        $this->assertSame('66.7%', trim($cells->item(2)->textContent));
        $this->assertSame('2', trim($cells->item(3)->textContent));
        $this->assertStringNotContainsString('Returns:', $html);
    }

    public function test_courier_rows_use_supplier_accounts_dispatch_history_and_shared_success_classification(): void
    {
        DB::table('couriers')->insert([
            ['id' => 1, 'code' => 'ONE', 'name' => 'Courier One', 'is_active' => true],
            ['id' => 2, 'code' => 'TWO', 'name' => 'Inactive account', 'is_active' => true],
            ['id' => 3, 'code' => 'THREE', 'name' => 'Other Supplier Courier', 'is_active' => true],
            ['id' => 4, 'code' => 'FOUR', 'name' => 'Zero Activity Courier', 'is_active' => true],
        ]);
        DB::table('supplier_courier_accounts')->insert([
            ['id' => 11, 'supplier_id' => 10, 'courier_id' => 1, 'is_active' => true],
            ['id' => 12, 'supplier_id' => 10, 'courier_id' => 2, 'is_active' => false],
            ['id' => 13, 'supplier_id' => 20, 'courier_id' => 3, 'is_active' => true],
            ['id' => 14, 'supplier_id' => 10, 'courier_id' => 4, 'is_active' => true],
        ]);

        $this->order(1, 10, 'DISPATCHED');
        $this->order(2, 10, 'DELIVERED', '2026-06-15 08:00:00');
        $this->order(3, 10, 'DELIVERED', '2026-06-14 08:00:00');
        $this->order(4, 10, 'RETURNED', null, '2026-06-14 09:00:00');
        $this->order(5, 10, 'RETURNED', null, '2026-06-14 10:00:00', 'lk', 'LKR', true);
        $this->order(6, 20, 'DELIVERED', '2026-06-14 11:00:00');
        $this->order(7, 10, 'CANCELLED');

        foreach ([
            [1, 1, 10, 1, 11, 'IN_TRANSIT'],
            [2, 2, 10, 1, 11, 'DELIVERED'],
            [3, 3, 10, 1, 11, 'DELIVERED'],
            [4, 4, 10, 1, 11, 'FAILED'],
            [5, 5, 10, 1, 11, 'FAILED'],
            [6, 6, 20, 3, 13, 'DELIVERED'],
            [7, 7, 10, 1, 11, 'CANCELLED'],
        ] as [$shipmentId, $orderId, $supplierId, $courierId, $accountId, $status]) {
            DB::table('shipments')->insert([
                'id' => $shipmentId,
                'order_id' => $orderId,
                'supplier_id' => $supplierId,
                'courier_id' => $courierId,
                'supplier_courier_account_id' => $accountId,
                'status' => $status,
            ]);
        }
        DB::table('order_status_histories')->insert([
            ['id' => 1, 'order_id' => 1, 'to_status' => 'DISPATCHED', 'created_at' => '2026-06-14 08:00:00'],
            ['id' => 2, 'order_id' => 1, 'to_status' => 'DISPATCHED', 'created_at' => '2026-06-14 08:01:00'],
            ['id' => 3, 'order_id' => 2, 'to_status' => 'DISPATCHED', 'created_at' => '2026-06-14 09:00:00'],
            ['id' => 4, 'order_id' => 3, 'to_status' => 'DISPATCHED', 'created_at' => '2026-06-14 10:00:00'],
            ['id' => 5, 'order_id' => 4, 'to_status' => 'DISPATCHED', 'created_at' => '2026-06-14 11:00:00'],
            ['id' => 6, 'order_id' => 5, 'to_status' => 'DISPATCHED', 'created_at' => '2026-06-14 12:00:00'],
            ['id' => 7, 'order_id' => 7, 'to_status' => 'DISPATCHED', 'created_at' => '2026-06-14 13:00:00'],
        ]);

        $couriers = app(SupplierDashboardTablesService::class)->couriersForSupplier(10);

        $this->assertCount(2, $couriers);
        $this->assertSame('Courier One', $couriers[0]['name']);
        $this->assertSame(5, $couriers[0]['dispatch_count']);
        $this->assertSame(2, $couriers[0]['delivered_count']);
        $this->assertSame(2, $couriers[0]['returned_count']);
        $this->assertSame(66.7, $couriers[0]['success_rate']);
        $this->assertSame(0, $couriers[1]['dispatch_count']);
        $this->assertSame(0, $couriers[1]['returned_count']);
        $this->assertNull($couriers[1]['success_rate']);
        $this->assertSame([], app(SupplierDashboardTablesService::class)->couriersForSupplier(0)->all());
    }

    private function product(int $id, int $supplierId, string $name, string $uuid): void
    {
        DB::table('products')->insert([
            'id' => $id,
            'uuid' => $uuid,
            'supplier_id' => $supplierId,
            'name' => $name,
        ]);
    }

    private function order(
        int $id,
        int $supplierId,
        string $status,
        ?string $deliveredAt = null,
        ?string $returnedAt = null,
        string $market = 'lk',
        string $currency = 'LKR',
        bool $afterHours = false,
        bool $duplicateOverride = false,
    ): void {
        DB::table('orders')->insert([
            'id' => $id,
            'supplier_id' => $supplierId,
            'status' => $status,
            'market_code_snapshot' => $market,
            'currency_code_snapshot' => $currency,
            'delivered_at' => $deliveredAt,
            'returned_at' => $returnedAt,
            'after_hours' => $afterHours,
            'duplicate_warning_overridden' => $duplicateOverride,
        ]);
    }

    private function item(int $orderId, int $productId, int $quantity, int $lineTotal): void
    {
        DB::table('order_items')->insert([
            'order_id' => $orderId,
            'product_id' => $productId,
            'quantity' => $quantity,
            'line_selling_total' => $lineTotal,
            'unit_selling_price' => $lineTotal / $quantity,
        ]);
    }
}
