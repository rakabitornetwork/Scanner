Stack trace dan pesan galat membocorkan jalur berkas, struktur kode, kueri, bahkan kredensial.

### PHP (`php.ini`)

```ini
display_errors = Off
log_errors = On
```

### Laravel (`.env`)

```ini
APP_ENV=production
APP_DEBUG=false
```

Jalankan `php artisan config:cache` setelahnya. Tampilkan halaman galat umum dengan nomor referensi, simpan rinciannya hanya di log server, dan perbaiki penyebab galat yang terlihat pada bukti.
