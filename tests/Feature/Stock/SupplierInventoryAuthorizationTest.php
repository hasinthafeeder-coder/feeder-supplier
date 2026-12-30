<?php

namespace Tests\Feature\Stock;

use App\Models\User;
use Feeder\Core\Authorization\Services\PermissionService;
use Feeder\Core\Models\GoodsReceivedNote;
use Feeder\Core\Models\ProductVariant;
use Feeder\Core\Services\GoodsReceivedNoteService;
use Feeder\Core\Services\StockService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class SupplierInventoryAuthorizationTest extends TestCase
{
    private array $allowedPermissions = ['grns.view', 'grns.create', 'grns.update', 'grns.delete', 'stock.view'];

    protected function setUp(): void
    {
        parent::setUp();

        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is required for isolated Inventory tests.');
        }

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.foreign_key_constraints' => false,
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::connection()->getPdo()->sqliteCreateFunction('GREATEST', max(...), -1);
        $this->createSchema();

        $permissions = Mockery::mock(PermissionService::class);
        $permissions->shouldReceive('hasPermission')->andReturnUsing(
            fn ($user, string $permission) => in_array($permission, $this->allowedPermissions, true)
        );
        $this->app->instance(PermissionService::class, $permissions);
    }

    public function test_owner_can_create_update_and_delete_grn_with_stock_and_cost_changes(): void
    {
        [$owner, , $variant] = $this->makeCompany('owner');
        $payload = $this->payload($variant, 12, 2, '10.00');

        $this->actingAs($owner)->get(route('grns.create'))->assertOk()->assertSee('Create GRN');
        $this->actingAs($owner)->post(route('grns.store'), $payload)->assertRedirect();
        $grn = GoodsReceivedNote::query()->sole();
        $this->assertSame(10, app(StockService::class)->remainingStockForVariant($variant));
        $this->assertSame('10.00', ProductVariant::query()->findOrFail($variant)->cost);

        $this->actingAs($owner)->get(route('grns.edit', $grn))->assertOk()->assertSee('Edit GRN');
        $this->actingAs($owner)->put(route('grns.update', $grn), $this->payload($variant, 8, 1, '12.50'))->assertRedirect();
        $item = $grn->items()->sole();
        $this->assertSame(8, $item->received_quantity);
        $this->assertSame(1, $item->damaged_quantity);
        $this->assertSame('12.50', $item->unit_cost);
        $this->assertSame(7, app(StockService::class)->remainingStockForVariant($variant));
        $this->assertSame('12.50', ProductVariant::query()->findOrFail($variant)->cost);

        $this->actingAs($owner)->delete(route('grns.destroy', $grn))->assertRedirect();
        $this->assertSoftDeleted('goods_received_notes', ['id' => $grn->id]);
        $this->assertSame(0, app(StockService::class)->remainingStockForVariant($variant));
    }

    public function test_employee_is_view_only_even_with_mutation_permissions_and_cannot_change_stock(): void
    {
        [$owner, $employee, $ownerVariant, $employeeVariant] = $this->makeCompany('shared');
        $grn = $this->createGrn($employee, $employeeVariant, 10, '4.00');
        $before = $grn->items()->sole()->toArray();
        $stock = app(StockService::class)->remainingStockForVariant($employeeVariant);

        $this->actingAs($employee)->get(route('grns.index'))->assertOk()
            ->assertSee($grn->grn_number)
            ->assertDontSee('data-bs-title="Edit GRN"', false)
            ->assertDontSee('data-bs-title="Delete"', false)
            ->assertDontSee('href="'.route('grns.create').'"', false)
            ->assertSee('GRNs are view-only');
        $this->actingAs($employee)->get(route('grns.show', $grn))->assertOk()
            ->assertDontSee('Edit GRN')->assertSee('GRNs are view-only');
        $this->actingAs($employee)->get(route('grns.create'))->assertForbidden();
        $this->actingAs($employee)->post(route('grns.store'), $this->payload($employeeVariant, 5, 0, '8.00'))->assertForbidden();
        $this->actingAs($employee)->get(route('grns.edit', $grn))->assertForbidden();
        $this->actingAs($employee)->put(route('grns.update', $grn), $this->payload($employeeVariant, 1, 0, '0.01'))->assertForbidden();
        $this->actingAs($employee)->delete(route('grns.destroy', $grn))->assertForbidden();

        $this->assertSame($before, $grn->fresh()->items()->sole()->toArray());
        $this->assertSame($stock, app(StockService::class)->remainingStockForVariant($employeeVariant));
        $this->assertSame('4.00', ProductVariant::query()->findOrFail($employeeVariant)->cost);
        $this->assertSame(1, GoodsReceivedNote::query()->count());

        $this->actingAs($owner)->get(route('grns.edit', $grn))->assertOk()->assertSee('shared-employee-product');
        $this->actingAs($owner)->put(route('grns.update', $grn), $this->payload($employeeVariant, 7, 0, '6.00'))->assertRedirect();
        $this->assertSame(7, app(StockService::class)->remainingStockForVariant($employeeVariant));
        $this->assertSame($owner->id, DB::table('product_variants')->where('id', $employeeVariant)->value('updated_by'));
        $this->assertSame(0, app(StockService::class)->remainingStockForVariant($ownerVariant));
    }

    public function test_cross_company_records_and_variants_cannot_be_accessed_or_mutated(): void
    {
        [$owner, , $ownVariant] = $this->makeCompany('first');
        [$otherOwner, , $foreignVariant] = $this->makeCompany('second');
        $foreign = $this->createGrn($otherOwner, $foreignVariant, 9, '5.00');
        $own = $this->createGrn($owner, $ownVariant, 4, '3.00');
        $before = $foreign->items()->sole()->toArray();
        $ownBefore = $own->items()->sole()->toArray();

        $this->actingAs($owner)->get(route('grns.show', $foreign))->assertForbidden();
        $this->actingAs($owner)->get(route('grns.edit', $foreign))->assertForbidden();
        $this->actingAs($owner)->put(route('grns.update', $foreign), $this->payload($foreignVariant, 1, 0, '0.01'))->assertForbidden();
        $this->actingAs($owner)->delete(route('grns.destroy', $foreign))->assertForbidden();
        $this->actingAs($owner)->post(route('grns.store'), $this->payload($foreignVariant, 2, 0, '1.00'))
            ->assertSessionHasErrors('items.0.product_variant_id');
        $this->actingAs($owner)->put(route('grns.update', $own), $this->payload($foreignVariant, 2, 0, '1.00'))
            ->assertSessionHasErrors('items.0.product_variant_id');

        $this->assertSame($before, $foreign->fresh()->items()->sole()->toArray());
        $this->assertSame($ownBefore, $own->fresh()->items()->sole()->toArray());
        $this->assertSame(9, app(StockService::class)->remainingStockForVariant($foreignVariant));
        $this->assertSame(4, app(StockService::class)->remainingStockForVariant($ownVariant));
        $this->assertSame(2, GoodsReceivedNote::query()->count());
    }

    public function test_owner_still_requires_the_existing_mutation_permission(): void
    {
        [$owner, , $variant] = $this->makeCompany('permission');
        $this->allowedPermissions = ['grns.view', 'stock.view'];

        $this->actingAs($owner)->post(route('grns.store'), $this->payload($variant, 2, 0, '1.00'))->assertForbidden();
        $this->assertSame(0, GoodsReceivedNote::query()->count());
    }

    public function test_inventory_lists_do_not_expose_other_companies(): void
    {
        [$owner, $employee, $ownerVariant, $employeeVariant] = $this->makeCompany('shared-list');
        [$other, , $foreignVariant] = $this->makeCompany('foreign-list');
        $ownGrn = $this->createGrn($owner, $ownerVariant, 4, '3.00');
        $employeeGrn = $this->createGrn($employee, $employeeVariant, 5, '4.00');
        $foreignGrn = $this->createGrn($other, $foreignVariant, 6, '5.00');

        $this->actingAs($owner)->get(route('grns.index'))->assertOk()
            ->assertSee($ownGrn->grn_number)->assertSee($employeeGrn->grn_number)->assertDontSee($foreignGrn->grn_number);
        $this->actingAs($employee)->get(route('grns.index'))->assertOk()
            ->assertSee($employeeGrn->grn_number)->assertDontSee($ownGrn->grn_number)->assertDontSee($foreignGrn->grn_number);
        $this->actingAs($owner)->get(route('stock.index'))->assertOk()
            ->assertSee('shared-list-product')->assertSee('shared-list-employee-product')->assertDontSee('foreign-list-product');
        $this->actingAs($employee)->get(route('stock.index'))->assertOk()
            ->assertSee('shared-list-employee-product')->assertDontSee('shared-list-product')->assertDontSee('foreign-list-product');
    }

    public function test_missing_owner_fails_closed_even_for_owner_typed_user(): void
    {
        [$owner, , $variant] = $this->makeCompany('missing');
        DB::table('companies')->where('id', $owner->company_id)->update(['owner_user_id' => null]);
        $owner->unsetRelation('company');

        $this->actingAs($owner)->post(route('grns.store'), $this->payload($variant, 2, 0, '1.00'))->assertForbidden();
        $this->assertSame(0, GoodsReceivedNote::query()->count());
    }

    /**
     * @return array{User, User, int, int}
     */
    private function makeCompany(string $prefix): array
    {
        $companyId = DB::table('companies')->insertGetId([
            'portal_id' => 1,
            'name' => $prefix,
            'status' => 'ACTIVE',
        ]);
        $ownerId = DB::table('users')->insertGetId([
            'uuid' => $prefix.'-owner', 'company_id' => $companyId, 'user_type' => 'OWNER',
            'status' => 'ACTIVE', 'email' => $prefix.'@example.test',
        ]);
        $employeeId = DB::table('users')->insertGetId([
            'uuid' => $prefix.'-employee', 'company_id' => $companyId, 'user_type' => 'EMPLOYEE',
            'status' => 'ACTIVE', 'email' => $prefix.'-employee@example.test',
        ]);
        DB::table('companies')->where('id', $companyId)->update(['owner_user_id' => $ownerId]);

        $makeVariant = function (int $supplierId, string $name): int {
            $productId = DB::table('products')->insertGetId([
                'uuid' => $name, 'supplier_id' => $supplierId, 'name' => $name, 'status' => 'ACTIVE',
            ]);

            return DB::table('product_variants')->insertGetId([
                'uuid' => $name.'-variant', 'product_id' => $productId, 'name' => 'Standard',
                'barcode' => $name.'-barcode', 'cost' => '1.00', 'is_active' => true, 'sort_order' => 0,
            ]);
        };

        return [
            User::query()->findOrFail($ownerId),
            User::query()->findOrFail($employeeId),
            $makeVariant($ownerId, $prefix.'-product'),
            $makeVariant($employeeId, $prefix.'-employee-product'),
        ];
    }

    private function payload(int $variantId, int $received, int $damaged, string $cost): array
    {
        return [
            'received_date' => '2026-01-01',
            'items' => [[
                'product_id' => DB::table('product_variants')->where('id', $variantId)->value('product_id'),
                'product_variant_id' => $variantId,
                'received_quantity' => $received,
                'damaged_quantity' => $damaged,
                'unit_cost' => $cost,
            ]],
        ];
    }

    private function createGrn(User $supplier, int $variant, int $quantity, string $cost): GoodsReceivedNote
    {
        return app(GoodsReceivedNoteService::class)->createGrn(
            $supplier->id,
            ['received_date' => '2026-01-01'],
            $this->payload($variant, $quantity, 0, $cost)['items'],
        );
    }

    private function createSchema(): void
    {
        Schema::create('portals', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
        });
        DB::table('portals')->insert(['id' => 1, 'code' => 'SUPPLIER']);
        Schema::create('companies', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('portal_id'); $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('operation_market_id')->nullable(); $table->string('name'); $table->string('status');
            $table->timestamps(); $table->softDeletes();
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id(); $table->string('uuid'); $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('role_id')->nullable(); $table->string('user_type'); $table->string('status');
            $table->string('email'); $table->string('phone')->nullable(); $table->timestamps(); $table->softDeletes();
        });
        Schema::create('user_profiles', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('user_id'); $table->string('first_name')->nullable();
            $table->string('last_name')->nullable(); $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->id(); $table->string('uuid'); $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('category_id')->nullable(); $table->unsignedBigInteger('market_id')->nullable();
            $table->string('name'); $table->string('status'); $table->timestamps(); $table->softDeletes();
        });
        Schema::create('product_variants', function (Blueprint $table): void {
            $table->id(); $table->string('uuid'); $table->unsignedBigInteger('product_id'); $table->string('name');
            $table->string('barcode'); $table->decimal('cost', 12, 2); $table->boolean('is_active');
            $table->integer('sort_order'); $table->unsignedBigInteger('updated_by')->nullable(); $table->timestamps();
        });
        Schema::create('product_images', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('product_id'); $table->integer('sort_order')->default(0);
        });
        Schema::create('goods_received_notes', function (Blueprint $table): void {
            $table->id(); $table->string('uuid'); $table->string('grn_number')->nullable();
            $table->unsignedBigInteger('supplier_id'); $table->string('invoice_number')->nullable();
            $table->unsignedBigInteger('invoice_file_id')->nullable(); $table->date('received_date'); $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable(); $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps(); $table->softDeletes();
        });
        Schema::create('goods_received_note_items', function (Blueprint $table): void {
            $table->id(); $table->string('uuid'); $table->unsignedBigInteger('grn_id'); $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variant_id'); $table->integer('received_quantity'); $table->integer('damaged_quantity');
            $table->decimal('unit_cost', 12, 2); $table->string('product_name_snapshot'); $table->string('variant_name_snapshot');
            $table->text('notes')->nullable(); $table->timestamps();
        });
        foreach (['stock_reservations', 'stock_consumptions', 'stock_restorations'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name): void {
                $table->id(); $table->unsignedBigInteger('product_variant_id'); $table->integer('quantity');
                if ($name === 'stock_reservations') {
                    $table->string('status');
                }
            });
        }
    }
}
