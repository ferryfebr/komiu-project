# PRD.md

**Produk:** POS Resto dengan Cetak Otomatis Kasir & Dapur
**Versi:** 1.0 (revisi dari draf 0.1, 16 Nov 2026)
**Status:** Siap dikunci untuk Tahap 0 (Survei). Angka target ditandai *(usulan)* dan wajib disepakati dengan client sebelum pilot.

Dokumen ini sumber kebenaran requirement bisnis dan skema database. Dokumen turunan: `ARCHITECTURE.md` (struktur kode), `SECURITY.md` (keamanan), `DESIGN.md` (UI), `DEPLOY.md` (hosting), `TASKS.md` (urutan kerja), `FEATURES.md` (ringkasan fitur).

---

## 1. Ringkasan & Tujuan

POS untuk resto baru dengan dua tugas utama: menghapus jalur lisan kasir ke dapur, dan memberi owner pantauan penjualan, stok, dan aktivitas kasir. Begitu kasir menyimpan pesanan, struk dan tiket dapur tercetak otomatis di printer yang tepat.

**Masalah saat ini.** Kasir berjalan ke dapur atau memakai HT untuk meneruskan pesanan. Rawan salah dengar, pesanan terlewat, dan lambat saat ramai.

**Tujuan produk**

1. Satu aksi kasir menghasilkan struk pelanggan dan tiket dapur tanpa langkah tambahan.
2. Tiap item diarahkan ke stasiun yang benar (makanan, minuman, dessert) lewat pemetaan kategori ke printer.
3. Pesanan tidak hilang saat printer mati atau jaringan bermasalah: setiap cetakan punya status, percobaan ulang, dan tombol cetak ulang.
4. Owner melihat pendapatan hari ini, rincian per kategori, grafik omset, stok, dan siapa menginput tiap transaksi, tanpa berdiri di kasir.
5. Owner dan kasir masuk dengan akun masing-masing; owner bisa memakai layar kasir.

**Ukuran keberhasilan** *(usulan, disepakati sebelum pilot)*

| Metrik | Target usulan |
|---|---|
| Waktu pesanan disimpan sampai tiket dapur tercetak (kondisi normal) | p95 ≤ 5 detik |
| Cetakan berhasil pada percobaan pertama | ≥ 98% |
| Pesanan terlewat atau salah karena sistem | 0 selama pilot |
| Job gagal terlihat di layar kasir | ≤ 10 detik sejak gagal |
| Pemulihan setelah printer kembali online (tanpa tindakan manual) | ≤ 1 menit |

---

## 2. Pengguna & Peran

Hanya **dua peran** punya akun. Staf dapur hanya berinteraksi lewat printer.

| Peran | Tugas utama | Akses |
|---|---|---|
| **Owner** | Kelola akun kasir, menu, harga, stok, printer; lihat dashboard, grafik, log aktivitas; menyetujui pembatalan setelah bayar; boleh bertransaksi sebagai kasir | Semua fitur |
| **Kasir** | Input pesanan, terima pembayaran, cetak ulang, buka/tutup shift sendiri | Fitur kasir saja; hanya melihat transaksinya sendiri |
| Staf dapur / bar | Membaca tiket di printer stasiun | Tanpa akun di fase 1 |

> **Koreksi dari draf 0.1:** tabel `users` di draf menyebut peran `kasir, manajer, admin`, sedangkan bagian peran hanya owner dan kasir. Keputusan: **dua peran (`owner`, `kasir`)**. Fungsi "persetujuan manajer" dijalankan **owner** (login owner atau PIN owner di perangkat kasir). Akses developer untuk maintenance dilakukan lewat server, bukan akun aplikasi.

### Matriks hak akses

