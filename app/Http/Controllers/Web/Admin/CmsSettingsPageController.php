<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Services\SiteConfigService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CmsSettingsPageController extends Controller
{
    public function __construct(
        private readonly SiteConfigService $siteConfigService,
    ) {}

    public function __invoke(Request $request): View
    {
        $user = $request->user();

        return view('admin.cms', [
            'userSummary' => [
                'name' => $user?->name ?? 'Super Admin',
                'email' => $user?->email ?? '',
            ],
            'initialData' => [
                'settings' => $this->siteConfigService->getSettingsDefinitionsWithValues(),
                'pages' => $this->siteConfigService->listAllPagesForAdmin(),
                'menus' => $this->siteConfigService->listAllMenusForAdmin(),
            ],
        ]);
    }
}
