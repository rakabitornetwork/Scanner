Atribut cookie membatasi pencurian dan penyalahgunaan sesi:

- `HttpOnly` mencegah JavaScript membaca cookie saat terjadi XSS.
- `Secure` mencegah cookie terkirim lewat HTTP.
- `SameSite` membatasi pengiriman cookie dari situs lain (CSRF).

### Contoh header

```http
Set-Cookie: session=...; Path=/; Secure; HttpOnly; SameSite=Lax
```

### PHP

```php
session_set_cookie_params(['secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
```

### Laravel (`.env`)

```ini
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
```

Bila cookie memang harus dibaca JavaScript dan tidak berisi rahasia, tandai temuan ini sebagai Accepted Risk beserta alasannya.
