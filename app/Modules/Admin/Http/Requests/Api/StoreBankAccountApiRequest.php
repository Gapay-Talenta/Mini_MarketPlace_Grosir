<?php

namespace App\Modules\Admin\Http\Requests\Api;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreBankAccountApiRequest extends FormRequest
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
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'bank_name' => ['required', 'string', 'max:60'],
            'account_number' => ['required', 'string', 'regex:/^[0-9]{6,30}$/'],
            'account_holder_name' => ['required', 'string', 'max:120'],
            'status' => ['sometimes', 'string', 'in:pending,verified,rejected'],
        ];
    }
}
