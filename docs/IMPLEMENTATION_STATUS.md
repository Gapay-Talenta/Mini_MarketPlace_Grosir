# Status Implementasi — Mini MarketPlace Grosir

Dokumen pelacak progres pengembangan aplikasi **Mini MarketPlace Grosir** (_modular monolith_, 4 modul, 18 tabel aktif).

> **Sumber Kebenaran:**
>
> - Produk & Keputusan Bisnis: `docs/draft_rincian_project_laravel.md`
> - Arsitektur & Keamanan: `docs/architecture.md`
> - Skema Database (18 tabel): `docs/schema.dbml` & `docs/data-dictionary.md`

---

## 1. Ringkasan Eksekutif

| Komponen                    | Status Saat Ini                                                                                                                                 |
| :-------------------------- | :---------------------------------------------------------------------------------------------------------------------------------------------- |
| **Konfigurasi Scope Final** | **1A** (Tanpa Ledger, 4 Modul, 18 Tabel) · **2B** (Reverb Tipis 1 Event) · **3B** (KPI Dashboard + CSV Langsung) · **4A** (Batal + Lazy Expiry) |
| **Tahap Terakhir Selesai**  | **Tahap 3 — Pengiriman Sub-Order, Reverb Tipis & Ringkasan CSV (`Ordering` + Dashboard)** (Pertemuan 10 — MVP Lengkap 12/12 Gate) |
| **Database Dev / Test**     | `project_sem3` / `project_sem3_test` (MariaDB 11.4+, 18 tabel aktif)                                                                            |
| **Cache, Session, Cart**    | Redis 7.x (`127.0.0.1:6379`)                                                                                                                    |
| **Broadcasting / Realtime** | Laravel Reverb (`0.0.0.0:8080`)                                                                                                                 |

---

## 2. Matriks Status Pengerjaan

| Tahap / Mg  | Topik / Fokus                                                               | Target Output Utama                                                                                                                                                                                                  |     Status     |
| :---------: | :-------------------------------------------------------------------------- | :------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | :------------: |
|  **Mg 01**  | Setup toolchain, Laravel 13, Livewire 4, MariaDB, Redis                     | Repo bersih, health check, Reverb terpasang, DB dev & test terpisah                                                                                                                                                  | ✅ **SELESAI** |
|  **Mg 02**  | Modular monolith, auth 3 konteks, layout                                    | Struktur modul, `PortalRoutes`, registrasi + login customer (name/email/password/phone), layout customer/tenant/admin                                                                                                | ✅ **SELESAI** |
|  **Mg 03**  | Migrasi baseline, model & seeder                                            | Skema database MariaDB, composite FK, model type-safe, `DemoGrosirSeeder` idempoten                                                                                                                                  | ✅ **SELESAI** |
|  **Mg 04**  | Isolasi multi-tenant berlapis                                               | `TenantContext`, `BelongsToTenant` scope, policy, `scopeBindings()`, `PublicCatalogQuery` controlled bypass                                                                                                          | ✅ **SELESAI** |
|  **Mg 05**  | Admin hub + onboarding mitra toko                                           | CRUD toko, pengajuan mitra mandiri (`/daftar-mitra`) + persetujuan Admin Hub (`/admin/pengajuan-toko`), role `store_admins`, komisi _effective-dated_, rekening terenkripsi, ongkir/kg, `audit_logs`                 | ✅ **SELESAI** |
|  **Mg 06**  | Katalog publik + katalog toko + tier harga                                  | CRUD produk (kategori, satuan, foto WebP, berat, stok atomik), 1 harga normal + maks 4 tier grosir (`WholesalePriceResolver`), katalog publik `/katalog`, `/toko/{store}`, `/produk/{product}`                       | ✅ **SELESAI** |
|  **Mg 07**  | Cart multi-toko di Redis (milik user)                                       | `CartService` (`cart:user:{id}`, TTL 24 jam + Redis lock), revalidasi harga grosir/stok/ongkir anti-N+1, UI cart & badge Livewire, server-side login gate                                                            | ✅ **SELESAI** |
| **Tahap 0** | **Pembersihan & sinkronisasi scope Lean**                                   | Pangkas 6 → 4 modul (`Admin`, `Catalog`, `Ordering`, `Payments`), 27 → 18 tabel aktif (hapus ledger, refund, withdrawal, outbox, push, report_exports), hapus `direksi_pengerjaan.md`, sinkronkan DB/test/SRS/mockup | ✅ **SELESAI** |
| **Tahap 1** | Checkout atomik multi-toko (`Ordering`)                                     | `CheckoutService` (`DB::transaction`, `lockForUpdate`, snapshot harga/tier/satuan/ongkir/komisi, `checkout_idempotency_key`), `OrderPolicy`, form alamat kirim, riwayat & detail pesanan                             | ✅ **SELESAI** |
| **Tahap 2** | Payment QRIS & webhook settlement (`Payments`)                              | `PaymentGateway` contract, `MidtransQrisGateway` sandbox + `FakeQrisGateway` lokal, halaman QRIS (`/pesanan/{order}/bayar`), endpoint webhook (`/webhooks/qris` tanpa CSRF + signature + rate limiter `qris-webhook` + idempoten `provider_event_id`), settlement atomik, pembatalan & _lazy expiry_ (`OrderCancellationService`) | ✅ **SELESAI** |
| **Tahap 3** | Pengiriman sub-order, Reverb tipis & ringkasan CSV (`Ordering` + Dashboard) | Panel pesanan toko (`paid → processing → shipped → completed`), konfirmasi terima pembeli (auto-complete order induk), 1 event Reverb (`OrderStatusUpdated` + private channels `tenant.{storeId}.orders` & `user.{userId}`), KPI Dashboard & ekspor CSV langsung (`SalesSummaryService`) | ✅ **SELESAI** |

