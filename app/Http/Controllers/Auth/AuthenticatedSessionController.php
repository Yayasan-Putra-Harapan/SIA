<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Auth\SsoOidcService;
use App\Services\MasterData\MasterDataApiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class AuthenticatedSessionController extends Controller
{
    /**
     * Show the login page.
     */
    public function create(Request $request, SsoOidcService $ssoService): Response
    {
        return Inertia::render('auth/login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => $request->session()->get('status'),
            'error' => $request->session()->get('error'),
            'sso' => [
                'enabled' => $ssoService->isEnabled(),
                'configured' => $ssoService->isConfigured(),
                'redirectUrl' => route('sso.redirect'),
                'portalUrl' => $ssoService->publicBaseUrl(),
            ],
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = $request->user()->loadMissing('role');

        return redirect()->intended(route($user->dashboardRoute(), absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request, MasterDataApiService $apiService, SsoOidcService $ssoService): SymfonyResponse
    {
        $wasSso = (bool) $request->session()->pull('sso_authenticated', false);
        $mdmToken = $request->session()->pull('mdm_user_token');
        $request->session()->forget(['mdm_auth_user', 'mdm_auth_is_local', 'sso_sub']);
        if (is_string($mdmToken) && $mdmToken !== '') {
            $apiService->logoutUserToken($mdmToken);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($wasSso) {
            $ssoLogoutUrl = $ssoService->buildLogoutUrl();
            if ($ssoLogoutUrl !== null) {
                return Inertia::location($ssoLogoutUrl);
            }
        }

        return redirect('/');
    }
}
