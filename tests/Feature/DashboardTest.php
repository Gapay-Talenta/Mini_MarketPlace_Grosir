<?php

use App\Models\Store;
use App\Models\User;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated customers see buyer dashboard with quick links and active stores', function () {
    $store = Store::query()->create([
        'name' => 'Grosir Sembako Makmur',
        'slug' => 'grosir-sembako-makmur',
        'description' => 'Pemasok sembako grosir harian.',
        'status' => 'aktif',
    ]);

    $user = User::factory()->create([
        'name' => 'Pembeli Uji',
        'role' => null,
        'status' => 'active',
    ]);
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));

    $response->assertOk()
        ->assertSee('Portal Pembeli Grosir')
        ->assertSee('Halo, Pembeli Uji')
        ->assertSee('Jelajahi Katalog Grosir')
        ->assertSee($store->name);
});
