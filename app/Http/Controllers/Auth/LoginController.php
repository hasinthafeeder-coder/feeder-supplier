<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Auth\LoginRedirectService;
use App\Services\Auth\LoginService;
use Feeder\Core\Enums\PortalCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function __construct(
        private readonly LoginService $loginService,
        private readonly LoginRedirectService $loginRedirectService,
    ) {}

    public function create(): View
    {

        return view('pages.auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $user = $this->loginService->login($request, PortalCode::SUPPLIER);

        return redirect()->intended($this->loginRedirectService->resolveDestination($user));
    }
}
