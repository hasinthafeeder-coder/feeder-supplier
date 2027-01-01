<?php

namespace App\Http\Middleware;

use Closure;
use Feeder\Core\Services\Supplier\SupplierRegistrationInvitationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gates supplier registration behind the configured invitation key.
 * Does not use reseller referral codes or introducer bonus relationships.
 */
class EnsureSupplierRegistrationInvitation
{
    private const MAX_FAILED_ATTEMPTS = 5;

    private const FAILED_ATTEMPT_DECAY_SECONDS = 900;

    public function __construct(
        private readonly SupplierRegistrationInvitationService $invitationService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->invitationService->hasConfiguredInvitationKey()) {
            return $this->reject($request, 'Supplier registration is unavailable.');
        }

        $provided = $this->extractProvidedKey($request);

        if ($provided === null && $this->sessionHasValidInvitation($request)) {
            $request->attributes->set('supplier_registration_invitation_validated', true);

            return $next($request);
        }

        if ($this->tooManyFailedAttempts($request)) {
            return $this->reject(
                $request,
                'Too many registration invitation attempts. Please try again later.',
                429
            );
        }

        if (! $this->invitationService->matches($provided)) {
            $this->hitFailedAttempt($request);

            return $this->reject($request, 'A valid supplier registration invitation is required.');
        }

        $this->clearFailedAttempts($request);

        $request->session()->put(
            SupplierRegistrationInvitationService::SESSION_KEY,
            $this->invitationService->invitationCode()
        );
        $request->attributes->set('supplier_registration_invitation_validated', true);

        return $next($request);
    }

    private function sessionHasValidInvitation(Request $request): bool
    {
        $fromSession = $request->session()->get(SupplierRegistrationInvitationService::SESSION_KEY);

        return is_string($fromSession) && $this->invitationService->matches($fromSession);
    }

    private function extractProvidedKey(Request $request): ?string
    {
        $fromRoute = $request->route(SupplierRegistrationInvitationService::ROUTE_PARAMETER);
        if (is_string($fromRoute) && trim($fromRoute) !== '') {
            return trim($fromRoute);
        }

        $fromInput = $request->input('invitation_code');
        if (is_string($fromInput) && trim($fromInput) !== '') {
            return trim($fromInput);
        }

        return null;
    }

    private function tooManyFailedAttempts(Request $request): bool
    {
        return RateLimiter::tooManyAttempts(
            $this->failedAttemptKey($request),
            self::MAX_FAILED_ATTEMPTS
        );
    }

    private function hitFailedAttempt(Request $request): void
    {
        RateLimiter::hit($this->failedAttemptKey($request), self::FAILED_ATTEMPT_DECAY_SECONDS);
    }

    private function clearFailedAttempts(Request $request): void
    {
        RateLimiter::clear($this->failedAttemptKey($request));
    }

    private function failedAttemptKey(Request $request): string
    {
        return 'supplier-registration-invitation:'.$request->ip();
    }

    private function reject(Request $request, string $message, int $status = 403): Response
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'message' => $message,
            ], $status);
        }

        return redirect()
            ->route('login')
            ->with('error', $message);
    }
}
