# DESIGN.md

Panduan desain UI/UX untuk POS Resto. Dokumen ini mengikat: bagian UI yang menyimpang (warna acak, spacing tidak konsisten, tombol tidak jelas fungsinya) adalah bug desain, bukan variasi yang sah. Baca sebelum membangun atau mengubah tampilan apa pun.

---

## 0. Filosofi Desain

Sistem dipakai di tengah jam ramai: kasir melayani antrean pelanggan sambil memegang struk, owner mengecek angka sambil berjalan. **Kejelasan mengalahkan keindahan**, tetapi tampilan tetap harus terasa tenang dan berkelas.

Identitas visual: **putih hangat dan coklat**, seperti kertas menu, kayu, dan kopi. Putih mendominasi (sekitar 80% permukaan) supaya nyaman dilihat berjam-jam; coklat dipakai untuk struktur, teks, dan aksi utama; aksen karamel dipakai sangat hemat.

Aturan keras:

- **Tidak ada emoji** di UI, struk, tiket, pesan sistem, maupun dokumentasi. Ikon memakai satu set SVG outline (Lucide) dengan ukuran dan ketebalan garis seragam.
- Tidak ada gradient dekoratif, ilustrasi generik, atau ornamen yang tidak membantu menyelesaikan tugas.
- Teks pendek, bahasa Indonesia sehari-hari, tanpa tanda seru berlebihan.

---

## 1. Palet Warna

| Token | Hex | Peran |
|---|---|---|
| `paper` | `#FFFFFF` | Latar utama |
| `ivory` | `#FAF7F2` | Latar sekunder (panel, header tabel, area sidebar kanan POS) |
| `sand` | `#F1E9DF` | Latar tekan/hover halus, chip netral |
| `line` | `#E3D8CA` | Border dan garis pembatas 1px |
| `espresso` | `#3B2A20` | Teks utama, judul, sidebar gelap |
| `ink-soft` | `#7A6A5E` | Teks sekunder, label, placeholder (kontras 5,2:1 di atas putih) |
| `walnut` | `#5A3E2B` | **Warna primer**: tombol utama, tab aktif, link |
| `walnut-dark` | `#47301F` | Hover/pressed tombol primer |
| `caramel` | `#B07B4F` | Aksen non-teks: garis aktif, fokus ring, titik grafik |
| `gold-soft` | `#E4CBA6` | Sorotan lembut (item dalam keranjang, baris terpilih) |

**Warna semantik** (hanya untuk status, badge, dan teks peringatan; tidak untuk dekorasi):

| Token | Hex | Dipakai untuk |
|---|---|---|
| `danger` | `#A63A2E` | Cetak gagal, stok habis, pembatalan, error |
| `danger-bg` | `#F8E9E6` | Latar banner/badge bahaya |
| `success` | `#3F6B45` | Lunas, tercetak, berhasil tersimpan |
| `success-bg` | `#E9F1EA` | Latar badge sukses |
| `warning` | `#9A6B12` | Stok menipis, printer cadangan dipakai, menunggu |
| `warning-bg` | `#F7EDD6` | Latar badge peringatan |

**Aturan pemakaian**

1. `walnut` hanya untuk **satu aksi utama per layar** (misal "Simpan Pesanan", "Bayar"). Jangan ada dua tombol walnut penuh bersebelahan.
2. `caramel` **tidak boleh** dipakai sebagai warna teks atau latar tombol dengan teks putih (kontras hanya 3,6:1). Pakai untuk garis, ring, dan penanda saja.
3. Teks putih hanya di atas `walnut`, `walnut-dark`, `espresso`, `danger`, `success`. Di atas `gold-soft` atau `sand` pakai `espresso`.
4. Semua pasangan teks/latar harus kontras minimal 4,5:1 (teks besar 3:1).
5. Status tidak boleh bergantung warna saja: selalu **ikon + teks + warna**.

---

## 1.1 Implementasi Teknis (Wajib)

Token di atas bukan warna bawaan Tailwind. Tanpa didaftarkan, class seperti `bg-walnut` diam-diam tidak menghasilkan CSS.

