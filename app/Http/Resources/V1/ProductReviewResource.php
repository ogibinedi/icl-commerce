<?php

namespace App\Http\Resources\V1;

use App\Models\ProductReview;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProductReview
 */
class ProductReviewResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $reviewerName = trim((string) ($this->user?->name ?? 'Pembeli'));
        if ($reviewerName === '') {
            $reviewerName = 'Pembeli';
        }

        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'rating' => (int) $this->rating,
            'title' => $this->title,
            'comment' => $this->comment,
            'variant_label' => $this->variant_label,
            'is_verified_purchase' => true,
            'reviewer_name' => $reviewerName,
            'reviewer_initials' => $this->resolveInitials($reviewerName),
            'created_at' => $this->created_at?->utc()->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->utc()->toIso8601ZuluString(),
        ];
    }

    private function resolveInitials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name)) ?: [];
        $letters = [];
        foreach ($words as $word) {
            if ($word === '') {
                continue;
            }
            $letters[] = mb_strtoupper(mb_substr($word, 0, 1));
            if (count($letters) >= 2) {
                break;
            }
        }

        return $letters !== [] ? implode('', $letters) : 'PB';
    }
}
