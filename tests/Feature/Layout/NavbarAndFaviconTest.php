<?php

namespace Tests\Feature\Layout;

use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Role;
use Feeder\Core\Models\User;
use Feeder\Core\Models\UserProfile;
use Feeder\Core\Services\UuidService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class NavbarAndFaviconTest extends TestCase
{
    use UsesMysqlTestDatabase;

    private Portal $portal;

    private Role $ownerRole;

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

        $this->ownerRole = Role::query()->firstOrCreate(
            [
                'portal_id' => $this->portal->id,
                'slug' => 'owner',
            ],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'Owner',
                'is_system' => true,
            ],
        );
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();
        parent::tearDown();
    }

    public function test_supplier_login_uses_the_supplier_favicon(): void
    {
        $this->assertFileExists(public_path('assets/images/fav-supplier.png'));

        $this->get(route('login'))
            ->assertOk()
            ->assertSee(asset('assets/images/fav-supplier.png'), false)
            ->assertDontSee(asset('assets/images/fav-admin.png'), false)
            ->assertDontSee(asset('assets/images/fav-reseller.png'), false)
            ->assertDontSee('assets/images/favicon-32x32.png', false)
            ->assertDontSee('assets/images/favicon.png', false);
    }

    public function test_supplier_navbar_shows_own_company_identity_and_logout_only(): void
    {
        $owner = $this->createOwner('Own Supplier Co', 'OWNLOGO123', 'Supplier', 'Owner');
        $this->createOwner('Other Supplier Co', 'OTHLOGO999', 'Other', 'Supplier');

        $response = $this->actingAs($owner)->get(route('dashboard'));
        $response->assertOk();

        $html = $response->getContent();
        $header = $this->headerMarkup($html);
        $profile = $this->profileMarkup($html);

        $this->assertStringNotContainsString('messages-item', $header);
        $this->assertStringNotContainsString('calendar-item', $header);
        $this->assertStringNotContainsString('language-item', $header);
        $this->assertStringContainsString('Own Supplier Co', $profile);
        $this->assertStringContainsString('Supplier Owner', $profile);
        $this->assertStringContainsString(
            route('files.thumbnail', ['uuid' => 'OWNLOGO123', 'size' => 'md']),
            $profile,
        );
        $this->assertStringNotContainsString('Other Supplier Co', $profile);
        $this->assertStringNotContainsString('OTHLOGO999', $profile);
        $this->assertStringNotContainsString('Mateo Luca', $html);
        $this->assertStringNotContainsString('My Profile', $profile);
        $this->assertStringNotContainsString('Settings', $profile);
        $this->assertStringNotContainsString('Support', $profile);
        $this->assertStringContainsString('Logout', $profile);
        $this->assertStringContainsString('id="logout-form"', $html);
        $this->assertMatchesRegularExpression(
            '/<form[^>]*id="logout-form"[^>]*method="POST"[^>]*action="'.preg_quote(route('logout'), '/').'"/i',
            $html,
        );

        $this->actingAs($owner)
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_supplier_navbar_falls_back_when_company_logo_and_name_are_missing(): void
    {
        $owner = $this->createOwner('', null, 'Fallback', 'Supplier');
        $owner->company->forceFill(['name' => ''])->save();

        $response = $this->actingAs($owner->fresh(['company', 'profile']))->get(route('dashboard'));
        $response->assertOk();

        $profile = $this->profileMarkup($response->getContent());

        $this->assertStringContainsString('Fallback Supplier', $profile);
        $this->assertStringContainsString(asset('assets/images/profile.jpg'), $profile);
        $this->assertStringContainsString('Logout', $profile);
    }

    private function createOwner(string $companyName, ?string $logoUuid, string $firstName, string $lastName): User
    {
        $company = Company::query()->create([
            'uuid' => UuidService::generate(),
            'portal_id' => $this->portal->id,
            'name' => $companyName !== '' ? $companyName : 'Temp Supplier '.Str::random(5),
            'phone' => '0775'.random_int(100000, 999999),
            'status' => CompanyStatus::ACTIVE,
            'logo_uuid' => $logoUuid,
        ]);

        $phone = '0773'.random_int(100000, 999999);
        $user = User::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $company->id,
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
            'first_name' => $firstName,
            'last_name' => $lastName,
        ]);

        $company->forceFill(['owner_user_id' => $user->id])->save();

        return $user->fresh(['role', 'company', 'profile']);
    }

    private function headerMarkup(string $html): string
    {
        $start = strpos($html, 'id="header-area"');
        $end = strpos($html, '</header>');

        $this->assertNotFalse($start, 'The portal header was not found.');
        $this->assertNotFalse($end, 'The portal header close tag was not found.');

        return substr($html, $start, $end - $start);
    }

    private function profileMarkup(string $html): string
    {
        $header = $this->headerMarkup($html);
        $start = strpos($header, 'dropdown admin-profile');

        $this->assertNotFalse($start, 'The navbar profile area was not found.');

        return substr($header, $start);
    }
}