```js
// tailwind.config.js
export default {
  content: [
    "./resources/**/*.blade.php",
    "./resources/**/*.js",
  ],
  theme: {
    extend: {
      colors: {
        paper: "#FFFFFF",
        ivory: "#FAF7F2",
        sand: "#F1E9DF",
        line: "#E3D8CA",
        espresso: "#3B2A20",
        "ink-soft": "#7A6A5E",
        walnut: { DEFAULT: "#5A3E2B", dark: "#47301F" },
        caramel: "#B07B4F",
        "gold-soft": "#E4CBA6",
        danger: { DEFAULT: "#A63A2E", bg: "#F8E9E6" },
        success: { DEFAULT: "#3F6B45", bg: "#E9F1EA" },
        warning: { DEFAULT: "#9A6B12", bg: "#F7EDD6" },
      },
      fontFamily: {
        sans: ["Inter", "system-ui", "sans-serif"],
        display: ["Playfair Display", "Georgia", "serif"],
      },
      borderRadius: { DEFAULT: "8px" },
    },
  },
  plugins: [],
};
```

Jika proyek memakai Tailwind v4, daftarkan token yang sama lewat blok `@theme` di `resources/css/app.css`.

**Checklist jika style tidak muncul**

1. `content` mencakup semua path `.blade.php`.
2. Layout utama memuat `@vite(['resources/css/app.css', 'resources/js/app.js'])` di `<head>`.
3. `app.css` berisi direktif Tailwind di paling atas.
4. Jalankan ulang `npm run build` setelah mengubah config.
5. Folder `public/build/` benar-benar berisi file (build lokal, lalu upload bila hosting tanpa Node).

Font **self-host** lewat paket `@fontsource` (Inter, Playfair Display), bukan CDN Google, supaya cocok dengan CSP ketat dan tetap jalan bila internet toko lambat.

---

## 2. Tipografi

| Elemen | Font | Ukuran | Weight |
|---|---|---|---|
| Nama brand, judul halaman (H1) | Playfair Display | 28px | 600 |
| Judul section (H2) | Inter | 20px | 600 |
| Body, teks form | Inter | 16px | 400 |
| Label, caption | Inter | 13px | 500, sentence case |
| Angka besar (total, omset) | Inter, `tabular-nums` | 32 sampai 40px | 700 |
| Tabel padat | Inter, `tabular-nums` | 14px | 400 sampai 500 |

- Playfair Display **hanya** untuk judul dan brand. Angka dan data selalu Inter agar terbaca jelas.
- Semua nominal Rupiah pakai `tabular-nums`, rata kanan, format `Rp28.000` (tanpa desimal).
- Ukuran body minimal 16px. Tidak ada label huruf kapital semua kecuali di struk dan tiket dapur.

---

## 3. Spacing, Grid, Bentuk

- Skala spacing kelipatan 4px: `4 / 8 / 12 / 16 / 24 / 32 / 48 / 64`. Tidak ada angka di luar skala.
- **Target sentuh minimal 48x48px** (layar kasir dipakai jari, kadang dengan tangan basah atau bersarung).
- Radius **8px** untuk card, input, tombol. Modal 12px. Tidak ada radius di atas itu, kecuali badge pil (penuh).
- Pembeda card: border `line` 1px. Shadow hanya untuk elemen mengambang (modal, dropdown): `0 8px 24px rgba(59,42,32,0.12)`.
- Lebar konten dashboard maksimal 1280px, di tengah.

---

## 4. Komponen

### Tombol

| Jenis | Tampilan | Pakai untuk |
|---|---|---|
| Primer | Latar `walnut`, teks putih, tinggi 48px | Satu aksi utama per layar |
| Sekunder | Latar putih, border `walnut` 1.5px, teks `walnut` | Aksi kedua ("Kembali", "Tahan Pesanan") |
| Teks | Tanpa latar, teks `ink-soft`, hover `espresso` | Aksi minor |
| Bahaya | Latar putih, border dan teks `danger` | Batalkan item/pesanan |

Fokus keyboard: ring 2px `caramel` dengan offset 2px, selalu terlihat.

### Status badge

Selalu ikon + teks + warna. Bentuk pil, tinggi 28px, teks 13px.

| Status | Ikon (Lucide) | Warna | Teks |
|---|---|---|---|
| Order terbuka | `clock` | warning | Terbuka |
| Order lunas | `check-circle` | success | Lunas |
| Order batal | `x-circle` | danger | Batal |
| Cetak menunggu | `loader` | warning | Menunggu cetak |
| Cetak berhasil | `printer-check` | success | Tercetak |
| Cetak gagal | `printer-x` | danger | Gagal cetak |
| Stok menipis | `alert-triangle` | warning | Stok menipis |
| Stok habis | `ban` | danger | Habis |

