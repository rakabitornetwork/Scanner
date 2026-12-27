Parameter dapat dipakai untuk membaca berkas di luar folder yang dimaksud, termasuk konfigurasi dan kunci.

### Petakan pengenal ke berkas

```php
$files = ['panduan' => 'panduan.pdf', 'brosur' => 'brosur.pdf'];

abort_unless(isset($files[$id]), 404);

return response()->download(storage_path('app/dokumen/'.$files[$id]));
```

### Bila nama berkas dinamis

```php
$base = realpath('/srv/app/dokumen');
$path = realpath($base.'/'.basename($name));

if ($path === false || ! str_starts_with($path, $base.DIRECTORY_SEPARATOR)) {
    abort(404);
}
```

Jangan pernah meneruskan masukan pengguna ke `include` atau `require`. Jalankan aplikasi dengan akun yang hanya dapat membaca berkas yang dibutuhkan.
