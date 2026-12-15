# Checkpoint — Rangkuman Keputusan Project (Revisi Scope Lean Demo)

## 1. Konteks project

- **Nama kerja:** Hub Toko Grosir (marketplace banyak toko grosir).
- **Target:** MVP marketplace multi-tenant yang utuh end-to-end, bersih secara arsitektur (tanpa _dead schema_ / modul kosong), dan mudah dipertanggungjawabkan secara _white-box_ pada demo akhir semester.
- **Stack:** Laravel 13 (PHP 8.4), Blade, Livewire 4, Laravel Reverb, MariaDB, Redis.
- **Arsitektur:** Modular monolith **4 modul** (`Admin`, `Catalog`, `Ordering`, `Payments`), shared database (**18 tabel aktif**), isolasi tenant berlapis 5 tingkat.

## 2. Model bisnis

- **Hub** = platform. **Toko grosir** = tenant. Satu hub, banyak toko.
- **Pembeli:** terdaftar, wajib login untuk berbelanja. Registrasi memakai nama, email, password, dan **nomor HP (tanpa OTP)**. Identitas order terikat **`user_id`** (tidak ada sesi anonim / tracking token; keranjang milik akun di Redis).
- **Login wajib untuk belanja:** add-to-cart, checkout, bayar, lihat/konfirmasi pesanan — semua butuh sesi login. **Katalog publik** tetap bisa dibaca tanpa login.
- **Peran `users.role`:** `customer` (pembeli), `tenant` (operator toko), dan `admin` (petugas platform). Hak akses ke toko spesifik diverifikasi lewat baris membership di `store_admins` (`owner | admin | operator`).
- **Onboarding Mitra Toko (Hybrid Self-Service + Persetujuan Admin Hub):** Calon pemilik toko grosir mengajukan kemitraan mandiri melalui `/daftar-mitra` (melampirkan identitas toko, PIC, nomor HP, dan rekening bank terenkripsi). Pengajuan masuk antrean `store_applications` berstatus `pending` dan **tidak otomatis tampil di katalog publik**. Admin Hub meninjau di `/admin/pengajuan-toko`, menetapkan tarif komisi & ongkir/kg, lalu menyetujui (otomatis membentuk `Store`, akun `owner`, `StoreAdmin`, `CommissionRate`, `StoreShippingRate`, `StoreBankAccount`, `AuditLog`) atau menolak dengan alasan. Jalur pendaftaran manual oleh Admin Hub (`/admin/stores/create`) tetap tersedia sebagai _fast-track_.
- **Katalog publik:** lintas toko, bisa difilter per toko & kategori, search, detail produk + kalkulator simulasi qty & estimasi ongkir.
- **Produk:** tiap produk punya **kategori** (6 nilai tetap: `bahan_pangan, minuman, alat_tulis, kebersihan, rumah_tangga, lainnya`), **satuan jual** (7 nilai tetap: `pcs, kardus, karung, pack, rim, kg, liter`), **1 foto** (konversi otomatis WebP maks 2 MB, disk public), **deskripsi**, **berat gram per satuan jual**, dan **stok**.
- Query katalog lintas toko & revalidasi keranjang memakai `withoutGlobalScope('tenant')` **eksplisit** + filter pengganti: produk & toko `aktif` saja.
- **Checkout:** lintas toko. Satu order induk (`orders`), banyak sub-order per toko (`sub_orders`), satu alamat kirim (`shipping_addresses`).
- **Pembayaran:** satu pembayaran gabungan (`payments`) untuk seluruh order induk via QRIS.
- **Pengiriman:** dikirim oleh masing-masing toko, bukan pickup.
- **Ongkir:** dihitung per sub-order (per toko) berdasarkan **berat** — `max(1, ceil(total_weight_gram / 1000)) × rate_per_kg`. Disimpan granular per sub-order di database.
- **Stok:** dikurangi **saat checkout** (dalam transaksi atomik `DB::transaction`, `lockForUpdate` + revalidasi) untuk mencegah oversell. Stok dikembalikan otomatis saat order `pending_payment` dibatalkan pembeli atau terdeteksi `expired` (_lazy expiry_).

## 3. Keputusan harga

- **Harga normal + tier grosir per produk:** satu harga normal + maksimal **4 tier grosir** — pasangan `min_qty` → harga yang di-set manual oleh admin toko per produk (`min_qty >= 2`, unik dan menaik).
- **Resolver tier (`WholesalePriceResolver`):** katalog menampilkan daftar tier; revalidasi cart dan checkout memilih tier dengan `min_qty` tertinggi yang `<= qty` pembeli.
- **Snapshot harga saat checkout:** `order_items` menyimpan harga final, `price_type`, `min_qty`, `qty`, `sales_unit`, `weight_gram`, dan `line_total` agar transaksi historis kebal terhadap perubahan harga produk.

## 4. Keputusan komisi, ongkir & ringkasan keuangan

