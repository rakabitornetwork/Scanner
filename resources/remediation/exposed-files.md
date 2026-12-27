Berkas ini dapat diunduh siapa saja. Anggap semua rahasia di dalamnya **sudah bocor**.

### Segera

1. Blokir akses atau hapus berkasnya dari document root.
2. Ganti semua kredensial di dalamnya: kata sandi basis data, API key, dan kunci aplikasi. Untuk `.git`, periksa juga riwayat commit.
3. Tinjau access log untuk mengetahui apakah berkas pernah diunduh.

### Nginx

```nginx
location ~ /\.(?!well-known) { deny all; }
location ~* \.(sql|bak|old|zip|tar|gz|log)$ { deny all; }
```

### Apache

```apache
RedirectMatch 404 "/\.(?!well-known)"
<FilesMatch "\.(sql|bak|old|zip|tar|gz|log)$">
    Require all denied
</FilesMatch>
```

### Pencegahan

Arahkan document root ke folder `public/`, dan simpan cadangan di luar server web. Sesuaikan pola di atas bila situs memang menyediakan unduhan arsip.
