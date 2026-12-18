<?php

namespace App\Modules\Catalog\Http\Requests;

use App\Models\Product;
use App\Models\ProductPrice;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateProductPriceRequest extends FormRequest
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
            'price_type' => ['sometimes', 'string', 'in:normal,grosir'],
            'amount' => ['sometimes', 'integer', 'min:1'],
            'min_qty' => ['sometimes', 'nullable', 'integer', 'min:2'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $product = $this->route('product');
                $price = $this->route('price');

                if (! $product instanceof Product || ! $price instanceof ProductPrice) {
                    return;
                }

                $effectiveType = $this->has('price_type')
                    ? (string) $this->input('price_type')
                    : $price->price_type;

                if ($this->has('min_qty')) {
                    $rawMinQty = $this->input('min_qty');
                    $effectiveMinQty = $rawMinQty !== null && $rawMinQty !== '' ? (int) $rawMinQty : null;
                } else {
                    $effectiveMinQty = $effectiveType === 'normal' ? null : $price->min_qty;
                }

                if ($effectiveType === 'normal') {
                    if ($effectiveMinQty !== null) {
                        $validator->errors()->add('min_qty', 'Harga normal tidak boleh memiliki minimal qty.');
                    }

                    $otherNormalExists = $product->prices()
                        ->where('price_type', 'normal')
                        ->where('id', '!=', $price->id)
                        ->exists();

                    if ($otherNormalExists) {
                        $validator->errors()->add('price_type', 'Produk ini sudah memiliki harga normal.');
                    }

                    return;
                }

                if ($effectiveMinQty === null) {
                    $validator->errors()->add('min_qty', 'Minimal qty wajib diisi untuk tier harga grosir.');

                    return;
                }

                $otherWholesaleCount = $product->prices()
                    ->where('price_type', 'grosir')
                    ->where('id', '!=', $price->id)
                    ->count();

                if ($otherWholesaleCount >= Product::MAX_WHOLESALE_TIERS) {
                    $validator->errors()->add('price_type', 'Maksimal '.Product::MAX_WHOLESALE_TIERS.' tier harga grosir per produk.');
                }

                $duplicateMinQty = $product->prices()
                    ->where('price_type', 'grosir')
                    ->where('min_qty', $effectiveMinQty)
                    ->where('id', '!=', $price->id)
                    ->exists();

                if ($duplicateMinQty) {
                    $validator->errors()->add('min_qty', 'Minimal qty tier grosir sudah digunakan pada produk ini.');
                }
            },
        ];
    }
}
