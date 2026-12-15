# Arsitektur — Mini Marketplace Toko Grosir (Modular Monolith)

Satu aplikasi Laravel, satu database MariaDB (18 tabel aktif), satu proses deployment. Batas domain dibuat eksplisit di level kode (`app/Modules/*`) mengikuti pola *Vertical Slice Architecture*.

---

## 1. Modul & Tanggung Jawab Domain (4 Modul)

| Modul | Alias | Tanggung Jawab Utama | Status |
|---|---|---|---|
| `Admin` | `admin` | Tata kelola platform grosir, antrean pengajuan & persetujuan mitra toko mandiri (`store_applications`), onboarding & verifikasi toko/tenant, role `store_admins`, skema tarif komisi bertingkat (*effective-dated interval*), tarif ongkir/kg, rekening bank terenkripsi, audit log, serta ringkasan omzet platform + ekspor CSV langsung. Pemilik route `admin.*`. | ✅ Selesai |
| `Catalog` | `catalog` | Manajemen produk grosir (6 kategori, 7 satuan jual, foto WebP, berat), konfigurasi 1 harga normal + maks 4 tier harga grosir (`WholesalePriceResolver`), stok atomik (`ProductStockService`), dan katalog publik lintas toko (`PublicCatalogQuery`). | ✅ Selesai |
| `Ordering` | `ordering` | Keranjang multi-toko di Redis (`CartService`), checkout atomik (`CheckoutService`: `orders`, `sub_orders`, `order_items`, `shipping_addresses`), snapshot harga/ongkir/komisi, pembatalan & *lazy expiry* (rilis stok via `OrderCancellationService`), alur pengiriman sub-order (`paid → processing → shipped → completed` via `SubOrderFulfillmentService`), broadcast realtime status pesanan (Reverb, 1 event `OrderStatusUpdated`), serta ringkasan omzet toko + ekspor CSV langsung (`SalesSummaryService`). | ✅ Selesai |
| `Payments` | `payments` | Kontrak `PaymentGateway` (`MidtransQrisGateway` sandbox + `FakeQrisGateway` lokal), halaman QRIS, endpoint webhook tanpa CSRF dengan verifikasi signature & rate limiter (`qris-webhook`), idempotensi via `payment_events.provider_event_id`, dan settlement status `orders`/`sub_orders`. | ✅ Selesai |

---

## 2. Struktur Direktori Per Modul (Vertical Slice)

Setiap modul **memiliki semua file fiturnya** di dalam satu folder modul sehingga alur request mudah ditelusuri secara *white-box*:

```text
app/Modules/{Modul}/
├── {Modul}ServiceProvider.php   ← extends App\Modules\ModuleServiceProvider (alias: huruf kecil)
├── Http/Controllers/            ← controller milik fitur modul
├── Actions/  Data/  Services/   ← use case & logika aplikasi/domain
├── Contracts/  Events/          ← interface/kontrak & event domain (mis. PaymentGateway, OrderStatusUpdated)
├── routes/                      ← file route fitur per portal: {web,customer,tenant,admin}.php
└── resources/views/             ← view('{alias}::...')
    └── livewire/                ← <livewire:{alias}::nama-komponen />
```

`ModuleServiceProvider::boot()` secara otomatis memuat:
- `routes/*.php`
- Namespace View: `{alias}::`
- Namespace Komponen Livewire: `<livewire:{alias}::... />`

Keempat provider modul didaftarkan di `bootstrap/providers.php`.

### Shared Kernel (Tetap di Lokasi Standar Laravel)
Bagian yang dipakai bersama lintas modul tetap diletakkan di struktur bawaan:
- Model Eloquent (`app/Models`) — 18 model sesuai `docs/schema.dbml`
- Middleware (`app/Http/Middleware`: `EnsureUserHasRole`, `SetTenantContext`, `SecurityHeaders`)
- Policies (`app/Policies`: `StorePolicy`, `ProductPolicy`, `SubOrderPolicy`, `OrderPolicy`)
- Komponen & Layout UI Bersama (`resources/views/components`)
- Definisi Portal Routes (`app/Support/Routing/PortalRoutes.php`) & `TenantContext` (`app/Support/Tenancy/TenantContext.php`)

---

## 3. Aturan Dependensi & Komunikasi Lintas Modul

```text
UI (routes, Livewire, Blade)  ──>  Application (Actions / Services)  ──>  Domain & Contracts
                                                                               ^
Infrastructure (Eloquent, Gateway, Redis, Reverb)  ────────────────────────────│
```

