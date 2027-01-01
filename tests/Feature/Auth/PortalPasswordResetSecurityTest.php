<?php

namespace Tests\Feature\Auth;

use Feeder\Core\Contracts\Sms\SmsGatewayInterface;
use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Sms\SmsDispatchResult;
use Feeder\Core\Services\UuidService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class PortalPasswordResetSecurityTest extends TestCase
{
    use UsesMysqlTestDatabase;

    private string $lastSmsMessage = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMysqlTestDatabase();
        config(['cache.default' => 'array', 'app.debug' => true]);

        $this->app->instance(SmsGatewayInterface::class, new class($this) implements SmsGatewayInterface
        {
            public function __construct(private PortalPasswordResetSecurityTest $test) {}

            public function send(string $countryCode, string $nationalNumber, string $message): SmsDispatchResult
            {
                $this->test->captureSms($message);

                return SmsDispatchResult::accepted('SENDING', '100');
            }
        });
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();

        parent::tearDown();
    }

    public function captureSms(string $message): void
    {
        $this->lastSmsMessage = $message;
    }

    public function test_otp_is_sent_by_sms_and_never_returned_even_when_debug_is_on(): void
    {
        $user = $this->makePortalUser(PortalCode::SUPPLIER);

        $response = $this->from('/forgot-password')->post('/forgot-password', [
            'phone' => $user->phone,
        ]);

        $response->assertRedirect();
        $response->assertSessionMissing('debug_otp');
        $this->assertNotSame('', $this->lastSmsMessage);

        $this->get('/verify-reset-otp?phone='.$user->phone)
            ->assertOk()
            ->assertDontSee('Development OTP');
    }

    public function test_reseller_phone_cannot_reset_a_supplier_password(): void
    {
        $reseller = $this->makePortalUser(PortalCode::RESELLER);

        $this->from('/forgot-password')->post('/forgot-password', [
            'phone' => $reseller->phone,
        ])->assertSessionHasErrors('phone');

        $this->assertSame('', $this->lastSmsMessage);
    }

    private function makePortalUser(PortalCode $portalCode): User
    {
        $portal = Portal::query()->firstOrCreate(
            ['code' => $portalCode->value],
            [
                'uuid' => UuidService::generate(),
                'name' => $portalCode->value.' Portal',
                'subdomain' => strtolower($portalCode->value).'-'.Str::lower(Str::random(4)),
                'description' => $portalCode->value,
                'is_active' => true,
            ]
        );

        $phone = '077'.random_int(1000000, 9999999);
        $company = Company::query()->create([
            'uuid' => UuidService::generate(),
            'portal_id' => $portal->id,
            'name' => 'Reset Co '.Str::lower(Str::random(4)),
            'email' => 'reset-'.Str::uuid().'@feeder.local',
            'phone' => $phone,
            'status' => CompanyStatus::ACTIVE->value,
        ]);

        $user = User::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $company->id,
            'email' => $company->email,
            'phone' => $phone,
            'password' => Hash::make('password'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
        ]);

        $company->forceFill(['owner_user_id' => $user->id])->save();

        return $user;
    }
}
