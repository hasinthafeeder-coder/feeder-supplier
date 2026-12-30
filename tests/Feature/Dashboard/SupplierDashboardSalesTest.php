<?php

namespace Tests\Feature\Dashboard;

use App\Http\Controllers\DashboardController;
use App\Services\Dashboard\SupplierDashboardOrdersOverviewService;
use App\Services\Dashboard\SupplierDashboardSalesService;
use App\Services\Dashboard\SupplierDashboardSummaryService;
use App\Services\Dashboard\SupplierDashboardTablesService;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class SupplierDashboardSalesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.timezone' => 'Asia/Colombo',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('status');
            $table->softDeletes();
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('supplier_id');
            $table->string('status');
            $table->string('market_code_snapshot');
            $table->string('currency_code_snapshot');
            $table->timestamp('delivered_at')->nullable();
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('supplier_id');
        });
        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost_snapshot', 15, 2);
            $table->decimal('unit_selling_price', 15, 2);
        });
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'Asia/Colombo'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_periods_use_delivery_dates_supplier_item_snapshots_and_distinct_orders(): void
    {
        DB::table('products')->insert([
            ['id' => 1, 'supplier_id' => 1],
            ['id' => 2, 'supplier_id' => 1],
            ['id' => 3, 'supplier_id' => 2],
        ]);
        $this->order(1, 1, '2026-06-15 00:00:00');
        $this->item(1, 1, 3, 20);
        $this->item(1, 2, 2, 15);
        $this->item(1, 3, 9, 999);
        $this->order(2, 1, '2026-06-01 10:00:00');
        $this->item(2, 1, 1, 10);
        $this->order(3, 1, '2026-01-01 10:00:00');
        $this->item(3, 1, 2, 10);
        $this->order(4, 1, '2025-12-31 23:59:59');
        $this->item(4, 1, 1, 5);
        $this->order(5, 2, '2026-06-15 10:00:00');
        $this->item(5, 3, 1, 500);
        $this->order(6, 1, '2026-06-15 10:00:00', 'RETURNED');
        $this->item(6, 1, 1, 500);
        $this->order(7, 1, '2026-06-15 10:00:00', 'DELIVERED', 'my', 'MYR');
        $this->item(7, 1, 1, 500);
        $this->order(8, 1, null);
        $this->item(8, 1, 1, 500);
        $this->order(9, 1, '2026-06-16 00:00:00');
        $this->item(9, 1, 1, 7);
        $this->order(10, 1, '2026-07-01 00:00:00');
        $this->item(10, 1, 1, 8);
        $this->order(11, 1, '2027-01-01 00:00:00');
        $this->item(11, 1, 1, 9);

        $service = app(SupplierDashboardSalesService::class);
        foreach ([
            'today' => [1, 90],
            'month' => [3, 107],
            'year' => [5, 135],
            'all' => [7, 149],
        ] as $period => [$orders, $sales]) {
            $chart = $service->forSupplier(1, $period);
            $this->assertSame($orders, array_sum($chart['orders']), $period);
            $this->assertEquals($sales, array_sum($chart['sales']), $period);
        }

        $today = $service->forSupplier(1, 'today');
        $this->assertSame('00:00', $today['labels'][0]);
        $this->assertSame(1, $today['orders'][0]);
        $this->assertSame(90.0, $today['sales'][0]);
        $otherSupplier = $service->forSupplier(2, 'today');
        $this->assertSame(1, array_sum($otherSupplier['orders']));
        $this->assertEquals(500, array_sum($otherSupplier['sales']));
        $this->assertSame('year', $service->forSupplier(1, 'unexpected')['period']);
    }

    public function test_empty_periods_return_zeroes_without_demo_data(): void
    {
        $service = app(SupplierDashboardSalesService::class);
        foreach (['today', 'month', 'year'] as $period) {
            $chart = $service->forSupplier(1, $period);
            $this->assertSame(0, array_sum($chart['orders']));
            $this->assertEquals(0, array_sum($chart['sales']));
            $this->assertNotEmpty($chart['labels']);
        }
        $this->assertSame([], $service->forSupplier(1, 'all')['labels']);
    }

    public function test_controller_defaults_and_invalid_filters_to_this_year(): void
    {
        $actor = new User;
        Auth::shouldReceive('user')->times(6)->andReturn($actor);
        $overview = Mockery::mock(SupplierDashboardOrdersOverviewService::class);
        $overview->shouldReceive('countsFor')->times(6)->with($actor)->andReturn([]);
        $overview->shouldReceive('supplierPrincipalIdFor')->times(6)->with($actor)->andReturn(1);
        $tables = Mockery::mock(SupplierDashboardTablesService::class);
        $tables->shouldReceive('topSellingProducts')->times(6)->andReturn(new LengthAwarePaginator([], 0, 5));
        $tables->shouldReceive('couriersForSupplier')->times(6)->with(1)->andReturn(collect());
        $controller = new DashboardController(
            $overview,
            app(SupplierDashboardSalesService::class),
            app(SupplierDashboardSummaryService::class),
            $tables,
        );

        foreach ([
            [[], 'year'],
            [['sales_period' => ['invalid']], 'year'],
            [['sales_period' => 'today'], 'today'],
            [['sales_period' => 'this_month'], 'month'],
            [['sales_period' => 'this_year'], 'year'],
            [['sales_period' => 'all_time'], 'all'],
        ] as [$query, $expected]) {
            $data = $controller(Request::create('/dashboard', 'GET', $query))->getData();
            $this->assertSame($expected, $data['salesChart']['period']);
        }
    }

    public function test_dashboard_chart_and_overview_controls_render(): void
    {
        $blade = file_get_contents(resource_path('views/pages/main/dashboard.blade.php'));
        $start = strpos($blade, '<div class="main-content-container');
        $end = strpos($blade, '<div class="col-lg-6 col-xxl-3', $start);
        $html = Blade::render(substr($blade, $start, $end - $start), [
            'ordersOverview' => ['pending' => 4],
            'salesChart' => app(SupplierDashboardSalesService::class)->forSupplier(1, 'year'),
        ]);
        $overview = substr($html, strpos($html, 'Orders Overview'), strpos($html, 'Total Sales') - strpos($html, 'Orders Overview'));
        $this->assertStringNotContainsString('more_vert', $overview);
        $this->assertStringNotContainsString('dropdown-menu', $overview);
        $this->assertStringContainsString('>4</h2>', $overview);
        $this->assertStringContainsString('value="this_year" selected', $html);
        $this->assertStringContainsString('supplier_total_sales_chart', $html);
        $this->assertStringNotContainsString('Delivered orders in Sri Lanka, by delivery date (LKR). Orders without a delivery date are excluded. Not settlement or payment totals.', $html);
        $this->assertStringNotContainsString('this.form.submit()', $html);
    }

    public function test_sales_endpoint_authenticates_and_scopes_all_filters_to_the_supplier(): void
    {
        $this->getJson(route('dashboard.sales'))->assertUnauthorized();

        DB::table('users')->insert([
            ['id' => 1, 'company_id' => 1, 'status' => 'ACTIVE'],
            ['id' => 2, 'company_id' => 2, 'status' => 'ACTIVE'],
        ]);
        DB::table('products')->insert([
            ['id' => 1, 'supplier_id' => 1],
            ['id' => 2, 'supplier_id' => 2],
        ]);
        $this->order(1, 1, '2026-06-15 10:00:00');
        $this->item(1, 1, 2, 20);
        $this->order(2, 1, '2026-01-15 10:00:00');
        $this->item(2, 1, 1, 30);
        $this->order(3, 1, '2025-01-15 10:00:00');
        $this->item(3, 1, 1, 10);
        $this->order(4, 2, '2026-06-15 10:00:00');
        $this->item(4, 2, 1, 999);

        $actor = User::query()->findOrFail(1);
        $actor->setRelation('role', null);
        $company = new Company(['id' => 1, 'status' => 'ACTIVE']);
        $company->setRelation('portal', new Portal(['code' => 'SUPPLIER']));
        $company->setRelation('owner', $actor);
        $actor->setRelation('company', $company);
        $this->actingAs($actor);

        foreach ([
            ['today', 1, 40],
            ['this_month', 1, 40],
            ['this_year', 2, 70],
            ['all_time', 3, 80],
            ['invalid', 2, 70],
            ['month', 2, 70],
        ] as [$period, $orders, $amount]) {
            $response = $this->getJson(route('dashboard.sales', [
                'sales_period' => $period,
                'supplier_id' => 2,
            ]))->assertOk()->assertJsonStructure(['labels', 'orders', 'sales']);
            $this->assertSame($orders, array_sum($response->json('orders')), $period);
            $this->assertEquals($amount, array_sum($response->json('sales')), $period);
            $this->assertSame(['labels', 'orders', 'sales'], array_keys($response->json()));
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }

        foreach ([[], ['sales_period' => ['all_time']]] as $query) {
            $response = $this->getJson(route('dashboard.sales', $query))->assertOk();
            $this->assertSame(2, array_sum($response->json('orders')));
            $this->assertEquals(70, array_sum($response->json('sales')));
        }

        DB::table('users')->where('id', 1)->update(['status' => 'SUSPENDED']);
        $this->getJson(route('dashboard.sales'))->assertForbidden();
    }

    private function order(int $id, int $supplier, ?string $date, string $status = 'DELIVERED', string $market = 'lk', string $currency = 'LKR'): void
    {
        DB::table('orders')->insert([
            'id' => $id,
            'supplier_id' => $supplier,
            'status' => $status,
            'market_code_snapshot' => $market,
            'currency_code_snapshot' => $currency,
            'delivered_at' => $date,
        ]);
    }

    private function item(int $order, int $product, int $quantity, int $cost): void
    {
        DB::table('order_items')->insert([
            'order_id' => $order,
            'product_id' => $product,
            'quantity' => $quantity,
            'unit_cost_snapshot' => $cost,
            'unit_selling_price' => 9999,
        ]);
    }
}
