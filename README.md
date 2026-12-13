# Inventori Pro

Sistem manajemen inventori & gudang berbasis **PHP + MySQL** untuk perusahaan — multi-gudang,
pembelian (Purchase Order), transfer antar gudang, stock opname, kartu stok, batch & kedaluwarsa,
label barcode, laporan, dan audit trail. UI responsif (desktop & HP), mudah digunakan staf gudang,
tanpa framework — cukup PHP dan MySQL.

> **Status:** siap pakai untuk operasional internal perusahaan (data awal berisi contoh demo —
> ganti password & bersihkan data contoh sebelum dipakai sungguhan, lihat checklist produksi).

---

## Daftar Fitur

### Dashboard
- KPI: total produk, nilai persediaan (harga beli), stok menipis/reorder, batch kedaluwarsa ≤30 hari,
  PO terbuka, mutasi bulan ini.
- Grafik arus barang masuk/keluar 14 hari terakhir, daftar peringatan stok & kedaluwarsa,
  mutasi terakhir, PO terbuka, pencarian global produk/SKU/barcode dari topbar.

### Master Data
- **Produk**: SKU unik, barcode, kategori, satuan, harga beli/jual, stok min / titik pesan ulang /
  stok maks, lacak batch & kedaluwarsa, gudang utama, foto produk (upload JPG/PNG/WebP maks 2 MB),
  aktif/nonaktif, **impor CSV** (dengan template) & **ekspor CSV**, status stok otomatis
  (Kosong/Menipis/Rendah/Aman), stok per gudang pada daftar.
- **Kategori, Satuan, Gudang/Lokasi, Supplier, Pelanggan/Departemen**: CRUD lengkap dengan
  pencarian, pagination, validasi unik, proteksi penghapusan bila masih direferensikan data lain
  (gunakan Nonaktifkan).

### Transaksi Gudang (stok selalu tercatat di kartu stok)
- **Barang Masuk**: penerimaan manual/pembelian, batch & kedaluwarsa terpisah, harga beli per transaksi.
- **Barang Keluar**: penjualan/pemakaian internal/produksi/penghapusan, tujuan pelanggan/departemen —
  sistem **menolak bila stok gudang kurang** (tidak pernah negatif), pengurangan batch FEFO otomatis.
- **Transfer Antar Gudang**: Draft → Dikirim (stok asal −) → Diterima (stok tujuan +). Terlacak penuh.
- **Stock Opname**: sesi per gudang → hitung fisik vs sistem → selisih → persetujuan manajer →
  penyesuaian otomatis ke kartu stok. Operator tidak bisa menyetujui opname sendiri.
- **Kartu Stok & Mutasi**: buku besar pergerakan (sebelum → sesudah, pengguna, referensi dokumen),
  filter produk/gudang/jenis/periode, ekspor CSV.

### Pembelian (Purchase Order)
- PO bernomor otomatis (`PO/YYYYMM/0001`) dengan item multi-baris & total berjalan.
- Alur: Draft → Dikirim → **Penerimaan sebagian/penuh** (stok gudang tujuan bertambah otomatis,
  status PO ter-update) → Dibatalkan (hanya bila belum ada penerimaan).
- **Cetak PO** siap kirim ke supplier (termasuk PDF via dialog cetak browser).

### Laporan & Label
- Ringkasan: nilai & komposisi persediaan per kategori dan per gudang.
- **Stok menipis & rekomendasi pesan ulang** (saran jumlah + estimasi biaya).
- **Nilai persediaan** per produk, **arus masuk/keluar** per periode & per gudang,
  **kedaluwarsa** (7/30/90 hari/1 tahun), **PO outstanding** beserta sisa item.
- Semua laporan dapat **diekspor ke CSV** (format titik-koma, ramah Excel Indonesia).
- **Label barcode Code-39**: pilih produk (atau dari daftar Produk) → cetak label berisi nama,
  SKU, barcode, dan harga jual. Dapat dipindai scanner/kamera HP.

### Sistem & Keamanan
- Login sesi aman (HttpOnly, SameSite, regenerasi ID), password **bcrypt** (`password_hash`),
  token **CSRF** pada semua form POST, query PDO terparameterisasi (anti SQL injection),
  output di-encode (anti XSS).
