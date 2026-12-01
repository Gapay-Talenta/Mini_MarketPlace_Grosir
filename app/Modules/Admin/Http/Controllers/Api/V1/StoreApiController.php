<?php

namespace App\Modules\Admin\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Modules\Admin\Http\Requests\Api\StoreStoreApiRequest;
use App\Modules\Admin\Http\Requests\UpdateStoreRequest;
use App\Modules\Admin\Http\Resources\StoreResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

final class StoreApiController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $stores = Store::query()
            ->orderBy('name')
            ->get();

        return StoreResource::collection($stores);
    }

    public function store(StoreStoreApiRequest $request): JsonResponse
    {
        /** @var array{slug: string, name: string, description?: string|null, status?: string} $validated */
        $validated = $request->validated();

        $store = Store::query()->create([
            'slug' => $validated['slug'],
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'status' => $validated['status'] ?? 'aktif',
        ]);

        return (new StoreResource($store))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Store $store): StoreResource
    {
        return new StoreResource($store);
    }

    public function update(UpdateStoreRequest $request, Store $store): StoreResource
    {
        $store->update($request->validated());

        return new StoreResource($store->refresh());
    }

    public function destroy(Store $store): JsonResponse
    {
        $store->delete();

        return response()->json([
            'message' => 'Toko berhasil dihapus.',
        ], Response::HTTP_OK);
    }
}
