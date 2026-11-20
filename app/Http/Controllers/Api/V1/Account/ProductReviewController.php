<?php

namespace App\Http\Controllers\Api\V1\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Account\UpsertProductReviewRequest;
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

    public function show(Request $request, int $productId): JsonResponse
    {
        $state = $this->reviewService->getViewerReviewState($request->user(), $productId);
        $summary = $this->reviewService->getPublicSummary($productId);

        return ApiResponse::success([
            'can_review' => $state['can_review'],
            'has_completed_order' => $state['has_completed_order'],
            'eligible_order_id' => $state['eligible_order_id'],
            'review' => $state['review'] !== null
                ? (new ProductReviewResource($state['review']))->resolve($request)
                : null,
            'summary' => $summary,
        ]);
    }

    public function upsert(UpsertProductReviewRequest $request, int $productId): JsonResponse
    {
        $data = $request->validated();

        $review = $this->reviewService->upsertReview(
            user: $request->user(),
            productId: $productId,
            rating: (int) $data['rating'],
            title: isset($data['title']) ? (string) $data['title'] : null,
            comment: (string) $data['comment'],
        );

        $summary = $this->reviewService->getPublicSummary($productId);

        return ApiResponse::success([
            'review' => (new ProductReviewResource($review))->resolve($request),
            'summary' => $summary,
        ], 'Ulasan produk berhasil disimpan.');
    }

    public function destroy(Request $request, int $productId): JsonResponse
    {
        $this->reviewService->deleteOwnReview($request->user(), $productId);
        $summary = $this->reviewService->getPublicSummary($productId);

        return ApiResponse::success([
            'summary' => $summary,
        ], 'Ulasan produk dihapus.');
    }
}
