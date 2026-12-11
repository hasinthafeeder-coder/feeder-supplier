<?php

namespace Tests\Feature\Registration;

use Feeder\Core\Services\Bank\SriLankaBankBranchCatalog;
use Tests\Support\ConfiguresSupplierRegistrationInvitation;
use Tests\TestCase;

class SupplierRegistrationInvitationTest extends TestCase
{
    use ConfiguresSupplierRegistrationInvitation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureSupplierRegistrationInvitation();
    }

    public function test_registration_page_without_invitation_code_is_rejected(): void
    {
        $response = $this->get('/auth/register');

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
    }

    public function test_registration_post_without_invitation_code_is_rejected(): void
    {
        $response = $this->withHeader('Accept', 'application/json')
            ->postJson('/auth/register/send-otp', [
                'phone' => '0712345678',
            ]);

        $response->assertForbidden();
    }

    public function test_registration_post_with_invalid_invitation_code_is_rejected(): void
    {
        $response = $this->withHeader('Accept', 'application/json')
            ->postJson('/auth/register/send-otp', [
                'phone' => '0712345678',
                'invitation_code' => 'not-the-configured-code',
            ]);

        $response->assertForbidden();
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
        $bankCode = $catalog->listBanks()[0]['bank_code'];

        $branchesResponse = $this->withHeader('Accept', 'application/json')
            ->getJson('/auth/register/banks/'.$bankCode.'/branches?'.http_build_query($this->supplierInvitationQuery()));

        $branchesResponse->assertOk();
        $branchesResponse->assertJsonPath('bank_code', $bankCode);
        $this->assertNotEmpty($branchesResponse->json('branches'));
        $this->assertIsString($branchesResponse->json('branches.0.branch_code'));
    }

    public function test_branch_endpoint_requires_invitation_code(): void
    {
        $catalog = app(SriLankaBankBranchCatalog::class);
        $bankCode = $catalog->listBanks()[0]['bank_code'];

        $response = $this->withHeader('Accept', 'application/json')
            ->getJson('/auth/register/banks/'.$bankCode.'/branches');

        $response->assertForbidden();
    }
}
