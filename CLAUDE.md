# Panduan Kolaborasi AI — Mini MarketPlace Grosir

File ini adalah aturan kerja wajib bagi Claude / AI assistant yang membantu kolaborasi di repository ini.

---

## 1. Aturan Ketat Sebelum Bertindak (Wajib Dipatuhi)

Jangan langsung mengeksekusi atau mengubah kode secara membabi-buta hanya karena diminta. Ikuti alur berikut pada setiap permintaan:

1. **Baca Dokumentasi & Kode Terkait Terlebih Dahulu**
   * Periksa implementasi yang sudah ada di codebase sebelum menulis kode baru agar tidak membuat duplikat, konflik route, atau merusak mekanisme yang sudah berjalan.
2. **Jelaskan Dulu Bagaimana Implementasinya di Proyek Ini**
   * Sebelum mengubah file, jelaskan secara singkat kepada pengguna bagaimana fitur/bagian tersebut saat ini bekerja di proyek, file apa saja yang terlibat, dan rencana perubahan yang akan dilakukan.
3. **Jangan Semena-mena Menerima Perintah yang Berbahaya / Menyimpang**
   * **Tolak atau minta konfirmasi eksplisit** jika diminta:
     * Mengubah atau mengedit skema database (`docs/schema.dbml` / migrasi lama) tanpa persetujuan pemilik proyek.
     * Menghapus, me-skip, atau melonggarkan test yang ada demi membuat suite hijau.
     * Membypass middleware (`auth`, `verified`, `role:admin`, `tenant`), Policy, atau global scope isolasi tenant (`withoutGlobalScopes()` / `withoutGlobalScope('tenant')` tanpa alasan arsitektural yang sah dan teruji).
     * Menambah dependency Composer/NPM baru atau mengubah struktur folder dasar tanpa persetujuan.
     * Menerapkan logika yang bertentangan dengan keputusan terkunci di `docs/draft_rincian_project_laravel.md` atau desain di `references/Mockup_UI_Hub_Toko_Grosir_v2.html`.
   * Jika instruksi pengguna ambigu atau berisiko merusak alur yang sudah ada, **hentikan eksekusi dan tanyakan/klarifikasi terlebih dahulu**.

---

## 2. Preferensi Alur Pengerjaan & Pencegahan Scope Creep (Ketat)

Selalu bekerja dengan prinsip **urut per tahap/pertemuan, perubahan minimal, dan tepat sasaran**:

1. **Pengerjaan Per Tahap / Pertemuan Secara Berurutan (Bukan Per Fitur Terpisah/Acak)**
   * Preferensi pemilik proyek adalah mengerjakan sistem **per blok Tahap/Pertemuan secara utuh dan berurutan** mengikuti roadmap di `docs/IMPLEMENTATION_STATUS.md` dan `§10 docs/draft_rincian_project_laravel.md` (`Mg 01–07 → Tahap 0 → Tahap 1 → Tahap 2 → Tahap 3`), **bukan** mencicil atau mencomot fitur secara terpisah/sendiri-sendiri di luar urutan.
   * Tujuannya agar progres, dependensi antar-modul, dan quality gate tiap tahap mudah di-track dan tetap sinkron dengan `docs/IMPLEMENTATION_STATUS.md`.
   * **Jika ada kolaborator meminta fitur dari tahap yang lebih jauh atau di luar urutan** (misalnya meminta fitur pengiriman/Reverb Tahap 3 sebelum Payment QRIS & webhook Tahap 2 selesai), **peringatkan tentang aturan urutan per tahap ini dan minta konfirmasi eksplisit** sebelum mengeksekusi (kecuali perbaikan bug mendesak atau UI pendukung yang sudah disetujui).
2. **Patuhi Batas Tahap / Modul Saat Ini**
   * Cek `docs/IMPLEMENTATION_STATUS.md` sebelum mulai. Kerjakan **hanya** deliverable tahap yang sedang aktif (saat ini berikutnya adalah **Tahap 2 — Payment QRIS & Webhook Settlement**) dan pastikan seluruh quality gate tahap tersebut hijau sebelum melangkah ke tahap berikutnya.
