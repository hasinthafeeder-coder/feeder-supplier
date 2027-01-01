<?php

namespace Tests\Feature\Employee;

use App\Services\Employee\EmployeeService;
use Feeder\Core\Authorization\Services\UserPermissionService;
use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Role;
use Feeder\Core\Models\User;
use Feeder\Core\Models\UserProfile;
use Feeder\Core\Services\UuidService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class EmployeeManagementTest extends TestCase
{
    use UsesMysqlTestDatabase;

    private Role $ownerRole;

    private Role $employeeRole;

    private Portal $portal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMysqlTestDatabase();
        config(['cache.default' => 'array']);

        $this->portal = Portal::query()->firstOrCreate(
            ['code' => PortalCode::SUPPLIER->value],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'Supplier',
                'is_active' => true,
            ],
        );

        $this->ownerRole = $this->supplierRole('owner');
        $this->employeeRole = $this->supplierRole('employee');
        $this->ensureManagementPermissions();
        $this->ensureOperationalPermission('dashboard.view');
        $this->ensureOperationalPermission('finance.overview.view');
        $this->ensureOperationalPermission('products.view');
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();
        parent::tearDown();
    }

    public function test_owner_can_create_company_scoped_employee(): void
    {
        $owner = $this->createOwner();
        $phone = '0778'.random_int(100000, 999999);

        $response = $this->actingAs($owner)->post(route('ui.employees.store'), [
            'first_name' => 'Sam',
            'last_name' => 'Staff',
            'phone' => $phone,
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
            'permissions' => ['products.view'],
        ]);

        $employee = User::query()->where('phone', $phone)->first();
        $this->assertNotNull($employee);
        $response->assertRedirect(route('ui.employees.show', $employee->uuid));

        $this->assertSame(UserType::EMPLOYEE->value, $employee->user_type);
        $this->assertSame((int) $owner->company_id, (int) $employee->company_id);
        $this->assertSame($this->employeeRole->id, (int) $employee->role_id);
        $this->assertSame(sprintf('%s@supplier.local', $phone), $employee->email);
        $this->assertTrue($employee->fresh()->hasPermission('products.view'));
    }

    public function test_create_form_shows_readable_permission_controls(): void
    {
        $owner = $this->createOwner();

        $this->actingAs($owner)
            ->get(route('ui.employees.create'))
            ->assertOk()
            ->assertSee('Select All')
            ->assertSee('Clear All')
            ->assertSee('No permissions selected')
            ->assertDontSee('employees.create');
    }

    public function test_create_and_edit_forms_include_password_confirmation_feedback(): void
    {
        $owner = $this->createOwner();
        $employee = $this->createEmployee((int) $owner->company_id);

        $this->actingAs($owner)
            ->get(route('ui.employees.create'))
            ->assertOk()
            ->assertSee('data-password-match-feedback="employeePasswordMatchFeedback"', false)
            ->assertSee('assets/js/password-confirmation-feedback.js', false);

        $this->actingAs($owner)
            ->get(route('ui.employees.edit', $employee->uuid))
            ->assertOk()
            ->assertSee('data-password-match-feedback="employeeEditPasswordMatchFeedback"', false)
            ->assertSee('assets/js/password-confirmation-feedback.js', false);
    }

    public function test_employee_created_without_permissions_has_empty_operational_access(): void
    {
        $owner = $this->createOwner();
        $phone = '0778'.random_int(100000, 999999);

        $this->actingAs($owner)->post(route('ui.employees.store'), [
            'first_name' => 'Empty',
            'last_name' => 'Access',
            'phone' => $phone,
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
        ])->assertRedirect();

        $employee = User::query()->where('phone', $phone)->firstOrFail();
        $this->assertFalse($employee->hasPermission('dashboard.view'));
        $this->assertFalse($employee->hasPermission('products.view'));
        $this->assertFalse($employee->hasPermission('finance.overview.view'));
        $this->assertSame(0, DB::table('user_permissions')->where('user_id', $employee->id)->count());
    }

    public function test_cross_company_employee_is_not_found(): void
    {
        $ownerA = $this->createOwner();
        $ownerB = $this->createOwner();
        $foreign = $this->createEmployee($ownerB->company_id);

        $this->actingAs($ownerA)
            ->get(route('ui.employees.show', $foreign->uuid))
            ->assertNotFound();
    }

    public function test_management_permissions_cannot_be_assigned(): void
    {
        $owner = $this->createOwner();
        $employee = $this->createEmployee($owner->company_id);

        $this->actingAs($owner)
            ->from(route('ui.employees.edit', $employee->uuid))
            ->post(route('ui.employees.permissions.update', $employee->uuid), [
                'permissions' => [EmployeeService::PERMISSION_VIEW],
            ])
            ->assertRedirect(route('ui.employees.edit', $employee->uuid))
            ->assertSessionHasErrors('permissions');
    }

    public function test_employee_without_permission_gets_403(): void
    {
        $owner = $this->createOwner();
        $employee = $this->createEmployee($owner->company_id);

        $this->actingAs($employee)
            ->get(route('ui.employees.index'))
            ->assertForbidden();

        $this->actingAs($employee)
            ->get(route('products.index'))
            ->assertForbidden();
    }

    public function test_dashboard_view_does_not_grant_finance_overview(): void
    {
        $owner = $this->createOwner();
        $employee = $this->createEmployee($owner->company_id);
        $this->grantPermissions($employee, ['dashboard.view']);

        $this->actingAs($employee->fresh(['role', 'directPermissions']))
            ->get(route('finance.overview'))
            ->assertForbidden();
    }

    public function test_employee_with_finance_permission_can_access_finance(): void
    {
        $owner = $this->createOwner();
        $employee = $this->createEmployee($owner->company_id);
        $this->grantPermissions($employee, ['finance.overview.view']);

        $this->actingAs($employee->fresh(['role', 'directPermissions']))
            ->get(route('finance.overview'))
            ->assertOk();
    }

    public function test_suspended_employee_cannot_log_in_and_owner_still_can(): void
    {
        $owner = $this->createOwner();
        $employee = $this->createEmployee($owner->company_id, '0778111222');
        $employee->forceFill(['status' => UserStatus::SUSPENDED->value])->save();

        $this->from(route('login'))
            ->post(route('login.store'), [
                'identifier' => $employee->phone,
                'password' => 'password',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('identifier');
        $this->assertGuest();

        $this->post(route('login.store'), [
            'identifier' => $owner->phone,
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($owner);
    }

    public function test_deactivated_employee_is_blocked_mid_session(): void
    {
        $owner = $this->createOwner();
        $employee = $this->createEmployee($owner->company_id);
        $this->grantPermissions($employee, ['dashboard.view']);

        $this->actingAs($owner)
            ->post(route('ui.employees.deactivate', $employee->uuid))
            ->assertRedirect();

        $this->actingAs($employee->fresh())
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }

    private function createOwner(): User
    {
        $suffix = Str::lower(Str::random(6));
        $company = Company::query()->create([
            'uuid' => UuidService::generate(),
            'portal_id' => $this->portal->id,
            'name' => 'Supplier '.$suffix,
            'email' => 'company-'.$suffix.'@feeder.local',
            'phone' => '070'.random_int(1000000, 9999999),
            'status' => CompanyStatus::ACTIVE->value,
        ]);

        $user = User::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $company->id,
            'role_id' => $this->ownerRole->id,
            'email' => 'owner-'.$suffix.'@supplier.local',
            'phone' => '077'.random_int(1000000, 9999999),
            'password' => Hash::make('password'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
        ]);

        UserProfile::query()->create([
            'uuid' => UuidService::generate(),
            'user_id' => $user->id,
            'first_name' => 'Owner',
            'last_name' => 'User',
        ]);

        foreach (EmployeeService::MANAGEMENT_PERMISSION_SLUGS as $slug) {
            $permission = $this->ensureOperationalPermission($slug);
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $this->ownerRole->id,
                'permission_id' => $permission->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $user->fresh(['role', 'company', 'profile']);
    }

    private function createEmployee(int $companyId, ?string $phone = null): User
    {
        $phone ??= '077'.random_int(1000000, 9999999);

        $user = User::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $companyId,
            'role_id' => $this->employeeRole->id,
            'email' => sprintf('%s@supplier.local', $phone),
            'phone' => $phone,
            'password' => Hash::make('password'),
            'user_type' => UserType::EMPLOYEE->value,
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
        ]);

        UserProfile::query()->create([
            'uuid' => UuidService::generate(),
            'user_id' => $user->id,
            'first_name' => 'Emp',
            'last_name' => 'Loyee',
        ]);

        return $user->fresh(['role', 'profile']);
    }

    /**
     * @param  list<string>  $slugs
     */
    private function grantPermissions(User $user, array $slugs): void
    {
        $ids = [];
        foreach ($slugs as $slug) {
            $ids[] = $this->ensureOperationalPermission($slug)->id;
        }

        app(UserPermissionService::class)->syncOverrides(
            $user,
            array_fill_keys($ids, true)
        );
    }

    private function supplierRole(string $slug): Role
    {
        return Role::query()->firstOrCreate(
            [
                'portal_id' => $this->portal->id,
                'slug' => $slug,
            ],
            [
                'uuid' => UuidService::generate(),
                'company_id' => null,
                'name' => Str::headline($slug),
                'description' => $slug,
                'is_system' => true,
            ],
        );
    }

    private function ensureManagementPermissions(): void
    {
        foreach (EmployeeService::MANAGEMENT_PERMISSION_SLUGS as $slug) {
            $this->ensureOperationalPermission($slug);
        }
    }

    private function ensureOperationalPermission(string $slug): Permission
    {
        return Permission::query()->firstOrCreate(
            [
                'portal_id' => $this->portal->id,
                'slug' => $slug,
            ],
            [
                'uuid' => UuidService::generate(),
                'module' => 'Test',
                'group' => 'Test',
                'name' => $slug,
                'description' => null,
                'sort_order' => 10,
            ],
        );
    }
}
