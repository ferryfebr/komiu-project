# TASKS-coffee.md

Rencana eksekusi **Komiu Project**. Sumber kebenaran: `PRD-coffee.md`. UI: `DESIGN.md`. Keamanan: `SECURITY.md`. `TASKS.md` lama adalah sejarah project resto dan **tidak dikerjakan ulang**.

**Aturan kerja**

- Satu fase per sesi, berurutan. Jangan lompat fase sebelum kriteria selesai terpenuhi.
- Buka hanya file yang tercantum pada "Titik sentuh" fase itu. Jangan memindai `vendor/`, `node_modules/`, `public/build/`, `storage/`.
- Setiap BR yang disentuh wajib punya test. `php artisan test` dan `vendor/bin/pint --test` hijau sebelum menandai fase selesai.
- UI mengikuti `DESIGN.md`: tanpa emoji, tanpa gaya `:hover` (perangkat tablet sentuh), status = ikon + teks + warna.
- Uang dan stok integer. Tidak ada float.
- Jangan commit sebelum diminta. Developer yang commit per fase.

**Legenda:** `[ ]` belum, `[~]` jalan, `[x]` selesai.

---

## Fase 0. Persiapan (dikerjakan developer, bukan agent)

- [ ] Salin project resto ke folder `komiu-project` (salin, bukan ganti nama). Jangan bawa `.env`, `database.sqlite`, `.git`.
- [ ] `.env` baru dari `.env.example`, `APP_NAME="Komiu Project"`, `php artisan key:generate`, database baru yang kosong.
- [ ] `composer install` (bila belum ada `vendor/`), `npm install`, `npm run build`.
- [ ] `php artisan migrate` dan `php artisan test`: baseline hijau sebelum agent mengubah apa pun.
- [ ] `git init`, commit pertama "baseline dari Nara POS".
- [ ] Taruh `PRD-coffee.md` dan `TASKS-coffee.md` di root project.

**Selesai bila:** baseline test hijau dan commit baseline ada.

---

## Fase A. Pembersihan dan peran

Titik sentuh: `User`, `EnsureRole`, `AuthController`, `CashierController`, `DashboardController`, `OrderController`, `PosController`, `ShiftController`, `StorageController`, `layouts/app.blade.php`, `routes/web.php`, `DatabaseSeeder`, modul reservasi, logika `portion`/`tanpa_nasi`.

- [x] Buang modul reservasi (controller, model, view, route, nav, test, migration drop tabel).
- [x] Migration baru: hapus `portion`, `price_tanpa_nasi`, `hpp_tanpa_nasi`. Bersihkan logika terkait di `pos.js`, `PosController`, `OrderService`, `OrderEditService`, `MenuController`, view menu.
- [x] Branding Komiu Project di semua tempat (PRD-coffee §9 Fase A). Ganti nama command autoclean.
- [x] Rapikan `.commandcode/settings.json`, hapus `resto-source.zip` dan cache hasil test.
- [x] `App\Enums\Role`, `config/permissions.php`, `User::hasPermission()`, middleware `permission:`.
- [x] Ganti `role:owner` dan `isOwner()` bertahap. Sidebar dibangun dari permission.
- [x] Manajemen akun: owner kelola SPV dan kasir, super admin kelola owner. Owner hanya ganti password sendiri (password lama wajib), tidak bisa ubah username atau role sendiri.
- [x] `php artisan nara:make-superadmin` (nama akhir sesuai branding), tanpa password default.
- [x] Super admin tidak tampil di daftar akun siapa pun selain super admin.
- [x] Pindahkan halaman storage ke super admin. Hapus widget storage dari sidebar owner. Batasi tombol purge (BR-38).
- [x] Seeder baru: tanpa user dummy dan tanpa password lemah.
- [x] Test: matriks peran (data-driven dari `config/permissions.php`), IDOR, owner tidak melihat super admin, SPV tidak bisa membuka halaman owner.

**Selesai bila:** test lama yang relevan dan test baru hijau; empat peran bisa login dan hanya melihat menu miliknya.

---

## Fase B. Bahan, resep, modifier, pengurangan stok

Titik sentuh: `OrderService::appendItems`, `OrderEditService`, `MenuController`, `pos.js`, `PrintFormatter`, `PosController`, view menu dan POS.