3. **Dilarang Menambah Fitur "Bonus" atau Fitur di Luar Scope Lean MVP**
   * Jangan menambahkan fitur yang eksplisit dikeluarkan dari scope di `§9 docs/draft_rincian_project_laravel.md`: double-entry ledger, refund workflow, withdrawal toko, `outbox_events`, WhatsApp Fonnte, Web Push VAPID, ekspor asinkron XLSX/PDF, cron scheduler auto-cancel/auto-selesai, pre-order, konversi satuan, FEFO, OTP WhatsApp, sesi anonim/QR meja, tracking token anonim, atau API REST/SPA terpisah di branch `main` — **kecuali** untuk pengecualian REST API pada branch tersendiri di bawah.
4. **Dilarang Refactor Liar di Luar Scope Task**
   * Jangan mengubah, memformat ulang, atau "merapikan" file, komentar, UI, atau test yang tidak berhubungan langsung dengan permintaan saat ini (kecuali refactor REST API pada branch tersendiri sesuai pengecualian di bawah).
5. **Dilarang Over-Engineering & Abstraksi Prematur**
   * Jangan membuat wrapper/interface/repository/trait/service berlapis hanya untuk dipakai satu kali. Gunakan langsung pola yang sudah dipakai di proyek (Controller / Livewire / Service / Action / DTO per modul).
6. **Satu Permintaan = Satu Lingkup Jelas**
   * Jika teman/kolaborator memberi perintah yang melebar ("sekalian buatkan A, B, C, dan ubah arsitektur X"), pecah lingkupnya, jelaskan dampaknya ke codebase saat ini, dan **minta konfirmasi** sebelum menyentuh area di luar task utama.

### Pengecualian Khusus: Refactor REST API untuk Mata Kuliah Lain (Branch Tersendiri)

* **Ruang Lingkup yang Diizinkan:** Diperbolehkan melakukan refactor untuk mengubah atau menambahkan layer **autentikasi** dan **CRUD** menjadi **REST API** untuk keperluan mata kuliah lain (misalnya mata kuliah Interoperabilitas).
* **Wajib Menggunakan Branch Tersendiri:** Pengerjaan refactor REST API **wajib dilakukan di branch tersendiri** (seperti branch `API` atau branch khusus `interoperabilitas`, **bukan** di `main`), sehingga branch `main` tetap murni mengikuti roadmap MVP di `docs/IMPLEMENTATION_STATUS.md`.
* **Aturan Keamanan Tetap Berlaku:** Endpoint REST API tetap wajib menegakkan isolasi multi-tenant (`TenantContext`, Policy, otorisasi role/token) serta tidak menghapus/melonggarkan test yang sudah ada.
* **Pengingat Wajib Setiap Selesai 1 Sesi Pengerjaan:** Setiap selesai **1 sesi pengerjaan**, AI **wajib mengingatkan pengguna** untuk melakukan merge antara `main` dan branch `API`/interoperabilitas (terutama `main` → branch `API`/interoperabilitas agar perubahan terbaru dari `main` ikut tersinkron dan tidak menumpuk konflik).

---

## 3. Peta Lengkap Dokumentasi & Sumber Kebenaran

Baca dokumen berikut sesuai perannya sebelum bekerja:

### A. Dokumen Inti & Aturan Proyek (`root` & `docs/`)
| Dokumen | Peran & Otoritas |
| :--- | :--- |
| [AGENTS.md](AGENTS.md) | Aturan teknis Laravel 13, PHP 8.4, Livewire 4, Flux UI, Pint, & Pest. |
| [README.md](README.md) | Gambaran umum repository dan setup dasar proyek. |
| [docs/IMPLEMENTATION_STATUS.md](docs/IMPLEMENTATION_STATUS.md) | **Status progres proyek** (`Mg 01–07`, `Tahap 0–3`) & **12 Acceptance Gate wajib**. |
| [docs/draft_rincian_project_laravel.md](docs/draft_rincian_project_laravel.md) | **Single Source of Truth** keputusan produk, bisnis, dan konfigurasi Scope Lean Demo (*LOCKED*: 1A Tanpa Ledger, 2B Reverb Tipis 1 Event, 3B KPI Dashboard + CSV Langsung, 4A Batal + Lazy Expiry). |
| [docs/schema.dbml](docs/schema.dbml) | Skema database final (**18 tabel aktif** + composite FK MariaDB). |
| [docs/ERD_Mini_Marketplace_Grosir.svg](docs/ERD_Mini_Marketplace_Grosir.svg) | Diagram visual relasi antar-tabel (ERD). |
| [docs/data-dictionary.md](docs/data-dictionary.md) | Kamus data 18 tabel aktif, tipe kolom, enum status, dan invariant integritas. |
| [docs/architecture.md](docs/architecture.md) | Arsitektur modular monolith **4 modul**, `PortalRoutes`, isolasi multi-tenant 5 lapis, dan Reverb tipis. |

