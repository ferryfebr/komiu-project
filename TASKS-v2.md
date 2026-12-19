# TASKS-v2.md

Rencana eksekusi lanjutan Komiu Project. Sumber kebenaran: `PRD-v2.md`, lalu `PRD-coffee.md` untuk hal yang tidak diubah. UI: `DESIGN.md` dengan pembaruan tema hitam-biru di `PRD-v2.md`.

**Aturan kerja**

- Satu fase per sesi, berurutan. Jangan lompat fase sebelum kriteria selesai terpenuhi.
- Setiap aturan bisnis yang disentuh wajib punya test. `php artisan test` dan `vendor/bin/pint --test` hijau sebelum fase selesai.
- Uang dan stok integer. Tanpa float. Tanpa emoji di UI.
- Jangan commit sebelum diminta.

**Legenda:** `[ ]` belum, `[~]` jalan, `[x]` selesai.

---

## Fase 1. Fondasi akses, peran, dan tema (v2)

- [x] Tema hitam + aksen biru logo pada token CSS, komponen, sidebar, dan halaman auth.
- [x] Role `kitchen` dan `bar` di enum, label, dan permission map.
- [x] Super admin diisolasi dari seluruh permission bisnis; hanya `system.storage`, `system.logs`, `users.manage_owner`, dan ganti kredensial sendiri.
- [x] Grid profil staff (`spv`, `kasir`, `kitchen`, `bar`) + login PIN 6 digit; rate limit; PIN di-hash; validasi PIN tidak mudah ditebak.
- [x] Login owner tersembunyi: username + password + PIN 6 digit.
- [x] Login super admin terpisah di `/system/login`.
- [x] Redirect home per peran: super admin -> storage, owner/SPV -> dashboard, kasir -> POS, kitchen/bar -> inventory.
- [x] Manajemen akun: owner mengelola SPV/kasir/kitchen/bar; super admin mengelola owner; PIN wajib saat membuat akun dan bisa di-reset.
- [x] Ganti password dan ganti PIN sendiri dengan verifikasi password lama.
- [x] Service verifikasi PIN owner (`OwnerApprovalService`) + endpoint `/owner-approval/verify` + rate limit + audit log.
- [x] Test: profil PIN, owner 2 lapis, isolasi super admin, matriks 6 peran, CRUD akun dengan PIN, approval owner.
- [x] Placeholder halaman `/inventory` untuk kitchen/bar (fitur inventory di Fase 3).
- [ ] Modal UI "PIN Owner" reusable (dipasang saat aksi approval pertama di Fase 4).
- [ ] Ganti `card` -> `debit` pada UI/validasi POS dan laporan (Fase 2).

**Selesai bila:** semua test hijau, build Vite sukses, 6 peran bisa login sesuai jalurnya, dan tidak ada permission bisnis yang bocor ke super admin. Status: terpenuhi, lanjut Fase 2.

---

## Fase 2. Menu, POS, pembayaran, diskon, pesanan campuran

- [x] Kategori memiliki `station` (`bar`/`kitchen`) + seed kategori: bar (bakery, additional, minuman, dessert), kitchen (makanan berat, cemilan). Migrasi data lama aman (menu lama dipindahkan ke enam kategori baru tanpa menghapus item).
- [x] CRUD menu: upload gambar, kompresi otomatis server (GD, maks. 800px, WebP/JPEG q~70, metadata hilang), hapus file lama; tampil di grid POS dan manajemen menu via route ber-auth.
- [x] Metode bayar `cash`, `qris`, `transfer`, `debit`; migrasi nilai `card` lama ke `debit`; kartu dihapus dari validasi; omset dashboard dipecah per metode.
- [x] Diskon persen/nominal + keterangan; hanya owner/SPV; snapshot di order (`discount_type/value/amount/reason/by`); tampil di struk & pratinjau; total dan laporan memakai nilai setelah diskon; edit open bill menghitung ulang diskon.
- [x] Satu keranjang campuran dine-in/take away: tipe default header, override per item lewat badge, meja wajib bila ada item dine-in, antrian untuk take away; tiket dan struk menampilkan tipe per item/ringkasan `CAMPURAN`.
- [x] Refund selalu dicatat sebagai kas keluar tunai (`order_refunds.method = cash`) walaupun pembayaran awal QRIS/transfer/debit; pengurangan saldo kas harian diintegrasikan penuh di Fase 4.
- [x] Open bill dipertahankan; perilaku lama tetap lulus test.
- [x] Kitchen tidak memakai opsi "tanpa nasi"; hanya catatan.
- [x] Test: gambar terkompresi & terhapus, station kategori, metode debit, diskon hanya owner/SPV, order campuran, refund tunai, open bill, struk/tiket, pemasukan per metode di dashboard.