| Fitur | Owner | Kasir |
|---|---|---|
| Buat/ubah pesanan, terima bayar | Ya | Ya |
| Cetak ulang struk/tiket | Ya | Ya |
| Batal item/pesanan sebelum bayar | Ya | Ya (dengan alasan) |
| Batal pesanan setelah bayar | Ya | Perlu persetujuan owner |
| Kelola menu, kategori, harga | Ya | Tidak |
| Tandai item tersedia/habis | Ya | Ya |
| Penyesuaian stok | Ya | Tidak |
| Kelola printer & pemetaan | Ya | Tidak |
| Kelola akun kasir | Ya | Tidak |
| Dashboard & grafik | Ya | Tidak |
| Laporan penjualan harian | Semua kasir | Milik sendiri |
| Log aktivitas & riwayat login | Ya | Tidak |
| Buka/tutup shift | Shift sendiri | Shift sendiri |
| Lihat shift kasir lain | Ya | Tidak |

---

## 3. Ruang Lingkup

### Masuk fase 1 (MVP)

- Login owner dan kasir; owner mengelola akun kasir.
- Manajemen menu: kategori, item, varian/ukuran, harga, status tersedia, catatan item.
- Input pesanan (dine-in, takeaway), pembayaran tunai atau non-tunai (dicatat manual), bayar gabungan.
- Owner memakai semua fitur kasir.
- Cetak struk dan tiket dapur otomatis ke printer jaringan, pemetaan kategori ke printer, cetak ulang, status cetak.
- Pembatalan item/pesanan dengan alasan; tiket pembatalan ke dapur.
- Shift kasir dan laporan penjualan harian.
- Dashboard pendapatan harian per kategori, grafik omset.
- Stok tingkat dasar (lihat bagian 8).
- Log aktivitas dan riwayat login.

### Fase 2 (setelah pilot lolos)

Diskon dan pajak/service charge, status dapur (siap/diantar), stok otomatis lewat resep, modifier berharga (extra topping), pindah/gabung meja, split bill per item, integrasi payment gateway/EDC.

### Di luar lingkup

Multi-outlet dan sinkronisasi cabang, layar dapur (KDS), pemesanan mandiri pelanggan, aplikasi pengantaran, data pelanggan/loyalty.

### Asumsi

- Resto baru, tidak ada migrasi data; menu dan harga awal dimasukkan sebelum buka.
- Satu outlet: 1 printer kasir + 2 sampai 3 printer dapur bertipe LAN, kertas 80 mm.
- Layar kasir berbasis browser (tablet atau PC), semua perangkat satu jaringan lokal dengan IP tetap.
- Zona waktu outlet dikonfigurasi di `.env` dan `settings`; semua waktu disimpan UTC, ditampilkan lokal.

---

## 4. Alur Pesanan End-to-End

1. Pelanggan datang dan memesan.
2. Kasir memasukkan item, jumlah, catatan ("tanpa pedas"), jenis pesanan, dan nomor meja/antrian.
3. Kasir menyimpan pesanan. Sistem menyimpan order **dan** membuat job cetak dalam satu DB transaction.
4. Worker/agent mengirim job: struk ke printer kasir, tiket ke printer stasiun masing-masing.
5. Kasir menyerahkan struk; staf dapur menyiapkan pesanan dari tiket.
6. Jika printer mati atau kertas habis: job berstatus `failed` setelah retry otomatis, kasir melihat peringatan permanen di layar dan menekan cetak ulang.

**Dine-in bayar belakangan.** Order berstatus `open`, tiket dapur tercetak saat disimpan, pembayaran dicatat kemudian.

**Menambah item pada order yang sudah dikirim ke dapur (tambahan dari draf 0.1).** Setiap penambahan membentuk *batch* baru. Dapur hanya menerima tiket berjudul **TAMBAHAN** berisi item baru, bukan seluruh pesanan, supaya tidak dimasak dua kali.

**Membatalkan item yang sudah dikirim ke dapur.** Sistem mencetak tiket **BATAL** ke printer stasiun terkait supaya dapur berhenti memasak.

---

## 5. Aturan Bisnis Kritis

Aturan ini mengikat. Perubahan yang menyentuhnya wajib dikonfirmasi dan disertai test.

