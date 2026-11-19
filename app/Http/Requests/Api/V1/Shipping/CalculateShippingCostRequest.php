<?php

namespace App\Http\Requests\Api\V1\Shipping;

use Illuminate\Foundation\Http\FormRequest;

class CalculateShippingCostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawDestination = $this->input('destination_code', $this->input('destination'));

        $merged = [];
        if (is_string($rawDestination) || is_int($rawDestination)) {
            $merged['destination_code'] = trim((string) $rawDestination);
        }

        if ($this->has('couriers') && is_array($this->input('couriers'))) {
            $merged['couriers'] = array_values(array_filter(array_map(
                static fn (mixed $item): string => strtolower(trim((string) $item)),
                $this->input('couriers'),
            )));
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'destination_code' => ['required', 'string', 'max:64'],
            'store_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'weight_grams' => ['required_with:store_id', 'integer', 'min:1', 'max:1000000'],
            'couriers' => ['sometimes', 'array', 'max:10'],
            'couriers.*' => ['required', 'string', 'max:40'],
        ];
    }
}
