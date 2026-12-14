# PRD-coffee.md

**Produk:** Komiu Project, POS Coffee Shop (turunan dari Nara POS resto)
**Prioritas dokumen:** bila `PRD.md`, `TASKS.md`, atau `DESIGN.md` bertentangan dengan dokumen ini, **dokumen ini yang berlaku**. `PRD.md` dan `TASKS.md` adalah sejarah project resto, bukan daftar pekerjaan Komiu.
**Status:** Draf 1.0, hasil brainstorm dengan developer. Keputusan di bagian 1 sudah terkunci.
**Dokumen induk:** `PRD.md` (aturan BR-01 s.d. BR-19 tetap berlaku), `DESIGN.md` (UI, tanpa emoji), `SECURITY.md`, `TASKS.md`.

Dokumen ini hanya memuat **perbedaan** dari POS resto: peran baru, bahan dan resep, modifier, HPP otomatis, belanja bahan, dan buku kas. Bagian yang tidak disebut di sini tetap seperti project dasar.

## Cara memakai dokumen ini (untuk agent)

1. Kerjakan **satu fase per sesi** (bagian 9). Jangan lompat fase.
2. Sebelum mengubah file, baca hanya file yang tercantum pada kolom "Titik sentuh" fase itu. Jangan memindai seluruh project.
3. Setiap BR yang disentuh wajib punya test. Jalankan `php artisan test` sebelum menyatakan fase selesai.
4. UI mengikuti `DESIGN.md`. Uang selalu integer Rupiah. Jangan commit sebelum diminta.
5. Data milik client (transaksi, kas, pembelian, log) **tidak boleh hilang karena auto-clean**. Lihat BR-36.

---

## 1. Keputusan terkunci

| Topik | Keputusan |
|---|---|
| Outlet | Satu outlet. Tidak ada `outlet_id`. |
| Peran | `super_admin`, `owner` (boleh banyak), `spv`, `kasir`. |
| Super admin | Dipegang developer. Tidak bisa dibuat atau diubah lewat UI. |
| Modifier | Ada. Menggantikan fitur "tanpa nasi". Termasuk gula dan es. |
| Bahan setengah jadi | Tidak ada pada fase ini. |
| Kas | Dua akun: **Kas Besar** dan **Laci Kasir**. |
| Kas berkurang | Saat owner **approve** pembelian. Selisih nota disesuaikan saat barang diterima. Semua tercatat di log. |
| Harga bahan | **Moving average** (rata-rata bergerak), dihitung saat barang diterima. |
| HPP dan laba | SPV boleh melihat. Setiap perubahan resep, harga bahan, atau harga menu tercatat dengan nilai lama dan baru. |
| Stok kurang | Peringatan saja. Penjualan tidak pernah gagal karena stok bahan. |
| Foto nota | Wajib untuk pembelian bahan, opsional untuk pengeluaran kas kecil. |

---

## 2. Peran dan hak akses

Peran disimpan di `users.role` (string, sama seperti sekarang) tetapi diwakili enum PHP `App\Enums\Role`. Hak akses ditentukan oleh **permission map di kode** (`config/permissions.php`), bukan `if ($user->role === ...)` yang tersebar. `isOwner()` dipertahankan hanya sebagai pembungkus agar kode lama tetap jalan, lalu diganti bertahap.

| Peran | Siapa | Ringkasan |
|---|---|---|
| `super_admin` | Developer | Semua fitur, CRUD akun owner, halaman storage dan log sistem. |
| `owner` | Pemilik (boleh lebih dari satu) | Semua fitur bisnis, approval, kelola SPV dan kasir. Hanya bisa mengganti password sendiri. |
| `spv` | Tangan kanan owner | Kelola menu, bahan, resep, stok, ajukan dan terima belanja, lihat laporan, HPP, dan laba. Tidak bisa approve. |
| `kasir` | Kasir | Sama seperti project dasar. |

### Matriks permission