- **RBAC 4 peran**: Administrator (penuh) · Manajer Gudang (operasional + laporan/audit +
  persetujuan) · Operator Gudang (transaksi harian) · Viewer (hanya lihat).
- **Audit log** seluruh aksi penting (login, CRUD, mutasi, PO, transfer, opname, user) — dapat dicari & diekspor.
- Pengaturan identitas perusahaan, ganti password mandiri, notifikasi stok menipis (lencana di menu & dashboard).

---

## Teknologi

| Komponen | Pilihan |
|---|---|
| Bahasa | PHP ≥ 8.1 (diuji di PHP 8.5) |
| Database | **MySQL 8 / MariaDB 10.6+** via PDO (`pdo_mysql`), InnoDB, utf8mb4 |
| Frontend | HTML/CSS/JS vanilla (tanpa CDN — tetap jalan offline di jaringan kantor) |
| Server web | Apache (XAMPP/shared hosting), Nginx+PHP-FPM, atau server bawaan PHP |

Tidak ada dependency Composer/npm yang perlu diunduh — deploy cukup menyalin folder.

---

## Instalasi

### 1. Siapkan MySQL & file `.env`

Di XAMPP/Laragon: aktifkan MySQL, buat database (atau biarkan installer membuatnya bila user
Anda berhak — user `root` XAMPP bisa). Di cPanel: buat database & user lewat menu *MySQL Databases*,
catat nama/username/password-nya.

```bash
cp .env.example .env
# lalu edit .env:
# DB_HOST=127.0.0.1  DB_PORT=3306  DB_NAME=inventori_pro  DB_USER=root  DB_PASS=
```

> `.env` berisi kredensial database — **jangan pernah commit file ini** (sudah masuk `.gitignore`).
> Di produksi, batasi hak baca file: `chmod 600 .env`.

### 2. Jalankan installer (satu kali)

Browser: buka `http://host-aplikasi/install.php` — atau terminal:

```bash
php install.php
```

Installer membuat (bila belum ada) database, 18 tabel, dan data awal contoh.
Installer web **otomatis menolak berjalan lagi** bila database sudah berisi user (aman).
Di hosting publik, **hapus `install.php` dari server setelah instalasi selesai**.

### 3. Jalan lokal (pengembangan/uji coba)

```bash
php -S localhost:8000
# buka http://localhost:8000
```

### 4. Docker (alternatif)

Password database **tidak disimpan di `docker-compose.yml`** — isi dulu di file `.env`
(`DB_PASS` dan `MYSQL_ROOT_PASSWORD` yang kuat; Compose membaca `.env` yang sama),
lalu:

```bash
docker compose up -d --build
# buka http://localhost:8080/install.php lalu http://localhost:8080
```

### 5. Impor manual via phpMyAdmin (alternatif installer)

Buat database kosong, impor `database/schema.sql`, sambungkan `.env`, lalu jalankan
`php install.php` untuk mengisi data awal (skema yang sama persis).

---

## Akun Awal (DATA CONTOH)

| Username | Password | Peran |
|---|---|---|
| `admin` | `admin123` | Administrator — **ganti segera setelah login pertama** |
| `manager` | `manager123` | Manajer Gudang |
| `operator` | `operator123` | Operator Gudang |
| `viewer` | `viewer123` | Viewer (baca saja) |

Data contoh: PT Nusantara Sejahtera, 2 gudang (Jakarta & Surabaya), 3 supplier,
16 produk (ATK, elektronik, furnitur, kebersihan, bahan produksi), stok awal,
mutasi 14 hari, dan 1 PO terbuka — berguna untuk langsung mencoba semua menu.

---

## Checklist Produksi (Penting)

- [ ] Ganti **semua** password akun awal (menu Profil / Manajemen User).
- [ ] Hapus data contoh yang tidak perlu (produk/supplier/gudang contoh) dari menu masing-masing,
      atau mulai dari database kosong dengan menjalankan installer tanpa data contoh.
