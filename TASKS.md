# TASKS.md

Rencana eksekusi POS Resto. Sumber kebenaran requirement: `PRD.md`. UI: `DESIGN.md`. Keamanan: `SECURITY.md`. Dokumen ini mengatur **urutan kerja**, bukan menggantikan ketiganya.

**Status awal (per 19 Nov 2026):** repository masih skeleton Laravel 12. Hanya ada model `User`, tiga migration default (`users`, `cache`, `jobs`), route `welcome`. Belum ada kode POS. Stack terpasang: Laravel 12, PHP 8.2+, Tailwind v4 (`@tailwindcss/vite`), Vite 7, SQLite (`.env`). Pint tersedia; Larastan belum.

**Aturan kerja**

- Kerjakan per fase, urut. Jangan lompat ke fase berikut sebelum kriteria selesai terpenuhi.
- Setiap aturan BR yang disentuh wajib punya test (lihat Fase 9).
- UI mengikuti `DESIGN.md`; keamanan mengikuti `SECURITY.md`. Penyimpangan = bug.
- Jangan commit sebelum diminta.

**Legenda status:** `[ ]` belum, `[~]` jalan, `[x]` selesai.

---

## Fase 0 — Survei (GERBANG KERAS)

Tidak ada pengembangan fitur sebelum gerbang ini lolos (PRD §12).

- [ ] Konfirmasi tertulis POS franchise/izin memakai sistem ini (atau skema integrasi).
- [ ] Jawab 8 pertanyaan terbuka PRD §13.
- [ ] Tetapkan keputusan hosting: VPS + print agent (rekomendasi) atau lokal.
- [ ] Daftar & setujui perangkat: 1 printer kasir + 2–3 printer dapur LAN 80mm, IP statis, merek seragam.
- [ ] Sepakati angka target metrik PRD §1.
- [ ] Tentukan zona waktu outlet.

**Selesai bila:** izin tertulis ada, perangkat disetujui, hosting & metrik disepakati.

---

## Fase 1 — Fondasi Proyek

- [ ] Tulis `ARCHITECTURE.md` (struktur folder, Service/Action, pola outbox print, batas Controller).
- [ ] `ARCHITECTURE.md`: tetapkan konvensi (Action classes, Form Request, Policy, Observer, Enum PHP 8.1+).
- [ ] Konfigurasi `.env.example` sesuai PRD: `APP_NAME`, zona waktu, DB target (MySQL untuk produksi; SQLite hanya dev), `SESSION_*`, `QUEUE_CONNECTION`.
- [ ] Tambah dependency: Larastan/PHPStan, `@fontsource/inter`, `@fontsource/playfair-display`, `lucide` (SVG). Pastikan pin versi.
- [ ] Setup CI: `pint --test`, PHPStan level 6+, `php artisan test`, `composer audit`, `npm audit --omit=dev`.
- [ ] Daftarkan token warna & font di `resources/css/app.css` via `@theme` Tailwind v4 (DESIGN §1.1).
- [ ] Layout dasar (Blade): shell, sidebar owner, shell kasir, komponen tombol/badge/banner/tabel/form sesuai DESIGN §4.
- [ ] Komponen status badge + banner gagal cetak (`role=alert`) + toast (`role=status`).
- [ ] Seed `settings` (nama outlet, alamat, footer struk, printer cadangan, kebijakan approval).

**Selesai bila:** CI hijau di skeleton, style token tampil, komponen dasar punya halaman demo internal.

---

## Fase 2 — Auth, RBAC, Akun

Rujuk SECURITY §2–3.