- [x] Migration dan model: `ingredients`, `recipes`, `recipe_items`, `recipe_costs`, `ingredient_movements`, `stock_opnames`, `stock_opname_lines`, `modifier_groups`, `modifier_options`, `modifier_option_effects`, `menu_item_modifier_groups`, `order_item_modifiers`; kolom `order_items.consumption`, `hpp_source`.
- [x] Observer append-only untuk `ingredient_movements` (BR-25).
- [x] CRUD bahan (satuan dasar, kemasan, `min_stock`, `modifier_tag`).
- [x] CRUD resep per menu dan varian (overlay), biaya manual.
- [x] CRUD grup dan opsi modifier, efek (`multiply`/`add`/`replace`), pemasangan ke menu dengan batas varian.
- [x] `RecipeConsumptionService`: `resolve`, `consume`, `return`. Dipanggil dari `appendItems`, `OrderEditService`, dan void, di dalam transaksi yang sama. Kunci bahan berurutan menurut id.
- [x] Validasi BR-28 dan BR-29 di server.
- [x] POS: panel pilihan (varian + grup), pilihan bawaan terpilih, identitas baris keranjang baru, ketuk baris untuk ubah, tombol "Ulangi".
- [x] `PrintFormatter`: baris modifier di tiket bar, TAMBAHAN, BATAL, dan struk.
- [x] Stok opname dan waste. Halaman stok bahan dengan peringatan `min_stock`.
- [x] Test: konsumsi sesuai resep varian dan efek modifier; void mengembalikan dari snapshot walau resep berubah; edit qty parsial proporsional; harga modifier tidak bisa dipalsukan; opsi dari grup lain ditolak; stok minus tidak menggagalkan penjualan; baris identik digabung; idempotensi submit tetap.

**Selesai bila:** kasir menjual minuman dengan gula dan es berbeda, stok bahan berkurang tepat, tiket bar menampilkan pilihan.

---

## Fase C. HPP otomatis

Titik sentuh: `MenuController` (field `hpp`), `DashboardController` (izin SPV), view menu dan dashboard. `DailySummary::hppExpression` tidak diubah.

- [x] `HppCalculator` sesuai PRD-coffee §6 (jumlahkan dulu, bagi 1.000, bulatkan sekali).
- [x] Job `RecalculateMenuHpp` dipicu perubahan avg bahan, resep, biaya manual, efek modifier.
- [x] Halaman HPP (urut margin terendah, badge di bawah target) dan rincian per menu.
- [x] Izin SPV melihat HPP dan laba di dashboard.
- [x] Log `old`/`new` untuk perubahan resep, harga bahan, harga menu (BR-37).
- [x] Test: contoh moving average menghasilkan 19.200; `unit_hpp` snapshot tidak berubah setelah harga bahan naik; menu tanpa resep memakai HPP manual; `HppTest` lama hijau.

**Selesai bila:** mengubah harga bahan memperbarui HPP menu, transaksi lama tidak berubah.

---

## Fase D. Kas dan belanja

Titik sentuh: `ShiftController`, `StorageGuard`, `AutoCleanTest`, nav, dashboard (kotak persetujuan).

- [ ] Migration dan model: `suppliers`, `purchase_requests`, `purchase_request_items`, `cash_accounts`, `cash_categories`, `cash_transactions`, `attachments`. Seeder akun kas dan kategori sistem.
- [ ] Observer append-only untuk `cash_transactions`.
- [ ] Buku kas: saldo per akun, daftar, filter, transfer berpasangan, entri manual dengan `spv_cash_limit`, balik entri.
- [ ] Kategori kas yang bisa diatur owner.
- [ ] Pengajuan belanja: buat, ajukan, setujui (kas keluar `posted` dalam satu transaksi), tolak, revisi, batalkan.
- [ ] Terima barang: qty dan harga aktual, foto nota wajib, movement `purchase`, moving average, selisih (masuk, keluar otomatis sampai toleransi, `pending` di atas toleransi).
- [ ] Upload foto nota: kompres di browser, disk privat, route ber-auth, batas 2 MB, cek MIME (BR-35).
- [ ] Konfirmasi saldo minus (BR-34). Pengajuan oleh owner = auto-approved (BR-31).
- [ ] Rekap tutup shift memasukkan kas laci (BR-33).
- [ ] Kotak persetujuan owner dengan lencana jumlah di sidebar dan dashboard.
- [ ] `StorageGuard` memakai allowlist (BR-36).
- [ ] Test: approve idempotent terhadap klik ganda; SPV tidak bisa approve (403); saldo minus butuh konfirmasi; terima barang menghitung ulang avg dan menambah stok; selisih benar; kas tidak bisa diedit atau dihapus; auto-clean tidak menyentuh tabel baru; rekap shift ikut kas laci; IDOR lampiran.

**Selesai bila:** SPV mengajukan, owner menyetujui, kas berkurang, barang diterima dengan foto nota, stok dan HPP ikut terbarui.

---

## Fase E. Laporan, storage super admin, penutup

- [ ] Laporan pemakaian bahan teoretis vs aktual (dari opname).
- [ ] Laporan margin per menu dan kategori, buku kas per akun dan kategori. Ekspor dengan `ExcelExport`.
- [ ] Peringatan dashboard: bahan di bawah minimum, pengajuan menunggu, margin rendah.
- [ ] Halaman storage super admin: rincian per tabel, `storage_snapshots` harian dan grafik, riwayat auto-clean, CRUD akun owner.
- [ ] Hardening: rate limit upload, uji akses lampiran, perbarui `SECURITY.md`.
- [ ] Perbarui `README.md` dan tambah `DEPLOY.md`.
- [ ] Uji coba di tablet asli: kecepatan panel modifier, cetak tiket bar, tutup shift dengan kas laci.

**Selesai bila:** semua test hijau, uji tablet lolos, client menandatangani serah terima.