| Permission | super_admin | owner | spv | kasir |
|---|---|---|---|---|
| `pos.use` (buat pesanan, bayar, cetak ulang) | Ya | Ya | Ya | Ya |
| `orders.view_all` | Ya | Ya | Ya | Tidak (hanya miliknya, BR-11) |
| `orders.void_paid.approve` | Ya | Ya | Tidak | Tidak |
| `shift.manage_own` | Ya | Ya | Ya | Ya |
| `shift.view_all` | Ya | Ya | Ya | Tidak |
| `menu.manage`, `modifier.manage` | Ya | Ya | Ya | Tidak |
| `menu.toggle_available` | Ya | Ya | Ya | Ya |
| `ingredient.manage`, `recipe.manage` | Ya | Ya | Ya | Tidak |
| `stock.opname`, `stock.waste` | Ya | Ya | Ya | Tidak |
| `hpp.view`, `profit.view` | Ya | Ya | Ya | Tidak |
| `purchase.request`, `purchase.receive` | Ya | Ya | Ya | Tidak |
| `purchase.approve` | Ya | Ya | Tidak | Tidak |
| `cash.view` | Ya | Ya | Ya | Tidak |
| `cash.record` (dalam batas SPV) | Ya | Ya | Ya | Tidak |
| `cash.approve` | Ya | Ya | Tidak | Tidak |
| `cash.categories.manage` | Ya | Ya | Tidak | Tidak |
| `reports.view` | Ya | Ya | Ya | Tidak |
| `activity.view` | Ya | Ya | Tidak | Tidak |
| `printers.manage`, `settings.manage` | Ya | Ya | Tidak | Tidak |
| `users.manage_staff` (SPV dan kasir) | Ya | Ya | Tidak | Tidak |
| `users.manage_owner` | Ya | Tidak | Tidak | Tidak |
| `account.change_own_password` | Ya | Ya | Ya | Ya |
| `system.storage`, `system.logs` | Ya | Tidak | Tidak | Tidak |

Catatan:
- Owner tidak melihat halaman storage. Widget storage di sidebar owner dipindah ke super admin.
- Super admin **tidak muncul** di daftar akun mana pun selain milik super admin sendiri, dan hanya dibuat lewat `php artisan nara:make-superadmin` (prompt password, tanpa default).
- Owner tidak bisa mengubah username atau role-nya sendiri, dan tidak bisa menghapus atau menonaktifkan dirinya sendiri. Ganti password butuh password lama.
- Seeder dasar membuat akun dengan password lemah (`owner123`, `kasir123`). Seeder coffee **tidak boleh** melakukannya. Akun awal dibuat lewat artisan.

---

## 3. Aturan bisnis baru

| ID | Aturan |
|---|---|
| BR-20 | Hak akses dicek di middleware, Policy, **dan** query. Tidak cukup menyembunyikan menu. |
| BR-21 | Owner hanya boleh mengganti password sendiri (password lama wajib). Akun owner dibuat dan diubah oleh super admin saja. |
| BR-22 | Stok bahan disimpan integer dalam satuan dasar (`g`, `ml`, `pcs`). Biaya disimpan integer Rupiah **per 1.000 satuan dasar** (kolom berakhiran `_cost_k`). Tidak ada float. |
| BR-23 | Stok bahan dikurangi dalam transaksi DB yang sama dengan penyimpanan item pesanan. Konsumsi per unit dibekukan di `order_items.consumption` (JSON). Void dan refund mengembalikan stok dari snapshot itu, bukan dari resep terbaru. |
| BR-24 | Stok bahan boleh minus. Hanya peringatan. Penjualan tidak boleh gagal karena stok bahan. |
| BR-25 | `ingredient_movements` dan `cash_transactions` append-only. Koreksi = entri baru. Observer mencegah UPDATE dan DELETE. |
| BR-26 | HPP menu = `SUM(qty_bahan x avg_cost_k) / 1000` + biaya manual, dibulatkan half-up **sekali di akhir**. `order_items.unit_hpp` adalah snapshot saat transaksi dan sudah memasukkan efek modifier. Transaksi lama tidak pernah dihitung ulang. |
| BR-27 | `avg_cost_k` hanya berubah saat **penerimaan barang**. Pemakaian bahan tidak mengubahnya. Basis stok untuk rata-rata = `max(stok, 0)`. |
| BR-28 | Satu menu memakai **salah satu**: `track_stock` per menu (barang jadi, mis. air mineral) atau resep bahan. Tidak keduanya. Validasi di server. |
| BR-29 | Pilihan modifier dikirim client sebagai `option_id` saja. Harga, efek bahan, aturan wajib/maksimum dihitung dan dipaksa di server (perluasan BR-01). Pilihan dibekukan ke `order_item_modifiers`. |
| BR-30 | Status pengajuan belanja hanya berubah lewat service (bagian 7). Setelah `approved`, isi pengajuan tidak boleh diubah, hanya diterima atau dibatalkan. |
| BR-31 | SPV tidak punya permission approve. Pengajuan oleh owner atau super admin langsung `approved` dan ditandai `auto_approved` di log. |
| BR-32 | Saldo kas dihitung di `cash_transactions.balance_after` dengan `lockForUpdate` pada baris `cash_accounts`. Koreksi memakai entri pembalik (`reversal_of_id`) dengan alasan. |
| BR-33 | Rekap tutup shift = modal awal + tunai penjualan (rumus yang sudah ada) + kas masuk laci shift itu - kas keluar laci shift itu. |
| BR-34 | Approve yang membuat saldo kas minus butuh konfirmasi eksplisit owner. Konfirmasi dan nominal minus dicatat di log. |
| BR-35 | Lampiran (foto nota): disk privat, route ber-auth, maksimum 2 MB, jpg/png/webp, tidak pernah dipangkas auto-clean. |
| BR-36 | `StorageGuard` hanya boleh memangkas tabel pada allowlist: `activity_logs`, `orders` final beserta anak-anaknya, `shifts` lama, `failed_jobs`, `sessions`, dan payload `print_jobs`. Tabel baru pada dokumen ini **tidak boleh dipangkas** (kecuali rollup di bagian 8). |
| BR-37 | Perubahan harga menu, harga bahan, resep, modifier, biaya manual, dan setting kas dicatat di `activity_logs.meta` sebagai `old` dan `new`. |
| BR-38 | Semua aksi super admin tercatat. Log aktivitas tidak bisa dikosongkan lewat UI oleh peran mana pun. Tombol purge yang ada di halaman storage dihapus atau dibatasi super admin dengan konfirmasi dan tetap tidak menyentuh tabel BR-36. |

