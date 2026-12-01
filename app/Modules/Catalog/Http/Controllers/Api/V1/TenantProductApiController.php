<?php

namespace App\Modules\Catalog\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Store;
use App\Modules\Catalog\Http\Requests\StoreProductRequest;
use App\Modules\Catalog\Http\Requests\UpdateProductRequest;
use App\Modules\Catalog\Http\Resources\ProductResource;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

/**
 * CRUD REST API produk milik toko (tenant).
 * Dilindungi 4 lapis: auth:sanctum -> SetTenantContext -> BelongsToTenant + scopeBindings() -> ProductPolicy.
 */
final class TenantProductApiController extends Controller
{
    use AuthorizesRequests;

    public function index(Store $tenant): AnonymousResourceCollection
    {
        $products = Product::query()
            ->orderBy('name')
            ->get();

        return ProductResource::collection($products);
    }

    public function store(StoreProductRequest $request, Store $tenant): JsonResponse
    {
        /** @var array{name: string, category: string, sales_unit: string, description?: string|null, photo_path?: string|null, weight_gram: int, stock?: int, status?: string} $validated */
        $validated = $request->validated();

        $product = Product::query()->create([
            'name' => $validated['name'],
            'category' => $validated['category'],
            'sales_unit' => $validated['sales_unit'],
            'description' => $validated['description'] ?? null,
            'photo_path' => $validated['photo_path'] ?? null,
            'weight_gram' => $validated['weight_gram'],
            'stock' => $validated['stock'] ?? 0,
            'status' => $validated['status'] ?? 'aktif',
        ]);

        return (new ProductResource($product))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Store $tenant, Product $product): ProductResource
    {
        $this->authorize('view', $product);

        return new ProductResource($product);
    }

    public function update(UpdateProductRequest $request, Store $tenant, Product $product): ProductResource
    {
        $this->authorize('update', $product);

        $product->update($request->validated());

        return new ProductResource($product->refresh());
    }

    public function destroy(Store $tenant, Product $product): JsonResponse
    {
        $this->authorize('delete', $product);

        $product->delete();

        return response()->json([
            'message' => 'Produk berhasil dihapus.',
        ], Response::HTTP_OK);
    }
}
