<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SubmitStoreApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawPhone = (string) $this->input('pic_phone', '');
        $normalizedPhone = preg_replace('/[^0-9+]/', '', $rawPhone) ?? '';
        $slugSource = (string) ($this->input('store_slug') ?: $this->input('store_name', ''));

        $this->merge([
            'store_slug' => Str::slug($slugSource),
            'pic_phone' => $normalizedPhone,
            'account_number' => preg_replace('/\D+/', '', (string) $this->input('account_number', '')) ?? '',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'store_name' => ['required', 'string', 'max:120'],
            'store_slug' => [
                'required',
                'alpha_dash',
                'max:80',
                Rule::unique('stores', 'slug'),
                Rule::unique('store_applications', 'store_slug')->where('status', 'pending'),
            ],
            'description' => ['nullable', 'string', 'max:500'],
            'pic_name' => ['required', 'string', 'max:120'],
            'pic_email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
                Rule::unique('store_applications', 'pic_email')->where('status', 'pending'),
            ],
            'pic_phone' => [
                'required',
                'string',
                'regex:/^(\+62|62|0)[0-9]{8,14}$/',
                Rule::unique('users', 'phone'),
            ],
            'bank_name' => ['required', 'string', 'max:60'],
            'account_holder_name' => ['required', 'string', 'max:120'],
            'account_number' => ['required', 'digits_between:6,20'],
            'terms' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'store_name' => 'nama toko grosir',
            'store_slug' => 'slug URL toko',
            'description' => 'deskripsi toko',
            'pic_name' => 'nama penanggung jawab',
            'pic_email' => 'surel penanggung jawab',
            'pic_phone' => 'nomor WhatsApp',
            'bank_name' => 'nama bank',
            'account_holder_name' => 'nama pemilik rekening',
            'account_number' => 'nomor rekening',
            'terms' => 'syarat dan ketentuan',
        ];
    }
}