---

## 4. Model data

Konvensi sama dengan `PRD.md` bagian 9. `*` = soft delete. Semua tabel baru ber-timestamps.

### 4.1 Akun dan sistem

| Tabel | Kolom utama | Catatan |
|---|---|---|
| `users` (ubah) | `role` bernilai `super_admin\|owner\|spv\|kasir` | Tanpa kolom baru. Hapus pembuatan user dummy dari seeder. |
| `storage_snapshots` | date (unik), db_bytes, files_bytes, per_table (JSON: nama, baris, byte) | Dijalankan harian lewat scheduler. Untuk grafik pertumbuhan super admin. |

### 4.2 Bahan, resep, stok

| Tabel | Kolom utama | Catatan |
|---|---|---|
| `ingredients`* | id, name, base_unit (`g\|ml\|pcs`), pack_label, pack_size (satuan dasar per kemasan), stock_qty (bigint, boleh minus), avg_cost_k, min_stock, modifier_tag?, is_active | `modifier_tag` mis. `gula`, `susu`, `kopi`, dipakai efek modifier. |
| `recipes` | id, menu_item_id, variant_id? | Unik pada (menu_item_id, variant_id). `variant_id` null = resep dasar. |
| `recipe_items` | id, recipe_id, ingredient_id, qty (satuan dasar) | |
| `recipe_costs` | id, recipe_id, label, amount (Rp per porsi) | Biaya manual tanpa stok (gas, listrik, tenaga). Cup dan tutup sebaiknya dibuat sebagai **bahan** (`pcs`) agar stoknya terlacak. |
| `ingredient_movements` | id, ingredient_id, type (`purchase\|sale\|void_return\|waste\|opname\|adjustment`), qty_delta, stock_after, unit_cost_k, reason?, order_id?, order_item_id?, purchase_request_id?, user_id | Append-only (BR-25). Index `(ingredient_id, created_at)`. |
| `stock_opnames` | id, user_id, status (`draft\|final`), note?, finalized_at? | |
| `stock_opname_lines` | id, opname_id, ingredient_id, system_qty, counted_qty, diff | Saat final, tiap selisih menjadi movement `opname`. |
| `order_items` (ubah) | + `consumption` JSON (`[{ingredient_id, qty_per_unit}]`), hapus `portion` | Snapshot konsumsi per unit, termasuk efek modifier. |
| `menu_items`, `menu_item_variants` (ubah) | `hpp` menjadi cache, + `hpp_source` (`manual\|recipe`) | Item tanpa resep tetap boleh pakai HPP manual. Hapus `price_tanpa_nasi`, `hpp_tanpa_nasi`. |