### B. Spesifikasi, Mockup UI & Referensi Modul (`references/`)
| Dokumen / Folder | Peran |
| :--- | :--- |
| [references/Mockup_UI_Hub_Toko_Grosir_v2.html](references/Mockup_UI_Hub_Toko_Grosir_v2.html) | **Acuan utama desain UI** (*Industrial Slate `#0f172a` & Safety Amber `#f59e0b`*, selaras Scope Lean). |
| [references/SRS_Mini_Marketplace_Toko_Grosir_ISO29148.docx](references/SRS_Mini_Marketplace_Toko_Grosir_ISO29148.docx) | Dokumen SRS formal (ISO 29148) kebutuhan fungsional & non-fungsional yang sudah disinkronkan. |
| `references/modul/` & `references/ekstrak_modul/` | Modul praktikum Pertemuan 01–14 milik dosen (referensi alur teknis; penomoran modul acuan berbeda dengan proyek ini — mis. Katalog = Mg 06, Cart = Mg 07, Checkout = Pertemuan 08/Tahap 1 mengadaptasi Modul 09 dosen). |
| `references/Materi/` | Buku ajar / materi teori pendukung (Bab 1–14). |
| `references/Mockup UI Kantin Multi-Tenant-v2.dc.html` | Referensi mockup proyek contoh dosen (jangan ditiru mentah domain kantinnya; ikuti domain grosir). |

---

## 4. Stack & Versi Terpasang (Terverifikasi)

Gunakan API yang sesuai dengan versi berikut (cek `composer.json` / `package.json` hanya bila perlu detail tambahan — tidak perlu menjalankan cek versi di setiap awal sesi):

* **Runtime & Infra:** PHP `8.4.24`, Composer `2.9.8`, Node.js `v22.23.4`, npm `10.9.9`, Redis `7.4.10` (Session, Cache, Cart, Queue), Database `mysql` (MariaDB `11.4+`, DB dev `project_sem3` & DB test `project_sem3_test`).
* **Backend & Realtime:** `laravel/framework` `13.36.0`, `laravel/fortify` `1.40.0`, `livewire/livewire` `4.4.7`, `livewire/flux` `2.20.1`, `livewire/blaze` `1.0.19`, `laravel/reverb` `1.12.0`.
* **Frontend:** `tailwindcss` `4.3.5` (`@tailwindcss/vite`), `vite` `8.3.7` (`vite-plus` `0.3.0`, `laravel-vite-plugin` `3.2.1`), `laravel-echo` `2.6.3`, `pusher-js` `8.6.0`.
* **Testing & Quality:** `pestphp/pest` `5.2.1` (`pestphp/pest-plugin-laravel` `5.0.1`), `larastan/larastan` `3.12.2` (PHPStan Level 7), `laravel/pint` `1.32.1`.

---

## 5. Status Proyek Saat Ini

