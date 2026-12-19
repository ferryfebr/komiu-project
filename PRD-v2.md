# PRD-v2.md

**Produk:** Komiu Project, POS Coffee Shop
**Status:** Draf 2.0, melanjutkan `PRD-coffee.md`. Bila dokumen ini bertentangan dengan `PRD-coffee.md`, `PRD.md`, atau `TASKS.md`, **dokumen ini yang berlaku** untuk pengembangan v2.
**Bahasa UI:** Indonesia. Tanpa emoji. Uang dan stok integer Rupiah/satuan dasar (tanpa float).

## 1. Keputusan terkunci v2

| Topik | Keputusan |
|---|---|
| Tema UI | Hitam pekat dengan aksen biru logo (`#2f5bff` / `#1b3fd6`), kontras tinggi, tombol besar untuk tablet, tanpa mengandalkan hover. |
| Login staff | Grid profil ala Netflix untuk peran `spv`, `kasir`, `kitchen`, `bar`. Pilih profil, lalu PIN 6 digit. PIN di-hash, otomatis submit setelah 6 digit, salah 5 kali dikunci sementara per profil+IP. |
| Login owner | Owner tidak tampil di grid publik. Tombol "Akses Owner" -> username + password + PIN 6 digit. Boleh lebih dari satu owner. |
| Login super admin | Area terpisah "Akses Sistem" -> username + password. Tidak memakai PIN profil dan tidak dapat diakses dari akun bisnis. |
| PIN owner untuk approval | PIN 6 digit owner yang sama dipakai pada modal persetujuan di layar staf (approve void setelah bayar, refund, ambil kas, belanja, dll). Diverifikasi server, dibatasi rate-limit, dicatat di log. |
| Validasi PIN | Wajib 6 digit angka, bukan angka sama semua, bukan berurutan/mudah ditebak. Admin dapat reset PIN staff; owner dapat mengganti password/PIN sendiri dengan password lama. |
| Kas | Satu akun **Kas Harian** yang simpel: saldo + riwayat append-only. Tidak memakai dua akun terpisah. |
| Belanja bahan | Tidak menyentuh kas. Owner memberi uang pribadi. Belanja hanya dicatat sebagai aktivitas; owner approve sebelum pembelian dilakukan. |
| Refund | Selalu berupa uang tunai keluar dan mengurangi saldo kas hari itu, walaupun pembayaran awal QRIS/transfer/debit. |
| Ambil uang kas | Pengajuan nominal + keterangan -> pending -> approve owner (PIN) -> mengurangi kas. |
| Metode bayar | `cash`, `qris`, `transfer`, `debit` (menggantikan `card`). Omset dipecah per metode pembayaran. |
| Diskon | Hanya owner dan SPV. Persen atau nominal + keterangan, tersimpan di order dan tampil di struk. |
| History/audit | History lengkap dan log aktivitas hanya owner. Role lain hanya melihat riwayat operasional yang relevan dengan tugasnya. Super admin tidak melihat data bisnis apa pun. |
| Printer | Semua printer Bluetooth 58mm (kasir, kitchen, bar). Satu tablet untuk 3 printer: kasir lewat RawBT, kitchen dan bar lewat PrintBridge dengan nama printer masing-masing. |
| Pesanan campuran | Satu keranjang/order dapat berisi item dine-in dan take away. Tipe default di header, tiap baris bisa dioverride. Satu pembayaran dan satu nota. |
| Open bill | Dipertahankan seperti perilaku saat ini. |
| Kategori | Kategori punya station: `bar` (bakery, additional, minuman, dessert) dan `kitchen` (makanan berat, cemilan). |
| Bahan | Bahan milik station `kitchen` atau `bar`, kecuali **Susu UHT** bertanda *shared* untuk kedua station. |
| Satuan | Bahan memakai `g` atau `ml`. Es batu memakai konversi `1 pack = 5.000 g` (kurang lebih 5 kg). Biaya non-bahan (cup/tutup) tetap biaya manual resep. |
| Pemakaian bahan | Kitchen/bar mencatat pemakaian selain penjualan: Test, Rusak/Tidak Layak, Lainnya + keterangan. Ada kolom **Used** per periode. Koreksi memakai entri pembalik (ledger append-only). |
| Resep | Input/ubah resep hanya owner dan SPV. |
| Kitchen note | Kitchen tidak memakai opsi "tanpa nasi" dsb.; cukup kolom keterangan, harga tetap. |
| Gambar menu | CRUD menu dapat upload gambar. Kompresi otomatis server-side (resize maks. 800px, WebP/JPEG kualitas ~70, hapus EXIF, thumbnail) untuk menghemat kuota hosting 2GB. |

