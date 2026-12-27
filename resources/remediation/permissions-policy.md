Header ini mematikan fitur browser yang tidak dipakai, sehingga skrip pihak ketiga tidak dapat memintanya.

### Nginx

```nginx
add_header Permissions-Policy "camera=(), microphone=(), geolocation=()" always;
```

### Apache

```apache
Header always set Permissions-Policy "camera=(), microphone=(), geolocation=()"
```

Hapus dari daftar fitur yang memang dibutuhkan aplikasi.