**Resep varian = overlay.** Resep efektif varian = resep dasar, lalu baris resep varian menimpa bahan yang sama (qty 0 berarti bahan dihapus) dan menambah bahan baru. Contoh: resep dasar Es Kopi Susu memakai susu 100 ml. Varian Large menimpa susu menjadi 150 ml.

### 4.3 Modifier

| Tabel | Kolom utama | Catatan |
|---|---|---|
| `modifier_groups` | id, name, selection (`single\|multi`), is_required, max_select?, sort_order, is_active | Contoh: Gula, Es, Extra, Susu. |
| `modifier_options` | id, group_id, name, short_label, price_delta (int, boleh 0), is_default, sort_order, is_active | `short_label` dicetak di tiket (mis. `LESS SUGAR`). |
| `modifier_option_effects` | id, option_id, mode (`multiply\|add\|replace`), target_tag?, target_ingredient_id?, value | Tepat salah satu dari `target_tag` atau `target_ingredient_id`. |
| `menu_item_modifier_groups` | menu_item_id, group_id, variant_ids? (JSON), sort_order | `variant_ids` membatasi grup pada varian tertentu (mis. grup Es hanya untuk varian Iced). |
| `order_item_modifiers` | id, order_item_id, option_id?, group_name, option_name, short_label, price_delta | Snapshot, tidak bergantung pada master. |

Arti efek:
- `multiply`: `value` = persen. Less sugar = 50 pada `target_tag = gula` (berlaku ke bahan bertag `gula` di resep menu itu).
- `add`: `value` = tambahan qty satuan dasar pada `target_ingredient_id`. Extra shot = +18 g kopi.
- `replace`: mengganti bahan pada resep dengan bahan lain, qty tetap. Oat milk menggantikan susu. `target_tag` atau `target_ingredient_id` = bahan asal, `value` = `ingredient_id` pengganti.

Es (No ice, Less ice) pada dasarnya tidak punya efek bahan. Boleh tanpa efek dan hanya tampil di tiket.

### 4.4 Belanja, kas, lampiran

| Tabel | Kolom utama | Catatan |
|---|---|---|
| `suppliers`* | id, name, phone?, note? | Opsional di pengajuan. |
| `purchase_requests` | id, code (`PB-YYYYMMDD-NNN` unik), requested_by, supplier_id?, status, est_total, approved_amount?, approved_by?, approved_at?, decision_note?, received_by?, received_at?, actual_total?, auto_approved | Status di bagian 7. |
| `purchase_request_items` | id, request_id, ingredient_id, qty (satuan dasar), est_cost (Rp baris), actual_qty?, actual_cost? | UI memasukkan jumlah per kemasan, server mengonversi. |
| `cash_accounts` | id, name, type (`main\|drawer`), is_active | Seed: "Kas Besar" dan "Laci Kasir". |
| `cash_categories`* | id, name, direction (`in\|out\|both`), is_system, is_active | Sistem: Belanja bahan, Setoran laci, Selisih belanja. Sisanya diatur owner (gaji, listrik, dll). |
| `cash_transactions` | id, cash_account_id, direction (`in\|out`), amount, category_id, description, occurred_at, status (`posted\|pending\|rejected`), balance_after?, shift_id?, purchase_request_id?, transfer_group?, reversal_of_id?, created_by, decided_by?, decision_note? | Append-only. Entri `pending` tidak memengaruhi saldo. `balance_after` terisi saat `posted`. |
| `attachments` | id, attachable_type, attachable_id, path, mime, size, uploaded_by | Disk privat (BR-35). |

Setting baru di `settings`: `spv_cash_limit` (Rp, default 0), `purchase_overrun_tolerance_pct` (default 10), `hpp_margin_target_pct` (default 50), `attachment_required_above` (Rp, default 0 untuk belanja bahan).

---

## 5. Modifier: perilaku dan UX

Menggantikan seluruh logika "tanpa nasi" di `pos.js`, `PosController`, `OrderService`, `OrderEditService`, dan `PrintFormatter`.

