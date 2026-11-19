<?php

namespace App\Http\Controllers\Web\StoreAdmin;

use App\Http\Controllers\Controller;
use App\Support\StoreContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderPageController extends Controller
{
    public function __invoke(Request $request): View
    {
        $store = StoreContext::fromRequest($request);
        $role = StoreContext::roleFromRequest($request);

        return view('store-admin.orders', [
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'role' => $role?->value,
            ],
        ]);
    }
}
