<?php

namespace Tests\Feature\Auth;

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
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class EmployeeLoginRedirectTest extends TestCase
{
    use UsesMysqlTestDatabase;

    private Portal $portal;

    private Role $ownerRole;

    private Role $employeeRole;

    private Company $company;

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

        $this->company = Company::query()->create([
            'uuid' => UuidService::generate(),
            'portal_id' => $this->portal->id,
            'name' => 'Login Test Supplier '.Str::random(5),
            'phone' => '0775'.random_int(100000, 999999),
            'status' => CompanyStatus::ACTIVE,
        ]);

        $this->ensurePermission('dashboard.view');
        $this->ensurePermission('products.view');
        $this->ensurePermission('stock.view');
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();
        parent::tearDown();
    }

    public function test_employee_with_dashboard_permission_is_redirected_to_dashboard(): void
    {
        $employee = $this->createEmployee(['dashboard.view', 'products.view']);

        $response = $this->post(route('login.store'), [
            'identifier' => $employee->phone,
            'password' => 'SecretPass123!',
        ]);

        $response->assertRedirect(route('dashboard'));
    }

    public function test_employee_without_dashboard_permission_is_redirected_to_first_permitted_page(): void
    {
        $employee = $this->createEmployee(['products.view', 'stock.view']);

        $response = $this->post(route('login.store'), [
            'identifier' => $employee->phone,
            'password' => 'SecretPass123!',
        ]);

        $response->assertRedirect(route('products.index'));
    }

    public function test_employee_with_no_accessible_pages_is_redirected_to_safe_fallback_without_error_or_loop(): void
    {
        $employee = $this->createEmployee([]);

        $response = $this->post(route('login.store'), [
            'identifier' => $employee->phone,
            'password' => 'SecretPass123!',
        ]);

        $response->assertRedirect(route('portal.no-access'));

        $this->get(route('portal.no-access'))
            ->assertOk()
            ->assertSee('No Accessible Pages');
    }

    public function test_owner_login_still_redirects_to_dashboard(): void
    {
        $owner = $this->createOwner();

        $response = $this->post(route('login.store'), [
            'identifier' => $owner->phone,
            'password' => 'SecretPass123!',
        ]);

        $response->assertRedirect(route('dashboard'));
    }

    public function test_existing_intended_redirect_continues_to_work(): void
    {
        $employee = $this->createEmployee(['stock.view']);

        $this->get(route('stock.index'))->assertRedirect(route('login'));

        $response = $this->post(route('login.store'), [
            'identifier' => $employee->phone,
            'password' => 'SecretPass123!',
        ]);

        $response->assertRedirect(route('stock.index'));
    }

    private function supplierRole(string $slug): Role
    {
        return Role::query()->firstOrCreate(
            [
                'portal_id' => $this->portal->id,
                'slug' => $slug,
            ],
            [
                'uuid' => (string) Str::uuid(),
                'name' => Str::headline($slug),
                'is_system' => true,
            ],
        );
    }

    private function ensurePermission(string $slug): Permission
    {
        return Permission::query()->firstOrCreate(
            ['slug' => $slug],
            [
                'uuid' => (string) Str::uuid(),
                'name' => Str::headline(str_replace('.', ' ', $slug)),
                'module' => explode('.', $slug)[0],
                'portal_id' => $this->portal->id,
            ],
        );
    }

    private function createOwner(): User
    {
        $phone = '0773'.random_int(100000, 999999);
        $user = User::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $this->company->id,
            'role_id' => $this->ownerRole->id,
            'user_type' => UserType::OWNER->value,
            'email' => $phone.'@supplier.local',
            'phone' => $phone,
            'password' => Hash::make('SecretPass123!'),
            'status' => UserStatus::ACTIVE,
        ]);

        UserProfile::query()->create([
            'uuid' => UuidService::generate(),
            'user_id' => $user->id,
            'first_name' => 'Supplier',
            'last_name' => 'Owner',
        ]);

        return $user;
    }

    /**
     * @param  array<int, string>  $permissionSlugs
     */
    private function createEmployee(array $permissionSlugs): User
    {
        $phone = '0774'.random_int(100000, 999999);
        $user = User::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $this->company->id,
            'role_id' => $this->employeeRole->id,
            'user_type' => UserType::EMPLOYEE->value,
            'email' => $phone.'@supplier.local',
            'phone' => $phone,
            'password' => Hash::make('SecretPass123!'),
            'status' => UserStatus::ACTIVE,
        ]);

        UserProfile::query()->create([
            'uuid' => UuidService::generate(),
            'user_id' => $user->id,
            'first_name' => 'Supplier',
            'last_name' => 'Employee',
        ]);

        if ($permissionSlugs !== []) {
            $permissionService = app(UserPermissionService::class);
            foreach ($permissionSlugs as $slug) {
                $permissionService->grant($user, (int) $this->ensurePermission($slug)->id);
            }
        }

        return $user;
    }
}
