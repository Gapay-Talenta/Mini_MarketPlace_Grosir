<?php

namespace App\Modules\Catalog\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class ProductResource extends JsonResource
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
            'name' => $this->name,
            'category' => $this->category,
            'sales_unit' => $this->sales_unit,
            'description' => $this->description,
            'photo_path' => $this->photo_path,
            'weight_gram' => $this->weight_gram,
            'stock' => $this->stock,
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