### Banner kegagalan cetak (komponen kritis)

Muncul **permanen** di atas layar kasir selama ada job `failed`, tidak bisa ditutup sampai ditangani. Latar `danger-bg`, border kiri 4px `danger`, ikon `printer-x`.

```
[ikon]  Tiket dapur Makanan belum tercetak (Order A-007, Meja 12)
        Printer Dapur 1: tidak terhubung.           [ Cetak Ulang ]
```

Cek status polling tiap 5 detik. Tombol "Cetak Ulang" tombol primer dalam banner. Jika printer cadangan dipakai, tampil banner `warning` terpisah.

### Tabel

- Header: latar `ivory`, teks `espresso` 600, sentence case.
- Baris dipisah border `line` tipis, tanpa zebra.
- Kolom angka rata kanan.
- Seluruh baris bisa disentuh untuk membuka detail.

### Kartu menu (POS)

- Border `line` 1px, radius 8px, tinggi minimal 96px.
- Nama item 600, harga di bawahnya `tabular-nums` warna `ink-soft`.
- Sudah di keranjang: border `caramel` 2px dan badge jumlah `walnut` di pojok. Latar tidak diwarnai.
- Item habis: opacity 50%, badge "Habis", tidak bisa disentuh.

### Form

Label di atas input, input tinggi 48px, border `line`, fokus border `walnut` + ring `caramel`. Pesan error di bawah input dengan teks `danger` dan ikon `alert-circle`. Input angka uang memakai keypad numerik.

---

## 5. Layout Layar Kunci

### Login
Card putih di tengah, lebar maks 400px, latar halaman `ivory`. Nama brand dengan Playfair Display, satu garis `caramel` tipis di atas card. Username, password, tombol primer "Masuk". Tanpa ilustrasi.

### POS Kasir (layar utama)

```
+-------------------------------------------+------------------------+
| Kategori: Semua | Makanan | Minuman | ...  | Meja 12 - Dine-in      |
| [ Cari menu ]                              |------------------------|
|                                            | 2  Nasi Goreng  56.000 |
| +------+ +------+ +------+ +------+        |    tanpa pedas         |
| | item | | item | | item | | item |        | 1  Es Teh Manis  8.000 |
| +------+ +------+ +------+ +------+        |------------------------|
| +------+ +------+ +------+ +------+        | Total         Rp64.000 |
| | item | | item | | item | | item |        | [ Tahan ]  [ Bayar ]   |
| +------+ +------+ +------+ +------+        | [ Simpan & Cetak ]     |
+-------------------------------------------+------------------------+
```

Split sekitar 68/32. Panel kanan (`ivory`) berisi keranjang. Tombol primer **Simpan & Cetak** di pojok kanan bawah, posisi tetap supaya jempol hafal. Pembayaran memakai modal terpisah dengan keypad tunai dan tombol nominal cepat.

### Daftar order terbuka
Grid kartu per meja/antrian, tiap kartu menampilkan nomor, total, lama menunggu, dan badge status cetak. Urut dari yang paling lama.

### Dashboard Owner

```
+-----------+-----------+-----------+-----------+
| Pendapatan| Jumlah    | Rata-rata | Item      |
| hari ini  | order     | per order | terlaris  |
+-----------+-----------+-----------+-----------+
| Grafik omset 7 hari (garis walnut, titik caramel)  |
+----------------------------+----------------------+
| Pendapatan per kategori    | Stok menipis         |
+----------------------------+----------------------+
| Aktivitas kasir terbaru                           |
+---------------------------------------------------+
```

Kartu angka netral (putih, border `line`). Grafik: satu seri utama `walnut`, pembanding `caramel`; tanpa 3D, tanpa gradient. Selalu beri label sumbu dan tabel data alternatif.

### Panel Printer (Owner)
Daftar printer dengan status (online/offline, terakhir terlihat), tombol "Test print", pemetaan kategori ke printer, dan penanda printer cadangan.

### Shift
Dua langkah: buka shift (modal awal) dan tutup shift (hitung tunai, rekap otomatis, selisih ditampilkan jelas dengan warna sesuai tanda).