**Alur kasir**
1. Item **tanpa** varian dan tanpa grup modifier: satu ketukan langsung masuk keranjang (kecepatan tidak boleh turun).
2. Item dengan varian atau modifier: ketukan membuka panel pilihan. Baris atas varian (ukuran/Hot/Iced), lalu satu baris tombol per grup.
3. Tombol pilihan besar (tinggi minimal 48 px), satu baris per grup, **pilihan bawaan sudah terpilih** ("Normal"). Kasir hanya menyentuh yang berbeda.
4. Pilihan terpilih ditandai ikon centang, ring `caramel`, dan latar `gold-soft` (status tidak bergantung warna saja, DESIGN §1). Hanya tombol "Tambah ke pesanan" yang `walnut`.
5. Footer panel: stepper qty, kolom catatan bebas (terlipat), tombol "Tambah ke pesanan - Rp X" dengan total sudah termasuk selisih harga.
6. Grup `is_required` tanpa pilihan bawaan memblokir tombol tambah sampai dipilih.

**Keranjang**
- Baris keranjang menampilkan nama dan varian, lalu pilihan **yang bukan bawaan** di bawahnya dengan teks kecil `ink-soft` (mis. `Less sugar, No ice`).
- Identitas baris = menu + varian + himpunan option terurut + catatan. Baris identik digabung (qty bertambah). Ini menggantikan logika `existingNormalId` / `existingTanpaId`.
- Ketuk baris untuk membuka kembali panel dan mengubah pilihan. Tombol "Ulangi" menggandakan baris terakhir.

**Cetak (`PrintFormatter`)**
- Tiket bar: nama item huruf besar, lalu tiap pilihan non-bawaan di baris sendiri dengan awalan `+` dan gaya bold atau double-width, memakai `short_label`. Berlaku juga untuk tiket TAMBAHAN dan BATAL.
- Struk pelanggan: baris pilihan tampil bila `price_delta` bukan 0.
- BR-19 berlaku untuk catatan. `short_label` juga disanitasi.

**Server**
- Validasi: opsi harus milik grup yang terpasang pada menu (dan varian terpilih), `single` hanya satu, `is_required` terpenuhi, `max_select` ditaati.
- `unit_price` = harga item/varian + `SUM(price_delta)`. `unit_hpp` dan `consumption` dihitung dari resep efektif setelah efek modifier.

---

## 6. HPP otomatis

**Rumus (BR-26)**
```
hpp = round_half_up( SUM(qty_i x avg_cost_k_i) / 1000 ) + SUM(biaya_manual)
```
Jumlahkan dulu, bagi 1.000 sekali di akhir, supaya pembulatan tidak menumpuk.

**Moving average (BR-27)** saat penerimaan barang:
```
base      = max(stok_sekarang, 0)
unit_cost_k = harga_baris x 1000 / qty_diterima          (Rp per 1.000 satuan dasar)
avg_baru  = round( (base x avg_lama + qty_diterima x unit_cost_k) / (base + qty_diterima) )
```
Contoh: susu 2.000 ml pada Rp 18.000/L, terima 3.000 ml pada Rp 20.000/L. Rata-rata = (2.000 x 18.000 + 3.000 x 20.000) / 5.000 = 19.200 per 1.000 ml.

**Kapan HPP menu dihitung ulang:** saat avg bahan berubah, resep atau biaya manual diubah, atau efek modifier diubah. Pekerjaan ini dijalankan **di antrean** (job) agar penerimaan barang tidak lambat. Hanya `menu_items.hpp` dan `menu_item_variants.hpp` yang diperbarui. Dashboard dan `DailySummary` tetap membaca `order_items.unit_hpp` seperti sekarang, jadi tidak perlu diubah.

**Halaman HPP** (`hpp.view`): daftar menu dan varian dengan kolom HPP, harga jual, margin Rp, margin %, urut margin terendah. Baris di bawah `hpp_margin_target_pct` diberi badge peringatan (ikon + teks). Rincian per menu memperlihatkan kontribusi tiap bahan dan biaya manual. Menu tanpa resep ditandai "HPP manual".

---

## 7. Belanja bahan dan kas

### 7.1 Status pengajuan belanja

```
draft -> submitted -> approved -> received
            |            |
            |            +-> cancelled (sebelum diterima, alasan wajib; kas dikembalikan lewat entri pembalik)
            +-> rejected (alasan wajib)
            +-> revision (dikembalikan ke SPV, lalu submitted lagi)
```

