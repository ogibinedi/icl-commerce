<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Services\AuthService;
use App\Services\CartService;
use App\Services\WishlistService;
use App\Support\GuestToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly CartService $cartService,
        private readonly WishlistService $wishlistService,
    ) {}

    public function create(): View
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $user = $this->authService->register($request->validated());

        $guestTokenHash = GuestToken::hashFromRequest($request);
        $this->cartService->mergeGuestCartIntoUser($user, $guestTokenHash);
        $this->wishlistService->mergeGuestWishlistIntoUser($user, $guestTokenHash);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->route('account');
    }
}
