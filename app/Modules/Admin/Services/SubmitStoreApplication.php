<?php

namespace App\Modules\Admin\Services;

use App\Models\StoreApplication;

/**
 * Service untuk menyimpan pengajuan pendaftaran mitra toko grosir baru
 * dengan enkripsi nomor rekening bank dan status awal pending.
 */
final class SubmitStoreApplication
{
    /**
     * @param  array{
     *     store_name: string,
     *     store_slug: string,
     *     description?: string|null,
     *     pic_name: string,
     *     pic_email: string,
     *     pic_phone: string,
     *     bank_name: string,
     *     account_holder_name: string,
     *     account_number: string,
     * }  $data
     */
    public function handle(array $data): StoreApplication
    {
        $cleanAccount = preg_replace('/\D+/', '', $data['account_number']) ?? $data['account_number'];

        return StoreApplication::query()->create([
            'store_name' => $data['store_name'],
            'store_slug' => $data['store_slug'],
            'description' => $data['description'] ?? null,
            'pic_name' => $data['pic_name'],
            'pic_email' => $data['pic_email'],
            'pic_phone' => $data['pic_phone'],
            'bank_name' => $data['bank_name'],
            'account_holder_name' => $data['account_holder_name'],
            'account_number_encrypted' => $cleanAccount,
            'account_last4' => substr($cleanAccount, -4),
            'status' => 'pending',
        ]);
    }
}
