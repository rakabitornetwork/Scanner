Data yang lewat HTTP, termasuk kata sandi dan cookie sesi, dapat dibaca dan diubah siapa pun di jalur jaringan.

### Nginx

```nginx
server {
    listen 80;
    server_name contoh.id www.contoh.id;
    return 301 https://contoh.id$request_uri;
}
```

### Apache

```apache
<VirtualHost *:80>
    ServerName contoh.id
    Redirect permanent / https://contoh.id/
</VirtualHost>
```

Setelah itu aktifkan HSTS, dan pastikan atribut `action` formulir memakai HTTPS.