- **Komisi platform:** persentase dari **subtotal produk saja**. Ongkir tidak kena komisi.
- **Komisi effective-dated:** tarif berversi per toko (`valid_from`/`valid_to`, anti-overlap di service + guard DB). Rate yang berlaku di-**snapshot per sub-order saat checkout** (`commission_rate_percent` & `commission_amount`).
- **Ongkir:** masuk ke **toko** per sub-order karena toko yang mengirim.
- **Ringkasan omzet & ekspor CSV (Opsi 1A + 3B):**
    - Tanpa sistem double-entry ledger, tanpa hold refund, dan tanpa workflow withdrawal.
    - Omzet kotor toko (`subtotal + shipping_fee`), komisi platform (`commission_amount`), dan omzet bersih toko (`total - commission_amount`) dihitung langsung dari snapshot `sub_orders` yang berstatus `paid`/`processing`/`shipped`/`completed`.
    - Dashboard Tenant & Dashboard Admin menampilkan KPI ringkasan penjualan + filter rentang tanggal + tombol **Ekspor CSV langsung** (_streamed download_, tanpa queue job).

## 5. Daftar tabel inti — 18 Tabel Aktif (LOCKED)

> Skrip DBML final ada di `docs/schema.dbml` dan kamus data di `docs/data-dictionary.md`.

| Kelompok        | Tabel                                                                                                                      |
| :-------------- | :------------------------------------------------------------------------------------------------------------------------- |
| Auth & Toko (7) | `users`, `stores`, `store_applications`, `store_admins`, `commission_rates`, `store_shipping_rates`, `store_bank_accounts` |
| Katalog (3)     | `products`, `product_prices`, `stock_movements`                                                                            |
| Order (4)       | `orders`, `shipping_addresses`, `sub_orders`, `order_items`                                                                |
| Payment (3)     | `payments`, `payment_attempts`, `payment_events` (log webhook append-only, dedup `provider_event_id`)                      |
| Audit (1)       | `audit_logs` (tindakan admin & penyesuaian stok, append-only)                                                              |

## 6. Payment & Pembatalan / Lazy Expiry (Opsi 4A)

- **Satu interface:** `App\Modules\Payments\Contracts\PaymentGateway`.
- **Dua adapter:** `FakeQrisGateway` (demo lokal & test, tombol simulasi bayar tanpa internet) + `MidtransQrisGateway` (QRIS sandbox Midtrans). Contract test **sama** untuk keduanya.
- **Webhook:** endpoint `webhooks/*` tanpa CSRF, dilindungi verifikasi signature, rate limiter (`qris-webhook`), dan idempotensi via `payment_events.provider_event_id` dalam transaksi atomik.
- **Settlement:** mengubah status `payments` → `settled`, `orders` → `paid`, dan seluruh `sub_orders` → `paid` dalam satu `DB::transaction`, lalu memancarkan event realtime setelah commit.
- **Pembatalan & Lazy Expiry (tanpa cron scheduler):**
    - Pembeli dapat membatalkan order yang masih `pending_payment` lewat tombol **"Batalkan Pesanan"** → status `orders` & `sub_orders` menjadi `cancelled`, stok dikembalikan lewat `stock_movements` (`release_cancel`).
    - Jika halaman pembayaran/detail order dibuka saat `payment_attempts.expires_at` sudah terlewati dan status masih `pending_payment` → sistem otomatis menandai order/payment sebagai `expired` dan mengembalikan stok lewat `stock_movements` (`release_expired`).

## 7. Pengiriman Sub-Order & Realtime Tipis (Opsi 2B)

- **Siklus status order induk (`orders`):**
    ```
    pending_payment → paid → completed
          ↘ expired / cancelled
    ```
    Order induk otomatis `completed` saat semua `sub_orders` di dalamnya berstatus `completed`.
- **Siklus status sub-order toko (`sub_orders`):**
    ```
    pending_payment → paid → processing → shipped → completed
          ↘ expired / cancelled
    ```

    - Toko memproses (`paid → processing`) dan mengirim (`processing → shipped`, mencatat `shipped_at` & `estimate_days`).
    - Pembeli mengonfirmasi pesanan diterima (`shipped → completed`, mencatat `completed_at`), atau admin toko menandai selesai.
- **Realtime (Laravel Reverb — 1 Event Tipis):**
    - Menggunakan **1 event broadcast** (`OrderStatusUpdated`) langsung lewat Reverb — **tanpa tabel `outbox_events`**, tanpa WhatsApp Fonnte, dan tanpa Web Push.
    - Private channel tenant `tenant.{storeId}.orders` (validasi membership `store_admins`) dan private channel pembeli `user.{userId}` (validasi `$user->id === $userId`).
    - Payload minimal (`order_id`, `sub_order_id`, `status`, `updated_at`) untuk me-refresh UI pesanan secara langsung.

## 8. Acceptance Test Wajib