- Modul lain **dilarang** memanggil controller atau memanipulasi langsung logika internal modul lain.
- Komunikasi lintas modul dilakukan melalui **Service/Contract** atau **Event** (mis. settlement pada `Payments` memicu pembaruan status order/sub-order dan memancarkan event broadcast `OrderStatusUpdated`).
- Endpoint webhook `webhooks/*` pada modul `Payments` dikecualikan dari verifikasi CSRF (`bootstrap/app.php` atau middleware exception) dan wajib dilindungi **verifikasi signature** serta **rate limiter** khusus (didaftarkan di `PaymentsServiceProvider`).

---

## 4. Routing per Konteks Portal (`PortalRoutes`)

| Konteks Portal | Helper `PortalRoutes` | Prefix URI | Route Name | Middleware Lapisan Keamanan |
|---|---|---|---|---|
| **Publik (Katalog & Webhook)** | `PortalRoutes::web()` / `customer()` | `/` atau `toko/{store}` | `customer.*` / publik | `web` (webhook: tanpa CSRF + signature + rate limiter) |
| **Pembeli Login (Belanja)** | `PortalRoutes::customerAuth()` | `/keranjang`, `/checkout`, `/pesanan` | `cart.*`, `orders.*` | `web, auth` |
| **Mitra Toko (Tenant)** | `PortalRoutes::tenant()` | `tenant/{tenant:slug}` | `tenant.*` | `web, auth, verified, tenant` (`SetTenantContext`) + `scopeBindings()` |
| **Admin Platform** | `PortalRoutes::admin()` | `admin` | `admin.*` | `web, auth, verified, role:admin` |

Grup portal didefinisikan secara **tunggal** di `App\Support\Routing\PortalRoutes`. File route milik modul memanggil pembungkus `PortalRoutes::{portal}()` sehingga tidak ada rute internal yang lupa dilindungi autentikasi dan otorisasi.

---

## 5. Keamanan & Isolasi Multi-Tenant Berlapis (Defense-in-Depth)

Aplikasi menerapkan 5 lapisan pertahanan isolasi toko grosir pada shared database:
1. **Context & Lifecycle (`TenantContext`):** Container binding `scoped()` di `AppServiceProvider`, *fail-fast*, dan selalu dibersihkan di blok `finally` (baik di HTTP middleware maupun queue job).
2. **Middleware Resolver (`SetTenantContext`):** Mengikat `Store` via `{tenant:slug}`, memvalidasi `$store->isActive()` (403 jika non-aktif), dan memverifikasi keanggotaan `store_admins` (403 jika bukan anggota).
3. **ORM Global Scope & Auto-Fill (`BelongsToTenant`):** Otomatis menambahkan `WHERE {table}.store_id = ?` dan auto-fill `store_id` saat `creating`.
4. **Scoped Route Binding & Policies:** Rute portal tenant menegakkan `scopeBindings()` (404 jika resource anak bukan milik toko pada URL) serta validasi policy (`ProductPolicy`, `SubOrderPolicy`, `StorePolicy`).
5. **Database Integrity:** Composite Foreign Key `(store_id, id)` MariaDB menjamin konsistensi lintas-toko di level penyimpanan fisik.

**Controlled Bypass:** Penerobosan scope lintas-toko yang sah (katalog publik & revalidasi cart pembeli) diisolasi di `PublicCatalogQuery` dan `CartService`, memanggil `withoutGlobalScope('tenant')` secara eksplisit dan wajib disertai filter pengganti status toko `'aktif'` dan status produk `'aktif'`.

---

## 6. Realtime Tipis (Laravel Reverb)

- Menggunakan Laravel Reverb dengan **1 event broadcast** (`OrderStatusUpdated`) — **tanpa tabel outbox**, tanpa WhatsApp Fonnte, dan tanpa Web Push VAPID.
- Channel privat:
  - `tenant.{storeId}.orders` — otorisasi via keanggotaan `store_admins`.
  - `user.{userId}` — otorisasi via session auth (`$user->id === (int) $userId`).
- Payload minimal (`order_id`, `sub_order_id`, `status`, `updated_at`) untuk memicu refresh tampilan pesanan secara langsung di portal pembeli dan toko.

---

## 7. Desain Sistem & Komponen UI (Industrial Slate & Safety Amber)

- Mengadopsi palet **Industrial Slate & Safety Amber** (`resources/views/components/`):
  - `<x-layouts.customer>`, `<x-layouts.tenant>`, `<x-layouts.admin>`
  - `<x-button>`, `<x-input>`, `<x-status-badge>`, `<x-empty-state>`
