<?php

namespace Tests\Support;

trait ConfiguresSupplierRegistrationInvitation
{
    protected string $supplierRegistrationInvitationCode = '4821';

    protected function configureSupplierRegistrationInvitation(): void
    {
        config([
            'feeder.supplier_registration.portal_public_url' => 'https://supplier.test',
            'feeder.supplier_registration.invitation_code' => $this->supplierRegistrationInvitationCode,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function withSupplierInvitation(array $payload = []): array
    {
        return array_merge($payload, [
            'invitation_code' => $this->supplierRegistrationInvitationCode,
        ]);
    }

    protected function supplierInvitationQuery(): array
    {
        return [
            'invitation_code' => $this->supplierRegistrationInvitationCode,
        ];
    }

    protected function supplierRegistrationPath(): string
    {
        return '/auth/register/'.$this->supplierRegistrationInvitationCode;
    }
}
