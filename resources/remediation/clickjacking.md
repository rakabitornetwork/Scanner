Tanpa pembatasan, situs lain dapat memuat halaman ini dalam iframe tersembunyi dan mengelabui pengguna agar mengeklik tombolnya.

### Nginx

```nginx
add_header Content-Security-Policy "frame-ancestors 'self'" always;
add_header X-Frame-Options "SAMEORIGIN" always;
```

### Apache

```apache
Header always set Content-Security-Policy "frame-ancestors 'self'"
Header always set X-Frame-Options "SAMEORIGIN"
```

Bila sudah ada CSP, tambahkan `frame-ancestors` ke kebijakan itu, bukan membuat header kedua. Gunakan `'none'` bila halaman tidak pernah perlu di-embed.
