<?php

namespace Tests\Feature\ReorderDesk;

use Feeder\Core\Contracts\Courier\CourierBookingAdapter;
use Feeder\Core\Enums\OrderSource;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\OrderType;
use Feeder\Core\Enums\ShipmentStatus;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Models\Courier;
use Feeder\Core\Models\CourierCity;
use Feeder\Core\Models\CourierMarketPricing;
use Feeder\Core\Models\CourierService;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Product;
use Feeder\Core\Models\ProductVariant;
use Feeder\Core\Models\ReorderDeskAccount;
use Feeder\Core\Models\Role;
use Feeder\Core\Models\Shipment;
use Feeder\Core\Models\SupplierCourierAccount;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Courier\CourierBookingAdapterResolver;
use Feeder\Core\Services\Order\OrderService;
use Feeder\Core\Services\ReorderDesk\ReorderDeskAccess;
use Feeder\Core\Services\UuidService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\SetsUpSupplierOrderApiData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class ManufacturerReorderDeskTest extends TestCase
{
    use SetsUpSupplierOrderApiData;
    use UsesMysqlTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMysqlTestDatabase();
        $this->seedMarketLookups();
        config(['cache.default' => 'array']);
        $this->ensureReorderDeskFoundation();
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();
        parent::tearDown();
    }

    public function test_reorder_desk_user_forms_include_password_confirmation_feedback(): void
    {
        $supplier = $this->makeManagedSupplier();
        $catalog = $this->lockedProduct($supplier);
        $deskUser = $this->makeDeskUser($supplier, [$catalog['product']->id]);

        $this->actingAs($supplier)
            ->get(route('reorder-desk-users.create'))
            ->assertOk()
            ->assertSee('data-password-match-feedback="deskPasswordMatchFeedback"', false)
            ->assertSee('assets/js/password-confirmation-feedback.js', false);

        $this->actingAs($supplier)
            ->get(route('reorder-desk-users.edit', $deskUser->uuid))
            ->assertOk()
            ->assertSee('data-password-match-feedback="deskPasswordMatchFeedback"', false)
            ->assertSee('assets/js/password-confirmation-feedback.js', false);
    }

    public function test_parent_supplier_can_create_and_manage_own_desk_user(): void
    {
        $supplier = $this->makeManagedSupplier();
        $catalog = $this->lockedProduct($supplier);
        $phone = '0771'.random_int(100000, 999999);

        $this->actingAs($supplier)->post(route('reorder-desk-users.store'), [
            'first_name' => 'Desk',
            'last_name' => 'Operator',
            'phone' => $phone,
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
            'product_uuids' => [$catalog['product']->uuid],
        ])->assertRedirect();

        $deskUser = User::query()->where('phone', $phone)->first();
        $this->assertNotNull($deskUser);
        $this->assertTrue(Hash::check('SecretPass123!', $deskUser->password));
        $this->assertSame((int) $supplier->id, (int) $deskUser->reorderDeskAccount->parent_supplier_user_id);
        $this->assertTrue($deskUser->hasPermission('reorder-desk.view'));
        $this->assertFalse($deskUser->hasPermission('dashboard.view'));
        $this->assertFalse($deskUser->hasPermission('orders.view'));

        $this->actingAs($supplier)
            ->put(route('reorder-desk-users.update', $deskUser->uuid), [
                'first_name' => 'Desk',
                'last_name' => 'Updated',
                'phone' => $phone,
                'password' => 'NewSecret123!',
                'password_confirmation' => 'NewSecret123!',
                'product_uuids' => [$catalog['product']->uuid],
            ])
            ->assertRedirect();

        $this->assertTrue(Hash::check('NewSecret123!', $deskUser->fresh()->password));

        $this->actingAs($supplier)
            ->post(route('reorder-desk-users.deactivate', $deskUser->uuid))
            ->assertRedirect();

        $this->assertSame(UserStatus::SUSPENDED, $deskUser->fresh()->status);
    }

    public function test_supplier_cannot_manage_another_suppliers_desk_user(): void
    {
        $supplierA = $this->makeManagedSupplier();
        $supplierB = $this->makeManagedSupplier();
        $catalog = $this->lockedProduct($supplierA);
        $deskUser = $this->makeDeskUser($supplierA, [$catalog['product']->id]);

        $this->actingAs($supplierB)
            ->get(route('reorder-desk-users.show', $deskUser->uuid))
            ->assertNotFound();

        $this->actingAs($supplierB)
            ->put(route('reorder-desk-users.update', $deskUser->uuid), [
                'first_name' => 'Hijack',
                'last_name' => 'Attempt',
                'phone' => $deskUser->phone,
                'product_uuids' => [$catalog['product']->uuid],
            ])
            ->assertNotFound();
    }

    public function test_restricted_desk_user_cannot_access_normal_supplier_features(): void
    {
        $supplier = $this->makeManagedSupplier();
        $catalog = $this->lockedProduct($supplier);
        $deskUser = $this->makeDeskUser($supplier, [$catalog['product']->id]);

        $this->actingAs($deskUser)
            ->get(route('reorder-desk.index'))
            ->assertOk()
            ->assertSee('Manufacturer Reorder Desk');

        $this->actingAs($deskUser)->get(route('dashboard'))->assertRedirect(route('reorder-desk.index'));
        $this->actingAs($deskUser)->get(route('products'))->assertRedirect(route('reorder-desk.index'));
        $this->actingAs($deskUser)->get(route('finance.overview'))->assertRedirect(route('reorder-desk.index'));
        $this->actingAs($deskUser)->get(route('ui.employees.index'))->assertRedirect(route('reorder-desk.index'));
        $this->actingAs($deskUser)->get(route('orders.ui.new'))->assertRedirect(route('reorder-desk.index'));
        $this->actingAs($deskUser)->get(route('reorder-desk-users.index'))->assertRedirect(route('reorder-desk.index'));
        $this->actingAs($deskUser)->get(route('profile.edit'))->assertRedirect(route('reorder-desk.index'));
    }

    public function test_inactive_desk_user_cannot_access_the_desk(): void
    {
        $supplier = $this->makeManagedSupplier();
        $catalog = $this->lockedProduct($supplier);
        $deskUser = $this->makeDeskUser($supplier, [$catalog['product']->id]);
        $deskUser->status = UserStatus::SUSPENDED;
        $deskUser->save();

        $this->actingAs($deskUser->fresh())
            ->get(route('reorder-desk.index'))
            ->assertRedirect(route('login'));
    }

    public function test_search_and_order_are_limited_to_assigned_products(): void
    {
        $context = $this->makeDeskOrderContext();
        $other = $this->lockedProduct($context['supplier']);
        $order = $this->makeHistoricalOrder($context, $other['variant']->id, '0712000001', '0712000002');

        $this->actingAs($context['desk'])
            ->get(route('reorder-desk.search', ['phone' => '0712000001']))
            ->assertOk()
            ->assertDontSee($order->order_number);

        $this->actingAs($context['desk'])
            ->get(route('reorder-desk.search', [
                'phone' => $context['primary_phone'],
                'product_uuids' => [$other['product']->uuid],
            ]))
            ->assertSessionHasErrors('product_uuids');

        $this->actingAs($context['desk'])
            ->post(route('reorder-desk.store'), $this->orderPayload($context, [
                'product_uuid' => $other['product']->uuid,
                'variant_uuid' => $other['variant']->uuid,
            ]))
            ->assertSessionHasErrors('product_uuid');
    }

    public function test_primary_and_secondary_phone_search_and_waybill_search(): void
    {
        $context = $this->makeDeskOrderContext();
        $order = $this->makeHistoricalOrder($context, $context['variant']->id, $context['primary_phone'], $context['secondary_phone']);
        $this->attachWaybill($order, $context['supplier'], 'WB-DESK-1001');

        $this->actingAs($context['desk'])
            ->get(route('reorder-desk.search', ['phone' => '+94 '.substr($context['primary_phone'], 1)]))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee($context['primary_phone']);

        $this->actingAs($context['desk'])
            ->get(route('reorder-desk.search', ['phone' => $context['secondary_phone']]))
            ->assertOk()
            ->assertSee($order->order_number);

        $this->actingAs($context['desk'])
            ->get(route('reorder-desk.search', ['waybill' => 'WB-DESK-1001']))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee('WB-DESK-1001');
    }

    public function test_product_filter_and_unauthorized_item_details_are_hidden(): void
    {
        $context = $this->makeDeskOrderContext();
        $hidden = $this->lockedProduct($context['supplier']);
        $order = $this->makeHistoricalOrderWithItems($context, [
            ['product_variant_id' => $context['variant']->id, 'quantity' => 1, 'unit_selling_price' => 250],
            ['product_variant_id' => $hidden['variant']->id, 'quantity' => 2, 'unit_selling_price' => 250],
        ], $context['primary_phone'], $context['secondary_phone']);

        $this->actingAs($context['desk'])
            ->get(route('reorder-desk.search', [
                'phone' => $context['primary_phone'],
                'product_uuids' => [$context['product']->uuid],
            ]))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee($context['product']->name)
            ->assertDontSee($hidden['product']->name);
    }

    public function test_reorder_prefills_original_details_and_preserves_original_reseller(): void
    {
        $context = $this->makeDeskOrderContext();
        $order = $this->makeHistoricalOrder($context, $context['variant']->id, $context['primary_phone'], $context['secondary_phone']);

        $this->actingAs($context['desk'])
            ->get(route('reorder-desk.reorder', $order->uuid))
            ->assertOk()
            ->assertSee($order->customer_name_snapshot)
            ->assertSee($order->primary_phone_snapshot)
            ->assertSee($order->secondary_phone_snapshot)
            ->assertSee('12 Test Street')
            ->assertSee('Colombo');

        $payload = $this->orderPayload($context, [
            'customer_name' => $order->customer_name_snapshot,
            'primary_phone' => $order->primary_phone_snapshot,
            'secondary_phone' => $order->secondary_phone_snapshot,
            'address_line1' => '99 New Address',
            'city_name' => 'Kandy',
            'district_name' => 'Kandy',
            'quantity' => 3,
        ]);

        $this->actingAs($context['desk'])
            ->post(route('reorder-desk.reorder.store', $order->uuid), $payload)
            ->assertRedirect(route('reorder-desk.index'));

        $created = Order::query()->where('id', '!=', $order->id)->latest('id')->first();
        $this->assertNotNull($created);
        $this->assertSame(OrderStatus::PENDING, $created->status);
        $this->assertSame((int) $context['reseller']->id, (int) $created->reseller_id);
        $this->assertSame((int) $order->id, (int) $order->fresh()->id);
        $this->assertSame('12 Test Street', $order->fresh()->address->line1);
        $this->assertSame('99 New Address', $created->address->line1);
        $this->assertSame(3, (int) $created->items->first()->quantity);
        $this->assertSame(OrderType::REORDER, $created->order_type);
        $this->assertSame(OrderSource::MANUAL, $created->source);
        $this->assertNull($created->confirmed_at);
        $this->assertNotNull($created->shipment);
        $this->assertNotSame($order->shipment?->tracking_number, $created->shipment->tracking_number);
        $this->assertSame(ShipmentStatus::BOOKED, $created->shipment->status);
    }

    public function test_referral_fallback_is_used_only_when_original_reseller_cannot_be_identified(): void
    {
        $context = $this->makeDeskOrderContext();
        $order = $this->makeHistoricalOrder($context, $context['variant']->id, $context['primary_phone'], $context['secondary_phone']);

        $context['reseller']->delete();

        $this->actingAs($context['desk'])
            ->post(route('reorder-desk.reorder.store', $order->uuid), $this->orderPayload($context, [
                'primary_phone' => '0712999001',
                'duplicate_warning_overridden' => 1,
            ]))
            ->assertRedirect(route('reorder-desk.index'));

        $created = Order::query()->latest('id')->first();
        $this->assertSame((int) $context['master']->id, (int) $created->reseller_id);
        $this->assertSame(OrderStatus::PENDING, $created->status);
    }

    public function test_new_order_is_assigned_to_referral_root_and_missing_master_fails_safely(): void
    {
        $context = $this->makeDeskOrderContext();

        $this->actingAs($context['desk'])
            ->post(route('reorder-desk.store'), $this->orderPayload($context, [
                'primary_phone' => '0712888001',
            ]))
            ->assertRedirect(route('reorder-desk.index'));

        $created = Order::query()->latest('id')->first();
        $this->assertSame((int) $context['master']->id, (int) $created->reseller_id);
        $this->assertSame(OrderStatus::PENDING, $created->status);
        $this->assertSame(OrderType::NEW, $created->order_type);
        $this->assertSame(OrderSource::MANUAL, $created->source);
        $this->assertNull($created->cca_id);
        $this->assertNotNull($created->shipment);

        User::query()->where('is_master_reseller', true)->update(['is_master_reseller' => false]);
        DB::table('referral_relationships')->whereNull('deleted_at')->update(['deleted_at' => now()]);

        $this->actingAs($context['desk'])
            ->from(route('reorder-desk.create'))
            ->post(route('reorder-desk.store'), $this->orderPayload($context, [
                'primary_phone' => '0712888002',
                'idempotency_key' => (string) Str::uuid(),
            ]))
            ->assertRedirect(route('reorder-desk.create'))
            ->assertSessionHasErrors('reseller');
    }

    public function test_injected_reseller_and_repeated_submission_are_rejected_or_replayed(): void
    {
        $context = $this->makeDeskOrderContext();
        $payload = $this->orderPayload($context, [
            'primary_phone' => '0712777001',
            'reseller_id' => $context['reseller']->id,
        ]);

        $this->actingAs($context['desk'])
            ->post(route('reorder-desk.store'), $payload)
            ->assertSessionHasErrors('reseller_id');

        unset($payload['reseller_id']);
        $this->actingAs($context['desk'])->post(route('reorder-desk.store'), $payload)->assertRedirect();
        $this->actingAs($context['desk'])->post(route('reorder-desk.store'), $payload)->assertRedirect();

        $this->assertSame(1, Order::query()->where('primary_phone_snapshot', '0712777001')->count());
    }

    public function test_normal_order_creation_still_creates_pending_order(): void
    {
        $reseller = $this->makeResellerUser();
        $supplier = $this->makeSupplierUser();
        $this->assignSupplierToReseller($reseller, $supplier);
        $catalog = $this->lockedProduct($supplier);

        $order = app(OrderService::class)->create([
            'source' => 'MANUAL',
            'market_id' => $this->marketByCode('lk')->id,
            'reseller_id' => $reseller->id,
            'reseller_company_id' => $reseller->company_id,
            'supplier_id' => $supplier->id,
            'created_by' => $reseller->id,
            'customer' => [
                'display_name' => 'Normal Customer',
                'primary_country_id' => $this->countryByIso('LK')->id,
                'primary_phone' => '0712666001',
                'primary_phone_country_id' => $this->countryByIso('LK')->id,
            ],
            'address' => [
                'recipient_name' => 'Normal Customer',
                'line1' => '1 Main Street',
                'city_name' => 'Colombo',
                'country_id' => $this->countryByIso('LK')->id,
            ],
            'items' => [[
                'product_variant_id' => $catalog['variant']->id,
                'quantity' => 1,
                'unit_selling_price' => 250,
            ]],
        ]);

        $this->assertSame(OrderStatus::PENDING, $order->status);
        $this->assertSame((int) $reseller->id, (int) $order->reseller_id);
    }

    public function test_phone_search_lists_multiple_historical_orders_for_the_same_customer(): void
    {
        $context = $this->makeDeskOrderContext();
        $first = $this->makeHistoricalOrder($context, $context['variant']->id, $context['primary_phone'], $context['secondary_phone']);
        $second = $this->makeHistoricalOrderWithItems($context, [[
            'product_variant_id' => $context['variant']->id,
            'quantity' => 2,
            'unit_selling_price' => 250,
        ]], $context['primary_phone'], $context['secondary_phone'], true);

        $this->actingAs($context['desk'])
            ->get(route('reorder-desk.search', ['phone' => $context['primary_phone']]))
            ->assertOk()
            ->assertSee($first->order_number)
            ->assertSee($second->order_number);
    }

    public function test_quantity_and_address_changes_are_validated_on_the_server(): void
    {
        $context = $this->makeDeskOrderContext();
        $order = $this->makeHistoricalOrder($context, $context['variant']->id, $context['primary_phone'], $context['secondary_phone']);

        $this->actingAs($context['desk'])
            ->from(route('reorder-desk.reorder', $order->uuid))
            ->post(route('reorder-desk.reorder.store', $order->uuid), $this->orderPayload($context, [
                'quantity' => 0,
                'address_line1' => '99 New Address',
            ]))
            ->assertSessionHasErrors('quantity');

        $this->actingAs($context['desk'])
            ->from(route('reorder-desk.reorder', $order->uuid))
            ->post(route('reorder-desk.reorder.store', $order->uuid), $this->orderPayload($context, [
                'quantity' => 2,
                'address_line1' => '',
            ]))
            ->assertSessionHasErrors('address_line1');

        $this->assertSame(1, Order::query()->where('customer_id', $order->customer_id)->count());
        $this->assertSame('12 Test Street', $order->fresh()->address->line1);
    }

    public function test_another_suppliers_desk_user_cannot_see_foreign_orders(): void
    {
        $context = $this->makeDeskOrderContext();
        $order = $this->makeHistoricalOrder($context, $context['variant']->id, $context['primary_phone'], $context['secondary_phone']);

        $otherSupplier = $this->makeManagedSupplier();
        $otherCatalog = $this->lockedProduct($otherSupplier);
        $otherDesk = $this->makeDeskUser($otherSupplier, [$otherCatalog['product']->id]);

        $this->actingAs($otherDesk)
            ->get(route('reorder-desk.search', ['phone' => $context['primary_phone']]))
            ->assertOk()
            ->assertDontSee($order->order_number);

        $this->actingAs($otherDesk)
            ->get(route('reorder-desk.reorder', $order->uuid))
            ->assertNotFound();
    }

    public function test_reorder_reuses_historical_courier_and_books_a_new_waybill(): void
    {
        $context = $this->makeDeskOrderContext();
        $other = $this->makeDeskCourierSetup($context['supplier'], 'ALT');
        $order = $this->makeHistoricalOrder($context, $context['variant']->id, $context['primary_phone'], $context['secondary_phone']);
        Shipment::query()->create([
            'order_id' => $order->id,
            'supplier_id' => $context['supplier']->id,
            'courier_id' => $context['courier']['courier']->id,
            'courier_service_id' => $context['courier']['service']->id,
            'courier_city_id' => $context['courier']['city']->id,
            'supplier_courier_account_id' => $context['courier']['account']->id,
            'tracking_number' => 'WB-HIST-9001',
            'weight_snapshot' => 0.5,
            'courier_fee_snapshot' => 600,
            'currency_id' => $order->currency_id,
            'status' => ShipmentStatus::BOOKED,
            'booked_at' => now(),
            'booked_by' => $context['reseller']->id,
        ]);
        $historicalTracking = 'WB-HIST-9001';

        $this->actingAs($context['desk'])
            ->post(route('reorder-desk.reorder.store', $order->uuid), $this->orderPayload($context, [
                'primary_phone' => '0712555001',
                'duplicate_warning_overridden' => 1,
            ]))
            ->assertRedirect(route('reorder-desk.index'));

        $created = Order::query()->where('primary_phone_snapshot', '0712555001')->first();
        $this->assertNotNull($created);
        $this->assertSame(OrderStatus::PENDING, $created->status);
        $this->assertSame(OrderType::REORDER, $created->order_type);
        $this->assertSame((int) $context['reseller']->id, (int) $created->reseller_id);
        $this->assertSame((int) $context['courier']['courier']->id, (int) $created->draft_courier_id);
        $this->assertSame((int) $context['courier']['service']->id, (int) $created->draft_courier_service_id);
        $this->assertNotSame((int) $other['courier']->id, (int) $created->draft_courier_id);
        $this->assertSame(1, $context['courier']['probe']->calls);
        $this->assertSame(0, $other['probe']->calls);
        $this->assertNotNull($created->shipment);
        $this->assertSame($context['courier']['probe']->last_tracking, $created->shipment->tracking_number);
        $this->assertNotSame($historicalTracking, $created->shipment->tracking_number);
        $this->assertSame(1, Shipment::query()->where('order_id', $created->id)->count());
        $this->assertSame($historicalTracking, $order->fresh(['shipment'])->shipment->tracking_number);
        $this->assertNull($created->confirmed_at);
    }

    public function test_new_order_books_only_an_eligible_courier_and_stays_pending(): void
    {
        $context = $this->makeDeskOrderContext();
        $ineligible = Courier::query()->create([
            'code' => 'NOACC'.strtoupper(substr(uniqid(), -4)),
            'name' => 'Unassigned Courier',
            'is_active' => true,
        ]);
        CourierService::query()->create([
            'courier_id' => $ineligible->id,
            'code' => 'COD',
            'name' => 'Cash on Delivery',
            'external_service_id' => 'ext-noacc',
            'is_active' => true,
        ]);
        CourierCity::query()->create([
            'courier_id' => $ineligible->id,
            'district_name' => 'Colombo',
            'city_name' => 'Colombo',
            'external_city_code' => 'CMB-X',
            'external_district_code' => 'COL',
            'is_active' => true,
        ]);
        CourierMarketPricing::query()->create([
            'courier_id' => $ineligible->id,
            'market_id' => $this->marketByCode('lk')->id,
            'currency_id' => $this->marketByCode('lk')->currency_id,
            'first_kg_fee' => 600.00,
            'additional_kg_fee' => 100.00,
            'is_active' => true,
        ]);

        $this->actingAs($context['desk'])
            ->post(route('reorder-desk.store'), $this->orderPayload($context, [
                'primary_phone' => '0712555002',
            ]))
            ->assertRedirect(route('reorder-desk.index'));

        $created = Order::query()->where('primary_phone_snapshot', '0712555002')->first();
        $this->assertNotNull($created);
        $this->assertSame((int) $context['master']->id, (int) $created->reseller_id);
        $this->assertSame(OrderStatus::PENDING, $created->status);
        $this->assertSame(OrderType::NEW, $created->order_type);
        $this->assertSame((int) $context['courier']['courier']->id, (int) $created->draft_courier_id);
        $this->assertNotSame((int) $ineligible->id, (int) $created->draft_courier_id);
        $this->assertSame(1, $context['courier']['probe']->calls);
        $this->assertNotNull($created->shipment);
        $this->assertSame($context['courier']['probe']->last_tracking, $created->shipment->tracking_number);
    }

    public function test_no_eligible_courier_fails_without_creating_an_order(): void
    {
        $context = $this->makeDeskOrderContext();
        $context['courier']['account']->forceFill(['is_active' => false])->save();

        $this->actingAs($context['desk'])
            ->from(route('reorder-desk.create'))
            ->post(route('reorder-desk.store'), $this->orderPayload($context, [
                'primary_phone' => '0712555003',
            ]))
            ->assertRedirect(route('reorder-desk.create'))
            ->assertSessionHasErrors('courier_id');

        $this->assertSame(0, Order::query()->where('primary_phone_snapshot', '0712555003')->count());
        $this->assertSame(0, $context['courier']['probe']->calls);
    }

    public function test_booking_failure_and_timeout_leave_pending_order_without_shipment(): void
    {
        $context = $this->makeDeskOrderContext();
        $this->registerDeskBookingAdapter(
            $context['courier']['courier'],
            $context['courier']['probe'],
            ValidationException::withMessages(['booking' => ['Courier API failed.']]),
        );

        $this->actingAs($context['desk'])
            ->from(route('reorder-desk.create'))
            ->post(route('reorder-desk.store'), $this->orderPayload($context, [
                'primary_phone' => '0712555004',
            ]))
            ->assertRedirect(route('reorder-desk.create'))
            ->assertSessionHasErrors('booking');

        $failed = Order::query()->where('primary_phone_snapshot', '0712555004')->first();
        $this->assertNotNull($failed);
        $this->assertSame(OrderStatus::PENDING, $failed->status);
        $this->assertNull($failed->shipment);
        $this->assertSame(1, $context['courier']['probe']->calls);

        $timeoutContext = $this->makeDeskOrderContext();
        $this->registerDeskBookingAdapter(
            $timeoutContext['courier']['courier'],
            $timeoutContext['courier']['probe'],
            new \RuntimeException('Courier API timeout'),
        );

        $this->actingAs($timeoutContext['desk'])
            ->from(route('reorder-desk.create'))
            ->post(route('reorder-desk.store'), $this->orderPayload($timeoutContext, [
                'primary_phone' => '0712555005',
            ]))
            ->assertRedirect(route('reorder-desk.create'))
            ->assertSessionHasErrors('booking');

        $timedOut = Order::query()->where('primary_phone_snapshot', '0712555005')->first();
        $this->assertNotNull($timedOut);
        $this->assertSame(OrderStatus::PENDING, $timedOut->status);
        $this->assertNull($timedOut->shipment);
    }

    public function test_repeated_submission_does_not_create_a_second_booking(): void
    {
        $context = $this->makeDeskOrderContext();
        $payload = $this->orderPayload($context, [
            'primary_phone' => '0712555006',
        ]);

        $this->actingAs($context['desk'])->post(route('reorder-desk.store'), $payload)->assertRedirect();
        $this->actingAs($context['desk'])->post(route('reorder-desk.store'), $payload)->assertRedirect();

        $this->assertSame(1, Order::query()->where('primary_phone_snapshot', '0712555006')->count());
        $created = Order::query()->where('primary_phone_snapshot', '0712555006')->first();
        $this->assertSame(1, $context['courier']['probe']->calls);
        $this->assertSame(1, Shipment::query()->where('order_id', $created->id)->count());
    }

    public function test_injected_courier_ids_are_rejected(): void
    {
        $context = $this->makeDeskOrderContext();

        $this->actingAs($context['desk'])
            ->post(route('reorder-desk.store'), $this->orderPayload($context, [
                'primary_phone' => '0712555007',
                'courier_id' => $context['courier']['courier']->id,
            ]))
            ->assertSessionHasErrors('courier_id');

        $this->assertSame(0, Order::query()->where('primary_phone_snapshot', '0712555007')->count());
        $this->assertSame(0, $context['courier']['probe']->calls);
    }

    public function test_desk_user_cannot_self_reset_password(): void
    {
        $supplier = $this->makeManagedSupplier();
        $catalog = $this->lockedProduct($supplier);
        $deskUser = $this->makeDeskUser($supplier, [$catalog['product']->id]);

        $this->post(route('password.send'), ['phone' => $deskUser->phone])
            ->assertSessionHasErrors('phone');
    }

    /**
     * @return array<string, mixed>
     */
    private function makeDeskOrderContext(): array
    {
        $supplier = $this->makeManagedSupplier();
        $master = $this->makeResellerUser();
        $reseller = $this->makeResellerUser();
        $this->promoteMaster($master);
        $this->assignSupplierToReseller($master, $supplier);
        $this->assignSupplierToReseller($reseller, $supplier);
        $catalog = $this->lockedProduct($supplier);
        $desk = $this->makeDeskUser($supplier, [$catalog['product']->id]);
        $courier = $this->makeDeskCourierSetup($supplier);

        return [
            'supplier' => $supplier,
            'master' => $master,
            'reseller' => $reseller,
            'desk' => $desk,
            'product' => $catalog['product'],
            'variant' => $catalog['variant'],
            'courier' => $courier,
            'primary_phone' => '0712'.random_int(100000, 999999),
            'secondary_phone' => '0713'.random_int(100000, 999999),
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function makeHistoricalOrder(array $context, int $variantId, string $primary, string $secondary): Order
    {
        return $this->makeHistoricalOrderWithItems($context, [[
            'product_variant_id' => $variantId,
            'quantity' => 1,
            'unit_selling_price' => 250,
        ]], $primary, $secondary);
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  list<array{product_variant_id: int, quantity: int, unit_selling_price: float|int}>  $items
     */
    private function makeHistoricalOrderWithItems(array $context, array $items, string $primary, string $secondary, bool $overrideDuplicate = false): Order
    {
        $this->mockUniqueSupplierApiOrderNumbers();
        $countryId = $this->countryByIso('LK')->id;

        $payload = [
            'source' => 'MANUAL',
            'market_id' => $this->marketByCode('lk')->id,
            'reseller_id' => $context['reseller']->id,
            'reseller_company_id' => $context['reseller']->company_id,
            'supplier_id' => $context['supplier']->id,
            'created_by' => $context['reseller']->id,
            'customer' => [
                'display_name' => 'Desk Customer',
                'primary_country_id' => $countryId,
                'primary_phone' => $primary,
                'primary_phone_country_id' => $countryId,
                'secondary_phone' => $secondary,
                'secondary_phone_country_id' => $countryId,
            ],
            'address' => [
                'recipient_name' => 'Desk Customer',
                'line1' => '12 Test Street',
                'city_name' => 'Colombo',
                'district_name' => 'Colombo',
                'country_id' => $countryId,
                'full_address_text' => '12 Test Street, Colombo',
            ],
            'items' => $items,
            'discount_amount' => 0,
            'courier_fee_amount' => 0,
            'draft_courier_id' => $context['courier']['courier']->id,
            'draft_courier_service_id' => $context['courier']['service']->id,
            'draft_courier_city_id' => $context['courier']['city']->id,
        ];

        if ($overrideDuplicate) {
            $payload['duplicate_warning_overridden'] = true;
        }

        return app(OrderService::class)->create($payload)->fresh(['items', 'address']);
    }

    /**
     * @return array{
     *     courier: Courier,
     *     service: CourierService,
     *     city: CourierCity,
     *     kandy: CourierCity,
     *     account: SupplierCourierAccount,
     *     probe: object{calls: int, last_tracking: ?string}
     * }
     */
    private function makeDeskCourierSetup(User $supplier, string $codePrefix = 'DSK'): array
    {
        $courier = Courier::query()->create([
            'code' => $codePrefix.strtoupper(substr(uniqid(), -5)),
            'name' => 'Desk Courier '.$codePrefix,
            'is_active' => true,
        ]);

        $service = CourierService::query()->create([
            'courier_id' => $courier->id,
            'code' => 'COD',
            'name' => 'Cash on Delivery',
            'external_service_id' => 'ext-cod-'.$courier->id,
            'is_active' => true,
        ]);

        $city = CourierCity::query()->create([
            'courier_id' => $courier->id,
            'district_name' => 'Colombo',
            'city_name' => 'Colombo',
            'external_city_code' => 'CMB',
            'external_district_code' => 'COL',
            'is_active' => true,
        ]);

        $kandy = CourierCity::query()->create([
            'courier_id' => $courier->id,
            'district_name' => 'Kandy',
            'city_name' => 'Kandy',
            'external_city_code' => 'KDY',
            'external_district_code' => 'KAN',
            'is_active' => true,
        ]);

        CourierMarketPricing::query()->create([
            'courier_id' => $courier->id,
            'market_id' => $this->marketByCode('lk')->id,
            'currency_id' => $this->marketByCode('lk')->currency_id,
            'first_kg_fee' => 600.00,
            'additional_kg_fee' => 100.00,
            'is_active' => true,
        ]);

        $account = SupplierCourierAccount::query()->create([
            'supplier_id' => $supplier->id,
            'courier_id' => $courier->id,
            'account_label' => 'Desk Account '.$courier->id,
            'credentials_encrypted' => Crypt::encryptString(json_encode(['api_key' => 'secret'], JSON_THROW_ON_ERROR)),
            'is_active' => true,
            'is_default' => true,
        ]);

        $probe = (object) ['calls' => 0, 'last_tracking' => null];
        $this->registerDeskBookingAdapter($courier, $probe);

        return [
            'courier' => $courier,
            'service' => $service,
            'city' => $city,
            'kandy' => $kandy,
            'account' => $account,
            'probe' => $probe,
        ];
    }

    /**
     * @param  object{calls: int, last_tracking: ?string}  $probe
     */
    private function registerDeskBookingAdapter(Courier $courier, object $probe, ?\Throwable $failure = null): void
    {
        app(CourierBookingAdapterResolver::class)->register($courier->code, new class($probe, $failure) implements CourierBookingAdapter
        {
            public function __construct(
                private readonly object $probe,
                private readonly ?\Throwable $failure,
            ) {}

            public function book(
                Order $order,
                Courier $courier,
                CourierService $service,
                CourierCity $city,
                ?SupplierCourierAccount $account,
                float $weightKg,
                float $courierFee,
            ): array {
                $this->probe->calls++;

                if ($this->failure !== null) {
                    throw $this->failure;
                }

                $tracking = 'WB-DESK-'.$order->id.'-'.$this->probe->calls;
                $this->probe->last_tracking = $tracking;

                return ['tracking_number' => $tracking];
            }
        });
    }

    private function attachWaybill(Order $order, User $supplier, string $waybill): void
    {
        $setup = $this->ensurePrintableShipment($order);
        $setup->forceFill(['tracking_number' => $waybill])->save();
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function orderPayload(array $context, array $overrides = []): array
    {
        return array_merge([
            'customer_name' => 'Desk Customer',
            'primary_phone' => $context['primary_phone'],
            'secondary_phone' => $context['secondary_phone'],
            'address_line1' => '12 Test Street',
            'city_name' => 'Colombo',
            'district_name' => 'Colombo',
            'product_uuid' => $context['product']->uuid,
            'variant_uuid' => $context['variant']->uuid,
            'quantity' => 1,
            'selected_selling_price' => 250,
            'idempotency_key' => (string) Str::uuid(),
        ], $overrides);
    }

    /**
     * @return array{product: Product, variant: ProductVariant}
     */
    private function lockedProduct(User $supplier): array
    {
        $catalog = $this->makeSupplierProductVariant($supplier);
        $catalog['product']->forceFill(['price_locked' => true])->save();

        return $catalog;
    }

    private function makeManagedSupplier(): User
    {
        $supplier = $this->makeSupplierUser('Desk Supplier '.Str::upper(Str::random(4)));
        $role = $this->ownerRole();
        $supplier->forceFill(['role_id' => $role->id])->save();

        return $supplier->fresh(['company', 'role']);
    }

    /**
     * @param  list<int>  $productIds
     */
    private function makeDeskUser(User $supplier, array $productIds): User
    {
        $phone = '0775'.random_int(100000, 999999);
        $role = Role::query()
            ->where('slug', ReorderDeskAccess::ROLE_SLUG)
            ->whereHas('portal', fn ($query) => $query->where('code', 'SUPPLIER'))
            ->firstOrFail();

        $user = User::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $supplier->company_id,
            'role_id' => $role->id,
            'email' => $phone.'@reorder-desk.supplier.local',
            'phone' => $phone,
            'password' => Hash::make('password'),
            'user_type' => 'EMPLOYEE',
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
        ]);

        $account = ReorderDeskAccount::query()->create([
            'uuid' => UuidService::generate(),
            'user_id' => $user->id,
            'parent_supplier_user_id' => $supplier->id,
            'company_id' => $supplier->company_id,
        ]);
        $account->products()->sync($productIds);

        return $user->fresh(['role', 'company', 'reorderDeskAccount']);
    }

    private function promoteMaster(User $master): void
    {
        User::query()->where('is_master_reseller', true)->update(['is_master_reseller' => false]);
        $master->forceFill(['is_master_reseller' => true])->save();
    }

    private function ownerRole(): Role
    {
        $portal = Portal::query()->where('code', 'SUPPLIER')->firstOrFail();

        return Role::query()->firstOrCreate(
            ['portal_id' => $portal->id, 'slug' => 'owner'],
            [
                'uuid' => UuidService::generate(),
                'name' => 'Owner',
                'is_system' => true,
            ]
        );
    }

    private function ensureReorderDeskFoundation(): void
    {
        $portal = Portal::query()->firstOrCreate(
            ['code' => 'SUPPLIER'],
            [
                'uuid' => UuidService::generate(),
                'name' => 'Supplier',
                'is_active' => true,
            ]
        );

        $owner = $this->ownerRole();
        $desk = Role::query()->firstOrCreate(
            ['portal_id' => $portal->id, 'slug' => ReorderDeskAccess::ROLE_SLUG],
            [
                'uuid' => UuidService::generate(),
                'name' => 'Reorder Desk',
                'is_system' => true,
            ]
        );

        $management = [
            'reorder-desk-users.view',
            'reorder-desk-users.create',
            'reorder-desk-users.update',
            'reorder-desk-users.activate',
            'reorder-desk-users.deactivate',
        ];
        $deskPermissions = ['reorder-desk.view', 'reorder-desk.create'];

        foreach ([...$management, ...$deskPermissions] as $slug) {
            $permission = Permission::query()->firstOrCreate(
                ['portal_id' => $portal->id, 'slug' => $slug],
                [
                    'uuid' => UuidService::generate(),
                    'module' => 'Reorder Desk',
                    'group' => 'Manufacturer Reorder Desk',
                    'name' => $slug,
                ]
            );

            if (in_array($slug, $management, true)) {
                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $owner->id,
                    'permission_id' => $permission->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if (in_array($slug, $deskPermissions, true)) {
                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $desk->id,
                    'permission_id' => $permission->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
}
