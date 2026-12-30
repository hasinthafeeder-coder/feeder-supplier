<?php

namespace Tests\Feature\Layout;

use App\Services\Auth\LoginRedirectService;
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

class DashboardLogoLinkTest extends TestCase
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
            'name' => 'Logo Test Supplier '.Str::random(5),
            'phone' => '0775'.random_int(100000, 999999),
            'status' => CompanyStatus::ACTIVE,
        ]);

        $this->ensurePermission('dashboard.view');
        $this->ensurePermission('products.view');
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();
        parent::tearDown();
    }

    public function test_owner_logo_opens_the_supplier_dashboard(): void
    {
        $owner = $this->createOwner();

        $this->get(route('dashboard'))->assertRedirect(route('login'));

        $response = $this->actingAs($owner)->get(route('dashboard'));
        $response->assertOk();

        $logoHref = $this->logoHref($response->getContent());

        $this->assertSame(route('dashboard'), $logoHref);
        $this->assertStringNotContainsString('index.html', $logoHref);
        $this->assertStringNotContainsString('/main/dashboard', $logoHref);

        $this->actingAs($owner)->get($logoHref)->assertOk();
    }

    public function test_employee_without_dashboard_permission_logo_uses_existing_safe_landing_route(): void
    {
        $employee = $this->createEmployee(['products.view']);
        $landing = app(LoginRedirectService::class)->resolveDestination($employee);

        $this->assertNotSame(route('dashboard'), $landing);

        $response = $this->actingAs($employee)->get($landing);
        $response->assertOk();

        $logoHref = $this->logoHref($response->getContent());

        $this->assertSame($landing, $logoHref);
        $this->actingAs($employee)->get($logoHref)->assertOk();
    }

    public function test_employee_with_no_accessible_pages_logo_stays_on_the_no_access_page(): void
    {
        $employee = $this->createEmployee([]);
        $landing = app(LoginRedirectService::class)->resolveDestination($employee);

        $this->assertSame(route('portal.no-access'), $landing);

        $response = $this->actingAs($employee)->get(route('portal.no-access'));
        $response->assertOk();

        $logoHref = $this->logoHref($response->getContent());

        $this->assertSame($landing, $logoHref);
        $this->actingAs($employee)->get($logoHref)->assertOk();
    }

    private function logoHref(string $html): string
    {
        $matched = preg_match(
            '/<a href="([^"]+)" class="d-block text-decoration-none position-relative">\s*<img[^>]*logo-icon\.png/s',
            $html,
            $matches,
        );

        $this->assertSame(1, $matched, 'The portal layout logo link was not found.');

        return html_entity_decode($matches[1], ENT_QUOTES);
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

        $this->company->forceFill(['owner_user_id' => $user->id])->save();

        return $user->fresh(['role', 'company']);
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

        $permissionService = app(UserPermissionService::class);
        foreach ($permissionSlugs as $slug) {
            $permissionService->grant($user, (int) $this->ensurePermission($slug)->id);
        }

        return $user->fresh(['role', 'company']);
    }
}
