<?php

namespace App\Modules\Catalog\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProductRequest extends FormRequest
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
            'name' => ['sometimes', 'string', 'max:150'],
            'category' => ['sometimes', 'string', 'in:bahan_pangan,minuman,alat_tulis,kebersihan,rumah_tangga,lainnya'],
            'sales_unit' => ['sometimes', 'string', 'in:pcs,kardus,karung,pack,rim,kg,liter'],
            'description' => ['sometimes', 'nullable', 'string'],
            'photo_path' => ['sometimes', 'nullable', 'string', 'max:255'],
            'weight_gram' => ['sometimes', 'integer', 'min:1'],
            'stock' => ['sometimes', 'integer', 'min:0'],
            'status' => ['sometimes', 'string', 'in:aktif,arsip,habis'],
        ];
    }
}
