<?php

namespace Tests\Feature\Order;

use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Models\Courier;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Support\SetsUpSupplierOrderApiData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class SupplierOrderTrackingTest extends TestCase
{
    use SetsUpSupplierOrderApiData;
    use UsesMysqlTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMysqlTestDatabase();
        $this->seedMarketLookups();
        config([
            'services.curfox.base_url' => 'https://v2-dashboards.api.curfox.com',
            'services.curfox.tenant' => 'royalexpress',
        ]);
        $this->allowPermissions([
            'orders.view',
            'orders.return',
            'orders.pack',
            'orders.send-to-print',
            'orders.print',
            'orders.send-to-packing',
        ]);
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();

        parent::tearDown();
    }

    public function test_dispatch_orders_ui_and_api_expose_track_order_only_for_supported_dispatched_orders(): void
    {
        $royal = $this->makeCourier('ROYAL', 'Royal Express');
        $transExpress = $this->makeCourier('TRANSEXPRESS', 'TransExpress');
        $fardar = $this->makeCourier('FARDAR', 'Fardar Express');

        $context = $this->makeConfirmedOrderContext(stockQuantity: 10, orderQuantity: 1);
        $eligible = $this->moveToDispatched($context);
        $eligible->shipment->update([
            'courier_id' => $royal->id,
            'tracking_number' => 'RA06157081',
        ]);

        $eligibleTeCtx = $this->makeConfirmedOrderContext(
            stockQuantity: 10,
            orderQuantity: 1,
            supplier: $context['supplier'],
        );
        $eligibleTe = $this->moveToDispatched($eligibleTeCtx);
        $eligibleTe->shipment->update([
            'courier_id' => $transExpress->id,
            'tracking_number' => 'STLBGsjdg8m00017',
        ]);

        $unsupportedCtx = $this->makeConfirmedOrderContext(
            stockQuantity: 10,
            orderQuantity: 1,
            supplier: $context['supplier'],
        );
        $unsupported = $this->moveToDispatched($unsupportedCtx);
        $unsupported->shipment->update([
            'courier_id' => $fardar->id,
            'tracking_number' => 'FD06157082',
        ]);

        $noWaybillCtx = $this->makeConfirmedOrderContext(
            stockQuantity: 10,
            orderQuantity: 1,
            supplier: $context['supplier'],
        );
        $noWaybill = $this->moveToDispatched($noWaybillCtx);
        $noWaybill->shipment->update([
            'courier_id' => $royal->id,
            'tracking_number' => null,
        ]);

        $this->actingAs($context['supplier'])
            ->get(route('orders.ui.dispatch'))
            ->assertOk()
            ->assertSee('id="dispatchOrderTrackingModal"', false)
            ->assertSee('data-order-tracking-base=', false);

        $response = $this->actingAs($context['supplier'])
            ->getJson(route('orders.dispatch.index', ['status' => 'DISPATCHED']))
            ->assertOk();

        $rows = collect($response->json('data'));

        $this->assertTrue((bool) $rows->firstWhere('id', $eligible->id)['can_track_order']);
        $this->assertTrue((bool) $rows->firstWhere('id', $eligibleTe->id)['can_track_order']);
        $this->assertFalse((bool) $rows->firstWhere('id', $unsupported->id)['can_track_order']);
        $this->assertFalse((bool) $rows->firstWhere('id', $noWaybill->id)['can_track_order']);
    }

    public function test_supplier_can_fetch_live_tracking_and_erp_status_remains_unchanged(): void
    {
        Http::fake([
            'https://v2-dashboards.api.curfox.com/api/public/order/tracking-info' => Http::response([
                'data' => [
                    'timeline' => [
                        [
                            'status' => [
                                'name' => 'CONFIRMED',
                                'color' => '#1D4ED8',
                                'icon' => 'CheckSquareIcon',
                            ],
                            'date_time' => '2026-12-11T05:17:04.000000Z',
                            'date_time_ago' => '23 minutes ago',
                            'user' => [
                                'first_name' => 'Trend Lanka',
                                'last_name' => '-',
                            ],
                            'proofs' => [],
                        ],
                    ],
                    'order' => [
                        'waybill_number' => 'RA06157081',
                        'weight' => 1,
                        'cod' => 1790,
                        'customer_name' => 'Kumuduni Bandara',
                        'merchant' => 'Feeder.lk Dropshipping',
                    ],
                ],
            ], 200),
        ]);

        $royal = $this->makeCourier('ROYAL', 'Royal Express');
        $context = $this->makeConfirmedOrderContext(stockQuantity: 5, orderQuantity: 1);
        $order = $this->moveToDispatched($context);
        $order->shipment->update([
            'courier_id' => $royal->id,
            'tracking_number' => 'RA06157081',
        ]);

        $this->actingAs($context['supplier'])
            ->getJson(route('orders.tracking', ['order' => $order->uuid]))
            ->assertOk()
            ->assertJsonPath('data.order.order_number', $order->order_number)
            ->assertJsonPath('data.order.erp_status', OrderStatus::DISPATCHED->value)
            ->assertJsonPath('data.tracking.tracking_number', 'RA06157081')
            ->assertJsonPath('data.tracking.courier_name', 'Royal Express')
            ->assertJsonPath('data.tracking.current_status', 'CONFIRMED');

        $this->assertSame(OrderStatus::DISPATCHED, $order->fresh()->status);
    }

    public function test_supplier_cross_tenant_access_and_tampered_identifiers_are_denied(): void
    {
        Http::fake();

        $royal = $this->makeCourier('ROYAL', 'Royal Express');

        $ownerContext = $this->makeConfirmedOrderContext(stockQuantity: 5, orderQuantity: 1);
        $ownerOrder = $this->moveToDispatched($ownerContext);
        $ownerOrder->shipment->update([
            'courier_id' => $royal->id,
            'tracking_number' => 'RA06157088',
        ]);

        $otherSupplier = $this->makeSupplierUser();

        $this->actingAs($otherSupplier)
            ->getJson(route('orders.tracking', [
                'order' => $ownerOrder->uuid,
                'tracking_number' => 'RA06157088',
                'courier' => 'ROYAL',
            ]))
            ->assertNotFound();

        $this->actingAs($ownerContext['supplier'])
            ->getJson(route('orders.tracking', ['order' => (string) Str::uuid()]))
            ->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_supplier_ineligible_orders_and_provider_errors_are_handled_gracefully(): void
    {
        $royal = $this->makeCourier('ROYAL', 'Royal Express');
        $fardar = $this->makeCourier('FARDAR', 'Fardar Express');

        $context = $this->makeConfirmedOrderContext(stockQuantity: 10, orderQuantity: 1);
        $noWaybill = $this->moveToDispatched($context);
        $noWaybill->shipment->update([
            'courier_id' => $royal->id,
            'tracking_number' => null,
        ]);

        $unsupportedCtx = $this->makeConfirmedOrderContext(
            stockQuantity: 10,
            orderQuantity: 1,
            supplier: $context['supplier'],
        );
        $unsupported = $this->moveToDispatched($unsupportedCtx);
        $unsupported->shipment->update([
            'courier_id' => $fardar->id,
            'tracking_number' => 'FD0001',
        ]);

        $eligibleCtx = $this->makeConfirmedOrderContext(
            stockQuantity: 10,
            orderQuantity: 1,
            supplier: $context['supplier'],
        );
        $eligible = $this->moveToDispatched($eligibleCtx);
        $eligible->shipment->update([
            'courier_id' => $royal->id,
            'tracking_number' => 'RA0002',
        ]);

        Http::fake();

        $this->actingAs($context['supplier'])
            ->getJson(route('orders.tracking', ['order' => $noWaybill->uuid]))
            ->assertStatus(422);

        $this->actingAs($context['supplier'])
            ->getJson(route('orders.tracking', ['order' => $unsupported->uuid]))
            ->assertStatus(422);

        Http::assertNothingSent();

        Http::fake(function (): void {
            throw new ConnectionException('cURL error 28: Operation timed out');
        });

        $this->actingAs($context['supplier'])
            ->getJson(route('orders.tracking', ['order' => $eligible->uuid]))
            ->assertStatus(504)
            ->assertJsonPath('category', 'timeout')
            ->assertJsonPath('retryable', true);
    }

    public function test_supplier_can_fetch_live_transexpress_tracking_and_cross_supplier_is_denied(): void
    {
        Http::fake([
            'https://portal.transexpress.lk/api/tracking' => Http::response([
                'data' => [
                    'waybill_id' => 'STLBGsjdg8m00017',
                    'customer_name' => 'Secret Customer',
                    'customer_phone_no' => '0112555555',
                    'current_status' => 'In Transit',
                    'status_history' => [
                        [
                            'name' => 'In Transit',
                            'remarks' => 'Dispatched to hub',
                            'added_date' => '2026-12-11T06:00:00.000000Z',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $transExpress = $this->makeCourier('TRANSEXPRESS', 'TransExpress');
        $context = $this->makeConfirmedOrderContext(stockQuantity: 10, orderQuantity: 1);
        $order = $this->moveToDispatched($context);
        $order->shipment->update([
            'courier_id' => $transExpress->id,
            'tracking_number' => 'STLBGsjdg8m00017',
        ]);

        $otherSupplier = $this->makeSupplierUser();

        $this->actingAs($context['supplier'])
            ->getJson(route('orders.tracking', ['order' => $order->uuid]))
            ->assertOk()
            ->assertJsonPath('data.order.erp_status', OrderStatus::DISPATCHED->value)
            ->assertJsonPath('data.tracking.tracking_number', 'STLBGsjdg8m00017')
            ->assertJsonPath('data.tracking.courier_code', 'TRANSEXPRESS')
            ->assertJsonPath('data.tracking.current_status', 'In Transit')
            ->assertJsonPath('data.tracking.events.0.remarks', 'Dispatched to hub');

        $this->actingAs($otherSupplier)
            ->getJson(route('orders.tracking', ['order' => $order->uuid]))
            ->assertNotFound();

        $this->assertSame(OrderStatus::DISPATCHED, $order->fresh()->status);
    }

    private function makeCourier(string $code, string $name): Courier
    {
        return Courier::query()->updateOrCreate(
            ['code' => $code],
            [
                'uuid' => (string) Str::uuid(),
                'name' => $name,
                'is_active' => true,
            ]
        );
    }
}
