<?php

namespace App\Http\Requests\Api\V1\Checkout;

use App\Enums\FulfillmentType;
use App\Support\PhoneNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $headerName = (string) config('commerce.checkout.idempotency_header', 'Idempotency-Key');
        $rawKey = $this->header($headerName);

        $user = $this->user();
        $customer = is_array($this->input('customer')) ? $this->input('customer') : [];

        $customerName = isset($customer['name']) && is_string($customer['name'])
            ? trim($customer['name'])
            : ($user?->name ?? '');
        $customerEmail = isset($customer['email']) && is_string($customer['email'])
            ? strtolower(trim($customer['email']))
            : ($user?->email ?? '');
        $rawCustomerPhone = isset($customer['phone']) && is_string($customer['phone'])
            ? $customer['phone']
            : ($user?->phone ?? null);
        $customerPhone = PhoneNormalizer::normalize(is_string($rawCustomerPhone) ? $rawCustomerPhone : null);

        $merged = [
            'idempotency_key' => is_string($rawKey) ? trim($rawKey) : '',
            'fulfillment_type' => is_string($this->input('fulfillment_type'))
                ? strtolower(trim($this->input('fulfillment_type')))
                : FulfillmentType::DELIVERY->value,
            'customer' => [
                'name' => $customerName,
                'email' => $customerEmail,
                'phone' => $customerPhone,
            ],
        ];

        $address = $this->input('address');
        if (is_array($address)) {
            $merged['address'] = [
                'recipient_name' => isset($address['recipient_name']) && is_string($address['recipient_name'])
                    ? trim($address['recipient_name'])
                    : $customerName,
                'phone' => PhoneNormalizer::normalize(
                    isset($address['phone']) && is_string($address['phone'])
                        ? $address['phone']
                        : $rawCustomerPhone,
                ),
                'address_line' => isset($address['address_line']) && is_string($address['address_line'])
                    ? trim($address['address_line'])
                    : '',
                'province' => isset($address['province']) && is_string($address['province'])
                    ? trim($address['province'])
                    : '',
                'city' => isset($address['city']) && is_string($address['city'])
                    ? trim($address['city'])
                    : '',
                'district' => isset($address['district']) && is_string($address['district'])
                    ? trim($address['district'])
                    : null,
                'postal_code' => isset($address['postal_code']) && is_string($address['postal_code'])
                    ? trim($address['postal_code'])
                    : '',
                'destination_code' => isset($address['destination_code']) && is_string($address['destination_code'])
                    ? trim($address['destination_code'])
                    : null,
            ];
        }

        $this->merge($merged);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $isDeliveryWithoutSavedAddress = $this->input('fulfillment_type') === FulfillmentType::DELIVERY->value
            && ! $this->filled('address_id');

        $addressRequired = $isDeliveryWithoutSavedAddress ? 'required' : 'nullable';

        return [
            'idempotency_key' => ['required', 'string', 'min:8', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'fulfillment_type' => ['required', Rule::enum(FulfillmentType::class)],
            'customer' => ['required', 'array'],
            'customer.name' => ['required', 'string', 'max:120'],
            'customer.email' => ['required', 'string', 'email', 'max:160'],
            'customer.phone' => ['required', 'string', 'regex:/^628[1-9][0-9]{7,11}$/'],
            'address_id' => ['nullable', 'integer', 'min:1'],
            'address' => [$addressRequired, 'array'],
            'address.recipient_name' => [$addressRequired, 'string', 'max:120'],
            'address.phone' => [$addressRequired, 'string', 'regex:/^628[1-9][0-9]{7,11}$/'],
            'address.address_line' => [$addressRequired, 'string', 'max:500'],
            'address.province' => [$addressRequired, 'string', 'max:100'],
            'address.city' => [$addressRequired, 'string', 'max:100'],
            'address.district' => ['nullable', 'string', 'max:100'],
            'address.postal_code' => [$addressRequired, 'string', 'max:16'],
            'address.destination_code' => ['nullable', 'string', 'max:64'],
            'store_notes' => ['sometimes', 'array', 'max:20'],
            'store_notes.*' => ['nullable', 'string', 'max:255'],
            'shipping_selections' => ['sometimes', 'nullable', 'array', 'max:20'],
            'shipping_selections.*' => ['required', 'array'],
            'shipping_selections.*.courier' => ['required', 'string', 'max:40'],
            'shipping_selections.*.service' => ['required', 'string', 'max:80'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'idempotency_key.required' => 'Header Idempotency-Key wajib disertakan untuk checkout.',
            'customer.phone.regex' => 'Format nomor telepon pemesan tidak valid (gunakan nomor Indonesia 08xx / 628xx).',
            'address.phone.regex' => 'Format nomor telepon penerima tidak valid (gunakan nomor Indonesia 08xx / 628xx).',
        ];
    }
}
