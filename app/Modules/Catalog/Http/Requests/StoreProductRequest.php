<?php

namespace App\Modules\Catalog\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', 'in:bahan_pangan,minuman,alat_tulis,kebersihan,rumah_tangga,lainnya'],
            'sales_unit' => ['required', 'string', 'in:pcs,kardus,karung,pack,rim,kg,liter'],
            'description' => ['nullable', 'string'],
            'photo_path' => ['nullable', 'string', 'max:255'],
            'weight_gram' => ['required', 'integer', 'min:1'],
            'stock' => ['sometimes', 'integer', 'min:0'],
            'status' => ['sometimes', 'string', 'in:aktif,arsip,habis'],
        ];
    }
}
