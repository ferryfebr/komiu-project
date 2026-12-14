# SECURITY.md

Pola implementasi keamanan untuk POS Resto: aplikasi, print agent, server, dan operasional. Baca sebelum menyentuh Auth, RBAC, pembayaran, pembatalan, print job, backup, atau konfigurasi server.

> **Catatan jujur:** tidak ada sistem yang bisa dijamin 100% bebas serangan atau bug. Tujuan dokumen ini adalah memperkecil permukaan serangan, membatasi dampak jika ada yang lolos, dan memastikan pemulihan cepat. Dokumen ini harus dipakai sebagai checklist hidup, bukan formalitas.

---

## 1. Model Ancaman Singkat

| Aset | Ancaman utama | Kontrol utama |
|---|---|---|
| Akun owner/kasir | Brute force, password lemah, sesi dicuri | Rate limit, lockout, cookie aman, 2FA owner |
| Data transaksi | Manipulasi harga/total, order ganda, hapus jejak | Hitung di server, idempotensi, append-only, audit |
| Kas dan shift | Kasir menyembunyikan selisih, void curang | Approval owner, log, rekap otomatis |
| Printer dan agent | Spoofing agent, injeksi perintah ESC/POS, printer terbuka di LAN | Token per agent, sanitasi, segmentasi jaringan |
| Server | Eksploitasi PHP/Nginx/MySQL, kebocoran `.env`, DDoS | Hardening, WAF/CDN, patching, secret management |
| Ketersediaan | Server mati, disk penuh, queue macet | Monitoring, backup, restore drill, runbook |

---

## 2. Autentikasi & Sesi

- Login memakai **username + password** (Bcrypt/Argon2id bawaan Laravel). Registrasi publik dan reset password via email **dimatikan**; akun dibuat owner.
- **Kebijakan password:** minimal 10 karakter, cek terhadap daftar password umum (`Password::min(10)->uncompromised()` bila server bisa keluar ke API, kalau tidak pakai blacklist lokal).
- **Rate limiting login:** `RateLimiter` per kombinasi `username + IP`, misal 5 percobaan per menit lalu lockout bertahap (1, 5, 15 menit). Angka final disepakati bareng client.
- **Login gagal dicatat** ke `activity_logs` (`login_failed`), termasuk IP dan user agent. Pesan error generik ("Username atau password salah").
- **2FA TOTP untuk owner** (wajib sebelum go-live). Kasir cukup password + PIN ganti cepat (opsional, PIN di-hash, rate limit lebih ketat).
- **Sesi:** driver `redis` (atau `database`), `SESSION_LIFETIME` 480 menit untuk kasir (shift), idle timeout layar kasir dengan kunci PIN, `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`. `session()->regenerate()` saat login, invalidate saat logout.
- Pembatasan sesi bersamaan: login baru di perangkat lain mengakhiri sesi lama (hindari akun kasir dipakai bergantian).
- Akun `is_active=false` langsung ditolak di middleware pada setiap request, bukan hanya saat login.
- **Tidak ada fitur impersonation** di sistem ini. Developer maintenance lewat akses server yang tercatat.

---

## 3. Otorisasi (RBAC) & Pencegahan IDOR

- Gunakan **Laravel Policy** per model (`OrderPolicy`, `MenuItemPolicy`, `PrinterPolicy`, `ShiftPolicy`, `PrintJobPolicy`) dan middleware `role:` per route group. Tidak ada `if ($user->role === ...)` tersebar di Controller.
- **Kasir hanya melihat order miliknya** (BR-11). Diterapkan di dua lapis: global scope/query `where cashier_id = auth()->id()` untuk kasir **dan** Policy. Request ke `/orders/{id}` milik orang lain harus 404/403.
- Pakai **route model binding** dengan scoped query; jangan percaya ID dari client untuk kepemilikan.
- Setiap Policy method punya test (izin dan larangan). Wajib ada test IDOR: kasir A membaca/mengubah order kasir B harus gagal.
- Aksi sensitif (void setelah bayar, tutup shift dengan order open, ubah harga, penyesuaian stok) butuh **approval owner** yang divalidasi di server (login owner atau PIN owner), bukan flag dari client.

---

## 4. Validasi Input & Output

