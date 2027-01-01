<?php

namespace Tests\Feature\Registration;

use Feeder\Core\Services\Bank\SriLankaBankBranchCatalog;
use Feeder\Core\Services\Supplier\SupplierRegistrationInvitationService;
use Tests\Support\ConfiguresSupplierRegistrationInvitation;
use Tests\Support\SetsUpMarketData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class SupplierRegistrationInvitationTest extends TestCase
{
    use ConfiguresSupplierRegistrationInvitation;
    use SetsUpMarketData;
    use UsesMysqlTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMysqlTestDatabase();
        $this->seedMarketLookups();
        $this->configureSupplierRegistrationInvitation();
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();

        parent::tearDown();
    }

    public function test_registration_page_with_valid_invitation_key_is_available(): void
    {
        $response = $this->get($this->supplierRegistrationPath());

        $response->assertOk();
        $response->assertSee('Supplier Registration', false);
        $response->assertDontSee('auth/register?code=', false);
        $response->assertSee('feeder-theme.css', false);
        $response->assertSee('id="switch-toggle"', false);
        $response->assertSee('[data-theme="dark"] .register-card .form-select', false);
        $response->assertSee('[data-theme="dark"] .registration-combobox-list', false);
        $response->assertSee('-webkit-autofill', false);
    }

    public function test_registration_page_without_invitation_key_is_rejected(): void
    {
        $response = $this->get('/auth/register');

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error', 'A valid supplier registration invitation is required.');
    }

    public function test_registration_page_with_invalid_invitation_key_is_rejected(): void
    {
        $response = $this->get('/auth/register/0000');

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error', 'A valid supplier registration invitation is required.');
    }

    public function test_legacy_code_query_parameter_does_not_grant_registration_access(): void
    {
        $response = $this->get('/auth/register?code='.$this->supplierRegistrationInvitationCode);

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error', 'A valid supplier registration invitation is required.');
    }

    public function test_registration_is_unavailable_when_invitation_key_is_missing(): void
    {
        config(['feeder.supplier_registration.invitation_code' => '']);

        $response = $this->get($this->supplierRegistrationPath());

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error', 'Supplier registration is unavailable.');
    }

    public function test_registration_is_unavailable_when_invitation_key_is_not_four_digits(): void
    {
        config(['feeder.supplier_registration.invitation_code' => 'FEEDER_SUPP']);

        $response = $this->get('/auth/register?code=FEEDER_SUPP');

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error', 'Supplier registration is unavailable.');
    }

    public function test_registration_remains_available_when_public_portal_url_is_missing(): void
    {
        config(['feeder.supplier_registration.portal_public_url' => '']);

        $response = $this->get($this->supplierRegistrationPath());

        $response->assertOk();
        $response->assertSee('Supplier Registration', false);
    }

    public function test_registration_post_without_invitation_key_is_rejected(): void
    {
        $response = $this->withHeader('Accept', 'application/json')
            ->postJson('/auth/register/send-otp', [
                'phone' => '0712345678',
            ]);

        $response->assertForbidden();
        $response->assertJsonPath('message', 'A valid supplier registration invitation is required.');
    }

    public function test_registration_post_with_invalid_invitation_key_is_rejected(): void
    {
        $response = $this->withHeader('Accept', 'application/json')
            ->postJson('/auth/register/send-otp', [
                'phone' => '0712345678',
                'invitation_code' => '0000',
            ]);

        $response->assertForbidden();
        $response->assertJsonPath('message', 'A valid supplier registration invitation is required.');
    }

    public function test_registration_post_with_valid_invitation_key_passes_invitation_gate(): void
    {
        $response = $this->withHeader('Accept', 'application/json')
            ->postJson('/auth/register/send-otp', $this->withSupplierInvitation([
                'phone' => '0712345678',
            ]));

        $this->assertNotSame(403, $response->status());
        $this->assertNotSame(
            'A valid supplier registration invitation is required.',
            $response->json('message')
        );
        $this->assertNotSame(
            'Supplier registration is unavailable.',
            $response->json('message')
        );
    }

    public function test_validated_invitation_session_allows_follow_up_registration_get(): void
    {
        $this->get($this->supplierRegistrationPath())->assertOk();

        $this->get('/auth/register/0000')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', 'A valid supplier registration invitation is required.');

        $this->get($this->supplierRegistrationPath())->assertOk();

        $catalog = app(SriLankaBankBranchCatalog::class);
        $bankCode = $catalog->listBanks()[0]['bank_code'];

        $response = $this->withHeader('Accept', 'application/json')
            ->getJson('/auth/register/banks/'.$bankCode.'/branches');

        $response->assertOk();
        $response->assertJsonPath('bank_code', $bankCode);
    }

    public function test_repeated_invalid_invitation_attempts_are_throttled(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->withHeader('Accept', 'application/json')
                ->getJson('/auth/register/0000')
                ->assertForbidden();
        }

        $response = $this->withHeader('Accept', 'application/json')
            ->getJson('/auth/register/0000');

        $response->assertStatus(429);
        $response->assertJsonPath('message', 'Too many registration invitation attempts. Please try again later.');

        $lockedValidKey = $this->withHeader('Accept', 'application/json')
            ->getJson($this->supplierRegistrationPath());

        $lockedValidKey->assertStatus(429);
    }

    public function test_branch_endpoint_rejects_unknown_bank_code(): void
    {
        $response = $this->withHeader('Accept', 'application/json')
            ->getJson('/auth/register/banks/999999/branches?'.http_build_query($this->supplierInvitationQuery()));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['bank_code']);
    }

    public function test_branch_endpoint_returns_only_matching_bank_branches(): void
    {
        $catalog = app(SriLankaBankBranchCatalog::class);
        $bankCode = $this->firstBankCodeWithBranches($catalog);

        $branchesResponse = $this->withHeader('Accept', 'application/json')
            ->getJson('/auth/register/banks/'.$bankCode.'/branches?'.http_build_query($this->supplierInvitationQuery()));

        $branchesResponse->assertOk();
        $branchesResponse->assertJsonPath('bank_code', $bankCode);
        $this->assertNotEmpty($branchesResponse->json('branches'));
        $this->assertIsString($branchesResponse->json('branches.0.branch_code'));
    }

    public function test_branch_endpoint_requires_invitation_key(): void
    {
        $catalog = app(SriLankaBankBranchCatalog::class);
        $bankCode = $catalog->listBanks()[0]['bank_code'];

        $response = $this->withHeader('Accept', 'application/json')
            ->getJson('/auth/register/banks/'.$bankCode.'/branches');

        $response->assertForbidden();
    }

    public function test_admin_and_supplier_registration_url_uses_path_invitation_key(): void
    {
        $url = app(SupplierRegistrationInvitationService::class)->registrationUrl();

        $this->assertSame('https://supplier.test/auth/register/'.$this->supplierRegistrationInvitationCode, $url);
        $this->assertStringNotContainsString('code=', (string) $url);
    }

    private function firstBankCodeWithBranches(SriLankaBankBranchCatalog $catalog): string
    {
        foreach ($catalog->listBanks() as $bank) {
            $branches = $catalog->listBranchesForBank($bank['bank_code']);

            if (is_array($branches) && $branches !== []) {
                return $bank['bank_code'];
            }
        }

        $this->fail('The Sri Lankan bank catalogue has no bank with branches.');
    }
}
