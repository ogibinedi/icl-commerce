<?php

namespace App\Http\Controllers\Web\StoreAdmin;

use App\Http\Controllers\Controller;
use App\Support\StoreContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardPageController extends Controller
{
    public function __invoke(Request $request): View
    {
        $store = StoreContext::fromRequest($request);
        $role = StoreContext::roleFromRequest($request);
        $user = $request->user();

        return view('store-admin.dashboard', [
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'role' => $role?->value,
                'role_label' => $role?->label() ?? '',
                'origin_destination_code' => $store->originDestinationCode,
            ],
            'userSummary' => [
                'name' => $user?->name ?? 'Admin Toko',
                'email' => $user?->email ?? '',
                'is_super_admin' => (bool) ($user?->is_super_admin ?? false),
            ],
        ]);
    }
}