---

## 6. Desain Cetak (Struk dan Tiket Dapur)

Printer thermal 80mm, Font A, **48 karakter per baris**. Hitam-putih saja, tanpa emoji, tanpa karakter di luar CP437/CP858 yang didukung printer. Tebal dan ukuran ganda untuk elemen penting.

**Struk pelanggan**

```
================================================
                 NAMA RESTO
            Alamat singkat outlet
================================================
No    : A-20261118-007            Kasir: Sinta
Meja  : 12 (Dine-in)            18/11/26 12:41
------------------------------------------------
2 x Nasi Goreng Spesial    @28.000       56.000
    tanpa pedas
1 x Es Teh Manis            @8.000        8.000
------------------------------------------------
Subtotal                                 64.000
TOTAL                                    64.000
Tunai                                   100.000
Kembali                                  36.000
------------------------------------------------
          Terima kasih atas kunjungan Anda
================================================
```

**Tiket dapur** (tanpa harga, huruf besar, jenis pesanan dan meja ukuran ganda)

```
================================================
DAPUR - MAKANAN                    18/11 12:41
MEJA 12              DINE-IN              A-007
================================================
2   NASI GORENG SPESIAL
      >> TANPA PEDAS
1   AYAM BAKAR MADU
------------------------------------------------
Kasir: Sinta                            Batch 1
```

Varian cetak:

- **Tambahan:** baris judul `*** TAMBAHAN ***` dalam kotak, hanya item baru.
- **Batal:** judul `*** BATAL ***` ukuran ganda, nama item dicoret dengan awalan `X`.
- **Salinan:** struk dan tiket cetak ulang memuat `*** SALINAN ***` di atas dan bawah.
- Gagal potong kertas tidak boleh memotong teks: beri feed 4 baris sebelum perintah potong.

---

## 7. Prinsip Supaya Orang Tidak Bingung

1. **Satu aksi utama per layar.** Satu tombol walnut yang paling jelas.
2. **Posisi konsisten.** Tombol utama selalu di tempat yang sama di layar sejenis.
3. **Bahasa manusia.** "Simpan & Cetak", bukan "Submit". "Menunggu cetak", bukan "Pending".
4. **Konfirmasi jelas.** Setelah simpan atau bayar, tampil toast "Pesanan A-007 tersimpan. Struk dan tiket dikirim ke printer." Berhasil dan gagal dibedakan ikon serta warna.
5. **Keadaan kosong = ajakan.** "Belum ada pesanan terbuka." dengan tombol "Buat pesanan baru".
6. **Cegah salah ketuk.** Aksi destruktif (batal pesanan) meminta alasan; aksi tidak bisa diurungkan ditulis jelas di dialog.
7. **Kegagalan tidak boleh diam-diam.** Cetak gagal selalu terlihat (banner permanen), bukan hanya toast hilang sendiri.
8. **Cepat dulu.** Penambahan item satu ketukan; catatan item lewat chip cepat ("tanpa pedas", "less ice") yang bisa dikonfigurasi owner.

---

## 8. Yang Harus Dihindari

- Emoji dan ikon dekoratif di mana pun.
- Shadow lembut abu-abu di semua card (pakai border).
- Radius besar (16px ke atas) di semua elemen.
- Dua tombol primer dalam satu layar.
- Coklat gelap penuh sebagai latar halaman besar (memberatkan mata, merusak kesan lapang). Coklat gelap hanya untuk sidebar dan header.
- Animasi dekoratif. Gerakan hanya untuk umpan balik (toast, perubahan status) dan menghormati `prefers-reduced-motion`.
- Warna merah/hijau tanpa ikon dan teks.
- Teks kecil (di bawah 13px) untuk informasi penting.

---

## 9. Aksesibilitas (Wajib)

- Kontras teks minimal 4,5:1; periksa tiap kombinasi baru.
- Semua elemen interaktif punya focus state terlihat dan dapat dioperasikan keyboard (PC kasir).
- Target sentuh 48px; jarak antar target minimal 8px.
- Ikon yang berdiri sendiri wajib `aria-label`; badge status memakai teks, bukan hanya ikon.
- Banner kegagalan cetak memakai `role="alert"`; toast berhasil memakai `role="status"`.
- Mendukung zoom hingga 200% tanpa layout pecah.