- [ ] Set `APP_DEBUG=false` dan `APP_ENV=production` pada `.env`.
- [ ] Pasang **HTTPS** (Let's Encrypt / sertifikat hosting) — cookie sesi otomatis `Secure` bila HTTPS.
- [ ] User database aplikasi khusus (bukan root) dengan hak hanya pada database aplikasi.
- [ ] Folder `uploads/products/` dapat ditulis server web (`chmod 775`), file `uploads/products/.htaccess` mencegah eksekusi kode.
- [ ] Hapus `install.php` dari server publik setelah instalasi.
- [ ] Jadwalkan backup database + uji restore, contoh cron VPS:
      `mysqldump -u USER -pPASS inventori_pro | gzip > /backup/inventori-$(date +\%F).sql.gz`
- [ ] Uji alur bisnis tim: PO → penerimaan → opname → laporan nilai untuk akuntansi.

---

## Struktur Project

```
inventori-pro/
├── index.php            # Front controller & routing halaman (?page=...)
├── install.php          # Installer MySQL (web/CLI, sekali jalan)
├── config.php           # Pembaca .env & konstanta aplikasi
├── .env.example         # Contoh konfigurasi (salin menjadi .env)
├── app/
│   ├── db.php           # Koneksi PDO MySQL
│   ├── schema.php       # DDL 18 tabel + seed data awal
│   ├── stock.php        # Mesin mutasi stok transaksional (FEFO, kartu stok)
│   ├── auth.php         # Sesi & login
│   ├── helpers.php      # CSRF, flash, format Rp/tanggal, CSV, barcode Code-39
│   └── layout.php       # Sidebar/topbar/footer & routing menu per peran
├── pages/               # Satu file per halaman (dashboard, produk, PO, opname, ...)
├── assets/css|js/       # Tampilan modern responsif & interaksi UI
├── database/schema.sql  # Dump skema MySQL untuk impor manual phpMyAdmin
├── uploads/products/    # Foto produk hasil upload (tidak ter-commit)
├── Dockerfile / docker-compose.yml
└── .htaccess            # Apache: indeks mati, .env terlindungi
```

## Alur Bisnis Singkat

1. **Master**: buat kategori/satuan/gudang/supplier → tambah produk (SKU, harga, batas stok, aktifkan lacak batch bila perlu).
2. **Pembelian**: buat PO → kirim → terima barang (pilih gudang + batch) → stok bertambah.
   Barang tanpa PO dicatat lewat **Barang Masuk**.
3. **Operasional**: Barang Keluar untuk penjualan/pemakaian; **Transfer** untuk antar gudang.
4. **Kontrol**: **Stock Opname** berkala → manajer menyetujui → stok sistem = fisik,
   selisih tercatat. Pantau **Laporan → Stok Menipis** untuk pesan ulang.
5. **Akuntansi**: ekspor Laporan Nilai Persediaan & Kartu Stok ke CSV.

## Troubleshooting

| Gejala | Penyebab & Solusi |
|---|---|
| Halaman "Database MySQL belum siap" | MySQL belum aktif, database belum dibuat, atau `.env` salah. Perbaiki `.env`, lalu buka `install.php`. |
| `SQLSTATE[HY000] [1045] Access denied` | Username/password `.env` tidak cocok dengan user MySQL. Di XAMPP bawaan: user `root`, password kosong. |
| Installer web tertolak "sudah terpasang" | Normal — database sudah berisi user. Kosongkan database lewat phpMyAdmin bila ingin memasang ulang dari nol (backup dulu!). |
| Foto produk tidak tampil | Pastikan `uploads/products/` writable oleh server web (`chmod 775 uploads/products`). |
| Ekspor CSV terbuka berantakan di Excel | File memakai pemisah `;` + BOM UTF-8; buka dengan Excel/ LibreOffice akan terbaca benar. Jangan ubah ekstensi menjadi `.xlsx`. |
| Lupa password admin | Admin lain dapat me-reset lewat Manajemen User. Bila tersisa satu admin: di phpMyAdmin, ubah `password_hash` user tersebut dengan hash bcrypt baru (generate via `php -r "echo password_hash('Baru12345', PASSWORD_DEFAULT);"`) — atau gunakan baris CLI `php -r` serupa. |

## Lisensi & Penggunaan

Inventori Pro dilisensikan di bawah **Apache License 2.0** — lihat file
[`LICENSE`](LICENSE) dan [`NOTICE`](NOTICE). Anda bebas memakai, mengubah, dan
mendistribusikan (termasuk untuk keperluan komersial) dengan menyertakan salinan
lisensi dan atribusi; perangkat lunak disediakan apa adanya tanpa garansi.

Selalu sesuaikan data contoh, identitas perusahaan (menu Pengaturan), dan
kebijakan stok perusahaan Anda sebelum go-live.
