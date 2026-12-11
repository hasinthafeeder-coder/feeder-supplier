<?php

namespace App\Http\Middleware;

use Closure;
use Feeder\Core\Services\Supplier\SupplierRegistrationInvitationService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gates supplier registration behind the configured invitation code.
 * Does not use reseller referral codes or introducer bonus relationships.
 */
class EnsureSupplierRegistrationInvitation
{
    public function __construct(
        private readonly SupplierRegistrationInvitationService $invitationService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->invitationService->isConfigured()) {
            return $this->reject($request, 'Supplier registration is unavailable.');
        }

        $provided = $this->extractProvidedCode($request);

        if (! $this->invitationService->matches($provided)) {
            return $this->reject($request, 'A valid supplier registration invitation is required.');
        }

        $request->attributes->set('supplier_registration_invitation_validated', true);

        return $next($request);
    }

    private function extractProvidedCode(Request $request): ?string
    {
        $parameter = SupplierRegistrationInvitationService::QUERY_PARAMETER;

        $fromQuery = $request->query($parameter);
        if (is_string($fromQuery) && trim($fromQuery) !== '') {
            return trim($fromQuery);
        }

        $fromInput = $request->input('invitation_code');
        if (is_string($fromInput) && trim($fromInput) !== '') {
            return trim($fromInput);
        }

        return null;
    }

    private function reject(Request $request, string $message): Response
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'message' => $message,
            ], 403);
        }

        return redirect()
            ->route('login')
            ->with('error', $message);
    }
}
