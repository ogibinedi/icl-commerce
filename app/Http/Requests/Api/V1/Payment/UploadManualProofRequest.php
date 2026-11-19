<?php

namespace App\Http\Requests\Api\V1\Payment;

use Illuminate\Foundation\Http\FormRequest;

class UploadManualProofRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $maxKb = max(512, (int) config('commerce.security.proof_max_kb', 5120));

        return [
            'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', "max:{$maxKb}"],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'sender_name' => ['nullable', 'string', 'max:120'],
            'transfer_note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'proof.required' => 'Berkas bukti transfer wajib diunggah.',
            'proof.mimes' => 'Bukti transfer harus berupa gambar JPG, PNG, WebP, atau PDF.',
        ];
    }
}
