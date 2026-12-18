<?php

namespace App\Modules\Admin\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StoreBankAccount;
use App\Modules\Admin\Http\Requests\Api\StoreBankAccountApiRequest;
use App\Modules\Admin\Http\Requests\Api\UpdateBankAccountApiRequest;
use App\Modules\Admin\Http\Resources\StoreBankAccountResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

/**
 * CRUD REST API rekening bank toko (Admin Hub).
 * Nomor rekening disimpan terenkripsi; response hanya mengekspos account_last4.
 */
final class BankAccountApiController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $storeId = $request->query('store_id');

        $accounts = StoreBankAccount::query()
            ->with('store:id,slug,name')
            ->when(
                is_numeric($storeId),
                fn ($query) => $query->where('store_id', (int) $storeId),
            )
            ->latest('id')
            ->get();

        return StoreBankAccountResource::collection($accounts);
    }

    public function store(StoreBankAccountApiRequest $request): JsonResponse
    {
        /** @var array{store_id: int, bank_name: string, account_number: string, account_holder_name: string, status?: string} $validated */
        $validated = $request->validated();

        $accountNumber = $validated['account_number'];

        $bankAccount = StoreBankAccount::query()->create([
            'store_id' => $validated['store_id'],
            'bank_name' => $validated['bank_name'],
            'account_number_encrypted' => $accountNumber,
            'account_last4' => substr($accountNumber, -4),
            'account_holder_name' => $validated['account_holder_name'],
            'status' => $validated['status'] ?? 'pending',
        ]);

        $bankAccount->load('store:id,slug,name');

        return (new StoreBankAccountResource($bankAccount))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(StoreBankAccount $bankAccount): StoreBankAccountResource
    {
        $bankAccount->load('store:id,slug,name');

        return new StoreBankAccountResource($bankAccount);
    }

    public function update(UpdateBankAccountApiRequest $request, StoreBankAccount $bankAccount): StoreBankAccountResource
    {
        /** @var array{bank_name?: string, account_number?: string, account_holder_name?: string, status?: string} $validated */
        $validated = $request->validated();

        $payload = [];

        if (array_key_exists('bank_name', $validated)) {
            $payload['bank_name'] = $validated['bank_name'];
        }

        if (array_key_exists('account_number', $validated)) {
            $payload['account_number_encrypted'] = $validated['account_number'];
            $payload['account_last4'] = substr($validated['account_number'], -4);
        }

        if (array_key_exists('account_holder_name', $validated)) {
            $payload['account_holder_name'] = $validated['account_holder_name'];
        }

        if (array_key_exists('status', $validated)) {
            $payload['status'] = $validated['status'];
        }

        if ($payload !== []) {
            $bankAccount->update($payload);
        }

        $bankAccount->refresh()->load('store:id,slug,name');

        return new StoreBankAccountResource($bankAccount);
    }

    public function destroy(StoreBankAccount $bankAccount): JsonResponse
    {
        $bankAccount->delete();

        return response()->json([
            'message' => 'Rekening bank toko berhasil dihapus.',
        ], Response::HTTP_OK);
    }
}
