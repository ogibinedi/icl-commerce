<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Address;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CheckoutPageController extends Controller
{
    public function cart(Request $request): View
    {
        return view('storefront.cart', [
            'workbenchProps' => $this->buildProps($request, 'cart'),
        ]);
    }

    public function checkout(Request $request): View
    {
        return view('storefront.checkout', [
            'workbenchProps' => $this->buildProps($request, 'checkout'),
        ]);
    }

    public function guestLookup(Request $request): View
    {
        $rawCode = $request->query('code');
        $initialCode = is_string($rawCode) && preg_match('/^[A-Za-z0-9-]{4,40}$/', trim($rawCode)) === 1
            ? strtoupper(trim($rawCode))
            : '';

        return view('storefront.guest-order-lookup', [
            'lookupProps' => [
                'initialCode' => $initialCode,
                'catalogUrl' => route('catalog'),
                'checkoutUrl' => route('checkout.index'),
                'loginUrl' => route('login'),
                'manualTransferBanks' => config('commerce.manual_transfer.bank_accounts', []),
            ],
        ]);
    }

    public function wishlist(Request $request): View
    {
        return view('storefront.wishlist', [
            'wishlistProps' => [
                'catalogUrl' => route('catalog'),
                'cartUrl' => route('cart.index'),
                'checkoutUrl' => route('checkout.index'),
                'loginUrl' => route('login'),
                'isAuthenticated' => $request->user() !== null,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildProps(Request $request, string $mode): array
    {
        $user = $request->user();
        $addresses = [];

        if ($user !== null) {
            $addresses = Address::query()
                ->where('user_id', $user->id)
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->get()
                ->map(static fn (Address $address): array => [
                    'id' => $address->id,
                    'label' => $address->label,
                    'recipient_name' => $address->recipient_name,
                    'phone' => $address->phone,
                    'address_line' => $address->address_line,
                    'province' => $address->province,
                    'city' => $address->city,
                    'district' => $address->district,
                    'postal_code' => $address->postal_code,
                    'destination_code' => $address->destination_code,
                    'is_default' => (bool) $address->is_default,
                ])
                ->all();
        }

        return [
            'mode' => $mode,
            'catalogUrl' => route('catalog'),
            'cartUrl' => route('cart.index'),
            'checkoutUrl' => route('checkout.index'),
            'guestLookupUrl' => route('orders.guest_lookup'),
            'loginUrl' => route('login'),
            'accountUrl' => route('account'),
            'user' => $user !== null ? [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
            ] : null,
            'addresses' => $addresses,
            'manualTransferBanks' => config('commerce.manual_transfer.bank_accounts', []),
        ];
    }
}