- [ ] Migration `users` sesuai PRD §9: `username` unik, `role` enum (`owner`/`kasir`), `pin_hash?`, `is_active`, `last_login_at`; hapus kolom email-only flow (registrasi/reset email dimatikan).
- [ ] Login username+password; matikan route register/forgot-password.
- [ ] `activity_logs` (append-only) + Observer `PreventLogMutation` + service log login/gagal/logout.
- [ ] Rate limiting login per `username+IP` dengan lockout bertahap; pesan error generik.
- [ ] Middleware `role:` + `is_active` check tiap request.
- [ ] Policy: `UserPolicy` (owner kelola kasir). Halaman owner: buat/nonaktifkan akun kasir, set/reset password & PIN.
- [ ] 2FA TOTP owner (wajib sebelum go-live; boleh ditunda sampai Fase 7 tapi dicatat).
- [ ] Logout: `session()->invalidate()` + regenerate; sesi tunggal per akun.
- [ ] Test: login sukses/gagal/lockout, akun nonaktif ditolak, kasir tidak bisa buka halaman owner.

**Selesai bila:** owner bisa buat kasir; kasir login dan hanya lihat area kasir; percobaan gagal tercatat & dibatasi.

---

## Fase 3 — Master Data: Menu, Kategori, Printer, Stok Dasar

- [ ] Migration: `categories*`, `menu_items*`, `menu_item_variants`, `printers`, `settings`, `stock_movements` (PRD §9). `*` soft delete. **Tanpa `image_path`/foto menu** (keputusan: menu tanpa foto, kartu POS teks nama + harga saja).
- [ ] Model + relasi + enum (`role`, `order status`, `job type/status`, `movement type`).
- [ ] CRUD kategori (dengan `printer_id` routing), item menu (harga integer Rupiah), varian/ukuran (harga absolut), status tersedia, `track_stock`/`stock_qty`/`low_stock_threshold`. Tanpa upload foto.
- [ ] CRUD printer + penanda `is_backup`, `chars_per_line`; halaman test print (jadi nyata setelah Fase 6).
- [ ] Toggle tersedia/habis oleh owner & kasir.
- [ ] Penyesuaian stok (restock/waste/adjustment) hanya owner, alasan wajib, append-only.
- [ ] Policy + Form Request untuk semua di atas; `$fillable` eksplisit; field uang/status bukan dari request.
- [ ] Observer append-only untuk `stock_movements`.
- [ ] Test: harga tidak bisa dari client, akses kasir ditolak, penyesuaian stok append-only.

**Selesai bila:** owner mengisi menu lengkap dengan kategori terpetakan ke printer; kasir bisa toggle habis.

---

## Fase 4 — Shift

- [ ] Migration `shifts` (PRD §9); satu shift aktif per user (BR-12).
- [ ] Buka shift (modal awal), tutup shift (hitung tunai, rekap otomatis, selisih jelas).
- [ ] Tolak order tanpa shift aktif; tolak tutup shift bila ada order `open` (kecuali owner).
- [ ] Rekap: modal + tunai masuk − kembalian − refund tunai (kriteria PRD §6).
- [ ] Policy `ShiftPolicy`: kasir hanya shift sendiri, owner semua.
- [ ] Test: satu shift aktif, tutup dengan order open ditolak, rekap akurat.

**Selesai bila:** kasir buka→transaksi→tutup shift dengan rekap benar.

---

## Fase 5 — Order & Pembayaran

Order intake + uang. Rujuk BR-01, BR-08, BR-11–BR-17.

