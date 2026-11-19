<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\AddressResource;
use App\Services\AddressService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function __construct(
        private readonly AddressService $addressService,
    ) {}

    public function __invoke(Request $request): View
    {
        $user = $request->user()->load(['storeMemberships.store']);
        $addresses = AddressResource::collection($this->addressService->listForUser($user))->resolve($request);

        return view('account.index', [
            'user' => $user,
            'accountPortalProps' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone ?? '',
                    'is_super_admin' => (bool) $user->is_super_admin,
                ],
                'addresses' => $addresses,
                'manualTransferBanks' => config('commerce.manual_transfer.bank_accounts', []),
                'catalogUrl' => route('catalog'),
            ],
        ]);
    }
}
