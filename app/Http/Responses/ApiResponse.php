<?php

namespace App\Http\Responses;

use App\Enums\ApiErrorCode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;

final class ApiResponse
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public static function success(
        mixed $data = null,
        string $message = 'OK',
        int $status = 200,
        array $meta = [],
    ): JsonResponse {
        $payload = [
            'success' => true,
            'message' => $message,
            'data' => $data,
        ];

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload, $status);
    }

    public static function created(mixed $data = null, string $message = 'Berhasil dibuat.'): JsonResponse
    {
        return self::success($data, $message, 201);
    }

    /**
     * @param  array<string, mixed>  $extraMeta
     */
    public static function paginated(
        LengthAwarePaginator|ResourceCollection $items,
        string $message = 'OK',
        array $extraMeta = [],
    ): JsonResponse {
        $paginator = $items instanceof ResourceCollection ? $items->resource : $items;

        $meta = array_merge([
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ], $extraMeta);

        return self::success(
            $items instanceof ResourceCollection ? $items->resolve() : $paginator->items(),
            $message,
            200,
            $meta,
        );
    }

    /**
     * @param  array<int|string, mixed>  $details
     */
    public static function error(
        ApiErrorCode $errorCode,
        string $message,
        array $details = [],
        ?int $status = null,
    ): JsonResponse {
        $payload = [
            'success' => false,
            'error_code' => $errorCode->value,
            'message' => $message,
        ];

        if ($details !== []) {
            $payload['details'] = $details;
        }

        return response()->json($payload, $status ?? $errorCode->httpStatus());
    }
}