## 2. Peran

| Peran | Cakupan |
|---|---|
| `super_admin` | Hanya area sistem: kuota/storage, backup, auto-clean, CRUD akun owner. Tidak bisa membuka dashboard, POS, menu, bahan, laporan, kas, log bisnis, media, atau printer. |
| `owner` | Semua fitur bisnis, persetujuan (approval), diskon, laporan, history/audit, pengaturan, printer, kelola akun staff & reset PIN. Tidak bisa membuka area sistem. |
| `spv` | Tampilan dan operasional seperti owner (dashboard, POS, menu, resep, stok, HPP, laporan, diskon, kas record), tetapi tidak bisa approve, tidak kelola akun, pengaturan, printer, atau audit log. |
| `kasir` | POS, shift sendiri, pesanan sendiri, open bill, pembayaran, cetak ulang, pengajuan ambil kas. Tidak bisa membuka dashboard/laporan/diskusi manajemen. |
| `kitchen` | Login profil + PIN. Mengelola bahan, stok, pemakaian, dan pengajuan belanja station kitchen. |
| `bar` | Login profil + PIN. Mengelola bahan, stok, pemakaian, dan pengajuan belanja station bar. |

Akun owner dibuat/diubah oleh super admin. Super admin tidak pernah muncul di daftar akun peran lain. Semua permission dicek di middleware, Policy, dan query (BR-20).

## 3. Perbedaan aturan bisnis terhadap PRD-coffee

- BR-20 s.d. BR-38 tetap berlaku sepanjang tidak bertentangan dengan bagian ini.
- Kas tidak berkurang saat approve belanja (menggantikan keputusan lama). Belanja hanya dicatat; uang berasal dari owner pribadi.
- Satu akun kas harian (bukan Kas Besar + Laci Kasir).
- Refund selalu kas keluar tunai.
- Peran bertambah `kitchen` dan `bar`; owner boleh lebih dari satu.
- Semua transaksi dan persetujuan sensitif dicatat di `activity_logs`; hanya owner yang dapat melihat history lengkap.
- Upload gambar menu wajib dikompres di server dan dibatasi ukurannya; file lama dihapus saat diganti/dihapus.

## 4. Alur UX utama

1. **Login**: `/login` grid profil staff -> PIN 6 digit. Owner lewat `/owner/login` (username + password + PIN). Super admin lewat `/system/login`.
2. **Approval**: modal "PIN Owner" di layar staf, bukan logout/login. Hasil verifikasi mengembalikan identitas owner yang menyetujui.
3. **POS**: satu keranjang; header default Dine In/Take Away; badge per baris untuk item yang berbeda; meja wajib bila ada item dine-in; nomor antrian untuk take away; diskon hanya terlihat bagi owner/SPV.
4. **Kas**: halaman saldo + riwayat; tombol "Ambil Kas" membuat pengajuan pending; owner approve lewat PIN; refund otomatis tampil sebagai kas keluar.
5. **Inventory kitchen/bar**: tab Stok, Pemakaian, Belanja. Tombol Pemakaian memilih bahan station + alasan; kolom Used menampilkan total terpakai periode.
6. **Cetak**: struk/tiket kasir 58mm via RawBT; tiket kitchen dan bar 58mm via PrintBridge dengan target printer masing-masing.

## 5. Rencana fase

Lihat `TASKS-v2.md`.
