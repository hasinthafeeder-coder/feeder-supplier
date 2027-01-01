<?php

namespace Tests\Feature\Registration;

use App\Services\Registration\RegistrationService;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\User;
use Feeder\Core\Services\FileService;
use Feeder\Core\Services\UuidService;
use Illuminate\Http\UploadedFile;
use Mockery;
use Tests\Support\ConfiguresSupplierRegistrationInvitation;
use Tests\Support\SetsUpMarketData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class SupplierRegistrationNavigationAndImageTest extends TestCase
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
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();

        parent::tearDown();
    }

    public function test_registration_page_includes_step_navigation_photo_guidelines_and_preserved_fixes(): void
    {
        $response = $this->get($this->supplierRegistrationPath());

        $response->assertOk();
        $html = (string) $response->getContent();

        $response->assertSee('View guidelines', false);
        $response->assertSee('assets/images/guidelines/personal-photo-guideline.jpg', false);
        $response->assertSee('assets/images/guidelines/company-logo-guideline.jpg', false);
        $response->assertSee('id="personalPhotoGuidelineModal"', false);
        $response->assertSee('id="companyLogoGuidelineModal"', false);
        $response->assertSee('data-bs-target="#personalPhotoGuidelineModal"', false);
        $response->assertSee('data-bs-target="#companyLogoGuidelineModal"', false);
        $response->assertSee('id="personalImageInput"', false);
        $response->assertSee('id="companyLogoInput"', false);
        $response->assertSee('is-upload-locked', false);
        $response->assertSee('shown.bs.modal', false);
        $response->assertSee('.wizard-tabs2 .nav-link.is-locked .step-number', false);
        $response->assertDontSee('Personal Profile Photo Guidelines', false);
        $response->assertSee('Maximum file size 2 MB', false);
        $response->assertSee('data-registration-back="1"', false);
        $response->assertSee('data-registration-back="2"', false);
        $response->assertSee('data-registration-back="3"', false);
        $response->assertSee('data-registration-next="3"', false);
        $response->assertSee('data-registration-next="4"', false);
        $response->assertSee('assets/js/image-upload-validation.js', false);
        $response->assertSee('data-password-match-feedback="verifyPasswordMatchFeedback"', false);
        $response->assertSee('assets/js/password-confirmation-feedback.js', false);

        $this->assertStringContainsString('id="saveStep2Btn"', $html);
        $this->assertStringContainsString('id="saveStep3Btn"', $html);
        $this->assertStringContainsString('type="button" id="activateStep2Btn"', $html);
        $this->assertStringContainsString('type="button" id="saveStep2Btn"', $html);
        $this->assertStringContainsString('type="button" id="saveStep3Btn"', $html);
        $this->assertStringContainsString('goToRegistrationStep(3);', $html);
        $this->assertStringContainsString('goToRegistrationStep(4);', $html);
        $this->assertStringContainsString('await savePersonalDetails();', $html);
        $this->assertStringContainsString('await saveCompanyDetails();', $html);
        $this->assertMatchesRegularExpression('/id="personalImageInput"[^>]*disabled/', $html);
        $this->assertMatchesRegularExpression('/id="companyLogoInput"[^>]*disabled/', $html);
        $this->assertDoesNotMatchRegularExpression(
            '/id="activateStep2Btn"[^>]*data-bs-toggle="tab"/',
            $html
        );
        $this->assertDoesNotMatchRegularExpression(
            '/function validateAddressField\(\) \{\s*const value = address\.value\.trim\(\);\s*address\.value = value;/',
            $html
        );
    }

    public function test_personal_photo_rejects_files_larger_than_two_megabytes(): void
    {
        $user = $this->createRegisteringSupplier();

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/personal', $this->withSupplierInvitation([
            'user_uuid' => $user->uuid,
            'operation_country_id' => $this->countryByIso('LK')->uuid,
            'first_name' => 'Nimal',
            'last_name' => 'Perera',
            'nic' => $this->uniqueNic(),
            'address' => 'No 25, Main Street',
            'profile_photo' => UploadedFile::fake()->image('profile.jpg', 512, 512)->size(2049),
        ]));

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['profile_photo']);
        $response->assertJsonPath('errors.profile_photo.0', 'Maximum profile photo size is 2 MB.');
    }

    public function test_personal_photo_rejects_non_square_images(): void
    {
        $user = $this->createRegisteringSupplier();

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/personal', $this->withSupplierInvitation([
            'user_uuid' => $user->uuid,
            'operation_country_id' => $this->countryByIso('LK')->uuid,
            'first_name' => 'Nimal',
            'last_name' => 'Perera',
            'nic' => $this->uniqueNic(),
            'address' => 'No 25, Main Street',
            'profile_photo' => UploadedFile::fake()->image('profile.jpg', 640, 320),
        ]));

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['profile_photo']);
        $response->assertJsonPath('errors.profile_photo.0', 'Profile photo must use a 1:1 square aspect ratio.');
    }

    public function test_personal_photo_accepts_square_image_within_size_limit(): void
    {
        $user = $this->createRegisteringSupplier();

        $fileService = Mockery::mock(FileService::class);
        $fileService->shouldReceive('upload')
            ->once()
            ->andReturn([
                'file' => [
                    'uuid' => 'PHOTO12345',
                ],
            ]);
        $this->app->instance(FileService::class, $fileService);

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/personal', $this->withSupplierInvitation([
            'user_uuid' => $user->uuid,
            'operation_country_id' => $this->countryByIso('LK')->uuid,
            'first_name' => 'Nimal',
            'last_name' => 'Perera',
            'nic' => $this->uniqueNic(),
            'address' => 'No 25, Main Street',
            'profile_photo' => UploadedFile::fake()->image('profile.jpg', 512, 512),
        ]));

        $response->assertOk();
        $response->assertJsonPath('profile.profile_photo_uuid', 'PHOTO12345');
    }

    public function test_company_logo_rejects_non_square_and_oversized_images(): void
    {
        $user = $this->createRegisteringSupplier();

        $nonSquare = $this->withHeader('Accept', 'application/json')->post('/auth/register/company', $this->withSupplierInvitation([
            'user_uuid' => $user->uuid,
            'name' => 'ABC Trading Company',
            'address' => 'Colombo',
            'customer_care_phone' => '0112345678',
            'operation_country_id' => $this->countryByIso('LK')->uuid,
            'logo' => UploadedFile::fake()->image('logo.jpg', 400, 200),
        ]));

        $nonSquare->assertUnprocessable();
        $nonSquare->assertJsonValidationErrors(['logo']);
        $nonSquare->assertJsonPath('errors.logo.0', 'Company logo must use a 1:1 square aspect ratio.');

        $oversized = $this->withHeader('Accept', 'application/json')->post('/auth/register/company', $this->withSupplierInvitation([
            'user_uuid' => $user->uuid,
            'name' => 'ABC Trading Company',
            'address' => 'Colombo',
            'customer_care_phone' => '0112345678',
            'operation_country_id' => $this->countryByIso('LK')->uuid,
            'logo' => UploadedFile::fake()->image('logo.jpg', 512, 512)->size(2049),
        ]));

        $oversized->assertUnprocessable();
        $oversized->assertJsonValidationErrors(['logo']);
        $oversized->assertJsonPath('errors.logo.0', 'Maximum company logo size is 2 MB.');
    }

    private function createRegisteringSupplier(): User
    {
        return app(RegistrationService::class)->createOrResumeRegistration(
            phone: '077'.random_int(1000000, 9999999),
            password: 'Password123!',
            operationCountryUuid: $this->countryByIso('LK')->uuid,
        );
    }

    private function uniqueNic(): string
    {
        return random_int(100000000, 999999999).'V';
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
}
