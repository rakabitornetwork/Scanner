Tanpa `nosniff`, browser dapat menebak tipe berkas dan menjalankan unggahan pengguna sebagai skrip.

### Nginx

```nginx
add_header X-Content-Type-Options "nosniff" always;
```

### Apache

```apache
Header always set X-Content-Type-Options "nosniff"
```

Pastikan juga setiap respons mengirim `Content-Type` yang benar.