| ID | Aturan |
|---|---|
| BR-01 | Total dihitung **di server** dari harga database. Harga dari client tidak pernah dipercaya. Nama dan harga dibekukan ke `order_items` saat order. |
| BR-02 | Order dan `print_jobs` dibuat dalam **satu DB transaction** (outbox). Pengiriman ke printer terjadi setelah commit dan **tidak boleh menggagalkan penjualan**. |
| BR-03 | Satu job per printer tujuan per batch; struk berharga selalu job tambahan ke printer kasir. |
| BR-04 | Tiket dapur **tidak memuat harga**. Isi: meja/antrian, jenis pesanan, jam, nama item + qty (huruf besar), catatan. |
| BR-05 | Kategori tanpa printer dicetak ke **printer cadangan** dan kasir mendapat peringatan di layar. |
| BR-06 | Item tambahan pada order `open` membentuk batch baru dan tiket TAMBAHAN. |
| BR-07 | Pembatalan item yang sudah tercetak ke dapur mencetak tiket BATAL. |
| BR-08 | Order `paid` dan `void`, pembayaran, dan log **tidak pernah di-UPDATE/DELETE**. Koreksi = void/refund dengan alasan (entry baru). |
| BR-09 | Pembatalan setelah bayar wajib persetujuan owner dan tercatat (siapa mengajukan, siapa menyetujui, alasan). |
| BR-10 | Cetak ulang bertanda **SALINAN**, dicatat di log, dan tidak membuat order baru. |
| BR-11 | Kasir hanya bisa membaca order miliknya (dicek di Policy dan query, bukan hanya UI). |
| BR-12 | Satu shift aktif per kasir. Order hanya bisa dibuat dalam shift aktif. Tutup shift ditolak bila masih ada order `open`, kecuali disetujui owner. |
| BR-13 | Bayar gabungan: jumlah pembayaran ≥ total; kembalian hanya dihitung dari porsi tunai. |
| BR-14 | Submit order **idempoten** (`idempotency_key`): tap ganda atau retry jaringan tidak membuat order ganda. |
| BR-15 | Nomor order unik dan urut per hari, dibuat atomik di server. |
| BR-16 | Semua uang disimpan **integer Rupiah**. Tidak ada float. |
| BR-17 | Owner yang bertransaksi tercatat atas akunnya sendiri dan butuh shift sendiri. |
| BR-18 | Print agent memakai token per agent (disimpan hash), dapat dicabut tanpa mengganggu agent lain. |
| BR-19 | Catatan item dibersihkan dari karakter kontrol sebelum masuk payload ESC/POS (cegah injeksi perintah printer). |

---

## 6. Kebutuhan Fungsional

| Modul | Kebutuhan | Fase |
|---|---|---|
| Menu | Kategori, item, varian/ukuran (harga absolut per varian), harga, status tersedia, catatan item bebas | 1 |
| Order | Buat/ubah pesanan, tambah/hapus item, meja atau antrian, dine-in/takeaway, daftar order open | 1 |
| Pembayaran | Tunai (hitung kembalian), non-tunai dicatat manual (QRIS, kartu, transfer), bayar gabungan | 1 |
| Cetak | Struk, tiket dapur, tiket tambahan, tiket batal, cetak ulang, status per job, test print | 1 |
| Pembatalan | Item atau pesanan sebelum bayar; sesudah bayar dengan persetujuan owner; alasan wajib | 1 |
| Shift | Buka/tutup, modal awal, rekap kas, selisih kas | 1 |
| Stok | Lihat bagian 8 | 1 |
| Laporan | Harian per kategori, item, metode bayar, kasir | 1 |
| Log | Aktivitas (pembatalan, perubahan harga/menu, cetak ulang, login/logout/login gagal) | 1 |
| Diskon & pajak | Per item/transaksi; pajak dan service charge dapat diatur | 2 |
| Status dapur | Dapur menandai siap, kasir melihat | 2 |

### Kriteria penerimaan modul inti

- **Order:** order dengan 3 item dari 2 kategori berbeda menghasilkan tepat 1 struk + 2 tiket, tanpa harga di tiket.
- **Idempotensi:** dua submit dengan key sama menghasilkan 1 order.
- **Cetak:** printer dapur dimatikan, order tetap tersimpan, job `failed` tampil di kasir dalam 10 detik; setelah printer menyala, cetak ulang berhasil.
- **Tambahan:** menambah 1 item ke order open mencetak 1 tiket TAMBAHAN berisi item itu saja.
- **Pembatalan:** batal setelah bayar oleh kasir tanpa owner ditolak.
- **Shift:** rekap kas saat tutup = modal + tunai masuk − kembalian − refund tunai.

