<p align="center">
  <img src="public/logo.png" width="128" alt="Logo Mal Bali Galeria">
</p>

<h1 align="center">SIK Mal Bali Galeria</h1>

<p align="center">
  Sistem operasional perizinan untuk aktivitas loading dan unloading, pekerjaan kontraktor, serta event di Mal Bali Galeria.
</p>

## Tentang SIK

SIK menyediakan jalur pengajuan publik, review berdasarkan divisi, pencatatan keputusan, penerbitan surat izin dengan QR, dan verifikasi di gate. Pemohon tidak memerlukan akun. Mereka melacak permohonan menggunakan nomor izin atau tautan privat sesuai jenis izinnya.

Staf menggunakan ruang kerja sesuai tanggung jawabnya:

- Tenant Relationship memeriksa izin loading dan kategori pekerjaan yang menjadi tanggung jawabnya.
- Engineering memeriksa pekerjaan teknis serta menentukan kebutuhan security deposit.
- Event Promotion memeriksa izin event dan kategori pekerjaan terkait event.
- Finance memverifikasi bukti pembayaran security deposit.
- Secretary melihat catatan lintas alur tanpa mengambil keputusan izin.
- Security memantau izin aktif dan aktivitas gate.
- Petugas scanner memverifikasi QR dan mencatat check-in, check-out, atau bukti kegiatan.
- Admin mengelola akun, konfigurasi operasional, komunikasi, keamanan, audit, dan pemulihan.

## Alur operasional

1. Pemohon mengisi formulir publik dan menerima nomor izin atau tautan status privat.
2. Sistem mengarahkan permohonan ke divisi yang bertanggung jawab.
3. Validator menyetujui, menolak, atau meminta revisi. Untuk pekerjaan tertentu, Engineering dan Finance menangani security deposit sebelum keputusan akhir.
4. Permohonan yang disetujui menghasilkan surat PDF dengan identitas dokumen dan QR verifikasi.
5. Security memindai QR di gate untuk memeriksa status dan masa berlaku izin sebelum mencatat aktivitas akses.

SIK menangani tiga alur izin:

- Loading dan unloading mencatat tenant, penanggung jawab, jadwal pergerakan, barang, kendaraan, serta bukti kegiatan di gate.
- Izin kerja mencatat kontraktor, pekerja, lokasi, jadwal, kategori pekerjaan, kebutuhan operasional, dan proses security deposit bila diperlukan.
- Izin event mencatat penyelenggara, lokasi, jadwal, kebutuhan event, dan surat loading tambahan bila diminta.

## Teknologi

| Area | Teknologi |
| --- | --- |
| Backend | PHP 8.2+, Laravel 12 |
| Antarmuka | Blade, Tailwind CSS 4, Vite |
| Realtime dan proses latar | Laravel Reverb, queue Laravel |
| Dokumen | DomPDF, Simple QR, PHPWord, converter LibreOffice opsional |
| Scanner gate | jsQR, Leaflet |
| Penyimpanan lokal | SQLite, database queue, database cache, database session |

## Menyiapkan lingkungan lokal

Prasyarat:

- PHP 8.2 atau lebih baru beserta ekstensi SQLite.
- Composer.
- Node.js dan npm.

Clone repository, masuk ke direktorinya, lalu jalankan:

```bash
composer install
php -r "file_exists('.env') || copy('.env.example', '.env');"
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
php artisan key:generate
php artisan migrate
npm install
npm run build
```

Nilai awal untuk database, queue, cache, session, Reverb, email, backup, dan pemindaian malware tersedia di [`.env.example`](.env.example). Jangan menyimpan secret produksi di repository.

## Menjalankan aplikasi

```bash
composer run dev
```

Perintah tersebut menjalankan server Laravel, queue listener, log viewer, Vite, dan Reverb secara bersamaan. Aplikasi lokal menggunakan URL yang ditentukan oleh `APP_URL`.

Scheduler diperlukan untuk proses berkala. Jalankan pada terminal terpisah bila alur yang diuji bergantung pada scheduler:

```bash
php artisan schedule:work
```

## Pengujian

Jalankan seluruh test aplikasi:

```bash
composer test
```

Periksa build frontend sebelum mengirim perubahan antarmuka:

```bash
npm run build
```

Skenario pengujian beban dan perlindungan agar tidak salah menargetkan domain produksi dijelaskan dalam [panduan load testing](tests/load/README.md).

## Dokumentasi operasional

| Topik | Dokumen |
| --- | --- |
| Deployment dan preflight produksi | [Deployment Production](docs/production-deployment.md) |
| Backup terenkripsi dan pemulihan | [Backup dan Pemulihan](docs/backup-recovery.md) |
| Rotasi kunci dan kredensial | [Rotasi Kredensial Production](docs/credential-rotation.md) |
| Retensi dokumen sensitif | [Retensi Dokumen Sensitif](docs/document-retention.md) |
| Pemindaian malware upload | [Pemindaian Malware Dokumen](docs/malware-scanning.md) |
| Watermark dokumen sensitif | [Watermark Dokumen Sensitif](docs/sensitive-document-watermark.md) |
| Layanan converter DOCX dan PDF | [MBG Document Converter](deploy/document-converter/README.md) |
| Monitoring eksternal | [Uptime Kuma](deploy/uptime-kuma/README.md) |
| Penguatan sistem | [Roadmap Penguatan Sistem Perizinan](docs/system-hardening-roadmap.md) |

## Catatan keamanan

SIK membatasi ruang kerja berdasarkan peran, memakai signed URL atau token berentropi tinggi untuk akses tertentu, melindungi formulir dengan CSRF, dan mencatat integritas dokumen resmi. Kontrol tersebut adalah bagian dari implementasi aplikasi dan bukan klaim sertifikasi keamanan atau jaminan bahwa sistem bebas risiko.