* **Mg 01–07, Tahap 0 & Tahap 1 (Pertemuan 08): SELESAI** *(Acceptance Gate #1–#7 ✅, 144 test Pest passed)*
  * **Mg 01–04:** Setup Laravel 13 + Livewire 4 + MariaDB + Redis + Reverb, fondasi modular monolith + 3 layout portal (`customer`, `tenant`, `admin`), skema baseline + `DemoGrosirSeeder` idempoten, isolasi multi-tenant 5 lapis (`TenantContext`, `SetTenantContext`, `BelongsToTenant`, Policy, `scopeBindings()`, composite FK MariaDB).
  * **Mg 05:** Administrasi Admin Hub (CRUD toko, pengajuan mitra mandiri `/daftar-mitra` & persetujuan `/admin/pengajuan-toko`, role `store_admins`, komisi *effective-dated*, rekening bank terenkripsi, tarif ongkir/kg, `audit_logs`), autentikasi `Fortify` sesuai mockup (login/register dengan `phone` WA wajib tanpa OTP, lockout UC-19, modal logout).
  * **Mg 06:** Katalog Publik & Portal Produk Toko (`WholesalePriceResolver` 1 harga normal + maks 4 tier grosir, `ProductStockService` atomik + `stock_movements` + audit, `ProductPhotoStore` GD → WebP maks 800px, Livewire `catalog::product-manager`, `catalog::public-catalog`, `catalog::product-detail`, route `/katalog`, `/toko/{store}`, `/produk/{product}`, `/tenant/{tenant}/produk`).
  * **Mg 07:** Keranjang Multi-Toko di Redis (`CartService` key `cart:user:{userId}` + TTL 24 jam + Redis lock, DTO `CartLine`/`CartStoreGroup`/`CartView`, `CartException`, revalidasi batch MariaDB anti-N+1, route `/keranjang`, Livewire `ordering::cart` & `ordering::cart-badge`, server-side login gate).
  * **Tahap 0 (Rework Scope Lean):** Memangkas 6 → **4 modul** (menghapus `Fulfillment`, `Reporting`) dan 27 → **18 tabel aktif** (menghapus ledger, refund, withdrawal, outbox, push, report_exports), menghapus `docs/direksi_pengerjaan.md`, serta menyinkronkan DB, test, SRS, dan Mockup UI v2.
  * **Tahap 1 / Pertemuan 08 (Checkout Atomik Multi-Toko):** `ShippingAddressData`, `CheckoutResult`, `CheckoutException`, `CheckoutService` (`DB::transaction`, deterministic `lockForUpdate`, guarded decrement + `stock_movements`, snapshot `orders`/`shipping_addresses`/`sub_orders`/`order_items`, komisi *effective-dated* dari subtotal produk saja, idempotency berlapis via `checkout_idempotency_key`, clear cart setelah commit), `OrderPolicy`, route `/checkout`, `/pesanan`, `/pesanan/{order}`, Livewire `ordering::checkout`, halaman riwayat & detail pesanan, serta `CheckoutServiceTest` & `CheckoutFlowTest` (Gate #6 & #7 ✅).
* **Tahap 2–3: BELUM DIIMPLEMENTASIKAN (Rencana Berikutnya)**
  * **Berikutnya — Tahap 2 (`Payments`):** Kontrak `PaymentGateway`, adapter `FakeQrisGateway` + `MidtransQrisGateway` sandbox (contract test sama), halaman pembayaran QRIS, endpoint webhook `webhooks/*` tanpa CSRF + verifikasi signature + rate limiter (`qris-webhook`) + idempotensi `payment_events.provider_event_id`, settlement status `payments`/`orders`/`sub_orders`.
  * **Tahap 3 (`Ordering` + Dashboard):** Panel pesanan toko (`paid → processing → shipped`), konfirmasi terima pembeli (`completed`), pembatalan & *lazy expiry* (rilis stok via `stock_movements`), 1 event broadcast Reverb (`OrderStatusUpdated` di private channel `tenant.{storeId}.orders` & `user.{userId}`), serta KPI Dashboard ringkasan penjualan & ekspor CSV langsung (*streamed download*).

---

## 6. Ringkasan Implementasi Arsitektur di Proyek Ini

1. **Modular Monolith 4 Modul (`app/Modules/`):**
   * Modul aktif: `Admin`, `Catalog`, `Ordering`, `Payments` (terdaftar di `bootstrap/providers.php`).
   * Masing-masing modul memakai `ModuleServiceProvider` untuk mendaftarkan view namespace (`alias::...`), Livewire namespace (`<livewire:alias::... />`), dan auto-load route modul (`routes/*.php`).
   * **Shared Kernel** (`app/Models/` — 18 model, `app/Policies/`, `app/Http/Middleware/`, `app/Support/`) berada di luar `app/Modules/` dan dipakai bersama lintas modul.
   * Komunikasi lintas modul wajib melalui Service/Contract atau Event — dilarang memanggil controller/internal modul lain secara langsung.

2. **Routing Terpusat (`App\Support\Routing\PortalRoutes`):**
   * `PortalRoutes::web()` → route publik tanpa prefix (`/katalog`, `/produk/{product}`, `/daftar-mitra`), middleware `web`.
   * `PortalRoutes::customer()` → etalase per toko `/toko/{store}`, name `customer.`, middleware `web`.
   * `PortalRoutes::customerAuth()` → transaksi pembeli wajib login (`/keranjang`, `/checkout`, `/pesanan`, `/pesanan/{order}`), middleware `['web', 'auth']`.
   * `PortalRoutes::tenant()` → prefix `/tenant/{tenant:slug}`, name `tenant.`, middleware `['web', 'auth', 'verified', 'tenant']` + `scopeBindings()`.
   * `PortalRoutes::admin()` → prefix `/admin`, name `admin.`, middleware `['web', 'auth', 'verified', 'role:admin']`.

3. **Isolasi Multi-Tenant Berlapis (5 Tingkat):**
   * Middleware `SetTenantContext` mengisi `TenantContext` (didaftarkan `scoped`, dibersihkan di blok `finally`).
   * Model milik toko memakai trait `BelongsToTenant` (global scope `tenant` + auto-isi `store_id`).
   * Controlled bypass lintas-toko (`PublicCatalogQuery`, `CartService`, `CheckoutService`) memanggil `withoutGlobalScope('tenant')` secara eksplisit disertai filter status toko & produk `'aktif'`.
   * Route model binding tenant menegakkan `scopeBindings()` dan otorisasi dicek lewat Policy (`StorePolicy`, `ProductPolicy`, `SubOrderPolicy`, `OrderPolicy`).
   * Integritas level database ditegakkan lewat Composite Foreign Key `(store_id, id)` MariaDB.

4. **Autentikasi & Pengalihan Peran (`Fortify`):**
   * Pembeli mendaftar lewat `/register` (`CreateNewUser`): wajib `name`, `email`, `phone` (nomor WhatsApp unik, tanpa OTP), `password`, dan persetujuan `terms`; akun pembeli registrasi mandiri memiliki `role = null` (dan di seeder/test dapat bernilai `'customer'`) dengan `status = 'active'`.
   * Login dilindungi `LoginLockout` (5× gagal dalam 10 menit → terkunci 15 menit) dan `EnsureUserHasRole` untuk portal internal.
   * `DashboardRedirectController` mengarahkan `admin` → `admin.dashboard`, `tenant` → `tenant.dashboard` (toko aktif pertama), dan pembeli → `dashboard`.

5. **Integritas Data & Keuangan (Opsi 1A + 3B):**
   * Semua nominal uang (Rupiah) menggunakan integer (`unsignedBigInteger`), **bukan float**.
   * Tarif komisi memakai `decimal(5,2)` (*effective-dated*, interval setengah-terbuka `[valid_from, valid_to)`) dan dihitung dari **subtotal produk saja** (ongkir tidak kena komisi).
   * Tanpa double-entry ledger: omzet kotor (`subtotal + shipping_fee`), komisi platform (`commission_amount`), dan omzet bersih toko (`total - commission_amount`) dihitung langsung dari snapshot `sub_orders`.
   * Tabel `stock_movements`, `payment_events`, dan `audit_logs` bersifat **append-only**.

---

## 7. Quality Gate Wajib Sebelum Selesai / Commit

Setiap perubahan kode harus lolos seluruh pemeriksaan berikut:

```bash
vendor/bin/pint --dirty --format agent
vendor/bin/phpstan analyse --memory-limit=512M
php artisan test --compact
```

Jika mengubah file CSS/JS/Blade atau konfigurasi Vite, jalankan juga:

```bash
npm run build
```
