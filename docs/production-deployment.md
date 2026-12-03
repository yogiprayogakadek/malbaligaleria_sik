# Deployment Production

## Konfigurasi wajib

Pastikan nilai berikut tersedia di `.env` production. Jangan menyimpan secret asli di repository.

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://sik.malbaligaleria.com
APP_TRUSTED_HOSTS=sik.malbaligaleria.com
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
HTTP_SECURITY_HEADERS_ENABLED=true
HTTP_CSP_ENABLED=true
HTTP_CSP_REPORT_ONLY=false
HTTP_HSTS_ENABLED=true
QUEUE_CONNECTION=database
BROADCAST_CONNECTION=reverb
REVERB_ALLOWED_ORIGINS=https://sik.malbaligaleria.com
AUDIT_CHAIN_KEY=base64-key-khusus-minimal-32-byte
```

`APP_TRUSTED_HOSTS` hanya berisi hostname tanpa `https://` dan tanpa path. Pisahkan dengan koma bila aplikasi memang dilayani melalui lebih dari satu hostname. Jangan aktifkan `HTTP_HSTS_INCLUDE_SUBDOMAINS` atau `HTTP_HSTS_PRELOAD` sebelum seluruh subdomain dipastikan selalu menggunakan HTTPS.

Backup terenkripsi dan pemindaian malware menghasilkan peringatan bila belum diaktifkan. Keduanya sebaiknya aktif sebelum sistem menerima data pemohon sebenarnya.

Form bukti penyelesaian izin kerja menerima maksimal lima lampiran, masing-masing 5 MB. Periksa pengaturan PHP yang menerima permintaan web, misalnya konfigurasi pool PHP-FPM situs. Tetapkan `upload_max_filesize` minimal `5M`, `post_max_size` minimal `30M`, dan `max_file_uploads` minimal `5`. Tetapkan batas body permintaan di setiap reverse proxy minimal 30 MB.

Setelah deploy, uji unggahan dua gambar dari halaman status izin uji, termasuk satu gambar berukuran di atas 2 MB dan di bawah 5 MB. Jika muncul galat, cocokkan `X-Request-ID` respons dengan `request_id` di log aplikasi. Kode PHP 1 atau 2 menunjukkan batas ukuran per file, 3 menunjukkan unggahan terputus, dan 6 atau 7 mengarah ke direktori sementara atau izin tulis. Jika respons berstatus 413, periksa batas body pada PHP dan reverse proxy.

Buat `AUDIT_CHAIN_KEY` sebelum menjalankan migration rantai audit:

```bash
php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
```

Simpan nilai ini sebagai secret dan sertakan dalam backup konfigurasi. Jangan mengganti atau menghapusnya setelah audit log terbentuk karena seluruh riwayat akan gagal diverifikasi. Kunci ini sengaja dipisahkan dari `APP_KEY` agar rotasi kunci aplikasi tidak merusak rantai audit.

## Preflight manual

Sebelum migration, izinkan preflight melaporkan migration tertunda sebagai peringatan:

```bash
php artisan app:preflight --before-migrate
```

Setelah migration, gunakan mode ketat. Command keluar dengan kode gagal bila masih ada migration tertunda atau konfigurasi penting tidak aman.

```bash
php artisan app:preflight
php artisan audit:verify
```

## Script deployment

Script tidak menjalankan `git pull` agar perubahan sumber tetap diperiksa oleh operator. Setelah mengambil commit yang diinginkan, jalankan:

```bash
cd /var/www/sik
git pull --ff-only origin main
chmod +x scripts/deploy-production.sh
APP_DIR=/var/www/sik scripts/deploy-production.sh
```

Script memasang dependency production, membangun aset, menjalankan preflight awal, mengaktifkan maintenance mode, menjalankan migration, membuat cache aplikasi, menjalankan preflight ketat, me-restart queue worker, lalu membuka aplikasi kembali. Bila salah satu tahap gagal setelah maintenance mode aktif, trap akan membuka aplikasi kembali agar tidak tertinggal dalam mode maintenance.

Gunakan `SKIP_ASSET_BUILD=1` hanya bila aset sudah dibangun oleh pipeline terpisah:

```bash
SKIP_ASSET_BUILD=1 APP_DIR=/var/www/sik scripts/deploy-production.sh
```

Supervisor atau systemd tetap harus menjaga proses berikut berjalan:

```bash
php artisan queue:work --sleep=3 --tries=3 --timeout=120
php artisan schedule:work
php artisan reverb:start --host=127.0.0.1 --port=8080
```

Untuk memantau scheduler dan queue dari layanan eksternal, buat token acak minimal 32 karakter:

```env
MONITORING_HEALTH_TOKEN=isi-dengan-token-acak-yang-panjang
```

Layanan monitoring dapat memanggil `GET /health/operations` dengan header `Authorization: Bearer <token>`. Respons `503` berarti heartbeat scheduler, queue, atau pemeriksaan SLA terlambat. Pemeriksaan SLA dijalankan setiap lima menit dan dianggap terlambat setelah delapan menit.

Paket deployment dan langkah konfigurasi Uptime Kuma tersedia di `deploy/uptime-kuma/README.md`. Monitor harus berjalan pada CT atau host terpisah agar tetap dapat memberi peringatan saat server aplikasi mati.

Sebelum perubahan kapasitas atau integrasi besar masuk production, jalankan skenario staging pada `tests/load/README.md`. Script memiliki blokir domain production dan memakai Timeline Proses untuk membantu menemukan langkah yang lambat.

Setiap halaman error menampilkan request ID. Gunakan nilai tersebut untuk mencari request terkait pada `storage/logs/laravel.log` tanpa meminta pengguna mengirim detail teknis atau screenshot stack trace.

## Reset data sebelum go-live

Fitur reset produksi disembunyikan secara default. Jalankan hanya dalam maintenance window setelah pengajuan publik ditutup dan queue worker dihentikan. Pastikan backup terenkripsi telah dikonfigurasi dan berhasil diuji, lalu aktifkan sementara:

```env
PRODUCTION_DATA_RESET_ENABLED=true
PRODUCTION_DATA_RESET_RATE_LIMIT_ENABLED=true
PRODUCTION_DATA_RESET_RATE_LIMIT_ATTEMPTS=3
PRODUCTION_DATA_RESET_RATE_LIMIT_MINUTES=10
```

Jalankan `php artisan config:cache`, buka **Admin > Manajemen Data**, lalu gunakan bagian **Reset data untuk go-live**. Sistem membuat serta memverifikasi backup terenkripsi sebelum transaksi penghapusan dimulai. Reset hanya dapat berhasil satu kali dan dicatat pada audit log.

Limiter dapat dimatikan sementara dengan `PRODUCTION_DATA_RESET_RATE_LIMIT_ENABLED=false`. Gunakan hanya selama maintenance window karena perlindungan frasa, kata sandi, 2FA, execution lock, dan reset satu kali tetap aktif. Jalankan kembali `php artisan config:cache` setiap kali nilai environment diubah.

Setelah jumlah data terhapus, nama backup, dan integritas audit diverifikasi, ubah kembali flag menjadi `false`, jalankan `php artisan config:cache`, lalu aktifkan kembali queue worker dan pengajuan publik.