---

## 7. Integrasi Printer

**Perangkat.** Printer thermal LAN, IP statis (atau DHCP reservation), 80 mm, auto-cutter; printer dapur sebaiknya punya buzzer. Perintah ESC/POS dikirim ke port 9100.

**Aturan routing**

1. Setiap kategori dipetakan ke tepat satu printer tujuan.
2. Saat pesanan disimpan, item dikelompokkan per printer dan dibuat satu job per kelompok.
3. Struk lengkap harga selalu job tambahan ke printer kasir.
4. Kategori belum dipetakan → printer cadangan + peringatan (BR-05).

**Status job**

| Status | Arti | Tindak lanjut |
|---|---|---|
| `pending` | Dibuat, belum diambil | Worker/agent mengambil |
| `claimed` | Sedang diproses agent (lease berjangka) | Lease habis → kembali `pending` |
| `printed` | Printer menerima data | Selesai |
| `failed` | Gagal setelah retry otomatis (default 3x, backoff 5/15/45 detik) | Notifikasi kasir, tombol cetak ulang |
| `cancelled` | Dibatalkan karena order void sebelum sempat dicetak | Selesai |

**Mode pengiriman (satu abstraksi `PrinterTransport`)**

- **Mode Agent (default rekomendasi):** server di VPS; program kecil *print agent* di mini PC toko menarik job `pending` lewat HTTPS (outbound saja, tidak ada port masuk ke jaringan toko), mengirim ke printer lokal, melaporkan hasil, dan mengirim heartbeat status printer.
- **Mode Lokal:** server Laravel di mini PC toko, worker langsung ke `IP:9100`.

Server menghasilkan **byte ESC/POS siap cetak** (base64) sehingga agent cukup meneruskan ke socket. Logika format hanya ada di satu tempat.

> Catatan: "printed" berarti data diterima printer. ESC/POS tidak menjamin kertas benar-benar keluar (kertas habis kadang tidak terdeteksi). Karena itu tombol cetak ulang dan heartbeat status printer tetap wajib.

---

## 8. Stok (MVP, jelaskan batasnya)

Draf 0.1 memasukkan stok ke lingkup tetapi tidak mendefinisikannya. Usulan batas fase 1:

- Setiap item punya `track_stock` (opsional). Item yang dilacak punya `stock_qty` dan `low_stock_threshold`.
- Stok berkurang saat item dikirim ke dapur (order disimpan), tercatat sebagai `stock_movements` tipe `sale`.
- Pembatalan menawarkan "kembalikan stok" (default ya bila belum tercetak, tidak bila sudah).
- Item `stock_qty = 0` otomatis tidak bisa dipesan; kasir/owner juga bisa menandai manual "habis".
- Penyesuaian stok (restock, rusak, koreksi) hanya owner, wajib alasan, append-only.
- Peringatan stok menipis di dashboard owner.
- **Tidak termasuk:** resep dan stok bahan baku (fase 2).

---

## 9. Model Data Inti

Konvensi: snake_case, PK `id` bigint, uang integer Rupiah, timestamps UTC. `*` = soft delete.