1. **Auth gate:** guest ditolak add-to-cart/checkout/lihat order; non-anggota ditolak panel toko; non-admin ditolak panel admin hub. _(✅ Lulus)_
2. **Isolasi tenant:** admin toko A tidak bisa baca/ubah resource toko B (matrix allow/deny + composite FK MariaDB). _(✅ Lulus)_
3. **Komisi effective-dated:** overlap periode tarif ditolak; snapshot rate tidak berubah saat tarif baru terbit. _(✅ Lulus)_
4. **Resolver tier harga grosir:** qty tepat di `min_qty`, di antara dua tier, dan di atas tier tertinggi; snapshot kebal edit harga. _(✅ Lulus)_
5. **Keranjang Redis multi-toko:** isolasi per user, revalidasi stok/harga/status/ongkir, login gate. _(✅ Lulus)_
6. **Idempotency checkout:** retry dengan `checkout_idempotency_key` sama mengembalikan order yang sama, tidak dobel. _(✅ Lulus)_
7. **Oversell lock:** dua checkout paralel untuk stok terakhir → satu berhasil, satu gagal terkontrol (`lockForUpdate`). _(✅ Lulus)_
8. **Contract test payment adapter:** `FakeQrisGateway` dan `MidtransQrisGateway` lulus contract test yang sama. _(⬜ Tahap 2)_
9. **Idempotency & signature webhook:** signature tidak sah ditolak; `provider_event_id` sama diputar ulang hanya settle 1×. _(⬜ Tahap 2)_
10. **Pembatalan & lazy expiry:** order `pending_payment` yang dibatalkan atau lewat `expires_at` mengembalikan stok via `stock_movements`. _(⬜ Tahap 2/3)_
11. **Transisi status sub-order & otorisasi channel Reverb:** transisi tidak valid ditolak; user A ditolak subscribe `user.{id}` milik user B; admin toko A ditolak subscribe `tenant.{id}.orders` milik toko B. _(⬜ Tahap 3)_
12. **Ringkasan penjualan & CSV:** angka omzet/komisi tenant-scoped akurat sesuai snapshot `sub_orders`, ekspor CSV berjalan aman sesuai scope toko/admin. _(⬜ Tahap 3)_

## 9. Scope MVP Final & Fitur yang Dikeluarkan

**Diangkat (4 Modul, 18 Tabel):**

1. Modular monolith 4 modul (`Admin`, `Catalog`, `Ordering`, `Payments`) + isolasi multi-tenant 5 lapis.
2. Pembeli terdaftar (registrasi + login wajib belanja) + onboarding mitra toko mandiri & persetujuan Admin Hub.
3. Katalog multi-toko: kategori, satuan jual, foto WebP, tier harga grosir (maks 4 tier), stok atomik, berat produk.
4. Keranjang multi-toko di Redis milik user login + revalidasi real-time.
5. Checkout atomik multi-toko (`orders` + `sub_orders` + `order_items` + alamat, ongkir per berat, snapshot, idempotency, anti-oversell).
6. PaymentGateway contract + QRIS Midtrans sandbox & fake adapter + webhook signature/idempoten + settlement.
7. Pembatalan order belum bayar & _lazy expiry_ dengan rilis stok otomatis.
8. Alur pengiriman sub-order (`paid → processing → shipped → completed`) + 1 event realtime Reverb (`OrderStatusUpdated`).
9. Dashboard ringkasan omzet/komisi + ekspor CSV langsung (_streamed download_).

**Dikeluarkan dari Scope (Di Luar MVP Demo):**

- Double-entry ledger 5 akun, akun hold (`2100`/`2110`), dan rekonsiliasi neraca.
- Workflow refund (pengajuan, bukti private, Midtrans Refund API, reversal).
- Workflow penarikan dana (_withdrawal_) toko.
- Transactional outbox (`outbox_events`), notifikasi WhatsApp Fonnte, dan Web Push (VAPID/Service Worker).
- Ekspor asinkron XLSX/PDF via queue job & signed URL (`report_exports`).
- Cron scheduler auto-cancel & auto-selesai 4 hari, regenerasi 3× QR attempt.
- Pre-order, konversi satuan, FEFO/kedaluwarsa, OTP WhatsApp, sesi anonim/QR meja.

## 10. Peta Pengerjaan Tersisa

| Tahap       | Fokus                                                                                                                                                           |   Status   |
| :---------- | :-------------------------------------------------------------------------------------------------------------------------------------------------------------- | :--------: |
| **Mg 1–7**  | Fondasi, 5-lapis isolasi multi-tenant, Admin/Mitra Toko, Katalog & Tier Grosir, Keranjang Redis                                                                 | ✅ Selesai |
| **Tahap 0** | Pembersihan & sinkronisasi fondasi (4 modul, 18 tabel, hapus dokumen polusi, update SRS & Mockup)                                                               | ✅ Selesai |
| **Tahap 1** | Checkout atomik multi-toko (`CheckoutService`, alamat kirim, snapshot, idempotency, riwayat & detail pesanan)                                                   | ✅ Selesai |
| **Tahap 2** | Payment gateway (`PaymentGateway`, Midtrans QRIS sandbox + Fake adapter), halaman QRIS, webhook signature & idempotensi, settlement                             | ⬜ Rencana |
| **Tahap 3** | Pengiriman sub-order (`processing → shipped → completed`), pembatalan & lazy expiry, Reverb 1 event (`OrderStatusUpdated`), KPI Dashboard & ekspor CSV langsung | ⬜ Rencana |