- [ ] Migration `orders`, `order_items`, `payments` (append-only), index wajib PRD §9.
- [ ] Service/Action `CreateOrder`: hitung total di server dari DB, bekukan `name_snapshot`+`unit_price`, `qty` 1..99 (BR-01).
- [ ] Idempotensi `idempotency_key` UNIQUE; submit ulang kembalikan order sama (BR-14).
- [ ] Nomor order unik harian atomik (`lockForUpdate`) (BR-15).
- [ ] Satu DB transaction: order + items + stock_movements + print_jobs (BR-02). Cetak tidak boleh menggagalkan penjualan.
- [ ] Batch: penambahan item ke order `open` = `batch_no` baru + tiket TAMBAHAN (BR-06).
- [ ] Void item/pesanan sebelum bayar (alasan wajib); sesudah bayar butuh approval owner, tercatat siapa mengajukan/menyetujui (BR-08, BR-09). Void = entry baru, not UPDATE.
- [ ] Pembayaran: tunai (kembalian hanya porsi tunai), non-tunai manual (QRIS/kartu/transfer), gabungan ≥ total (BR-13); refund = baris negatif tipe `refund`.
- [ ] Kurangi stok saat order disimpan; pembatalan tawarkan kembalikan stok (default sesuai PRD §8).
- [ ] Layar POS: split 68/32, kartu menu (DESIGN §4/§5), keranjang, chip catatan cepat, keypad tunai + nominal cepat.
- [ ] Daftar order open (grid per meja/antrian, urut terlama, badge status cetak).
- [ ] Policy `OrderPolicy`: kasir baca/ubah order sendiri (query + policy, BR-11).
- [ ] Test: harga palsu diabaikan, submit ganda=1 order, void setelah bayar kasir tanpa owner ditolak, IDOR kasir A vs B gagal, bayar gabungan kembalian benar, integer Rupiah.

**Selesai bila:** kasir menyelesaikan transaksi penuh; semua test order/payment/BR terkait hijau.

---

## Fase 6 — Modul Cetak (inti pembeda)

Rujuk PRD §7, SECURITY §4/§6, DESIGN §6.

- [ ] Migration `print_jobs` (uuid, type, batch_no, payload, status, attempts, next_attempt_at, lease, dedupe_key UNIQUE, is_reprint, reprint_of_id), `print_agents` (token_hash).
- [ ] Service `PrintRouting`: kelompokkan item per printer; kategori tak terpetakan → printer cadangan + warning (BR-05); 1 job per printer per batch; struk berharga = job tambahan ke printer kasir (BR-03).
- [ ] `PrintFormatter` menghasilkan byte ESC/POS (base64), 48 char/baris CP437/CP858; sanitasi semua teks dinamis, tolak byte kontrol (BR-19); feed 4 baris sebelum cut.
- [ ] Tiket dapur tanpa harga (BR-04); varian TAMBAHAN, BATAL (coret `X`), SALINAN (BR-06/07/10).
- [ ] Job: retry otomatis 3x backoff 5/15/45s → `failed`; lease 30s + claim atomik; `dedupe_key` cegah ganda.
- [ ] Worker dispatch job cetak **setelah commit** (outbox), tidak menggagalkan penjualan (BR-02).
- [ ] Abstraksi `PrinterTransport`: mode **Agent** (default) + mode **Lokal** (`IP:9100`).
- [ ] Endpoint `/api/agent/*`: token Bearer per agent (hash, revoke, rotasi BR-18), rate limit, claim/lease, lapor hasil idempoten, heartbeat status printer. Hanya kirim payload cetak, bukan data order lain.
- [ ] UI: banner gagal cetak permanen (polling 5s), banner cadangan, tombol cetak ulang (SALINAN + log, BR-10), cetak ulang tidak buat order baru.
- [ ] Test: 3 item 2 kategori → 1 struk + 2 tiket tanpa harga; printer mati → order tersimpan, job `failed` tampil ≤10s, cetak ulang berhasil; catatan berisi `\x1B\x70\x00` tidak menghasilkan byte ESC; agent tanpa/token salah ditolak.

**Selesai bila:** pesanan campuran menghasilkan struk+tiket di printer benar; skenario gagal & cetak ulang lulus.

---

## Fase 7 — Laporan, Dashboard, Stok Menipis, Log

