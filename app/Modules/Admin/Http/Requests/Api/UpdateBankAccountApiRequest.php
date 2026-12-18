<?php

namespace App\Modules\Admin\Http\Requests\Api;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBankAccountApiRequest extends FormRequest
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
            'bank_name' => ['sometimes', 'string', 'max:60'],
            'account_number' => ['sometimes', 'string', 'regex:/^[0-9]{6,30}$/'],
            'account_holder_name' => ['sometimes', 'string', 'max:120'],
            'status' => ['sometimes', 'string', 'in:pending,verified,rejected'],
        ];
    }
}
