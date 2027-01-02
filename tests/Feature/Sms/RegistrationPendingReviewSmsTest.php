<?php

namespace Tests\Feature\Sms;

use App\Services\Registration\RegistrationOtpService;
use App\Services\Registration\RegistrationService;
use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Models\CompanyAddress;
use Feeder\Core\Models\CompanyBankAccount;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\User;
use Feeder\Core\Models\UserProfile;
use Feeder\Core\Services\Sms\AccountLifecycleSmsService;
use Feeder\Core\Services\UuidService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\Support\ConfiguresSupplierRegistrationInvitation;
use Tests\Support\SetsUpMarketData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class RegistrationPendingReviewSmsTest extends TestCase
{
    use ConfiguresSupplierRegistrationInvitation;
    use SetsUpMarketData;
    use UsesMysqlTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMysqlTestDatabase();
        $this->seedMarketLookups();
        $this->seedSupplierPortal();
        $this->configureSupplierRegistrationInvitation();

        config([
            'feeder.sms.ipromo.username' => 'test-user',
            'feeder.sms.ipromo.api_key' => 'test-key',
            'feeder.sms.ipromo.endpoint' => 'https://apiv2.ipromo.lk/post/send-sms/',
        ]);
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();

        parent::tearDown();
    }

    public function test_successful_supplier_registration_sends_pending_review_sms_with_account_name(): void
    {
        $this->fakeAcceptedGateway();

        $supplier = $this->makeCompleteRegisteringSupplier('0771234567', '0112223333', 'Nimal', 'Perera');

        $response = $this->withHeader('Accept', 'application/json')->post(
            '/auth/register/submit',
            $this->withSupplierInvitation([
                'user_uuid' => $supplier->uuid,
            ])
        );

        $response->assertOk();
        $this->assertSame(UserStatus::PENDING, $supplier->fresh()->status);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $payload = $request->data();

            return ($payload['message'] ?? null) === AccountLifecycleSmsService::supplierPendingReviewMessage('Nimal Perera')
                && ($payload['country_code'] ?? null) === '94'
                && ($payload['numbers'] ?? null) === '771234567';
        });
    }

    public function test_failed_supplier_registration_does_not_send_pending_review_sms(): void
    {
        $this->fakeAcceptedGateway();

        $user = app(RegistrationService::class)->createOrResumeRegistration(
            phone: '0775556667',
            password: 'Password123!',
            operationCountryUuid: $this->countryByIso('LK')->uuid,
        );

        $response = $this->withHeader('Accept', 'application/json')->post(
            '/auth/register/submit',
            $this->withSupplierInvitation([
                'user_uuid' => $user->uuid,
            ])
        );

        $response->assertUnprocessable();
        $this->assertSame(UserStatus::REGISTERING, $user->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_repeated_supplier_registration_processing_does_not_send_duplicate_pending_review_sms(): void
    {
        $this->fakeAcceptedGateway();

        $supplier = $this->makeCompleteRegisteringSupplier('0779876543', '0114445555', 'Kamal', 'Silva');
        $service = app(RegistrationService::class);

        $service->submitApplication($supplier->uuid);

        try {
            $service->submitApplication($supplier->uuid);
        } catch (ValidationException) {
            // A repeated pending submit must not send another SMS, even if the
            // existing registration session guard rejects the second attempt.
        }

        $this->withHeader('Accept', 'application/json')
            ->getJson('/auth/register/draft/'.$supplier->uuid.'?'.http_build_query($this->supplierInvitationQuery()))
            ->assertOk();

        $this->assertSame(UserStatus::PENDING, $supplier->fresh()->status);
        Http::assertSentCount(1);
    }

    public function test_sms_gateway_failure_does_not_roll_back_successful_supplier_registration(): void
    {
        Http::fake([
            'apiv2.ipromo.lk/*' => Http::response([
                'status' => 'FAILED',
                'status_code' => '500',
            ], 500),
        ]);

        $supplier = $this->makeCompleteRegisteringSupplier('0772223334', '0119990000', 'Dilani', 'Silva');

        $response = $this->withHeader('Accept', 'application/json')->post(
            '/auth/register/submit',
            $this->withSupplierInvitation([
                'user_uuid' => $supplier->uuid,
            ])
        );

        $response->assertOk();
        $this->assertSame(UserStatus::PENDING, $supplier->fresh()->status);
        $this->assertSame(CompanyStatus::PENDING, $supplier->company->fresh()->status);
        Http::assertSentCount(1);
    }

    public function test_supplier_otp_sms_behaviour_remains_unchanged(): void
    {
        $this->fakeAcceptedGateway();

        $result = app(RegistrationOtpService::class)->sendOtp('0781234567', 'LK');

        $this->assertArrayHasKey('expires_in', $result);
        $this->assertArrayNotHasKey('otp', $result);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $message = (string) ($request->data()['message'] ?? '');

            return str_starts_with($message, 'Your Feeder verification code is ')
                && str_contains($message, 'It expires in 5 minutes.')
                && ! str_contains($message, 'under review');
        });
    }

    private function fakeAcceptedGateway(): void
    {
        Http::fake([
            'apiv2.ipromo.lk/*' => Http::response([
                'status' => 'SENDING',
                'status_code' => '100',
            ], 200),
        ]);
    }

    private function seedSupplierPortal(): void
    {
        Portal::query()->firstOrCreate(
            ['code' => PortalCode::SUPPLIER->value],
            [
                'uuid' => UuidService::generate(),
                'name' => 'Supplier Portal',
                'is_active' => true,
            ]
        );
    }

    private function makeCompleteRegisteringSupplier(
        string $personalPhone,
        string $companyPhone,
        string $firstName,
        string $lastName,
    ): User {
        $user = app(RegistrationService::class)->createOrResumeRegistration(
            phone: $personalPhone,
            password: 'Password123!',
            operationCountryUuid: $this->countryByIso('LK')->uuid,
        );

        $company = $user->company;
        $this->assertNotNull($company);

        $company->forceFill([
            'name' => 'Pending Supplier '.$firstName,
            'phone' => $companyPhone,
            'customer_care_phone' => '0112345678',
            'logo_uuid' => UuidService::generate(),
        ])->save();

        UserProfile::query()->create([
            'uuid' => UuidService::generate(),
            'user_id' => $user->id,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'nic' => '1990'.random_int(10000000, 99999999),
            'address' => 'Colombo',
            'profile_photo_uuid' => UuidService::generate(),
        ]);

        CompanyAddress::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $company->id,
            'address' => 'Colombo 03',
        ]);

        CompanyBankAccount::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $company->id,
            'account_name' => 'Supplier Account',
            'account_number' => '1234567890',
            'bank_name' => 'Bank of Ceylon',
            'branch_name' => 'Main',
            'bank_code' => '7010',
            'branch_code' => '001',
        ]);

        return $user->fresh(['company', 'profile']);
    }
}
