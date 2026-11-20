<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ProductReviewResource;
use App\Http\Responses\ApiResponse;
use App\Services\ProductReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductReviewController extends Controller
{
    public function __construct(
        private readonly ProductReviewService $reviewService,
    ) {}

    public function index(Request $request, int $productId): JsonResponse
    {
        $validated = $request->validate([
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'sort' => ['nullable', 'string', 'in:newest,highest,lowest'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:30'],
        ]);

        $ratingFilter = isset($validated['rating']) ? (int) $validated['rating'] : null;
        $sort = (string) ($validated['sort'] ?? 'newest');
        $perPage = (int) ($validated['per_page'] ?? 10);

        $paginator = $this->reviewService->paginatePublicReviews(
            productId: $productId,
            ratingFilter: $ratingFilter,
            sort: $sort,
            perPage: $perPage,
        );

        $summary = $this->reviewService->getPublicSummary($productId);

        return ApiResponse::success([
            'summary' => $summary,
            'reviews' => ProductReviewResource::collection($paginator->getCollection())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}