| Risiko | Pola wajib |
|---|---|
| SQL Injection | Eloquent/Query Builder. Raw query wajib parameter binding. Tidak ada concatenation input ke SQL. |
| XSS | Blade `{{ }}` (escaped) secara default. `{!! !!}` dilarang kecuali konten yang sudah disanitasi dan dikomentari alasannya. Catatan item, nama menu, dan alasan void dianggap input tak tepercaya. |
| CSRF | `@csrf` di semua form; AJAX memakai header `X-CSRF-TOKEN`. Endpoint agent memakai token Bearer, bukan sesi. |
| Mass assignment | `$fillable` eksplisit; jangan `$guarded = []`. Field seperti `role`, `status`, `total`, `cashier_id` tidak pernah dari request. |
| Validasi | Semua lewat **Form Request**. Batasi panjang string, rentang angka (`qty` 1..99, harga ≥ 0), `exists`/`in` untuk enum. |
| File upload (foto menu) | Validasi MIME dan ekstensi (`image`, `mimes:jpg,png,webp`), maksimal ukuran, **re-encode** gambar (hilangkan metadata/payload), simpan dengan nama acak di luar `public/` atau disk khusus, tidak ada eksekusi PHP di folder upload. |
| Open redirect | Redirect hanya ke route internal bernama. |
| Header/response | Jangan bocorkan stack trace; `APP_DEBUG=false`. |

### Injeksi ESC/POS (khusus sistem cetak)

Catatan item adalah teks bebas dari kasir yang masuk ke payload printer. Byte kontrol (`0x1B` ESC, `0x1D` GS, `0x10` DLE, dll) bisa memicu perintah printer seperti buka laci kas, ubah kode halaman, atau macet. Aturan (BR-19):

1. `PrintFormatter` membersihkan semua teks dinamis: hanya karakter cetak yang diizinkan (ASCII 0x20..0x7E ditambah huruf Latin yang didukung code page printer).
2. Perintah kontrol hanya disusun oleh formatter, tidak pernah dari input.
3. Batasi panjang catatan (misal 120 karakter) dan jumlah baris.
4. Test unit: catatan berisi `\x1B\x70\x00` tidak menghasilkan byte ESC di payload.

---

## 5. Integritas Uang & Data

- **Total dihitung di server** dari harga database (BR-01). Request tidak membawa harga atau total; kalau ada, diabaikan.
- **Idempotensi** (BR-14): `idempotency_key` UUID dari client, kolom `UNIQUE`; submit ulang mengembalikan order yang sama.
- **Transaksi atomik:** order + items + stock_movements + print_jobs dalam satu `DB::transaction()` (BR-02).
- **Kunci baris** (`lockForUpdate`) saat mengurangi stok dan membuat nomor order, untuk mencegah race condition saat dua kasir menyimpan bersamaan.
- **Uang integer** Rupiah (BR-16). Tidak ada float atau pembulatan implisit.
- **Append-only:** `stock_movements`, `activity_logs`, `payments`, serta order berstatus `paid`/`void`. Diimplementasikan di tiga lapis:
  1. Observer `PreventLogMutation` melempar exception pada `updating`/`deleting` (juga memblok `update()` massal lewat override `newEloquentBuilder`/`query` untuk model log).
  2. Tidak ada route/Controller `update`/`destroy` untuk model ini.
  3. **User database aplikasi tidak diberi hak `UPDATE`/`DELETE`** pada tabel log (hak `INSERT`, `SELECT` saja). Retensi dan purge dijalankan oleh user terpisah lewat job terjadwal khusus. Ini lapisan terkuat karena menahan bug dan Tinker sekaligus.
- Koreksi = baris baru (void/refund dengan alasan), referensi ke record asli.
- Soft delete hanya untuk data master (menu, kategori, user), bukan untuk tabel log atau order.

---

## 6. Keamanan Print Agent & Printer

**Print agent** (program di toko) berkomunikasi hanya lewat HTTPS **outbound** ke server. Tidak ada port masuk dibuka di jaringan toko.

- **Token per agent**, 40+ karakter acak, disimpan sebagai hash (SHA-256) di `print_agents.token_hash`; token asli hanya ditampilkan sekali saat dibuat. Bisa dicabut (`is_active=false`) dan dirotasi tanpa memengaruhi agent lain (BR-18).
- Endpoint agent (`/api/agent/*`) dikunci: middleware token, rate limit per agent, hanya mengembalikan job milik printer yang dipetakan ke agent itu, dan **tidak** mengembalikan data order di luar payload cetak.
- **Lease job:** agent mengklaim job dengan `lease_expires_at` (misal 30 detik); jika agent mati, job kembali `pending`. Hasil dilaporkan dengan `uuid` job, idempoten (melapor dua kali tidak merusak).
- **Anti-cetak ganda:** `dedupe_key` pada pembuatan job, status `claimed` dicek atomik (`UPDATE ... WHERE status='pending'`).
- Opsional: batasi IP sumber agent di firewall/WAF dan tandatangani payload dengan HMAC (kunci per agent) untuk verifikasi integritas.
- Agent berjalan sebagai service dengan akun non-admin, log rotasi, auto-restart (systemd/Windows Service), dan menyimpan antrean lokal bila server tidak terjangkau.
- **Jaringan toko:** printer thermal di port 9100 **tidak punya autentikasi**. Pasang printer di VLAN/SSID terpisah (atau minimal jaringan kabel tanpa akses tamu), WiFi tamu tidak boleh sejalur dengan printer, router password diganti, firmware diperbarui, dan IP printer tetap.

