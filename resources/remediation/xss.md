Masukan pengguna muncul kembali sebagai HTML, sehingga penyerang dapat menjalankan skrip di browser korban lewat tautan khusus.

### Lakukan output encoding sesuai konteks

PHP:

```php
echo htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
```

Blade, dengan `{{ }}` dan bukan `{!! !!}`:

```blade
<input name="q" value="{{ $query }}">
```

Di dalam JavaScript, jangan menyisipkan teks mentah:

```blade
<script>const query = {{ Js::from($query) }};</script>
```

### Pertahanan tambahan

- Selalu beri tanda kutip pada nilai atribut, dan validasi skema URL untuk `href` serta `src`.
- Bila HTML dari pengguna memang diperlukan, saring dengan pustaka seperti HTML Purifier.
- Terapkan Content-Security-Policy tanpa `'unsafe-inline'`.
