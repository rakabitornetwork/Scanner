Sertifikat yang tidak valid membuat pengunjung tidak dapat membedakan server asli dari penyerang.

### Langkah

1. Terbitkan ulang sertifikat dari CA tepercaya yang mencakup semua nama host.
2. Sajikan rantai lengkap (`fullchain.pem`), bukan hanya sertifikat server.
3. Otomatiskan perpanjangan dan pantau masa berlakunya.

```sh
certbot --nginx -d contoh.id -d www.contoh.id
certbot renew --dry-run
```

### Nginx

```nginx
ssl_certificate     /etc/letsencrypt/live/contoh.id/fullchain.pem;
ssl_certificate_key /etc/letsencrypt/live/contoh.id/privkey.pem;
```

Periksa hasilnya dengan `openssl s_client -connect contoh.id:443 -servername contoh.id`.