---

## 7. Hardening Server (VPS)

Sistem operasi: Ubuntu LTS terbaru. Prinsip: *least privilege, patch cepat, kecilkan permukaan*.

- **Akses:** login SSH hanya dengan key, `PermitRootLogin no`, `PasswordAuthentication no`, user deploy non-root, port SSH default boleh dipertahankan bila ada `fail2ban`; pertimbangkan akses lewat VPN/Tailscale.
- **Firewall (UFW):** izinkan hanya 22 (idealnya terbatas IP), 80, 443. MySQL (3306) dan Redis (6379) **bind ke 127.0.0.1**, tidak pernah terbuka.
- **fail2ban** untuk SSH dan Nginx auth/limit.
- **Update otomatis:** `unattended-upgrades` untuk patch keamanan; jadwalkan reboot terukur. Pantau versi PHP, Nginx, MySQL, kernel.
- **Pemisahan hak:** PHP-FPM berjalan sebagai user aplikasi; hanya `storage/` dan `bootstrap/cache/` writable; `.env` mode `640`, bukan milik web-server user kecuali perlu.
- **Docroot** mengarah ke `public/` saja. Blokir dotfile (`/.env`, `/.git`), `composer.*`, `storage`.
- **PHP:** `expose_php=Off`, `display_errors=Off`, `disable_functions` (`exec,passthru,shell_exec,system,proc_open,popen`) bila tidak dipakai, `open_basedir`, OPcache aktif dan `validate_timestamps=0` di produksi.
- **MySQL:** user aplikasi hak minimal (lihat §5), user terpisah untuk migrasi dan retensi, `local_infile=0`, tidak ada user anonim, bind localhost, password kuat.
- **Redis:** `requirepass`, bind localhost, `protected-mode yes`.

### Nginx (potongan inti)

```nginx
server_tokens off;
client_max_body_size 5m;

add_header X-Content-Type-Options "nosniff" always;
add_header X-Frame-Options "DENY" always;
add_header Referrer-Policy "strict-origin-when-cross-origin" always;
add_header Permissions-Policy "camera=(), microphone=(), geolocation=()" always;
add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
add_header Content-Security-Policy "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'" always;

limit_req_zone $binary_remote_addr zone=login:10m rate=10r/m;
limit_req_zone $binary_remote_addr zone=api:10m rate=60r/m;

location = /login        { limit_req zone=login burst=5 nodelay; try_files $uri /index.php?$query_string; }
location /api/agent/     { limit_req zone=api burst=30 nodelay;  try_files $uri /index.php?$query_string; }
location ~ /\.(?!well-known) { deny all; }
```

CSP `script-src 'self'` berarti tidak boleh ada script inline atau `eval`. Jika memakai Alpine.js, gunakan build `@alpinejs/csp`. Uji CSP di mode `Content-Security-Policy-Report-Only` sebelum diberlakukan.

---