| Langkah | Pelaku | Efek |
|---|---|---|
| Buat dan ajukan | SPV (atau lebih tinggi) | Pilih bahan, jumlah kemasan, estimasi harga, akun kas sumber (default Kas Besar), supplier opsional. |
| Setujui | Owner | Isi `approved_amount` (default = estimasi). Dalam **satu transaksi DB**: status `approved`, buat `cash_transactions` keluar `posted` kategori Belanja bahan, hitung `balance_after`. Bila saldo tidak cukup, butuh konfirmasi (BR-34). |
| Tolak / minta revisi | Owner | Alasan wajib. Kas tidak berubah. |
| Terima barang | SPV | Isi qty dan harga aktual per baris, **wajib lampirkan foto nota** (BR-35). Dalam satu transaksi: movement `purchase` per bahan, `avg_cost_k` dihitung ulang, selisih `actual_total` dan `approved_amount` dicatat di kas. |

**Selisih saat terima.**
- Aktual lebih kecil dari yang disetujui: entri kas **masuk** kategori Selisih belanja sebesar sisa.
- Aktual lebih besar, sampai `purchase_overrun_tolerance_pct`: entri kas keluar otomatis untuk selisihnya.
- Aktual lebih besar dari toleransi: pengajuan masuk status "menunggu persetujuan selisih" (entri kas `pending`), barang tetap diterima dan stok bertambah. Owner menyetujui atau menolak entri tersebut. Seluruhnya tercatat.

Pengajuan oleh owner atau super admin langsung `approved` (BR-31).

### 7.2 Buku kas

- Halaman kas menampilkan saldo tiap akun, daftar transaksi (filter tanggal, kategori, akun), dan lampiran.
- **Kas Besar:** dikelola SPV (dalam batas) dan owner. **Laci Kasir:** terhubung ke shift. Pengeluaran dan penerimaan laci selalu memiliki `shift_id` dan memengaruhi rekap tutup shift (BR-33).
- **Transfer** Laci ke Kas Besar (setoran) atau sebaliknya dibuat sebagai dua entri berpasangan dengan `transfer_group` yang sama, dalam satu transaksi.
- **Entri manual** oleh SPV: nominal sampai `spv_cash_limit` langsung `posted`. Di atas batas menjadi `pending` dan muncul di kotak persetujuan owner. Owner mencatat langsung `posted`.
- Kategori kas dibuat dan diatur owner (kas "menyesuaikan"). Kategori sistem tidak bisa dihapus.
- Koreksi: tombol "Balik entri" membuat entri berlawanan dengan alasan. Tidak ada edit atau hapus (BR-25, BR-32).
- Kotak persetujuan owner: gabungan pengajuan belanja, selisih belanja, dan entri kas `pending`, dengan lencana jumlah di sidebar dan dashboard.

---

## 8. Super admin, storage, dan laporan

**Halaman storage (`system.storage`)**
- Pemakaian total, dibagi database dan file, terhadap kuota (`StorageGuard::usage()` yang ada dipakai ulang).
- **Rincian per tabel:** jumlah baris dan ukuran, diurut terbesar. Implementasi SQLite memakai `dbstat` bila tersedia, MySQL memakai `information_schema`.
- Grafik pertumbuhan dari `storage_snapshots` (job harian).
- Riwayat auto-clean: kapan berjalan dan jumlah baris yang dipangkas. Tambahkan pencatatan hasil `StorageGuard::run()` ke `activity_logs`.
- Daftar akun owner dengan CRUD (aktif/nonaktif, reset password).

**Perkiraan pertumbuhan `ingredient_movements`:** 300 cup per hari dengan sekitar 5 bahan per cup menghasilkan sekitar 1.500 baris per hari atau 550 ribu baris per tahun (kurang lebih 50 sampai 60 MB per tahun). Aman untuk awal. Jika membesar, tambahkan rollup opsional `ingredient_usage_daily` (ingredient_id, date, qty_sale, qty_waste) dan pangkas baris `sale` lebih dari 90 hari **setelah** di-roll-up. Ini satu-satunya pengecualian BR-36 dan baru dikerjakan bila perlu.

**Laporan (fase E)**
- Pemakaian bahan teoretis vs aktual: `stok awal + pembelian - penjualan - waste` dibanding hasil opname, selisih per bahan.
- Margin per menu dan per kategori (periode).
- Buku kas per akun dan per kategori.
- Peringatan di dashboard: bahan di bawah `min_stock`, pengajuan menunggu, menu margin rendah.
- Ekspor lewat `ExcelExport` yang sudah ada.

---

## 9. Fase pengerjaan

### Fase A. Pembersihan dan peran

