<?php

use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guest dan non-admin ditolak mengakses CRUD toko admin API', function (): void {
    $this->getJson('/api/v1/admin/stores')->assertUnauthorized();

    $customer = User::factory()->create(['role' => null, 'status' => 'active']);
    $this->withToken($customer->createToken('auth')->plainTextToken)
        ->getJson('/api/v1/admin/stores')
        ->assertForbidden();

    $tenantUser = User::factory()->create(['role' => 'tenant', 'status' => 'active']);
    $this->withToken($tenantUser->createToken('auth')->plainTextToken)
        ->getJson('/api/v1/admin/stores')
        ->assertForbidden();
});

test('admin platform dapat melakukan CRUD lengkap pada toko via REST API v1', function (): void {
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    $token = $admin->createToken('admin_token')->plainTextToken;

    // Create
    $createResponse = $this->withToken($token)->postJson('/api/v1/admin/stores', [
        'slug' => 'grosir-jaya-abadi',
        'name' => 'Grosir Jaya Abadi',
        'description' => 'Distributor sembako dan kebutuhan pokok.',
    ]);

    $createResponse->assertCreated()
        ->assertJsonPath('data.slug', 'grosir-jaya-abadi')
        ->assertJsonPath('data.status', 'aktif');

    $storeId = $createResponse->json('data.id');

    $this->assertDatabaseHas('stores', [
        'id' => $storeId,
        'slug' => 'grosir-jaya-abadi',
    ]);

    // Index
    $this->withToken($token)
        ->getJson('/api/v1/admin/stores')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'grosir-jaya-abadi');

    // Show
    $this->withToken($token)
        ->getJson("/api/v1/admin/stores/{$storeId}")
        ->assertOk()
        ->assertJsonPath('data.name', 'Grosir Jaya Abadi');

    // Update
    $this->withToken($token)
        ->putJson("/api/v1/admin/stores/{$storeId}", [
            'name' => 'Grosir Jaya Abadi Updated',
            'status' => 'nonaktif',
        ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Grosir Jaya Abadi Updated')
        ->assertJsonPath('data.status', 'nonaktif');

    // Delete
    $this->withToken($token)
        ->deleteJson("/api/v1/admin/stores/{$storeId}")
        ->assertOk()
        ->assertJson(['message' => 'Toko berhasil dihapus.']);

    $this->assertDatabaseMissing('stores', ['id' => $storeId]);
});

test('admin API menolak pembuatan toko dengan slug duplikat', function (): void {
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    $token = $admin->createToken('admin_token')->plainTextToken;

    Store::query()->create([
        'slug' => 'toko-sama',
        'name' => 'Toko Pertama',
        'status' => 'aktif',
    ]);

    $this->withToken($token)
        ->postJson('/api/v1/admin/stores', [
            'slug' => 'toko-sama',
            'name' => 'Toko Kedua',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slug']);
});
