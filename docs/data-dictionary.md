# Data Dictionary — Skema Hub Toko Grosir (18 Tabel Aktif)

Diturunkan dari `docs/schema.dbml` (18 tabel aktif lintas 4 modul: `Admin`, `Catalog`, `Ordering`, `Payments`) dan `docs/draft_rincian_project_laravel.md`.

---

## 1. Konvensi & Invariant Skema

- **Scope:**
  - **P (Platform-Scoped)**: Sumber daya tingkat hub, tidak memiliki kolom `store_id` (misalnya: `orders`, `payments`, `users`, `store_applications`).
  - **T (Tenant-Owned)**: Sumber daya milik toko tertentu, wajib memiliki `store_id` dan dilindungi oleh global scope `BelongsToTenant` serta composite unique/FK.
  - **M (Mixed / Support)**: Sumber daya operasional lintas aktor (`audit_logs`).
- **Tipe Uang**: `unsignedBigInteger` (integer Rupiah). Tidak menggunakan `FLOAT` / `DOUBLE` untuk mencegah galat pembulatan desimal biner.
- **Tipe Tarif / Rate**: `decimal(5,2)` untuk komisi persen (misal `10.00` = 10%).
- **Presisi Timestamp**: `timestamp(6)` UTC (microsecond precision) untuk menjaga urutan event transaksi yang tiba berdekatan.
- **Anti Lintas-Toko (Cross-Tenant Leakage Prevention)**:
  Penegakan via **Composite Foreign Key** MariaDB:
  `(store_id, resource_id) REFERENCES parent_table(store_id, id)`.
  Jika aplikasi mengalami bug/bypass logika, database MariaDB langsung menolak operasi secara atomik dengan error `1452`.
- **Append-Only Principles**:
  Tabel `payment_events`, `stock_movements`, dan `audit_logs` bersifat *append-only* (tanpa `UPDATE`/`DELETE` historis).

---

## 2. Pemetaan 18 Tabel ke Model Eloquent

| # | Nama Tabel | Scope | Model Eloquent | Kunci & Invariant Utama |
|---|---|:---:|---|---|
| 1 | `users` | P | `User` | PK `id`, UQ `email`, kolom `phone`, role `customer` / `tenant` / `admin`, status `active` / `suspended` |
| 2 | `stores` | T | `Store` | PK `id`, UQ `slug`, status `aktif` / `nonaktif` |
| 3 | `store_applications` | P | `StoreApplication` | Antrean pengajuan mitra toko mandiri (`pending` / `approved` / `rejected`), `account_number_encrypted` terenkripsi, FK `reviewed_by` & `approved_store_id` |
| 4 | `store_admins` | T | `StoreAdmin` | UQ `(store_id, user_id)`, role `owner` / `admin` / `operator` |
| 5 | `commission_rates` | T | `CommissionRate` | Effective-dated (`valid_from`, `valid_to`), anti-overlap guard, decimal rate |
| 6 | `store_shipping_rates` | T | `StoreShippingRate` | UQ `store_id` (1 tarif aktif per toko), integer Rupiah/kg |
| 7 | `store_bank_accounts` | T | `StoreBankAccount` | UQ `(store_id, id)`, `account_number_encrypted` (cast `encrypted`), `account_last4`, status `pending` / `verified` / `rejected` |
| 8 | `products` | T | `Product` | UQ `(store_id, id)` target FK anak, kategori fixed enum, satuan jual fixed enum, berat gram, stok, foto WebP |
| 9 | `product_prices` | T | `ProductPrice` | Composite FK `(store_id, product_id)`, UQ `(store_id, product_id, price_type, min_qty)` (1 normal + maks 4 tier grosir) |
| 10 | `stock_movements` | T | `StockMovement` | Append-only, Composite FK `(store_id, product_id)`, delta kuantitas stok (`checkout`, `release_expired`, `release_cancel`, `adjustment`) |
| 11 | `orders` | P | `Order` | **TANPA `store_id`**, UQ `checkout_idempotency_key`, pemilik `user_id` |
| 12 | `shipping_addresses` | P | `ShippingAddress` | UQ `order_id` (1 alamat pengiriman per order induk) |
| 13 | `sub_orders` | T | `SubOrder` | FK `order_id`, FK `store_id`, UQ `(store_id, id)` target FK `order_items`, snapshot berat/ongkir/komisi; dasar hitung omzet & komisi |
| 14 | `order_items` | T | `OrderItem` | Composite FK `(store_id, sub_order_id)` & `(store_id, product_id)`, snapshot harga, tier grosir, satuan, dan berat |
| 15 | `payments` | P | `Payment` | UQ `order_id`, nominal = `grand_total`, status `pending` / `settled` / `expired` / `failed` |
| 16 | `payment_attempts` | P | `PaymentAttempt` | UQ `(payment_id, attempt_no)`, UQ `provider_reference`, payload QRIS & `expires_at` (dicek via *lazy expiry*) |
| 17 | `payment_events` | P | `PaymentEvent` | Append-only webhook log, UQ `provider_event_id` (idempotency guard replay webhook) |
| 18 | `audit_logs` | M | `AuditLog` | Append-only jejak keputusan admin & penyesuaian stok, polymorphic `subject_type` & `subject_id` |
