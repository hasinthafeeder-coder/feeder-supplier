<?php

namespace Tests\Feature\Dashboard;

use App\Services\Dashboard\SupplierDashboardOrdersOverviewService;
use Feeder\Core\Enums\OrderSource;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\Product;
use Feeder\Core\Models\ProductVariant;
use Feeder\Core\Models\User;
use Feeder\Core\Models\UserProfile;
use Feeder\Core\Services\Order\OrderService;
use Feeder\Core\Services\Order\OrderStatusService;
use Feeder\Core\Services\Order\SupplierFulfillmentService;
use Feeder\Core\Services\UuidService;
use Illuminate\Support\Facades\Hash;
use Tests\Support\SetsUpSupplierOrderApiData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class SupplierDashboardOrdersOverviewTest extends TestCase
{
    use SetsUpSupplierOrderApiData;
    use UsesMysqlTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMysqlTestDatabase();
        $this->seedMarketLookups();
        config(['cache.default' => 'array']);
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();

        parent::tearDown();
    }

    public function test_overview_counts_match_workflow_definitions_and_exclude_other_suppliers(): void
    {
        $owner = $this->makeSupplierUser('Dashboard Owner Co');
        $reseller = $this->makeResellerUser();
        $this->assignSupplierToReseller($reseller, $owner);

        $inStock = $this->makeSupplierProductVariant($owner);
        $this->seedStock($owner, $inStock['product']->id, $inStock['variant']->id, 20);

        $oosCatalog = $this->makeSupplierProductVariant($owner);

        $this->createPendingOrder($reseller, $owner, $inStock['variant']->id, 1);
        $hold = $this->createPendingOrder($reseller, $owner, $inStock['variant']->id, 1);
        app(OrderStatusService::class)->transition($hold, OrderStatus::HOLD, $reseller->id);

        $secondInStock = $this->makeSupplierProductVariant($owner);
        $this->seedStock($owner, $secondInStock['product']->id, $secondInStock['variant']->id, 20);

        $fresh = $this->createAndConfirmOrder($reseller, $owner, $inStock['variant']->id, 1);
        $multiItem = $this->createAndConfirmOrderWithItems($reseller, $owner, [
            ['product_variant_id' => $inStock['variant']->id, 'quantity' => 1],
            ['product_variant_id' => $secondInStock['variant']->id, 'quantity' => 1],
        ]);

        $oos = $this->createAndConfirmOrder($reseller, $owner, $oosCatalog['variant']->id, 1);

        $printContext = $this->contextFor($reseller, $owner, $inStock, $this->createAndConfirmOrder(
            $reseller,
            $owner,
            $inStock['variant']->id,
            1,
        ));
        $this->moveToPrint($printContext);

        $printedContext = $this->contextFor($reseller, $owner, $inStock, $this->createAndConfirmOrder(
            $reseller,
            $owner,
            $inStock['variant']->id,
            1,
        ));
        $printed = $this->moveToPrint($printedContext);
        $this->ensurePrintableShipment($printed);
        app(SupplierFulfillmentService::class)->markPrinted(
            $printed->fresh(['shipment', 'fulfillment']),
            $owner->id,
        );

        $packagingContext = $this->contextFor($reseller, $owner, $inStock, $this->createAndConfirmOrder(
            $reseller,
            $owner,
            $inStock['variant']->id,
            1,
        ));
        $this->moveToPackaging($packagingContext);

        $dispatchContext = $this->contextFor($reseller, $owner, $inStock, $this->createAndConfirmOrder(
            $reseller,
            $owner,
            $inStock['variant']->id,
            1,
        ));
        $this->moveToDispatched($dispatchContext);

        $other = $this->makeConfirmedOrderContext(stockQuantity: 5, orderQuantity: 1);
        $this->createPendingOrder($other['reseller'], $other['supplier'], $other['variant']->id, 1);
        $this->moveToPrint($other);
        $otherPackaging = $this->makeConfirmedOrderContext(stockQuantity: 5, orderQuantity: 1);
        $this->moveToPackaging($otherPackaging);
        $otherDispatch = $this->makeConfirmedOrderContext(stockQuantity: 5, orderQuantity: 1);
        $this->moveToDispatched($otherDispatch);
        $this->makeConfirmedOrderContext(stockQuantity: 0, orderQuantity: 1);

        $counts = app(SupplierDashboardOrdersOverviewService::class)->countsFor($owner);

        $this->assertSame([
            'pending' => 1,
            'out_orders' => 2, // fresh + multi-item Fresh order
            'printing' => 2, // PRINT + PRINTED
            'packaging' => 1,
            'dispatch' => 1,
            'out_of_stock' => 1,
        ], $counts);

        $this->assertSame(OrderStatus::CONFIRMED, $fresh->fresh()->status);
        $this->assertSame(OrderStatus::CONFIRMED, $multiItem->fresh()->status);
        $this->assertSame(OrderStatus::CONFIRMED, $oos->fresh()->status);

        $response = $this->actingAs($owner)->get(route('dashboard'));
        $response->assertOk();
        $response->assertSee('Orders Overview', false);
        $response->assertSee('Total Sales', false);
        $response->assertSee('Top Selling Products', false);

        $overview = $this->ordersOverviewSection((string) $response->getContent());
        $this->assertStringNotContainsString('more_vert', $overview);
        $this->assertStringNotContainsString('dropdown-menu', $overview);
        $this->assertOverviewCount($overview, 'Pending', 1);
        $this->assertOverviewCount($overview, 'Out Orders', 2);
        $this->assertOverviewCount($overview, 'Printing', 2);
        $this->assertOverviewCount($overview, 'Packaging', 1);
        $this->assertOverviewCount($overview, 'Dispatch', 1);
        $this->assertOverviewCount($overview, 'Out of Stock', 1);
        $this->assertStringNotContainsString('2554', $overview);
        $this->assertStringNotContainsString('5517', $overview);
        $this->assertStringNotContainsString('5466', $overview);
    }

    public function test_counts_update_when_an_order_moves_through_the_supplier_workflow(): void
    {
        $context = $this->makeConfirmedOrderContext(stockQuantity: 5, orderQuantity: 1);
        $pending = $this->createPendingOrder(
            $context['reseller'],
            $context['supplier'],
            $context['variant']->id,
            1,
        );

        $service = app(SupplierDashboardOrdersOverviewService::class);

        $this->assertSame(1, $service->countsFor($context['supplier'])['pending']);
        $this->assertSame(1, $service->countsFor($context['supplier'])['out_orders']);

        app(OrderStatusService::class)->transition($pending, OrderStatus::CONFIRMED, $context['reseller']->id);

        $afterConfirm = $service->countsFor($context['supplier']);
        $this->assertSame(0, $afterConfirm['pending']);
        $this->assertSame(2, $afterConfirm['out_orders']);

        $context['order'] = $this->moveToPrint($context);
        $afterPrint = $service->countsFor($context['supplier']);
        $this->assertSame(1, $afterPrint['out_orders']);
        $this->assertSame(1, $afterPrint['printing']);

        $this->ensurePrintableShipment($context['order']);
        app(SupplierFulfillmentService::class)->markPrinted(
            $context['order']->fresh(['shipment', 'fulfillment']),
            $context['supplier']->id,
        );
        app(SupplierFulfillmentService::class)->sendToPackaging(
            $context['order']->fresh(),
            $context['supplier']->id,
        );
        $context['order'] = $context['order']->fresh(['fulfillment.items', 'items.variant', 'shipment']);

        $afterPackaging = $service->countsFor($context['supplier']);
        $this->assertSame(0, $afterPackaging['printing']);
        $this->assertSame(1, $afterPackaging['packaging']);

        $fulfillmentService = app(SupplierFulfillmentService::class);
        foreach ($context['order']->items as $item) {
            $barcode = (string) $item->variant->barcode;
            $quantity = (int) $item->quantity;

            for ($i = 0; $i < $quantity; $i++) {
                $fulfillmentService->incrementPackedByBarcode(
                    $context['order']->fresh(),
                    $barcode,
                    $context['supplier']->id,
                );
            }
        }
        $fulfillmentService->completePackaging(
            $context['order']->fresh(),
            $context['supplier']->id,
        );

        $afterDispatch = $service->countsFor($context['supplier']);
        $this->assertSame(0, $afterDispatch['packaging']);
        $this->assertSame(1, $afterDispatch['dispatch']);
    }

    public function test_multiple_order_items_do_not_inflate_order_counts(): void
    {
        $reseller = $this->makeResellerUser();
        $supplier = $this->makeSupplierUser();
        $this->assignSupplierToReseller($reseller, $supplier);

        $first = $this->makeSupplierProductVariant($supplier);
        $second = $this->makeSupplierProductVariant($supplier);
        $this->seedStock($supplier, $first['product']->id, $first['variant']->id, 10);
        $this->seedStock($supplier, $second['product']->id, $second['variant']->id, 10);

        $this->createAndConfirmOrderWithItems($reseller, $supplier, [
            ['product_variant_id' => $first['variant']->id, 'quantity' => 2],
            ['product_variant_id' => $second['variant']->id, 'quantity' => 3],
        ]);

        $counts = app(SupplierDashboardOrdersOverviewService::class)->countsFor($supplier);

        $this->assertSame(1, $counts['out_orders']);
        $this->assertSame(0, $counts['out_of_stock']);
    }

    public function test_out_of_stock_follows_fifo_fresh_order_rules(): void
    {
        $reseller = $this->makeResellerUser();
        $supplier = $this->makeSupplierUser();
        $this->assignSupplierToReseller($reseller, $supplier);

        $catalog = $this->makeSupplierProductVariant($supplier);
        $this->seedStock($supplier, $catalog['product']->id, $catalog['variant']->id, 1);

        $first = $this->createAndConfirmOrder($reseller, $supplier, $catalog['variant']->id, 1);
        $second = $this->createAndConfirmOrder($reseller, $supplier, $catalog['variant']->id, 1);

        $counts = app(SupplierDashboardOrdersOverviewService::class)->countsFor($supplier);

        $this->assertSame(1, $counts['out_orders']);
        $this->assertSame(1, $counts['out_of_stock']);
        $this->assertNotSame($first->id, $second->id);

        $this->seedStock($supplier, $catalog['product']->id, $catalog['variant']->id, 1);

        $afterRestock = app(SupplierDashboardOrdersOverviewService::class)->countsFor($supplier);
        $this->assertSame(2, $afterRestock['out_orders']);
        $this->assertSame(0, $afterRestock['out_of_stock']);
    }

    public function test_employee_sees_company_owner_counts_and_other_companies_remain_isolated(): void
    {
        $context = $this->makeConfirmedOrderContext(stockQuantity: 5, orderQuantity: 1);
        $employee = $this->makeEmployee($context['supplier']);
        $other = $this->makeConfirmedOrderContext(stockQuantity: 5, orderQuantity: 1);

        $ownerCounts = app(SupplierDashboardOrdersOverviewService::class)->countsFor($context['supplier']);
        $employeeCounts = app(SupplierDashboardOrdersOverviewService::class)->countsFor($employee);
        $otherCounts = app(SupplierDashboardOrdersOverviewService::class)->countsFor($other['supplier']);

        $this->assertSame($ownerCounts, $employeeCounts);
        $this->assertSame(1, $ownerCounts['out_orders']);
        $this->assertSame(1, $otherCounts['out_orders']);

        $response = $this->actingAs($employee)->get(route('dashboard'));
        $response->assertOk();
        $overview = $this->ordersOverviewSection((string) $response->getContent());
        $this->assertOverviewCount($overview, 'Out Orders', 1);
    }

    public function test_empty_datasets_display_zero_on_dashboard(): void
    {
        $supplier = $this->makeSupplierUser();

        $counts = app(SupplierDashboardOrdersOverviewService::class)->countsFor($supplier);
        $this->assertSame([
            'pending' => 0,
            'out_orders' => 0,
            'printing' => 0,
            'packaging' => 0,
            'dispatch' => 0,
            'out_of_stock' => 0,
        ], $counts);

        $response = $this->actingAs($supplier)->get(route('dashboard'));
        $response->assertOk();

        $overview = $this->ordersOverviewSection((string) $response->getContent());
        $this->assertOverviewCount($overview, 'Pending', 0);
        $this->assertOverviewCount($overview, 'Out Orders', 0);
        $this->assertOverviewCount($overview, 'Printing', 0);
        $this->assertOverviewCount($overview, 'Packaging', 0);
        $this->assertOverviewCount($overview, 'Dispatch', 0);
        $this->assertOverviewCount($overview, 'Out of Stock', 0);
    }

    public function test_guest_cannot_open_dashboard_and_existing_sections_remain(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));

        $supplier = $this->makeSupplierUser();
        $this->actingAs($supplier)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Orders Overview')
            ->assertSee('Today Total Sale')
            ->assertSee('Paid Orders Count')
            ->assertSee('Couriers');
    }

    /**
     * @param  array{product: Product, variant: ProductVariant}  $catalog
     * @return array{order: Order, supplier: User, reseller: User, variant: ProductVariant, product: Product}
     */
    private function contextFor(User $reseller, User $supplier, array $catalog, Order $order): array
    {
        return [
            'order' => $order,
            'supplier' => $supplier,
            'reseller' => $reseller,
            'variant' => $catalog['variant'],
            'product' => $catalog['product'],
        ];
    }

    private function createPendingOrder(
        User $reseller,
        User $supplier,
        int $variantId,
        int $quantity,
    ): Order {
        $this->mockUniqueSupplierApiOrderNumbers();

        $countryId = $this->countryByIso('LK')->id;
        $phone = '070'.random_int(1000000, 9999999);

        return app(OrderService::class)->create([
            'source' => OrderSource::MANUAL,
            'market_id' => $this->marketByCode('lk')->id,
            'reseller_id' => $reseller->id,
            'reseller_company_id' => $reseller->company_id,
            'supplier_id' => $supplier->id,
            'created_by' => $reseller->id,
            'customer' => [
                'display_name' => 'Dashboard Customer',
                'primary_country_id' => $countryId,
                'primary_phone' => $phone,
                'primary_phone_country_id' => $countryId,
            ],
            'address' => [
                'recipient_name' => 'Dashboard Customer',
                'line1' => '12 Test Street',
                'city_name' => 'Colombo',
                'district_name' => 'Colombo',
                'country_id' => $countryId,
                'full_address_text' => '12 Test Street, Colombo',
            ],
            'items' => [[
                'product_variant_id' => $variantId,
                'quantity' => $quantity,
                'unit_selling_price' => 250,
            ]],
            'discount_amount' => 0,
            'courier_fee_amount' => 350,
        ]);
    }

    private function makeEmployee(User $owner): User
    {
        $employee = User::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $owner->company_id,
            'email' => 'employee-'.str()->uuid().'@feeder.local',
            'phone' => '076'.random_int(1000000, 9999999),
            'password' => Hash::make('password'),
            'user_type' => UserType::EMPLOYEE->value,
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
        ]);

        UserProfile::query()->create([
            'uuid' => UuidService::generate(),
            'user_id' => $employee->id,
            'first_name' => 'Supplier',
            'last_name' => 'Employee',
        ]);

        return $employee->fresh(['company']);
    }

    private function ordersOverviewSection(string $html): string
    {
        $start = strpos($html, 'Orders Overview');
        $this->assertNotFalse($start);

        $end = strpos($html, 'Total Sales', $start);
        $this->assertNotFalse($end);

        return substr($html, $start, $end - $start);
    }

    private function assertOverviewCount(string $overviewHtml, string $label, int $expected): void
    {
        $pattern = '/'.preg_quote($label, '/').'.*?fs-26 fw-bold mb-10 lh-1">([0-9,]+)</s';
        $this->assertSame(
            1,
            preg_match($pattern, $overviewHtml, $matches),
            "Failed to locate Orders Overview count for {$label}"
        );
        $this->assertSame($expected, (int) str_replace(',', '', $matches[1]));
    }
}
