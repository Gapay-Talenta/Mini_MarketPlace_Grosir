<?php

use App\Models\Store;
use App\Models\StoreBankAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('admin dapat melakukan CRUD lengkap pada rekening bank toko dengan enkripsi nomor rekening', function (): void {
    $admin = User::factory()->create([
        'role' => 'admin',
        'status' => 'active',
        'email_verified_at' => now(),
    ]);

    $token = $admin->createToken('admin_bank_token')->plainTextToken;

    $store = Store::query()->create([
        'slug' => 'grosir-bank-utama',
        'name' => 'Grosir Bank Utama',
        'status' => 'aktif',
    ]);

    // Create
    $createResponse = $this->withToken($token)->postJson('/api/v1/admin/bank-accounts', [
        'store_id' => $store->id,
        'bank_name' => 'BCA',
        'account_number' => '1234567890',
        'account_holder_name' => 'PT Grosir Bank Utama',
    ]);

    $createResponse->assertCreated()
        ->assertJsonPath('data.store_id', $store->id)
        ->assertJsonPath('data.bank_name', 'BCA')
        ->assertJsonPath('data.account_last4', '7890')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonMissingPath('data.account_number_encrypted');

    $bankAccountId = $createResponse->json('data.id');

    // Pastikan nomor rekening tersimpan terenkripsi dan bisa didekripsi lewat cast model
    $saved = StoreBankAccount::query()->findOrFail($bankAccountId);
    expect($saved->account_number_encrypted)->toBe('1234567890');
    expect($saved->getRawOriginal('account_number_encrypted'))->not->toBe('1234567890');

    // Index + filter store_id
    $this->withToken($token)
        ->getJson("/api/v1/admin/bank-accounts?store_id={$store->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $bankAccountId)
        ->assertJsonPath('data.0.store.slug', 'grosir-bank-utama');

    // Show
    $this->withToken($token)
        ->getJson("/api/v1/admin/bank-accounts/{$bankAccountId}")
        ->assertOk()
        ->assertJsonPath('data.account_holder_name', 'PT Grosir Bank Utama');

    // Update (ubah status menjadi verified & ganti nomor rekening)
    $this->withToken($token)
        ->putJson("/api/v1/admin/bank-accounts/{$bankAccountId}", [
            'account_number' => '9876543210',
            'status' => 'verified',
        ])
        ->assertOk()
        ->assertJsonPath('data.account_last4', '3210')
        ->assertJsonPath('data.status', 'verified');

    // Delete
    $this->withToken($token)
        ->deleteJson("/api/v1/admin/bank-accounts/{$bankAccountId}")
        ->assertOk()
        ->assertJson(['message' => 'Rekening bank toko berhasil dihapus.']);

    $this->assertDatabaseMissing('store_bank_accounts', ['id' => $bankAccountId]);
});

test('endpoint rekening bank admin menolak guest dan non-admin', function (): void {
    $customer = User::factory()->create([
        'role' => 'customer',
        'status' => 'active',
        'email_verified_at' => now(),
    ]);

    $customerToken = $customer->createToken('cust_token')->plainTextToken;

    // Guest -> 401
    $this->getJson('/api/v1/admin/bank-accounts')->assertUnauthorized();

    // Non-admin -> 403
    $this->withToken($customerToken)
        ->getJson('/api/v1/admin/bank-accounts')
        ->assertForbidden();
});

test('validasi rekening bank admin menolak store_id tidak ada, nomor rekening bukan angka, dan status tidak valid', function (): void {
    $admin = User::factory()->create([
        'role' => 'admin',
        'status' => 'active',
        'email_verified_at' => now(),
    ]);

    $adminToken = $admin->createToken('adm_token')->plainTextToken;

    $this->withToken($adminToken)
        ->postJson('/api/v1/admin/bank-accounts', [
            'store_id' => 99999,
            'bank_name' => 'BRI',
            'account_number' => 'ABC12',
            'account_holder_name' => 'Invalid',
            'status' => 'invalid_status',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['store_id', 'account_number', 'status']);
});
