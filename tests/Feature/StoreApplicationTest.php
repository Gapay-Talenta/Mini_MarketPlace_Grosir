<?php

use App\Models\AuditLog;
use App\Models\CommissionRate;
use App\Models\Store;
use App\Models\StoreAdmin;
use App\Models\StoreApplication;
use App\Models\StoreBankAccount;
use App\Models\StoreShippingRate;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

function applicationAdmin(): User
{
    return User::factory()->create([
        'name' => 'Admin Hub Penguji',
        'role' => 'admin',
        'status' => 'active',
        'email_verified_at' => now(),
    ]);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function validStoreApplicationPayload(array $overrides = []): array
{
    return array_merge([
        'store_name' => 'Grosir Jaya Abadi',
        'store_slug' => 'grosir-jaya-abadi',
        'description' => 'Distributor sembako wilayah Surabaya Barat',
        'pic_name' => 'Slamet Riyadi',
        'pic_email' => 'slamet@jayaabadi.test',
        'pic_phone' => '0812-9988-7766',
        'bank_name' => 'BCA',
        'account_holder_name' => 'Slamet Riyadi',
        'account_number' => '8877665544',
        'terms' => '1',
    ], $overrides);
}

test('halaman pendaftaran pembeli dan pengajuan mitra toko saling terhubung dengan tab switch', function () {
    $this->get(route('register'))
        ->assertOk()
        ->assertSee('Mitra Toko (Owner)')
        ->assertSee(route('store-applications.create'));

    $this->get(route('store-applications.create'))
        ->assertOk()
        ->assertSee('Ajukan Mitra Toko Grosir')
        ->assertSee('Kirim Pengajuan Mitra Toko')
        ->assertSee(route('register'));
});

test('calon mitra dapat mengirim pengajuan toko dengan nomor rekening terenkripsi dan status pending', function () {
    $this->post(route('store-applications.store'), validStoreApplicationPayload())
        ->assertRedirect(route('store-applications.create'))
        ->assertSessionHas('application_submitted');

    $application = StoreApplication::query()->where('store_slug', 'grosir-jaya-abadi')->firstOrFail();
    $raw = DB::table('store_applications')->where('id', $application->id)->first();

    expect($application->status)->toBe('pending')
        ->and($application->pic_phone)->toBe('081299887766')
        ->and($application->account_last4)->toBe('5544')
        ->and((string) $raw->account_number_encrypted)->not->toContain('8877665544')
        ->and($application->account_number_encrypted)->toBe('8877665544')
        ->and(Store::query()->where('slug', 'grosir-jaya-abadi')->exists())->toBeFalse();
});

test('pengajuan mitra menolak slug duplikat, surel terdaftar, nomor wa tidak valid, dan tanpa persetujuan syarat', function () {
    Store::query()->create(['name' => 'Toko Sudah Ada', 'slug' => 'toko-lama', 'status' => 'aktif']);
    User::factory()->create(['email' => 'terdaftar@grosir.test']);

    $this->post(route('store-applications.store'), validStoreApplicationPayload([
        'store_slug' => 'toko-lama',
        'pic_email' => 'terdaftar@grosir.test',
        'pic_phone' => '12345',
        'terms' => null,
    ]))->assertSessionHasErrors(['store_slug', 'pic_email', 'pic_phone', 'terms']);
});

test('hanya admin hub yang dapat mengakses antrean dan memproses pengajuan mitra toko', function () {
    $application = StoreApplication::factory()->create();

    $this->get(route('admin.store-applications.index'))->assertRedirect(route('login'));

    $customer = User::factory()->create(['role' => null, 'status' => 'active', 'email_verified_at' => now()]);
    $this->actingAs($customer)->get(route('admin.store-applications.index'))->assertForbidden();
    $this->actingAs($customer)->post(route('admin.store-applications.approve', $application), [
        'commission_rate' => '10',
        'rate_per_kg' => '8000',
    ])->assertForbidden();

    $tenant = User::factory()->create(['role' => 'tenant', 'status' => 'active', 'email_verified_at' => now()]);
    $this->actingAs($tenant)->post(route('admin.store-applications.reject', $application), [
        'rejection_reason' => 'Tidak sah',
    ])->assertForbidden();
});

test('admin hub menyetujui pengajuan mitra secara atomik membentuk toko, akun owner, komisi, ongkir, rekening, dan kirim reset password', function () {
    Notification::fake();
    $admin = applicationAdmin();
    $application = StoreApplication::factory()->create([
        'store_name' => 'Sumber Berkah Grosir',
        'store_slug' => 'sumber-berkah-grosir',
        'pic_name' => 'Hendra Kusuma',
        'pic_email' => 'hendra@sumberberkah.test',
        'pic_phone' => '081355443322',
        'bank_name' => 'Mandiri',
        'account_holder_name' => 'Hendra Kusuma',
        'account_number_encrypted' => '1122334455',
        'account_last4' => '4455',
        'status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.store-applications.approve', $application), [
            'commission_rate' => '6.50',
            'rate_per_kg' => '2500',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $application->refresh();
    $store = Store::query()->where('slug', 'sumber-berkah-grosir')->firstOrFail();
    $owner = User::query()->where('email', 'hendra@sumberberkah.test')->firstOrFail();

    expect($application->status)->toBe('approved')
        ->and($application->reviewed_by)->toBe($admin->id)
        ->and($application->approved_store_id)->toBe($store->id)
        ->and($store->status)->toBe('aktif')
        ->and($owner->role)->toBe('tenant')
        ->and($owner->phone)->toBe('081355443322')
        ->and(StoreAdmin::query()->where(['store_id' => $store->id, 'user_id' => $owner->id, 'role' => 'owner'])->exists())->toBeTrue()
        ->and(CommissionRate::query()->withoutGlobalScope('tenant')->where('store_id', $store->id)->value('rate_percent'))->toBe('6.50')
        ->and(StoreShippingRate::query()->withoutGlobalScope('tenant')->where('store_id', $store->id)->value('rate_per_kg'))->toBe(2500)
        ->and(StoreBankAccount::query()->withoutGlobalScope('tenant')->where('store_id', $store->id)->value('account_last4'))->toBe('4455')
        ->and(AuditLog::query()->where(['action' => 'store_application_approved', 'subject_id' => $application->id])->exists())->toBeTrue();

    Notification::assertSentTo($owner, ResetPassword::class);

    // Pengajuan yang sudah disetujui tidak dapat diproses ulang
    $this->actingAs($admin)
        ->post(route('admin.store-applications.reject', $application), [
            'rejection_reason' => 'Coba tolak ulang',
        ])
        ->assertSessionHasErrors('application');
});

test('admin hub dapat menolak pengajuan mitra dengan alasan dan pelamar dapat mengajukan ulang', function () {
    $admin = applicationAdmin();
    $application = StoreApplication::factory()->create([
        'store_slug' => 'grosir-tolak-uji',
        'pic_email' => 'pelamar@tolakuji.test',
        'status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.store-applications.reject', $application), [
            'rejection_reason' => 'Nama pemilik rekening tidak cocok dengan penanggung jawab.',
        ])
        ->assertRedirect(route('admin.store-applications.index'))
        ->assertSessionHasNoErrors();

    $application->refresh();

    expect($application->status)->toBe('rejected')
        ->and($application->rejection_reason)->toBe('Nama pemilik rekening tidak cocok dengan penanggung jawab.')
        ->and($application->reviewed_by)->toBe($admin->id)
        ->and(Store::query()->where('slug', 'grosir-tolak-uji')->exists())->toBeFalse()
        ->and(AuditLog::query()->where(['action' => 'store_application_rejected', 'subject_id' => $application->id])->exists())->toBeTrue();

    // Setelah ditolak, pelamar diperbolehkan mengajukan ulang dengan slug & email yang sama
    $this->post(route('store-applications.store'), validStoreApplicationPayload([
        'store_slug' => 'grosir-tolak-uji',
        'pic_email' => 'pelamar@tolakuji.test',
    ]))->assertRedirect(route('store-applications.create'))
        ->assertSessionHas('application_submitted');
});
