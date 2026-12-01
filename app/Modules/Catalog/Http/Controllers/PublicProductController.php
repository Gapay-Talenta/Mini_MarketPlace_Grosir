<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Services\PublicCatalogQuery;
use Illuminate\Contracts\View\View;

/**
 * Controller halaman detail produk publik (/produk/{product}).
 * Memakai PublicCatalogQuery agar produk arsip atau toko non-aktif ditolak 404.
 */
final class PublicProductController extends Controller
{
    public function __construct(
        private PublicCatalogQuery $catalog,
    ) {}

    public function show(int $product): View
    {
        $item = $this->catalog->findPublicProduct($product);

        abort_if($item === null, 404);

        return view('catalog::public.show', [
            'product' => $item,
        ]);
    }
}
