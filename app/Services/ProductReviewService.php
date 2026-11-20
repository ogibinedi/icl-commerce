<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\StoreStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class ProductReviewService
{
    /**
     * Aggregate rating summary for visible reviews of a product.
     *
     * @return array{
     *     rating_avg: ?float,
     *     reviews_count: int,
     *     distribution: array<int, int>
     * }
     */
    public function getPublicSummary(int $productId): array
    {
        $rows = ProductReview::query()
            ->where('product_id', $productId)
            ->where('is_visible', true)
            ->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        $distribution = [
            5 => (int) ($rows[5] ?? 0),
            4 => (int) ($rows[4] ?? 0),
            3 => (int) ($rows[3] ?? 0),
            2 => (int) ($rows[2] ?? 0),
            1 => (int) ($rows[1] ?? 0),
        ];

        $reviewsCount = array_sum($distribution);
        $ratingSum = 0;
        foreach ($distribution as $stars => $count) {
            $ratingSum += $stars * $count;
        }

        return [
            'rating_avg' => $reviewsCount > 0 ? round($ratingSum / $reviewsCount, 1) : null,
            'reviews_count' => $reviewsCount,
            'distribution' => $distribution,
        ];
    }

    public function paginatePublicReviews(
        int $productId,
        ?int $ratingFilter = null,
        string $sort = 'newest',
        int $perPage = 10,
    ): LengthAwarePaginator {
        $this->assertPublicProduct($productId);

        $query = ProductReview::query()
            ->where('product_id', $productId)
            ->where('is_visible', true)
            ->with('user:id,name');

        if ($ratingFilter !== null && $ratingFilter >= 1 && $ratingFilter <= 5) {
            $query->where('rating', $ratingFilter);
        }

        match ($sort) {
            'highest' => $query->orderByDesc('rating')->orderByDesc('id'),
            'lowest' => $query->orderBy('rating')->orderByDesc('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        $safePerPage = max(1, min(30, $perPage));

        return $query->paginate($safePerPage);
    }

    public function findEligibleCompletedOrder(User $user, int $productId): ?Order
    {
        return Order::query()
            ->where('user_id', $user->id)
            ->where('status', OrderStatus::COMPLETED)
            ->whereHas('items.variant', fn (Builder $vq) => $vq
                ->withTrashed()
                ->where('product_id', $productId))
            ->with(['items' => fn ($iq) => $iq
                ->whereHas('variant', fn (Builder $vq) => $vq
                    ->withTrashed()
                    ->where('product_id', $productId))
                ->orderBy('id')])
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Inspect whether the authenticated user can write a review and return their existing review.
     *
     * @return array{
     *     can_review: bool,
     *     has_completed_order: bool,
     *     eligible_order_id: ?int,
     *     review: ?ProductReview
     * }
     */
    public function getViewerReviewState(User $user, int $productId): array
    {
        $product = $this->assertPublicProduct($productId);

        $existingReview = ProductReview::query()
            ->where('product_id', $product->id)
            ->where('user_id', $user->id)
            ->with('user:id,name')
            ->first();

        $eligibleOrder = $this->findEligibleCompletedOrder($user, $product->id);

        return [
            'can_review' => $eligibleOrder !== null,
            'has_completed_order' => $eligibleOrder !== null,
            'eligible_order_id' => $eligibleOrder?->id,
            'review' => $existingReview,
        ];
    }

    public function upsertReview(
        User $user,
        int $productId,
        int $rating,
        ?string $title,
        string $comment,
    ): ProductReview {
        $product = $this->assertPublicProduct($productId);
        $eligibleOrder = $this->findEligibleCompletedOrder($user, $product->id);

        if ($eligibleOrder === null) {
            throw new AccessDeniedHttpException(
                'Hanya pembeli dengan pesanan selesai untuk produk ini yang dapat menulis ulasan.',
            );
        }

        $normalizedTitle = $this->sanitizeSingleLine($title, 120);
        $normalizedComment = $this->sanitizeMultiline($comment, 2000);

        if ($normalizedComment === null || mb_strlen($normalizedComment) < 5) {
            throw ValidationException::withMessages([
                'comment' => ['Ulasan wajib berisi minimal 5 karakter setelah spasi dipangkas.'],
            ]);
        }

        $variantLabel = $this->resolveVariantLabel($eligibleOrder->items->first());

        $review = ProductReview::query()->updateOrCreate(
            [
                'product_id' => $product->id,
                'user_id' => $user->id,
            ],
            [
                'store_id' => $product->store_id,
                'order_id' => $eligibleOrder->id,
                'rating' => max(1, min(5, $rating)),
                'title' => $normalizedTitle,
                'comment' => $normalizedComment,
                'variant_label' => $variantLabel,
                'is_visible' => true,
            ],
        );

        return $review->refresh()->load('user:id,name');
    }

    public function deleteOwnReview(User $user, int $productId): void
    {
        $review = ProductReview::query()
            ->where('product_id', $productId)
            ->where('user_id', $user->id)
            ->first();

        if ($review === null) {
            abort(404, 'Ulasan Anda untuk produk ini tidak ditemukan.');
        }

        $review->delete();
    }

    private function assertPublicProduct(int $productId): Product
    {
        $product = Product::query()
            ->whereKey($productId)
            ->where('is_active', true)
            ->whereHas('store', fn (Builder $sq) => $sq->where('status', StoreStatus::ACTIVE))
            ->whereHas('variants', fn (Builder $vq) => $vq->where('is_active', true))
            ->first();

        if ($product === null) {
            abort(404, 'Produk tidak ditemukan.');
        }

        return $product;
    }

    private function resolveVariantLabel(?OrderItem $item): ?string
    {
        if ($item === null) {
            return null;
        }

        $snapshot = is_array($item->attributes_snapshot) ? $item->attributes_snapshot : [];
        $parts = array_values(array_filter(array_map(
            static fn (mixed $v): string => trim((string) $v),
            $snapshot,
        )));

        $label = $parts !== []
            ? implode(' / ', $parts)
            : trim((string) $item->sku_snapshot);

        return $this->sanitizeSingleLine($label, 160);
    }

    private function sanitizeSingleLine(?string $value, int $maxLength): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $cleaned = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);
        $trimmed = trim(preg_replace('/\s+/u', ' ', (string) $cleaned) ?? '');
        if ($trimmed === '') {
            return null;
        }

        return mb_substr($trimmed, 0, $maxLength);
    }

    private function sanitizeMultiline(string $value, int $maxLength): ?string
    {
        $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $value);
        $trimmed = trim((string) $cleaned);
        if ($trimmed === '') {
            return null;
        }

        return mb_substr($trimmed, 0, $maxLength);
    }
}