- [ ] Migration `daily_summaries`; job terjadwal agregasi harian (dashboard cepat).
- [ ] Laporan harian: per kategori, item, metode bayar, kasir (owner semua, kasir miliknya).
- [ ] Dashboard owner: kartu pendapatan/order/rata-rata/terlaris, grafik omset 7 hari (line walnut, titik caramel, label sumbu + tabel alternatif), per kategori, stok menipis, aktivitas kasir terbaru (DESIGN §5).
- [ ] Peringatan stok menipis di dashboard.
- [ ] Halaman log aktivitas & riwayat login (owner).
- [ ] Retensi: purge `print_jobs.payload` >30 hari (metadata tetap), rotasi log.
- [ ] Test: laporan kasir hanya miliknya, agregasi benar, purge tidak menghapus metadata.

**Selesai bila:** owner memantau omset/stok/aktivitas tanpa ke kasir; laporan akurat.

---

## Fase 8 — Pilot & Rollout

- [ ] Deploy sesuai `DEPLOY.md` (tulis dokumen ini).
- [ ] `SECURITY.md §16` checklist go-live aplikasi & server.
- [ ] 2FA owner aktif; password seeder diganti.
- [ ] Uji pilot: 1 printer kasir + 1 dapur; jam ramai, printer mati, kertas habis, internet putus.
- [ ] Prosedur manual tulis tangan dicetak & ditempel di dapur/kasir.
- [ ] Backup harian offsite terenkripsi + **uji restore**.
- [ ] Monitoring uptime `/up`, disk, queue, agent heartbeat (alert >2 menit).
- [ ] Rollout stasiun ke-2/ke-3, pelatihan, serah terima + tanda tangan client.

**Selesai bila:** tidak ada pesanan terlewat, kegagalan terlihat & bisa cetak ulang, client menandatangani serah terima.

---

## Fase 9 — Test Matrix BR-01..BR-19

Wajib sebelum go-live (SECURITY §14).

- [ ] BR-01 total server / harga client diabaikan
- [ ] BR-02 order+print_jobs satu transaction, cetak tak gagalkan jual
- [ ] BR-03 satu job per printer per batch
- [ ] BR-04 tiket dapur tanpa harga
- [ ] BR-05 kategori tanpa printer → cadangan + warning
- [ ] BR-06 tambahan = batch baru + tiket TAMBAHAN
- [ ] BR-07 batal item tercetak → tiket BATAL
- [ ] BR-08 paid/void/payment/log append-only
- [ ] BR-09 void setelah bayar butuh approval owner tercatat
- [ ] BR-10 cetak ulang SALINAN + log, tanpa order baru
- [ ] BR-11 kasir hanya order sendiri (Policy + query)
- [ ] BR-12 satu shift aktif, order butuh shift, tutup shift tertahan
- [ ] BR-13 bayar gabungan, kembalian hanya porsi tunai
- [ ] BR-14 submit idempoten
- [ ] BR-15 nomor order unik harian atomik
- [ ] BR-16 uang integer Rupiah
- [ ] BR-17 transaksi owner atas akun & shift sendiri
- [ ] BR-18 token agent hash/revoke per agent
- [ ] BR-19 sanitasi ESC/POS

---

## Dokumen yang Harus Dibuat

- [ ] `ARCHITECTURE.md` — struktur kode & pola (Fase 1).
- [ ] `DEPLOY.md` — hosting VPS/lokal, Supervisor, agent, backup, runbook (Fase 8).
- [ ] `FEATURES.md` — ringkasan fitur fase 1 vs 2 (boleh setelah Fase 5).

---

## Catatan Teknis Awal

- DB produksi MySQL (SQLite hanya dev); uang integer; waktu UTC, tampil lokal.
- Queue: `database` cukup untuk satu outlet; siap diarahkan ke Redis bila perlu.
- Tailwind v4 → token warna di `@theme` `resources/css/app.css`, bukan `tailwind.config.js` (DESIGN §1.1).
- Font self-host `@fontsource`; CSP ketat `script-src 'self'` (hindari inline script / eval; Alpine pakai build CSP).
- Sesi produksi `redis`/`database`, `SESSION_SECURE_COOKIE=true`, `HTTP_ONLY`, `SAME_SITE=lax`.
