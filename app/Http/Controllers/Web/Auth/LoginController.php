<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\AuthService;
use App\Services\CartService;
use App\Services\WishlistService;
use App\Support\GuestToken;
use App\Support\IpShield;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly CartService $cartService,
        private readonly WishlistService $wishlistService,
        private readonly IpShield $ipShield,
    ) {}

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $credentials = $request->validated();

        try {
            $user = $this->authService->verifyCredentials(
                $credentials['email'],
                $credentials['password'],
            );
        } catch (ValidationException $e) {
            $ip = trim((string) ($request->ip() ?? ''));
            if ($ip !== '') {
                $this->ipShield->recordStrike($ip, 'failed_login', 2);
            }

            throw $e;
        }

        $guestTokenHash = GuestToken::hashFromRequest($request);
        $this->cartService->mergeGuestCartIntoUser($user, $guestTokenHash);
        $this->wishlistService->mergeGuestWishlistIntoUser($user, $guestTokenHash);

        Auth::guard('web')->login($user, (bool) ($credentials['remember'] ?? false));
        $request->session()->regenerate();

        return redirect()->intended(route('account'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