**Selesai bila:** kasir bisa membuat satu order campuran, menerapkan diskon (owner/SPV), membayar 4 metode, dan struk menampilkan semua informasi benar. Status: terpenuhi (208 test hijau, build Vite sukses), lanjut Fase 3.

---

## Fase 3. Inventory kitchen/bar, pemakaian, resep, belanja

- [x] Migration: station pada `ingredients` (`kitchen`/`bar`/`shared`), Susu UHT otomatis shared, alasan pemakaian, reversal, tabel pengajuan belanja.
- [x] Satuan bahan dibatasi `g`/`ml`; helper tampilan kemasan; es batu 1 pack = 5.000 g.
- [x] Kitchen/bar mengelola bahan station masing-masing; Susu UHT shared terlihat di keduanya; data tidak bocor antar station.
- [x] Form Pemakaian (Test/Rusak/Tidak Layak/Lainnya + catatan) mengurangi stok lewat ledger append-only; kolom **Used** hari ini; koreksi entri pembalik (anti dobel).
- [x] Resep hanya owner/SPV; HPP ikut resep/efek modifier yang ada.
- [x] Pengajuan belanja oleh kitchen/bar/SPV: item, qty, estimasi harga, catatan; owner approve/reject; status terkunci setelah approve; penerimaan barang qty/harga aktual menambah stok & moving average; **tidak membuat transaksi kas**.
- [x] Struktur data siap untuk pencatatan bahan masuk/keluar station terpisah.
- [x] Test: scoping station, shared UHT, pemakaian mengurangi stok + Used, koreksi, approval belanja tanpa mutasi kas, moving average.

**Selesai bila:** kitchen dan bar punya halaman inventory masing-masing yang hanya menampilkan bahannya, bisa mencatat pemakaian, dan pengajuan belanja berjalan dengan approval owner tanpa menyentuh kas. Status: terpenuhi.

---

## Fase 4. Kas harian, approval, laporan, history

- [x] Migration/model: `cash_accounts` (satu Kas Harian bersaldo), `cash_transactions` append-only (saldo berjalan), `cash_withdrawals` (pengajuan ambil kas + status + approver).
- [x] Penjualan tunai menambah kas; refund tunai mengurangi kas hari itu; kas manual owner/SPV dengan alasan.
- [x] Halaman Kas Harian: saldo besar, ringkasan masuk/keluar hari ini, riwayat, filter tanggal; form "Ambil Kas" untuk staff; daftar pending; owner setujui/tolak (validasi saldo cukup).
- [x] Observer append-only + `lockForUpdate` untuk saldo; semua aksi tercatat di activity log.
- [x] Dashboard/laporan omset per metode pembayaran (cash/qris/transfer/debit), diskon, refund, kas.
- [x] History per peran: owner semua + log aktivitas lengkap; SPV laporan operasional; kasir order/shift sendiri + pengajuan kas sendiri; kitchen/bar pemakaian & belanja station; super admin tidak dapat data bisnis.
- [x] Service + endpoint verifikasi PIN owner tersedia untuk persetujuan; approval kas/belanja dibatasi role owner di server.
- [x] Test: saldo kas akurat, refund non-tunai tetap mengurangi kas, approval menolak SPV/kasir, balik entri (koreksi pemakaian), hak lihat per peran.

**Selesai bila:** buku kas harian akurat, ambil kas hanya bisa lewat approval owner, dan setiap peran hanya melihat history yang menjadi haknya. Status: terpenuhi.

---

## Fase 5. Printing 58mm, kuota/backup, hardening

- [x] Semua printer 58mm: format kasir, kitchen, bar = 58; `chars_per_line` 32; migration data printer & seeder diperbarui.
- [x] Topologi 2 printer Bluetooth 58mm: printer kasir via RawBT (struk kasir + tiket bar), printer kitchen via PrintBridge (tiket kitchen); routing tiket berdasarkan station kategori; cetak otomatis tanpa preview web; fallback ke printer kasir jika printer kitchen belum diatur.
- [x] Halaman printer menampilkan mapping kasir/kitchen/bar dan uji cetak masing-masing.
- [x] Panel super admin: ringkasan kuota SSD 2GB, pemakaian storage, export/backup, CRUD owner, log sistem.
- [x] Upload gambar menu dibatasi 2 MB + validasi MIME; kompresi otomatis; file lama dihapus saat ganti/hapus menu.
- [ ] Perbarui `SECURITY.md`, `README.md`, `DEPLOY.md`; uji di tablet Android asli dengan 3 printer Bluetooth (fisik, di luar otomatis).
- [x] Test suite penuh + `vendor/bin/pint --test`; build Vite sukses.

**Selesai bila:** seluruh test hijau, struk kasir dan tiket kitchen/bar tercetak 58mm di tablet nyata, panel super admin menampilkan kuota, dan dokumentasi diperbarui. Status: otomatis selesai; tinggal uji perangkat fisik.
