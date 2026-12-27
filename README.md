# Web Vulnerability Scanner

Pemindai celah keamanan aplikasi web dengan dashboard gelap, dibangun dengan Laravel 13, SQLite (WAL), Blade, Tailwind CSS, Alpine.js, dan Chart.js dari CDN. Tidak ada langkah build frontend.

> Pindai hanya aplikasi yang Anda miliki atau yang izin pengujiannya Anda pegang secara tertulis.

## Pemasangan

Kebutuhan: PHP 8.4 dengan ekstensi `curl`, `dom`, `intl`, `mbstring`, `openssl`, `pcntl`, `pdo_sqlite`, `sockets`, serta Composer.

```sh
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Seeder membuat akun `ADMIN_EMAIL`. Bila `ADMIN_PASSWORD` kosong, kata sandi acak ditampilkan sekali di terminal. Kata sandi awal wajib diganti saat login pertama.

Arahkan document root ke folder `public/`. Di produksi, setel `APP_ENV=production`, `APP_DEBUG=false`, dan `SESSION_SECURE_COOKIE=true`. Simpan cadangan `APP_KEY`: tanpa kunci itu, kredensial target tidak dapat didekripsi.

## Konfigurasi

| Variabel | Bawaan | Kegunaan |
| --- | --- | --- |
| `LAB_MODE` | `false` | Nilai awal mode lab, berlaku sampai sakelar di halaman Pengaturan pertama kali dipakai |
| `ADMIN_EMAIL`, `ADMIN_PASSWORD` | `amon@teslatech.my.id`, acak | Akun awal |
| `SCANNER_REQUESTS_PER_SECOND` | `5` | Batas laju per host, berlaku lintas worker |
| `SCANNER_CONCURRENT_SCANS` | `2` | Jumlah scan bersamaan; selalu maksimal satu per host |
| `SCANNER_MAX_REQUESTS` | `3000` | Batas request per scan |
| `SCANNER_REQUEST_TIMEOUT` | `10` | Batas waktu request dalam detik |
| `SCANNER_VERIFICATION_DAYS` | `90` | Masa berlaku verifikasi kepemilikan |
| `SCANNER_HEADLESS_BINARY` | kosong | Path Chrome/Chromium untuk menemukan halaman aplikasi JavaScript (SPA) dan memverifikasi DOM XSS (opsional) |

Pengaturan lain ada di `config/scanner.php`.

## Alur kerja

1. Tambahkan target, lalu buktikan kepemilikan lewat DNS TXT atau berkas di situs.
2. Centang pernyataan izin tertulis, pilih mode, dan mulai atau jadwalkan scan.
3. Tinjau temuan beserta bukti dan langkah perbaikannya.
4. Setelah memperbaiki, jalankan uji ulang per temuan atau scan baru. Status `Fixed (Verified)` hanya diberikan oleh pemeriksaan, tidak dapat dipilih manual.

| Mode | Yang dijalankan |
| --- | --- |
| Pasif | Crawl ringan (20 halaman), header, cookie, TLS, CORS, banner, pesan galat |
| Aktif | Crawl lengkap dengan robots.txt dan sitemap, berkas sensitif, probe XSS, SQLi, open redirect, path traversal, SSRF |
| Penuh | Keduanya |

Halaman yang dibangun dengan JavaScript (Inertia, React, Vue, dan sejenisnya) dirender dengan Chrome untuk menemukan tautan dan formulirnya, bila `SCANNER_HEADLESS_BINARY` disetel. Chrome berjalan tanpa login, jadi untuk halaman SPA di balik login, isi **URL awal** pada target. Endpoint yang hanya dipanggil lewat JavaScript (`fetch`/XHR) tidak ditemukan.

**Jeda** dapat dilanjutkan. **Hentikan** menyimpan hasil parsial tanpa skor. **Batalkan** langsung mengakhiri scan.

## Pengaman

- **Scope lock:** hanya host dan port target, ditambah pola regex opsional. Redirect tidak diikuti otomatis.
- **Anti-SSRF:** semua alamat hasil resolusi diperiksa, lalu cURL dikunci ke alamat itu agar DNS rebinding tidak berpengaruh. Metadata cloud dan link-local selalu diblokir, termasuk untuk lab. Target lab yang mengarah ke alamat publik ditolak.
- **Tanpa perubahan data:** formulir POST hanya diuji pada target lab. Tautan seperti logout dan hapus dilewati (`dangerous_url_pattern`).
- **Chrome:** hanya dapat menjangkau alamat dan port target, dan tidak pernah menerima kredensial. Request yang dibuat JavaScript halaman tidak ikut dihitung dalam batas laju dan batas request.
- **Circuit breaker:** lima kegagalan berturut-turut menjeda scan.
- **Kredensial:** dienkripsi, tidak dikirim lewat HTTP bila target memakai HTTPS, dan tidak dikirim bila sertifikat tidak valid (kecuali lab).
- **Bukti:** nilai yang tampak seperti rahasia disamarkan sebelum disimpan. Isi `.env` dan berkas sistem tidak pernah disimpan.

Semua akun memiliki hak yang sama dan dapat melihat semua target.

## Struktur direktori

```text
app/
├── Enums/                    Mode, status, fase, severity, confidence
├── Http/                     Controller, form request, middleware
├── Jobs/                     RunScanJob, RetestFindingJob, VerifyDomReflectionJob
├── Models/                   Target, Scan, Endpoint, Finding, AuditLog, User
└── Services/Scanner/
    ├── ScanEngine.php        Menjalankan fase scan dalam potongan waktu pendek
    ├── ScanLifecycle.php     Mulai, jeda, lanjut, henti, batal
    ├── Crawler.php           Tautan, formulir, robots.txt, sitemap.xml
    ├── FindingRetester.php   Uji ulang satu temuan
    ├── TargetVerifier.php    Bukti kepemilikan DNS dan berkas
    ├── Http/                 SsrfGuard, TargetScope, HostThrottle, ScanHttpClient
    ├── Passive/              PassiveScanner, analyzer, inspeksi TLS
    ├── Active/               ActiveScanner, probe, headless browser
    └── Support/              RuleCatalog, sanitasi bukti, deduplikasi, skor, diff
