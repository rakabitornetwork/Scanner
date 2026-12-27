Memantulkan nilai `Origin` apa pun membuat situs lain dapat membaca respons. Bila kredensial juga diizinkan, data pengguna yang sedang login ikut terbaca.

### Langkah

1. Bandingkan `Origin` dengan daftar pasti, bukan pola longgar seperti "berakhiran contoh.id".
2. Kirim `Access-Control-Allow-Credentials: true` hanya untuk origin dalam daftar itu.
3. Tambahkan `Vary: Origin`, dan jangan mengizinkan origin `null`.

### Nginx

```nginx
map $http_origin $cors_origin {
    default "";
    "https://app.contoh.id" $http_origin;
}

server {
    add_header Access-Control-Allow-Origin $cors_origin always;
    add_header Vary Origin always;
}
```

### Laravel (`config/cors.php`)

```php
'allowed_origins' => ['https://app.contoh.id'],
'supports_credentials' => true,
```

`Access-Control-Allow-Origin: *` dapat diterima untuk data yang memang publik.
