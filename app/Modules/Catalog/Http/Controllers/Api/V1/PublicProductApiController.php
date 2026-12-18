<?php

namespace App\Modules\Catalog\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Modules\Catalog\Http\Resources\ProductResource;
use App\Modules\Catalog\Services\PublicCatalogQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Endpoint REST API publik (read-only) untuk katalog marketplace.
 * Seluruh bypass scope terisolasi di dalam PublicCatalogQuery.
 */
final class PublicProductApiController extends Controller
{
    public function index(Request $request, PublicCatalogQuery $catalog): AnonymousResourceCollection
    {
        $category = $request->query('category');
        $categoryFilter = is_string($category) && $category !== '' ? $category : null;

        return ProductResource::collection($catalog->forMarketplace($categoryFilter));
    }

    public function show(int $product, PublicCatalogQuery $catalog): ProductResource
    {
        $found = $catalog->findActiveProduct($product);

        if (! $found instanceof Product) {
            abort(404, 'Produk tidak ditemukan.');
        }

        return new ProductResource($found);
    }
}