---

## 3. Acceptance Checklist (12 Gate Wajib)

|  #  | Skenario Uji Wajib                                                                                        |   Target   | Status |
| :-: | :-------------------------------------------------------------------------------------------------------- | :--------: | :----: |
|  1  | Auth gate (guest ditolak belanja; non-anggota ditolak panel toko; non-admin ditolak admin hub)            | Mg 02 & 07 |   ✅   |
|  2  | Isolasi tenant (toko A tidak bisa akses resource toko B + composite FK MariaDB)                           | Mg 03 & 04 |   ✅   |
|  3  | Guard komisi _effective-dated_ (overlap ditolak, snapshot rate konsisten)                                 |   Mg 05    |   ✅   |
|  4  | Resolver tier harga grosir (qty cocok tier, snapshot harga & satuan kebal edit harga)                     |   Mg 06    |   ✅   |
|  5  | Keranjang Redis multi-toko (isolasi per user, revalidasi stok/harga/ongkir, login gate)                   |   Mg 07    |   ✅   |
|  6  | Idempotency checkout (retry `checkout_idempotency_key` sama tidak mendobelkan order)                      |  Tahap 1   |   ✅   |
|  7  | Pencegahan oversell (`lockForUpdate`: dua checkout paralel stok terakhir → 1 berhasil, 1 gagal)           |  Tahap 1   |   ✅   |
|  8  | Contract test payment adapter (`FakeQrisGateway` & `MidtransQrisGateway`)                                 |  Tahap 2   |   ✅   |
|  9  | Webhook signature & idempotency (`provider_event_id` replay hanya settle 1×)                              |  Tahap 2   |   ✅   |
| 10  | Pembatalan & _lazy expiry_ mengembalikan stok lewat `stock_movements`                                     |  Tahap 2   |   ✅   |
| 11  | State machine pengiriman sub-order & otorisasi private channel Reverb (`tenant.{id}.orders`, `user.{id}`) |  Tahap 3   |   ✅   |
| 12  | Akurasi KPI ringkasan penjualan tenant/admin & ekspor CSV langsung                                        |  Tahap 3   |   ✅   |

---

## 4. Ringkasan Pembersihan Tahap 0

- **Modul dihapus:** `app/Modules/Fulfillment/`, `app/Modules/Reporting/` (unregistered di `bootstrap/providers.php`).
- **Migrasi dihapus/dipangkas:** menghapus `2026_10_21_000105_create_ledger_tables.php`, `2026_10_21_000106_create_refund_and_withdrawal_tables.php`, serta migrasi 2FA & passkeys starter kit; memangkas & mengganti nama migrasi audit menjadi `2026_10_21_000107_create_audit_logs_table.php`.
- **Model, Policy & Seeder dihapus:** `Account`, `LedgerEntry`, `BalanceProjection`, `RefundRequest`, `RefundProof`, `Withdrawal`, `OutboxEvent`, `PushSubscription`, `ReportExport`, `WithdrawalPolicy`, `AccountSeeder`.
- **Dokumen dibersihkan & disinkronkan:** menghapus `docs/direksi_pengerjaan.md`; memperbarui `docs/draft_rincian_project_laravel.md`, `docs/architecture.md`, `docs/schema.dbml`, `docs/data-dictionary.md`, `GEMINI.md`, SRS (`references/SRS_Mini_Marketplace_Toko_Grosir_ISO29148.docx`), dan Mockup UI (`references/Mockup_UI_Hub_Toko_Grosir_v2.html`).