config/scanner.php            Batas dan pengaturan
resources/remediation/        Kamus perbaikan (Markdown) per jenis temuan
```

Aturan baru didaftarkan di `RuleCatalog` beserta berkas Markdown di `resources/remediation/`.

## Worker di VPS

Scan hanya berjalan bila worker aktif. Contoh di bawah memakai `/home/scanner/public_html` dan pengguna `scanner`. Worker dan PHP web harus dapat menulis ke folder `database/` dan `storage/`, karena SQLite WAL membuat berkas `-wal` dan `-shm`.

### systemd

`/etc/systemd/system/webvulnscanner@.service`

```ini
[Unit]
Description=Web Vulnerability Scanner worker %i
After=network-online.target
Wants=network-online.target

[Service]
User=scanner
Group=scanner.test
WorkingDirectory=/home/scanner/public_html
ExecStart=/usr/bin/php artisan queue:work --queue=default --sleep=3 --timeout=300 --max-time=3600 --memory=256
Restart=always
RestartSec=5
TimeoutStopSec=310
KillSignal=SIGTERM
UMask=0007
NoNewPrivileges=true
PrivateTmp=true
ProtectSystem=full

[Install]
WantedBy=multi-user.target
```

```sh
sudo systemctl daemon-reload
sudo systemctl enable --now webvulnscanner@1 webvulnscanner@2
journalctl -u 'webvulnscanner@*' -f
```

Dua worker sesuai dengan `SCANNER_CONCURRENT_SCANS=2`. Setelah memperbarui kode, jalankan `php artisan queue:restart`.

### Worker headless untuk DOM XSS (opsional)

Worker di atas sudah memakai Chrome untuk menemukan halaman. Worker ini hanya diperlukan untuk verifikasi DOM XSS setelah scan Aktif atau Penuh.

Setel `SCANNER_HEADLESS_BINARY=/usr/bin/google-chrome`, lalu salin unit di atas menjadi `webvulnscanner-headless.service` dengan perintah berikut. Jangan jalankan sebagai root.

```ini
ExecStart=/usr/bin/php artisan queue:work --queue=headless --sleep=5 --timeout=330 --max-time=3600
```

### Supervisor

`/etc/supervisor/conf.d/webvulnscanner.conf`

```ini
[program:webvulnscanner]
command=/usr/bin/php /home/scanner/public_html/artisan queue:work --queue=default --sleep=3 --timeout=300 --max-time=3600 --memory=256
process_name=%(program_name)s_%(process_num)02d
numprocs=2
user=scanner
umask=007
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=310
redirect_stderr=true
stdout_logfile=/home/scanner/public_html/storage/logs/worker.log
```

```sh
sudo supervisorctl reread && sudo supervisorctl update
```

`--timeout` harus lebih kecil dari `retry_after` di `config/queue.php` (360 detik).

## Uji coba di lab lokal

```sh
docker run --rm -d --name juice-shop -p 127.0.0.1:3000:3000 bkimminich/juice-shop
docker run --rm -d --name dvwa -p 127.0.0.1:4280:80 vulnerables/web-dvwa
```

Aktifkan mode lab di halaman **Pengaturan** (meminta kata sandi, langsung berlaku tanpa memulai ulang worker), tambahkan `http://127.0.0.1:3000/` atau `http://127.0.0.1:4280/` dengan profil lab, lalu jalankan mode Penuh. DVWA memerlukan cookie login, misalnya `PHPSESSID=...; security=low`. Juice Shop adalah SPA, jadi setel `SCANNER_HEADLESS_BINARY` lebih dulu. Nonaktifkan mode lab setelah selesai.

## Pengembangan

```sh
php artisan test --compact
vendor/bin/pint
```
