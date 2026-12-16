<?php

namespace App\Modules\Admin\Services;

use App\Models\Store;
use App\Models\StoreApplication;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Service untuk meninjau (setujui / tolak) pengajuan mitra toko grosir oleh Admin Hub.
 */
final class ReviewStoreApplication
{
    public function __construct(
        private CreateStore $createStore,
        private AuditLogger $audit,
    ) {}

    /**
     * Menyetujui pengajuan toko: membuat toko, akun owner, komisi awal, ongkir/kg,
     * rekening bank terenkripsi, dan mengirim tautan atur kata sandi secara atomik.
     *
     * @param  array{commission_rate: numeric-string|float|int, rate_per_kg: int}  $terms
     */
    public function approve(StoreApplication $application, array $terms, User $reviewer): Store
    {
        return DB::transaction(function () use ($application, $terms, $reviewer): Store {
            $locked = StoreApplication::query()
                ->whereKey($application->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isPending()) {
                throw ValidationException::withMessages([
                    'application' => 'Pengajuan toko ini sudah diproses sebelumnya.',
                ]);
            }

            if (Store::query()->where('slug', $locked->store_slug)->exists()) {
                throw ValidationException::withMessages([
                    'store_slug' => "Slug toko '{$locked->store_slug}' sudah digunakan oleh toko lain.",
                ]);
            }

            if (User::query()->where('email', $locked->pic_email)->exists()) {
                throw ValidationException::withMessages([
                    'pic_email' => "Surel '{$locked->pic_email}' sudah terdaftar sebagai pengguna.",
                ]);
            }

            $store = $this->createStore->handle([
                'name' => $locked->store_name,
                'slug' => $locked->store_slug,
                'description' => $locked->description,
                'commission_rate' => $terms['commission_rate'],
                'rate_per_kg' => $terms['rate_per_kg'],
                'pic_name' => $locked->pic_name,
                'pic_email' => $locked->pic_email,
                'pic_phone' => $locked->pic_phone,
                'bank_name' => $locked->bank_name,
                'account_holder_name' => $locked->account_holder_name,
                'account_number' => $locked->account_number_encrypted,
            ]);

            $locked->forceFill([
                'status' => 'approved',
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'approved_store_id' => $store->id,
            ])->save();

            $this->audit->record(
                action: 'store_application_approved',
                subjectType: StoreApplication::class,
                subjectId: $locked->id,
                before: ['status' => 'pending'],
                after: [
                    'status' => 'approved',
                    'approved_store_id' => $store->id,
                    'commission_rate' => $terms['commission_rate'],
                    'rate_per_kg' => $terms['rate_per_kg'],
                ],
                note: "Pengajuan mitra '{$locked->store_name}' disetujui dan diaktifkan.",
                userId: $reviewer->id,
            );

            return $store;
        });
    }

    /**
     * Menolak pengajuan mitra toko beserta catatan alasan.
     */
    public function reject(StoreApplication $application, string $reason, User $reviewer): StoreApplication
    {
        return DB::transaction(function () use ($application, $reason, $reviewer): StoreApplication {
            $locked = StoreApplication::query()
                ->whereKey($application->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isPending()) {
                throw ValidationException::withMessages([
                    'application' => 'Pengajuan toko ini sudah diproses sebelumnya.',
                ]);
            }

            $locked->forceFill([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
            ])->save();

            $this->audit->record(
                action: 'store_application_rejected',
                subjectType: StoreApplication::class,
                subjectId: $locked->id,
                before: ['status' => 'pending'],
                after: [
                    'status' => 'rejected',
                    'rejection_reason' => $reason,
                ],
                note: "Pengajuan mitra '{$locked->store_name}' ditolak oleh admin hub.",
                userId: $reviewer->id,
            );

            return $locked;
        });
    }
}
