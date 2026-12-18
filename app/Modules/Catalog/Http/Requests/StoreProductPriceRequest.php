<?php

namespace App\Modules\Catalog\Http\Requests;

use App\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreProductPriceRequest extends FormRequest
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
            'price_type' => ['required', 'string', 'in:normal,grosir'],
            'amount' => ['required', 'integer', 'min:1'],
            'min_qty' => ['nullable', 'integer', 'min:2'],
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
                if (! $product instanceof Product) {
                    return;
                }

                $priceType = (string) $this->input('price_type');
                $rawMinQty = $this->input('min_qty');
                $minQty = $rawMinQty !== null && $rawMinQty !== '' ? (int) $rawMinQty : null;

                if ($priceType === 'normal') {
                    if ($minQty !== null) {
                        $validator->errors()->add('min_qty', 'Harga normal tidak boleh memiliki minimal qty.');
                    }

                    if ($product->prices()->where('price_type', 'normal')->exists()) {
                        $validator->errors()->add('price_type', 'Produk ini sudah memiliki harga normal.');
                    }

                    return;
                }

                if ($minQty === null) {
                    $validator->errors()->add('min_qty', 'Minimal qty wajib diisi untuk tier harga grosir.');

                    return;
                }

                $wholesaleCount = $product->prices()->where('price_type', 'grosir')->count();
                if ($wholesaleCount >= Product::MAX_WHOLESALE_TIERS) {
                    $validator->errors()->add('price_type', 'Maksimal '.Product::MAX_WHOLESALE_TIERS.' tier harga grosir per produk.');
                }

                $duplicateMinQty = $product->prices()
                    ->where('price_type', 'grosir')
                    ->where('min_qty', $minQty)
                    ->exists();

                if ($duplicateMinQty) {
                    $validator->errors()->add('min_qty', 'Minimal qty tier grosir sudah digunakan pada produk ini.');
                }
            },
        ];
    }
}
