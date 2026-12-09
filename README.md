<div align="center">
  <img src="public/favicon.svg" alt="SimPaket Logo" width="64" height="64" />
  <h1>SimPaket</h1>
  <p>
    <strong>Sistem Manajemen Paket Kegiatan, Pengadaan, Distribusi &amp; BAST</strong>
  </p>

  <p>
    <img src="https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP 8.2+" />
    <img src="https://img.shields.io/badge/MySQL-8.0%20%2F%20MariaDB%2011-4479A1?style=flat-square&logo=mysql&logoColor=white" alt="MySQL / MariaDB" />
    <img src="https://img.shields.io/badge/Tailwind_CSS-v3-38B2AC?style=flat-square&logo=tailwind-css&logoColor=white" alt="Tailwind CSS" />
    <img src="https://img.shields.io/badge/Docker-Coolify_Ready-2496ED?style=flat-square&logo=docker&logoColor=white" alt="Docker Ready" />
  </p>

  <p>
    <a href="#tampilan-aplikasi">Tampilan</a> &bull;
    <a href="#fitur-utama">Fitur</a> &bull;
    <a href="#instalasi-cepat">Instalasi</a> &bull;
    <a href="#sync-database-online--lokal">Sync DB</a> &bull;
    <a href="#deployment">Deploy</a>
  </p>
</div>

---

**SimPaket** adalah aplikasi web ringan berbasis Native PHP MVC untuk mengelola siklus pengadaan barang/jasa secara terpusat — mulai dari kontrak &amp; perhitungan pajak (DPP, PPh/Pasal, Fee Admin), spesifikasi item, pemesanan toko, distribusi per tujuan, hingga BAST dan kolaborasi lintas perusahaan.

---

## Tampilan Aplikasi

> Letakkan file screenshot di folder `docs/screenshots/` untuk menampilkannya di sini.

<table>
  <tr>
    <td align="center" width="50%">
      <img src="docs/screenshots/dashboard.png" alt="Dashboard Keuangan" width="100%" /><br />
      <sub><strong>Dashboard Keuangan &amp; Grafik</strong></sub>
    </td>
    <td align="center" width="50%">
      <img src="docs/screenshots/paket-kegiatan.png" alt="Daftar Paket Kegiatan" width="100%" /><br />
      <sub><strong>Daftar Paket &amp; Live Progress Ring</strong></sub>
    </td>
  </tr>
  <tr>
    <td align="center" width="50%">
      <img src="docs/screenshots/order-distribusi.png" alt="Popup Order & Distribusi" width="100%" /><br />
      <sub><strong>Popup Order &amp; Analisa Distribusi Per Tujuan</strong></sub>
    </td>
    <td align="center" width="50%">
      <img src="docs/screenshots/kolaborasi-tujuan.png" alt="Kolaborasi & Cetak Label" width="100%" /><br />
      <sub><strong>Kolaborasi Lintas Perusahaan &amp; Label A6</strong></sub>
    </td>
  </tr>
</table>

---

## Fitur Utama

| Modul | Ringkasan |
| :--- | :--- |
| **Paket Kegiatan** | Kelola nilai kontrak, pagu nego, DPP (-11%), skema potongan pasal &amp; admin, tag, serta live progress ring (`Order`, `Dist`, `Dok`, `BAST`). |
| **Item &amp; Pemesanan** | Katalog spesifikasi teknis, batas limit belanja otomatis per item, multi-ongkir, pengelompokan order per tujuan, dan rute pengiriman (`Rumah / Gudang / Tujuan`). |
| **Distribusi &amp; BAST** | Analisa distribusi per tujuan, pelacakan status tiba, upload dokumentasi foto, serta cetak BAST satuan/massal &amp; label pengiriman A6. |
| **Group &amp; Delegasi** | Pengelompokan paket per program/dinas dan pembagian akses kelola spesifik per paket maupun per group. |
| **Kolaborasi &amp; Monitoring** | Konsolidasi paket lintas perusahaan dalam satu ruang kerja, analisa pengiriman gabungan per sekolah/lokasi, dan halaman monitoring publik. |
| **Multi-Perusahaan** | Dukungan multi-perusahaan lengkap dengan logo, kop surat, stempel, dan tanda tangan digital per entitas. |

---

## Tech Stack

- **Backend**: Native PHP 8.2+ (MVC ringan, PDO Prepared Statements)
- **Database**: MySQL 8.0 / MariaDB 11
- **Frontend**: Tailwind CSS v3 (`public/css/app.min.css`), Chart.js, Ionicons 7
- **Infra**: Docker &amp; Docker Compose (siap deploy di Coolify)

---

## Instalasi Cepat

```bash
# 1. Clone repository
git clone https://github.com/arielthekillers/proledger.git simpaket
cd simpaket

# 2. Konfigurasi environment
cp .env.example .env
# Sesuaikan DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD

# 3. Import skema database
mysql -u root -p proledger < database/proledger_production.sql

# 4. Jalankan local server
php -S localhost:8000 -t public
```

Buka `http://localhost:8000` di browser.

---

## Sync Database Online &rarr; Lokal

Untuk menyamakan database lokal dengan server produksi tanpa ekspor/impor manual:

1. Pastikan `SYNC_API_URL` di `.env` mengarah ke server online (dan opsional `SYNC_API_KEY`).
2. Jalankan local server, lalu buka `http://localhost:8000/sync_from_online.php`.
3. Klik **Sync Database Sekarang**.

---

## Deployment

Siap dijalankan dengan Docker / **Coolify**:

1. Hubungkan repository ini sebagai **Application** baru (otomatis mendeteksi `Dockerfile`).
2. Tambahkan volume persisten:
   ```text
   simpaket_uploads:/var/www/html/public/uploads
   ```
3. Isi Environment Variables sesuai `.env.example`, lalu **Deploy**.

---

<div align="center">
  <sub>&copy; 2026 <strong>SimPaket</strong> by <a href="https://sintesacorp.id">Sintesa Corp</a></sub>
</div>
