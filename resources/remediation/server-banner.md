Nomor versi memudahkan penyerang mencocokkan server dengan celah yang sudah diketahui. Menyembunyikannya bukan pengganti pembaruan.

### Nginx

```nginx
server_tokens off;
```

### Apache

```apache
ServerTokens Prod
ServerSignature Off
Header unset X-Powered-By
```

### PHP (`php.ini`)

```ini
expose_php = Off
```

Pastikan pula versi yang terdeteksi masih menerima pembaruan keamanan.