| Tabel | Kolom utama | Catatan |
|---|---|---|
| `users`* | id, name, username (unik), password, pin_hash?, role (`owner`/`kasir`), is_active, last_login_at | Login pakai username |
| `printers` | id, name, location, ip, port (9100), paper_width_mm, chars_per_line, is_active, is_backup, last_seen_at, last_status | Kasir, makanan, minuman, dessert, cadangan |
| `categories`* | id, name, printer_id?, sort_order, is_active | `printer_id` = arah routing |
| `menu_items`* | id, category_id, name, price, is_available, track_stock, stock_qty?, low_stock_threshold?, image_path?, sort_order | Harga dibekukan ke `order_items` |
| `menu_item_variants` | id, menu_item_id, name, price, is_available | Ukuran/varian |
| `shifts` | id, user_id, opening_cash, expected_cash, closing_cash, variance, opened_at, closed_at, closed_approved_by? | Satu aktif per user |
| `orders` | id, order_no (unik), table_label/queue_no, type, status (`open`/`paid`/`void`), subtotal, total, cashier_id, shift_id, idempotency_key (unik), opened_at, paid_at, voided_at, void_reason, voided_by, void_approved_by | Tanpa soft delete |
| `order_items` | id, order_id, menu_item_id, variant_id?, name_snapshot, unit_price, qty, note, batch_no, status (`active`/`void`), void_reason, voided_by | Salinan nama dan harga |
| `payments` | id, order_id, method, amount, cash_received?, change_amount?, reference?, received_by, paid_at | Append-only; refund = baris negatif bertipe `refund` |
| `print_agents` | id, name, token_hash, is_active, last_seen_at | Satu per lokasi/perangkat |
| `print_jobs` | id, uuid, order_id, printer_id, type (`receipt`/`kitchen`/`kitchen_add`/`void`/`test`), batch_no, payload, status, attempts, next_attempt_at, claimed_by, lease_expires_at, printed_at, last_error, is_reprint, reprint_of_id?, dedupe_key (unik) | `dedupe_key` cegah job ganda |
| `stock_movements` | id, menu_item_id, type (`sale`/`restock`/`waste`/`adjustment`/`void_return`), qty_delta, stock_after, reason, order_id?, user_id | **Append-only** |
| `activity_logs` | id, user_id?, action, subject_type, subject_id, old_values, new_values, ip, user_agent, created_at | **Append-only** |
| `daily_summaries` | date, category_id?, cashier_id?, method?, orders_count, gross, void_total | Agar dashboard cepat dan retensi aman |
| `settings` | key, value | Nama outlet, alamat, footer struk, printer cadangan, kebijakan approval |

**Index wajib:** `orders(status, opened_at)`, `orders(cashier_id, opened_at)`, `order_items(order_id)`, `print_jobs(status, next_attempt_at)`, `print_jobs(printer_id, status)`, `stock_movements(menu_item_id, created_at)`, `activity_logs(created_at)`.

**Retensi.** Riwayat order tidak dihapus. Kolom `print_jobs.payload` dikosongkan setelah 30 hari (status dan metadata tetap) supaya tabel tidak membengkak.

---

## 10. Kebutuhan Non-Fungsional

- **Keandalan cetak** adalah syarat utama: transaksi disimpan dulu, cetak lewat antrean dengan retry, kegagalan terlihat jelas.
- **Kecepatan:** tiket dapur muncul dalam hitungan detik (target di bagian 1).
- **Ketahanan jaringan:** mode lokal tetap bisa berjualan tanpa internet. Mode agent bergantung pada internet; mitigasi: router dengan **dual WAN / cadangan 4G**, plus prosedur manual tulis tangan.
- **Keamanan:** detail lengkap di `SECURITY.md` (login per kasir, RBAC, HTTPS, audit, hardening server, backup).
- **Data:** backup harian otomatis ke luar server, **uji restore** berkala; riwayat tidak bisa dihapus, hanya di-void dengan alasan.
- **Skalabilitas:** satu outlet berarti beban kecil; satu VPS cukup. Aplikasi dirancang stateless supaya siap ditambah server di belakang load balancer bila kelak multi-outlet (lihat `SECURITY.md` §12).
- **Hosting:** Pilihan A server lokal di mini PC; Pilihan B (rekomendasi) VPS + Supervisor + print agent di toko. Shared hosting hanya untuk uji coba karena tidak ada queue worker yang andal.
- **Perangkat:** layar kasir berbasis browser; kasir dengan tablet disarankan dengan mode kios.

---

## 11. Tahap Pengembangan & Kriteria Penerimaan

