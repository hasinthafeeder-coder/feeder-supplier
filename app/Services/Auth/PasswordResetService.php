<?php

namespace App\Services\Auth;

use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Auth\PasswordResetOtpService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class PasswordResetService
{
    public function __construct(
        private readonly PasswordResetOtpService $otpService,
    ) {}

    public function sendOtp(string $phone, ?string $clientIp = null): array
    {
        $user = $this->findUser($phone);
        $this->assertPasswordResetAllowed($user);

        return $this->otpService->issueAndSend(PortalCode::SUPPLIER->value, $phone, $clientIp);
    }

    public function verifyOtp(string $phone, string $otp): bool
    {
        return $this->otpService->verify(PortalCode::SUPPLIER->value, $phone, $otp);
    }

    public function resetPassword(string $phone, string $password): void
    {
        $this->endureOtpVerified($phone);

        $user = $this->findUser($phone);
        $this->assertPasswordResetAllowed($user);

        $user->update([
            'password' => Hash::make($password),
        ]);

        $this->clear($phone);
    }

    public function endureOtpVerified(string $phone): void
    {
        $this->otpService->assertVerified(PortalCode::SUPPLIER->value, $phone);
    }

    private function assertPasswordResetAllowed(User $user): void
    {
        if (! method_exists($user, 'reorderDeskAccount')) {
            return;
        }

        $user->loadMissing('reorderDeskAccount');

        if ($user->reorderDeskAccount !== null) {
            throw ValidationException::withMessages([
                'phone' => 'Password reset is not available for this account. Ask the supplier to reset the password.',
            ]);
        }
    }

    private function findUser(string $phone): User
    {
        $user = User::query()
            ->where('phone', $phone)
            ->whereHas('company.portal', function ($query): void {
                $query->where('code', PortalCode::SUPPLIER->value);
            })
            ->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'phone' => 'No user found with the provided phone number. Please Register first.',
            ]);
        }

        return $user;
    }

    public function clear(string $phone): void
    {
        $this->otpService->clear(PortalCode::SUPPLIER->value, $phone);
    }
}
