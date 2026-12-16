<?php

namespace App\Livewire\Settings;

use App\Concerns\PasswordValidationRules;
use App\Livewire\Actions\Logout;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\StoreAdmin;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class DeleteUserForm extends Component
{
    use PasswordValidationRules;

    public string $password = '';

    /**
     * Delete the currently authenticated user.
     */
    public function deleteUser(Logout $logout): void
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $rateLimitKey = 'delete-user:'.$user->id;

        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            $seconds = RateLimiter::availableIn($rateLimitKey);

            throw ValidationException::withMessages([
                'password' => "Terlalu banyak percobaan hapus akun. Coba lagi dalam {$seconds} detik.",
            ]);
        }

        try {
            $this->validate([
                'password' => $this->currentPasswordRules(),
            ]);
        } catch (ValidationException $e) {
            RateLimiter::hit($rateLimitKey, 300);

            throw $e;
        }

        RateLimiter::clear($rateLimitKey);

        if ($user->isAdmin()) {
            throw ValidationException::withMessages([
                'password' => 'Akun Admin Hub tidak dapat dihapus secara mandiri.',
            ]);
        }

        $ownedStoreIds = StoreAdmin::query()
            ->where('user_id', $user->id)
            ->where('role', 'owner')
            ->pluck('store_id');

        foreach ($ownedStoreIds as $storeId) {
            $ownerCount = StoreAdmin::query()
                ->where('store_id', $storeId)
                ->where('role', 'owner')
                ->count();

            if ($ownerCount <= 1) {
                throw ValidationException::withMessages([
                    'password' => 'Tidak dapat menghapus akun karena Anda masih menjadi pemilik tunggal toko. Alihkan kepemilikan terlebih dahulu.',
                ]);
            }
        }

        $hasHistory = Order::query()->where('user_id', $user->id)->exists()
            || AuditLog::query()->where('user_id', $user->id)->exists();

        if ($hasHistory) {
            throw ValidationException::withMessages([
                'password' => 'Akun dengan riwayat pesanan atau jejak audit tidak dapat dihapus permanen. Hubungi Admin Hub untuk penonaktifan akun.',
            ]);
        }

        tap($user, $logout(...))->delete();

        $this->redirect('/', navigate: true);
    }
}
