<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('user dapat register melalui REST API v1', function (): void {
    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Budi Grosir',
        'email' => 'budi.grosir@example.com',
        'phone' => '081234567890',
        'password' => 'password123',
    ]);

    $response->assertCreated()
        ->assertJsonStructure([
            'token',
            'token_type',
            'user' => ['id', 'name', 'email', 'phone', 'role', 'status', 'created_at', 'updated_at'],
        ])
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('user.email', 'budi.grosir@example.com')
        ->assertJsonPath('user.phone', '081234567890');

    $this->assertDatabaseHas('users', [
        'email' => 'budi.grosir@example.com',
        'phone' => '081234567890',
        'status' => 'active',
    ]);
});

test('register menolak email duplikat dengan 422', function (): void {
    User::factory()->create(['email' => 'dup@example.com']);

    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Duplikat',
        'email' => 'dup@example.com',
        'password' => 'password123',
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);
});

test('user aktif dapat login dan menerima bearer token', function (): void {
    $user = User::factory()->create([
        'status' => 'active',
        'password' => 'secret123',
    ]);

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'secret123',
    ]);

    $response->assertOk()
        ->assertJsonStructure([
            'token',
            'token_type',
            'user' => ['id', 'name', 'email', 'phone', 'role', 'status'],
        ])
        ->assertJsonMissingPath('request')
        ->assertJsonMissingPath('user.password');
});

test('login gagal dengan kredensial salah mengembalikan 401', function (): void {
    $user = User::factory()->create([
        'status' => 'active',
        'password' => 'secret123',
    ]);

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertUnauthorized()
        ->assertJson(['message' => 'Invalid credentials']);
});

test('login ditolak dengan 403 jika akun non-aktif', function (): void {
    $user = User::factory()->create([
        'status' => 'suspended',
        'password' => 'secret123',
    ]);

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'secret123',
    ])->assertForbidden();
});

test('endpoint profil me membutuhkan token valid', function (): void {
    $this->getJson('/api/v1/auth/me')->assertUnauthorized();

    $user = User::factory()->create(['status' => 'active']);
    $token = $user->createToken('auth_token')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.email', $user->email);
});

test('user dapat logout dan token tercabut dari database', function (): void {
    $user = User::factory()->create(['status' => 'active']);
    $token = $user->createToken('auth_token')->plainTextToken;

    $this->assertDatabaseCount('personal_access_tokens', 1);

    $this->withToken($token)
        ->postJson('/api/v1/auth/logout')
        ->assertOk()
        ->assertJson(['message' => 'Logged out successfully']);

    $this->assertDatabaseCount('personal_access_tokens', 0);
});
