<?php

namespace App\Modules\Admin\Http\Requests;

use App\Models\Store;
use Illuminate\Foundation\Http\FormRequest;

class ApproveStoreApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Store::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'commission_rate' => ['required', 'numeric', 'between:0,100'],
            'rate_per_kg' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'commission_rate' => 'tarif komisi awal',
            'rate_per_kg' => 'tarif ongkir per kg',
        ];
    }
}
