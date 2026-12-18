<?php

namespace App\Modules\Catalog\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Store;
use App\Modules\Catalog\Http\Requests\StoreProductPriceRequest;
use App\Modules\Catalog\Http\Requests\UpdateProductPriceRequest;
use App\Modules\Catalog\Http\Resources\ProductPriceResource;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

/**
 * CRUD REST API harga normal & tier grosir milik produk toko (tenant).
 * Dilindungi 4 lapis: auth:sanctum -> SetTenantContext -> BelongsToTenant + scopeBindings() -> ProductPolicy.
 */
final class TenantProductPriceApiController extends Controller
{
    use AuthorizesRequests;

    public function index(Store $tenant, Product $product): AnonymousResourceCollection
    {
        $this->authorize('view', $product);

        $prices = $product->prices()
            ->orderByRaw("CASE WHEN price_type = 'normal' THEN 0 ELSE 1 END")
            ->orderBy('min_qty')
            ->get();

        return ProductPriceResource::collection($prices);
    }

    public function store(StoreProductPriceRequest $request, Store $tenant, Product $product): JsonResponse
    {
        $this->authorize('update', $product);

        /** @var array{price_type: string, amount: int, min_qty?: int|null} $validated */
        $validated = $request->validated();

        $price = $product->prices()->create([
            'store_id' => $product->store_id,
            'price_type' => $validated['price_type'],
            'amount' => $validated['amount'],
            'min_qty' => $validated['price_type'] === 'normal' ? null : ($validated['min_qty'] ?? null),
        ]);

        return (new ProductPriceResource($price))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Store $tenant, Product $product, ProductPrice $price): ProductPriceResource
    {
        $this->authorize('view', $product);

        return new ProductPriceResource($price);
    }

    public function update(UpdateProductPriceRequest $request, Store $tenant, Product $product, ProductPrice $price): ProductPriceResource
    {
        $this->authorize('update', $product);

        /** @var array{price_type?: string, amount?: int, min_qty?: int|null} $validated */
        $validated = $request->validated();

        if (($validated['price_type'] ?? $price->price_type) === 'normal') {
            $validated['min_qty'] = null;
        }

        $price->update($validated);

        return new ProductPriceResource($price->refresh());
    }

    public function destroy(Store $tenant, Product $product, ProductPrice $price): JsonResponse
    {
        $this->authorize('update', $product);

        $price->delete();

        return response()->json([
            'message' => 'Harga produk berhasil dihapus.',
        ], Response::HTTP_OK);
    }
}