**Titik sentuh:** `User`, `EnsureRole`, `AuthController`, `CashierController`, `DashboardController`, `OrderController`, `PosController`, `ShiftController`, `StorageController`, `resources/views/layouts/app.blade.php` (nav), `routes/web.php`, `DatabaseSeeder`, `ReservationController` dan view reservasi, seluruh logika `portion`/`tanpa_nasi`.

- Buang modul reservasi (controller, model, view, route, nav, test).
- Hapus `portion`, `price_tanpa_nasi`, `hpp_tanpa_nasi` lewat migration baru (bukan menyunting migration lama). Hapus logika terkait di `pos.js`, `PosController`, `OrderService`, `OrderEditService`, `MenuController`, view menu. **Jangan** dulu membuat modifier di fase ini, cukup bersihkan.
- Ganti branding menjadi **Komiu Project** (nama aplikasi, `APP_NAME`, judul struk, `DESIGN.md`, `README.md`, `composer.json`/`package.json` name, teks "Nara" di `PrintFormatter`, `PosController`, `ExcelExport`, `AutoCleanCommand` dan seeder). Perintah artisan `nara:autoclean` boleh diganti nama menjadi `komiu:autoclean` beserta jadwalnya di `routes/console.php`. Logo diganti setelah client menyerahkan berkas.
- Bersihkan salinan: hapus `resto-source.zip` dan `.phpunit.result.cache`. Pertahankan `.commandcode/taste/` (preferensi UI tablet sentuh: tanpa gaya `:hover`). Rapikan `.commandcode/settings.json`: hapus izin `Shell(del:*)` dan izin `php -l` yang spesifik file resto.
- Buat `Role` enum, `config/permissions.php`, helper `hasPermission()`, middleware `permission:`. Ganti `role:owner` dan `isOwner()` bertahap. Sidebar dibangun dari permission, bukan dua array tetap.
- Manajemen akun: owner mengelola SPV dan kasir, super admin mengelola owner. Owner hanya bisa ganti password sendiri (BR-21). Artisan `nara:make-superadmin`.
- Pindahkan halaman storage ke super admin. Hapus widget storage dari sidebar owner.
- Ganti seeder: tanpa password lemah, tanpa user dummy.

**Selesai bila:** semua test lama yang masih relevan hijau, test baru: tiap peran hanya mengakses halamannya, owner tidak melihat super admin, owner tidak bisa mengubah username atau role sendiri, SPV tidak bisa membuka halaman owner.

### Fase B. Bahan, resep, modifier, pengurangan stok

**Titik sentuh:** `OrderService::appendItems`, `OrderEditService` (`consumeStock`, `returnStock`, void/refund), `MenuController`, `pos.js`, `PrintFormatter`, `PosController`, view menu dan POS.

- Migration dan model bagian 4.2 dan 4.3. Observer append-only untuk `ingredient_movements`.
- CRUD bahan (satuan, kemasan, `min_stock`, `modifier_tag`), CRUD resep per menu dan varian (overlay), CRUD grup dan opsi modifier beserta efeknya, pemasangan grup ke menu.
- `RecipeConsumptionService`: `resolve(menuItem, variant, options): array` (hasil konsumsi per unit) dan `consume`/`return`. Dipanggil dari tiga tempat yang sudah ada, di dalam transaksi yang sama. Kunci baris bahan dengan `lockForUpdate` **berurutan menurut id** untuk mencegah deadlock.
- Validasi BR-28 dan BR-29 di server.
- UI panel modifier, keranjang, dan tiket sesuai bagian 5.
- Stok opname dan waste (SPV ke atas), halaman stok bahan dengan peringatan minimum.

**Selesai bila:** test baru: menjual 2 cup Es Kopi Gula Aren Less Sugar mengurangi tepat bahan sesuai resep varian dan efek; void mengembalikan stok sesuai snapshot walau resep sudah berubah; edit qty parsial mengembalikan proporsional; harga modifier tidak bisa dipalsukan dari client; opsi dari grup lain ditolak; stok minus tidak menggagalkan penjualan; baris keranjang identik digabung.

### Fase C. HPP otomatis

**Titik sentuh:** `MenuController` (field `hpp`), `DailySummary::hppExpression` (tidak diubah), `DashboardController` (hanya tambah izin SPV), view menu dan dashboard.

