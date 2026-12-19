# Komiu Project

POS coffee shop berbasis Laravel 12: kasir, open bill, dapur/bar, inventory station, kas harian, diskon, laporan, dan printing Bluetooth 58mm.

## Fitur utama

- **Login profil + PIN 6 digit** untuk SPV, kasir, kitchen, bar. Owner login lewat `/owner/login` (username + password + PIN). Super admin lewat `/system/login`.
- **Peran:** `super_admin` (hanya storage/kuota/backup/akun owner), `owner`, `spv`, `kasir`, `kitchen`, `bar`.
- **POS:** satu keranjang bisa campuran Dine In / Take Away per item, open bill, diskon persen/nominal khusus owner/SPV, 4 metode bayar (Tunai, QRIS, Transfer, Debit).
- **Menu:** gambar menu otomatis dikompres (maks. 800px, WebP q70), kategori terbagi station Bar (Minuman, Bakery, Additional, Dessert) dan Kitchen (Makanan Berat, Cemilan).
- **Inventory kitchen/bar:** bahan per station + Susu UHT shared, satuan g/ml, es batu 1 pack = 5.000 g, pemakaian (Test/Rusak/Lainnya) + koreksi, kolom terpakai hari ini, pengajuan belanja dengan approval owner tanpa mengurangi kas.
- **Kas Harian:** penjualan tunai masuk, refund selalu kas keluar tunai, ambil kas perlu approval owner, catatan kas append-only.
- **Printing:** dua printer Bluetooth 58mm. Printer **kasir** (RawBT) mencetak tiket **bar** dan **struk kasir**; printer **kitchen** (PrintBridge) mencetak tiket **kitchen** saja. Cetak berjalan otomatis tanpa preview di web setelah transaksi.
- **Tema:** hitam pekat dengan aksen biru logo.

## Menjalankan

```powershell
composer install
npm install
npm run build
php artisan migrate
php artisan serve --port=8001
```

Buka `http://127.0.0.1:8001`.

Super admin dibuat dengan:

```powershell
php artisan komiu:make-superadmin
```

## Konfigurasi printing

Lihat `.env.example` bagian `PRINTBRIDGE_*`. Default v2:

- `PRINTBRIDGE_CASHIER_FORMAT=58` (RawBT, transport `intent`, printer `Kasir` — struk kasir + tiket bar)
- `PRINTBRIDGE_KITCHEN_FORMAT=58` (PrintBridge, printer `Dapur` — tiket kitchen)

## Test

```powershell
php artisan test
vendor/bin/pint --test
```

Dokumen kebutuhan dan rencana fase ada di `PRD-v2.md` dan `TASKS-v2.md`.