## 8. Konfigurasi Laravel Produksi

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://domain-anda.com
LOG_LEVEL=warning
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
```

- `TrustProxies` dikonfigurasi benar bila di belakang Cloudflare/load balancer (IP asli untuk rate limit dan audit).
- Paksa HTTPS (`URL::forceScheme('https')`) di produksi.
- `config:cache`, `route:cache`, `view:cache` pada deploy.
- Throttle: `throttle:login`, `throttle:api` untuk agent, `throttle:60,1` untuk endpoint pembuatan order.
- Jangan log data sensitif: password, PIN, token agent. Tambahkan daftar field yang di-mask di `ActivityLogService`.
- Error handler production menampilkan halaman generik, detail dikirim ke Sentry/log.

---

## 9. Secret & Konfigurasi

- `.env` tidak pernah di-commit; hanya `.env.example`. Akses file dibatasi pemilik.
- `APP_KEY`, kredensial DB, token agent disimpan sebagai secret, bukan di chat/dokumen.
- Rotasi: token agent dan kredensial DB dirotasi bila ada staf teknis berhenti atau dicurigai bocor. `APP_KEY` tidak dirotasi sembarangan (membatalkan sesi dan data terenkripsi); simpan salinannya di password manager.
- Pemisahan lingkungan: staging memakai data dummy, tidak pernah salinan produksi mentah.

---

## 10. Perlindungan DDoS, WAF, dan Edge

- Taruh domain di belakang **Cloudflare** (paket gratis cukup untuk awal): proxy aktif, mode SSL **Full (strict)**, WAF managed rules, Bot Fight Mode, rate limiting pada `/login`, dan aturan memblokir negara/ASN yang tidak relevan bila perlu.
- Setelah proxy aktif, **batasi origin** hanya menerima traffic dari rentang IP Cloudflare di firewall, supaya penyerang tidak mem-bypass edge.
- Endpoint agent bisa dibebaskan dari tantangan bot (aturan khusus berdasarkan path/header token) agar cetak tidak terganggu.
- Aktifkan alert Cloudflare untuk lonjakan traffic dan origin error.

---

## 11. Backup & Pemulihan Bencana

| Item | Kebijakan |
|---|---|
| Database | `mysqldump --single-transaction` (atau Percona XtraBackup) harian, plus binlog bila perlu point-in-time |
| Lokasi | **Di luar server** (object storage/rclone ke layanan lain), terenkripsi (age/gpg), minimal aturan 3-2-1 |
| Retensi | 7 harian, 4 mingguan, 6 bulanan |
| File upload & `.env` | Dibackup terpisah (`.env` hanya di tempat aman) |
| **Uji restore** | Minimal bulanan ke server staging; backup yang tak pernah diuji dianggap tidak ada |
| Target | RPO ≤ 24 jam (lebih ketat dengan binlog), RTO ≤ 2 jam; ditulis di runbook |
| Snapshot VPS | Aktifkan snapshot mingguan dari penyedia sebagai lapisan tambahan |

Prosedur manual saat sistem mati (tulis tangan tiket dapur, catat nota) dicetak dan ditempel di dapur dan kasir.

---

## 12. Ketersediaan, Skalabilitas, dan Load Balancing

**Fakta ukuran beban:** satu outlet dengan beberapa kasir menghasilkan puluhan request per menit. Satu VPS 2 vCPU / 4 GB RAM dengan Nginx + PHP-FPM + MySQL + Redis sudah sangat longgar. **Load balancer tidak diperlukan sekarang** dan justru menambah titik gagal serta biaya. Yang lebih berharga untuk satu outlet adalah: backup teruji, monitoring, pemulihan cepat, dan internet toko yang redundan.

**Prioritas ketersediaan (urut dampak):**

1. Internet toko redundan (dual WAN/4G) bila memakai server cloud.
2. Queue worker diawasi **Supervisor** (auto-restart) dan scheduler via cron; alert bila queue macet atau job `pending` menumpuk.
3. Print agent auto-restart dan heartbeat dipantau; alert jika agent senyap > 2 menit.
4. Monitoring uptime eksternal (UptimeRobot/Better Stack) pada `/up` dan alert disk > 80%, RAM, CPU.
5. Rotasi log (`logrotate`, `LOG_STACK=daily`), purge `print_jobs.payload` > 30 hari, pembersihan sesi.
6. Backup dan restore (bagian 11).

**Jalur skala bila kelak multi-outlet atau trafik naik** (aplikasi sudah dirancang stateless sehingga langkah ini tidak butuh rewrite):

| Langkah | Syarat |
|---|---|
| Sesi, cache, queue di Redis (bukan file lokal) | Sudah menjadi default produksi |
| File upload ke object storage (S3-compatible), bukan disk lokal | Siapkan `FILESYSTEM_DISK` |
| 2+ app server di belakang load balancer (Nginx/HAProxy atau LB penyedia) dengan health check `/up` | Aplikasi tanpa state lokal; `APP_KEY` sama di semua node |
| Scheduler hanya satu node (`onOneServer`), queue worker terpisah | Cache lock di Redis |
| MySQL dipisah ke host sendiri, lalu replika baca untuk laporan | Laporan memakai `daily_summaries` |
| Sticky session tidak diperlukan karena sesi di Redis | Pastikan CSRF dan sesi konsisten antar node |
| Deploy tanpa downtime (rolling) | Migrasi backward-compatible |

Satu aturan penting: **retry cetak tidak boleh membuat job ganda** saat ada banyak worker; itu sebabnya klaim job atomik dan `dedupe_key` sudah ada sejak awal.

---

## 13. Logging, Monitoring, dan Respons Insiden

- `activity_logs` mencatat: login/logout/gagal, void, cetak ulang, perubahan harga/menu/printer, penyesuaian stok, approval, perubahan akun. Sertakan IP dan user agent.
- Error aplikasi ke Sentry (atau log harian) dengan PII di-mask.
- Alert: lonjakan `login_failed`, banyak void oleh satu kasir, job `failed` beruntun, selisih kas besar, agent senyap.
- **Runbook insiden:** (1) isolasi (cabut token/akun, blok IP di edge), (2) kumpulkan bukti (log, snapshot), (3) pulihkan dari backup bersih, (4) rotasi semua secret, (5) tinjau penyebab, (6) catat di dokumen insiden. Tentukan siapa yang dihubungi dan kapan client diberi tahu.
- Audit berkala: tinjau akun aktif, token agent aktif, dan user database sebulan sekali.

---

## 14. Rantai Pasokan & Kualitas Kode (Mengurangi Bug)

- CI (GitHub Actions) wajib lulus sebelum merge: `pint --test`, **Larastan/PHPStan** (level 6+), `php artisan test`, `composer audit`, `npm audit --omit=dev`.
- Dependabot/Renovate aktif; pin versi di `composer.lock` dan `package-lock.json`.
- Hanya paket yang terpelihara; hindari paket kecil tanpa maintainer jelas.
- Tinjau kode (PR review) untuk setiap perubahan di area uang, cetak, auth, dan RBAC.
- Test wajib untuk aturan BR-01 s.d. BR-19 (lihat `TASKS.md` Fase 9).
- Staging dengan printer uji sebelum rilis ke produksi; migrasi diuji di salinan data.
- Feature flag sederhana (`settings`) untuk fitur baru berisiko.
- Rilis pada jam sepi, rencana rollback (kode dan migrasi) tertulis.

---

## 15. Privasi Data

Sistem hanya menyimpan data staf (nama, username) dan transaksi tanpa identitas pelanggan. Jangan menambah data pribadi pelanggan (nama, telepon) tanpa dasar dan kebijakan retensi yang jelas, sesuai UU Pelindungan Data Pribadi (UU PDP). Password dan PIN tidak pernah dicatat.

---

## 16. Checklist Sebelum Go-Live

**Aplikasi**
- [ ] `APP_DEBUG=false`, `APP_ENV=production`, HTTPS dipaksa, cookie `Secure`/`HttpOnly`.
- [ ] Login dibatasi (rate limit) dan percobaan gagal tercatat.
- [ ] 2FA owner aktif; password default dari seeder diganti.
- [ ] Tes IDOR lolos (kasir tidak bisa membaca order kasir lain).
- [ ] Total dihitung server; mengirim harga palsu dari client tidak berpengaruh.
- [ ] Submit ganda tidak membuat order ganda.
- [ ] Tidak ada route UPDATE/DELETE ke tabel log; user DB aplikasi tanpa hak UPDATE/DELETE di tabel log.
- [ ] Catatan item dengan byte ESC tidak lolos ke payload.
- [ ] CSP aktif tanpa error di konsol; tidak ada `{!! !!}` yang tidak beralasan.

**Print agent & jaringan**
- [ ] Token agent per perangkat, hash di DB, bisa dicabut.
- [ ] Printer terisolasi dari WiFi tamu; password router diganti.
- [ ] Heartbeat dan alert agent senyap berfungsi; uji cabut kabel printer dan internet.

**Server**
- [ ] SSH key only, root login mati, UFW aktif, fail2ban aktif.
- [ ] MySQL dan Redis hanya localhost.
- [ ] `/.env`, `/.git`, `/storage` tidak dapat diakses dari browser (uji manual).
- [ ] Cloudflare/WAF aktif, origin hanya menerima IP Cloudflare.
- [ ] Backup harian offsite terenkripsi; **restore sudah diuji**.
- [ ] Monitoring uptime, disk, queue, dan alert terhubung ke kanal yang dibaca.
- [ ] Rotasi log dan purge payload print job berjalan.

**Operasional**
- [ ] Runbook insiden dan prosedur manual tercetak dan ditempel.
- [ ] Daftar akun dan token ditinjau; hanya yang diperlukan aktif.

---

## 17. Uji Keamanan Sebelum Rilis

Minimal uji manual atau dengan alat (OWASP ZAP/Burp) terhadap: autentikasi dan lockout, IDOR di semua endpoint order/shift/print, manipulasi parameter harga dan qty, race condition (dua submit bersamaan), upload file jahat, XSS pada catatan item dan nama menu, akses endpoint agent tanpa/dengan token salah, akses langsung ke `.env` dan `storage`. Simpan hasil dan perbaikan di catatan rilis.
