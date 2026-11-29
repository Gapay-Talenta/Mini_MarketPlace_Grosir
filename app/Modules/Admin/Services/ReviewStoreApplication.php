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
        if (! $application->isPending()) {
            throw ValidationException::withMessages([
                'application' => 'Pengajuan toko ini sudah diproses sebelumnya.',
            ]);
        }

        if (Store::query()->where('slug', $application->store_slug)->exists()) {
            throw ValidationException::withMessages([
                'store_slug' => "Slug toko '{$application->store_slug}' sudah digunakan oleh toko lain.",
            ]);
        }

        if (User::query()->where('email', $application->pic_email)->exists()) {
            throw ValidationException::withMessages([
                'pic_email' => "Surel '{$application->pic_email}' sudah terdaftar sebagai pengguna.",
            ]);
        }

        return DB::transaction(function () use ($application, $terms, $reviewer): Store {
            $store = $this->createStore->handle([
                'name' => $application->store_name,
                'slug' => $application->store_slug,
                'description' => $application->description,
                'commission_rate' => $terms['commission_rate'],
                'rate_per_kg' => $terms['rate_per_kg'],
                'pic_name' => $application->pic_name,
                'pic_email' => $application->pic_email,
                'pic_phone' => $application->pic_phone,
                'bank_name' => $application->bank_name,
                'account_holder_name' => $application->account_holder_name,
                'account_number' => $application->account_number_encrypted,
            ]);

            $application->forceFill([
                'status' => 'approved',
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'approved_store_id' => $store->id,
            ])->save();

            $this->audit->record(
                action: 'store_application_approved',
                subjectType: StoreApplication::class,
                subjectId: $application->id,
                before: ['status' => 'pending'],
                after: [
                    'status' => 'approved',
                    'approved_store_id' => $store->id,
                    'commission_rate' => $terms['commission_rate'],
                    'rate_per_kg' => $terms['rate_per_kg'],
                ],
                note: "Pengajuan mitra '{$application->store_name}' disetujui dan diaktifkan.",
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
        if (! $application->isPending()) {
            throw ValidationException::withMessages([
                'application' => 'Pengajuan toko ini sudah diproses sebelumnya.',
            ]);
        }

        return DB::transaction(function () use ($application, $reason, $reviewer): StoreApplication {
            $application->forceFill([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
            ])->save();

            $this->audit->record(
                action: 'store_application_rejected',
                subjectType: StoreApplication::class,
                subjectId: $application->id,
                before: ['status' => 'pending'],
                after: [
                    'status' => 'rejected',
                    'rejection_reason' => $reason,
                ],
                note: "Pengajuan mitra '{$application->store_name}' ditolak oleh admin hub.",
                userId: $reviewer->id,
            );

            return $application;
        });
    }
}