| Tahap | Isi | Kriteria penerimaan |
|---|---|---|
| 0. Survei | Cek POS franchise, izin tertulis, kondisi jaringan, pilih printer dan hosting | Izin tertulis ada; daftar perangkat disetujui; keputusan hosting dan target metrik disepakati |
| 1. Inti POS | Menu, order, pembayaran, shift, laporan harian, stok dasar | Kasir menyelesaikan transaksi dari awal sampai akhir dan menutup shift dengan rekap benar |
| 2. Modul cetak | Printer, routing, antrean job, tiket, tambahan/batal, cetak ulang, print agent | Pesanan campuran makanan+minuman menghasilkan struk di kasir dan tiket di printer yang benar |
| 3. Pilot | 1 printer kasir + 1 printer dapur; uji jam ramai, printer mati, kertas habis, internet putus | Tidak ada pesanan terlewat; kegagalan terlihat dan bisa dicetak ulang |
| 4. Rollout | Stasiun dapur ke-2 dan ke-3, pelatihan, serah terima | Semua stasiun stabil; client menandatangani serah terima |

---

## 12. Risiko

| Risiko | Dampak | Penanganan |
|---|---|---|
| Franchise mewajibkan POS bawaan | Sistem tidak boleh dipakai atau kasir input dua kali | Izin tertulis di Tahap 0; bila ditolak, ubah ke integrasi dengan POS yang ada. **Gerbang keras:** tidak ada pengembangan sebelum ini jelas |
| Printer mati/kertas habis/jaringan putus | Tiket tidak keluar | Retry, status gagal terlihat, cetak ulang, prosedur manual |
| Internet toko putus (mode agent) | POS tidak bisa dipakai | Dual WAN/4G, prosedur manual, atau mode lokal |
| Merek printer berbeda perilaku | Format/auto-cutter bermasalah | Seragamkan merek/tipe, uji printer asli sebelum rollout |
| Lingkup melebar ke stok, promo, multi-outlet | Jadwal dan biaya membengkak | Kunci lingkup fase 1; fitur baru lewat penawaran terpisah |
| Karakter kontrol di catatan item merusak printer | Printer berperilaku aneh atau laci kas terbuka | BR-19, sanitasi di server |
| Tap ganda / retry jaringan | Order ganda | BR-14 idempotensi |

---

## 13. Pertanyaan Terbuka (wajib dijawab di Tahap 0)

1. Nama POS franchise saat ini dan apakah franchise mengizinkan sistem lain atau integrasi tambahan?
2. Server lokal di toko atau cloud? (rekomendasi: cloud + print agent + 4G cadangan, karena owner ingin memantau tanpa di kasir)
3. Berapa stasiun dapur pasti dan bagaimana pembagian kategorinya?
4. Printer sudah ada atau beli baru; siapa menanggung biaya dan garansi?
5. Metode non-tunai apa saja yang dicatat?
6. Apakah laporan harus dikirim ke pusat franchise?
7. Apakah perlu pajak/service charge di struk sejak hari pertama? (bila ya, tarik dari fase 2)
8. Target numerik metrik (bagian 1) disetujui?

---

## 14. Catatan Perubahan dari Draf 0.1

1. Peran disatukan menjadi `owner` dan `kasir` (draf menyebut `manajer`, `admin` di tabel users).
2. Ditambah alur **tiket tambahan** dan **tiket batal** untuk order yang diubah setelah dikirim ke dapur.
3. Bagian **Stok** didefinisikan (draf merujuk bagian yang tidak ada).
4. Ditambah aturan bisnis bernomor BR-01 s.d. BR-19 (outbox, idempotensi, integer Rupiah, sanitasi ESC/POS, dll).
5. `print_jobs` dilengkapi lease, dedupe_key, retry, dan penanda cetak ulang; ditambah tabel `print_agents`.
6. Menu varian kini punya tabel sendiri (draf menyebut varian tetapi `order_items` tidak bisa menyimpannya).
7. Ditambah `stock_movements`, `activity_logs`, `daily_summaries`, `settings` ke model data.
8. Target metrik diberi angka usulan.
9. Disebutkan kelemahan mode cloud (ketergantungan internet) beserta mitigasinya.
10. "Printed" didefinisikan jujur sebagai data diterima printer, bukan jaminan kertas keluar.
