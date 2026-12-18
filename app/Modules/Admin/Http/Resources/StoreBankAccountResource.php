<?php

namespace App\Modules\Admin\Http\Resources;

use App\Models\StoreBankAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StoreBankAccount
 */
class StoreBankAccountResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'store_id' => $this->store_id,
            'bank_name' => $this->bank_name,
            'account_last4' => $this->account_last4,
            'account_holder_name' => $this->account_holder_name,
            'status' => $this->status,
            'store' => $this->whenLoaded('store', fn (): array => [
                'id' => $this->store?->id,
                'slug' => $this->store?->slug,
                'name' => $this->store?->name,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
