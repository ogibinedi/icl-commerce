<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\SiteConfigService;
use App\Support\SafeCmsText;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\View\View;

class CmsPageController extends Controller
{
    public function __construct(
        private readonly SiteConfigService $siteConfigService,
    ) {}

    public function show(string $slug): View
    {
        try {
            $page = $this->siteConfigService->findPublishedPageBySlug($slug);
        } catch (ModelNotFoundException) {
            abort(404);
        }

        return view('storefront.page', [
            'page' => $page,
            'blocks' => SafeCmsText::parseBlocks($page->content),
        ]);
    }
}
