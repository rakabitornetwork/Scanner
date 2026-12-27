HSTS memerintahkan browser selalu memakai HTTPS, sehingga pengunjung tidak dapat diturunkan ke HTTP oleh penyerang di jaringan.

### Langkah

1. Pastikan seluruh situs berfungsi lewat HTTPS.
2. Mulai dengan `max-age` pendek (misalnya 300), lalu naikkan ke satu tahun.
3. Tambahkan `includeSubDomains` hanya bila semua subdomain sudah HTTPS.

### Nginx

```nginx
add_header Strict-Transport-Security "max-age=31536000" always;
```

### Apache

```apache
Header always set Strict-Transport-Security "max-age=31536000"
```