- `HppCalculator` (rumus bagian 6), job `RecalculateMenuHpp`, `hpp_source`.
- Halaman HPP dan rincian per menu. Biaya manual (`recipe_costs`).
- Hak lihat HPP dan laba untuk SPV di dashboard.
- Log `old`/`new` untuk perubahan resep dan harga (BR-37).

**Selesai bila:** test baru: contoh moving average bagian 6 menghasilkan 19.200; `unit_hpp` snapshot tidak berubah setelah harga bahan naik; menu tanpa resep tetap memakai HPP manual; `HppTest` yang lama tetap hijau.

### Fase D. Kas dan belanja

**Titik sentuh:** `ShiftController` (rumus tutup shift), `StorageGuard` (allowlist BR-36), layout nav, dashboard (kotak persetujuan).

- Bagian 4.4, seeder `cash_accounts` dan kategori sistem.
- Buku kas, transfer, entri manual dengan batas SPV, balik entri.
- Pengajuan belanja, persetujuan, penerimaan, selisih (bagian 7). Penerimaan memicu moving average dan job HPP.
- Upload foto nota (kompres di browser sekitar 200 KB), route ber-auth.
- Integrasi shift (BR-33). Sesuaikan `ShiftController::close` dan view shift.
- Perbarui `StorageGuard` dan `AutoCleanTest` agar tabel baru tidak terpangkas.

**Selesai bila:** test baru: approve membuat kas keluar tepat sekali (idempotent terhadap klik ganda); SPV tidak bisa approve (403, bukan hanya UI); saldo minus butuh konfirmasi; terima barang menghitung ulang rata-rata dan menambah stok; selisih memunculkan entri yang benar; kas tidak bisa diedit atau dihapus; auto-clean tidak menghapus tabel baru; rekap shift ikut kas laci.

### Fase E. Laporan, storage, dan penutup

- Laporan bagian 8, dashboard peringatan, ekspor.
- Halaman storage super admin lengkap dengan rincian per tabel dan `storage_snapshots`.
- Hardening: rate limit upload, uji IDOR lampiran, pemeriksaan MIME, `SECURITY.md` diperbarui.
- Dokumentasi: perbarui `README.md`, tambah `DEPLOY.md` bila belum ada.

---

## 10. Tes minimum lintas fase

- Matriks peran: setiap permission diuji untuk tiap peran (data-driven dari `config/permissions.php`).
- IDOR: kasir A tidak bisa membaca pesanan kasir B. SPV tidak bisa membuka halaman owner.
- Idempotensi submit pesanan tetap berlaku setelah modifier ditambahkan.
- Semua uang dan stok integer. Tidak ada float pada migration baru.
- `php artisan test`, `pint --test` hijau sebelum fase dinyatakan selesai.

## 11. Risiko dan hal yang perlu disepakati dengan client

| Risiko | Penanganan |
|---|---|
| Stok bahan di sistem meleset dari fisik karena modifier atau tumpah tidak tercatat | Opname berkala dan laporan teoretis vs aktual. Edukasi SPV untuk mencatat waste. |
| Kasir lambat karena panel modifier | Item tanpa opsi langsung masuk, opsi bawaan terpilih, uji di tablet asli saat pilot. |
| Rata-rata harga bahan salah karena input nota keliru | Foto nota wajib, log perubahan, owner bisa melihat riwayat pembelian per bahan. |
| Tabel movement membesar | Pantau lewat halaman storage super admin. Rollup tersedia bila perlu. |
| SPV melihat laba lalu data bocor | Keputusan client. Bisa dipersempit dengan satu baris di `config/permissions.php`. |
| Cakupan melebar (bahan setengah jadi, multi-outlet, pajak, diskon) | Di luar lingkup dokumen ini. Tambahkan lewat penawaran terpisah. |

**Pertanyaan terbuka untuk client**
1. Batas nominal pengeluaran kas SPV tanpa persetujuan (`spv_cash_limit`)? Usul awal 0, artinya semua butuh persetujuan.
2. Toleransi selisih belanja (usul 10%) dan target margin (usul 50%) disetujui?
3. Daftar awal modifier: Gula (No, Less, Normal, Extra), Es (No, Less, Normal), Extra shot, Jenis susu. Ada yang lain?
4. Apakah barang jadi (roti, air mineral) dijual? Jika ya, pakai stok per menu (BR-28).
5. Printer: bar dan kasir saja atau ada dapur? Menentukan pemetaan kategori ke printer.
