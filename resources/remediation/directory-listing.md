Daftar isi direktori memperlihatkan berkas yang tidak dimaksudkan untuk umum.

### Nginx

```nginx
autoindex off;
```

### Apache

```apache
<Directory /var/www/html>
    Options -Indexes
</Directory>
```

Pindahkan berkas yang tidak perlu diakses publik ke luar document root.
