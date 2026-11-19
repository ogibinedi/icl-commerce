<?php

namespace App\Http\Controllers\Web\StoreAdmin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Support\StoreContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsPageController extends Controller
{
    public function __invoke(Request $request): View
    {
        $context = StoreContext::fromRequest($request);
        $role = StoreContext::roleFromRequest($request);
        $storeModel = Store::query()->findOrFail($context->id);

        return view('store-admin.settings', [
            'store' => [
                'id' => $storeModel->id,
                'name' => $storeModel->name,
                'slug' => $storeModel->slug,
                'role' => $role?->value,
                'role_label' => $role?->label() ?? '',
                'origin_destination_code' => $storeModel->origin_destination_code,
                'address_line' => $storeModel->address_line,
                'description' => $storeModel->description,
                'announcement_text' => $storeModel->announcement_text,
                'phone' => $storeModel->phone,
                'contact_email' => $storeModel->contact_email,
                'supports_pickup' => $storeModel->supports_pickup,
                'public_url' => route('stores.show', $storeModel->slug, false),
            ],
        ]);
    }
}
