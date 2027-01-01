<?php

namespace Tests\Feature\Registration;

use App\Services\Registration\RegistrationService;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\User;
use Feeder\Core\Services\UuidService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ConfiguresSupplierRegistrationInvitation;
use Tests\Support\SetsUpMarketData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class SupplierCompanyNameRegistrationTest extends TestCase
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

    public function test_registration_page_keeps_company_name_spaces_while_typing(): void
    {
        $response = $this->get($this->supplierRegistrationPath());

        $response->assertOk();
        $this->assertCompanyNameInputAllowsSpaces((string) $response->getContent());
    }

    public function test_registration_page_includes_password_confirmation_feedback(): void
    {
        $response = $this->get($this->supplierRegistrationPath());

        $response->assertOk();
        $response->assertSee('data-password-match-feedback="verifyPasswordMatchFeedback"', false);
        $response->assertSee('data-password-match-password="verifyPasswordMatchFeedback"', false);
        $response->assertSee('data-password-match-confirmation="verifyPasswordMatchFeedback"', false);
        $response->assertSee('assets/js/password-confirmation-feedback.js', false);
        $this->assertPasswordConfirmationFeedbackScript();
    }

    #[DataProvider('validCompanyNames')]
    public function test_company_details_save_accepts_valid_company_names(string $submittedName, string $storedName): void
    {
        $user = $this->createRegisteringSupplier();

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/company', $this->withSupplierInvitation([
            'user_uuid' => $user->uuid,
            'name' => $submittedName,
            'address' => 'Colombo',
            'customer_care_phone' => '0112345678',
            'logo_uuid' => 'LOGO123456',
            'operation_country_id' => $this->countryByIso('LK')->uuid,
        ]));

        $response->assertOk();
        $response->assertJsonPath('company.name', $storedName);

        $this->assertDatabaseHas('companies', [
            'id' => $user->fresh()->company_id,
            'name' => $storedName,
        ]);
    }

    public function test_company_name_is_required(): void
    {
        $user = $this->createRegisteringSupplier();

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/company', $this->withSupplierInvitation([
            'user_uuid' => $user->uuid,
            'name' => '   ',
            'address' => 'Colombo',
            'customer_care_phone' => '0112345678',
            'logo_uuid' => 'LOGO123456',
            'operation_country_id' => $this->countryByIso('LK')->uuid,
        ]));

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['name']);
    }

    public function test_company_name_rejects_values_longer_than_200_characters(): void
    {
        $user = $this->createRegisteringSupplier();

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/company', $this->withSupplierInvitation([
            'user_uuid' => $user->uuid,
            'name' => str_repeat('A', 201),
            'address' => 'Colombo',
            'customer_care_phone' => '0112345678',
            'logo_uuid' => 'LOGO123456',
            'operation_country_id' => $this->countryByIso('LK')->uuid,
        ]));

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['name']);
    }

    public function test_company_name_is_rejected_when_missing(): void
    {
        $user = $this->createRegisteringSupplier();

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/company', $this->withSupplierInvitation([
            'user_uuid' => $user->uuid,
            'address' => 'Colombo',
            'customer_care_phone' => '0112345678',
            'logo_uuid' => 'LOGO123456',
            'operation_country_id' => $this->countryByIso('LK')->uuid,
        ]));

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['name']);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function validCompanyNames(): array
    {
        return [
            'multi word trading company' => ['ABC Trading Company', 'ABC Trading Company'],
            'multi word fashion house' => ['Lanka Fashion House', 'Lanka Fashion House'],
            'parentheses and punctuation' => ['Best Choice Enterprises (Pvt) Ltd', 'Best Choice Enterprises (Pvt) Ltd'],
            'single word' => ['Feedora', 'Feedora'],
            'leading and trailing whitespace' => ['  ABC Trading Company  ', 'ABC Trading Company'],
        ];
    }

    private function assertCompanyNameInputAllowsSpaces(string $html): void
    {
        $this->assertStringContainsString('id="companyName"', $html);
        $this->assertStringContainsString('maxlength="200"', $html);
        $this->assertStringContainsString('autocomplete="organization"', $html);
        $this->assertDoesNotMatchRegularExpression(
            '/function validateCompanyNameField\(\) \{\s*const value = companyName\.value\.trim\(\);\s*companyName\.value = value;/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/function validateCompanyNameField\(\) \{\s*const value = companyName\.value\.trim\(\);\s*if \(value\.length === 0\)/',
            $html
        );
        $this->assertStringContainsString('formData.append(\'name\', companyName.value.trim());', $html);
        $this->assertStringContainsString('companyName.value = companyName.value.trim();', $html);
    }

    private function createRegisteringSupplier(): User
    {
        return app(RegistrationService::class)->createOrResumeRegistration(
            phone: '077'.random_int(1000000, 9999999),
            password: 'Password123!',
            operationCountryUuid: $this->countryByIso('LK')->uuid,
        );
    }

    private function assertPasswordConfirmationFeedbackScript(): void
    {
        $script = (string) file_get_contents(public_path('assets/js/password-confirmation-feedback.js'));

        $this->assertStringContainsString("var MATCH_MESSAGE = 'Passwords match';", $script);
        $this->assertStringContainsString("var MISMATCH_MESSAGE = 'Passwords do not match';", $script);
        $this->assertStringContainsString('passwordValue.length === 0 || confirmationValue.length === 0', $script);
        $this->assertStringContainsString("passwordInput.addEventListener('input', update);", $script);
        $this->assertStringContainsString("confirmationInput.addEventListener('input', update);", $script);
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
