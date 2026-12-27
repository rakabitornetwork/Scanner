Tautan ke situs Anda dapat mengalihkan korban ke situs penyerang, sehingga phishing tampak tepercaya. Pada alur OAuth, token juga dapat bocor.

### Izinkan hanya tujuan internal

Menerima pengenal, bukan URL, adalah cara paling aman:

```php
$destinations = ['dashboard' => '/dashboard', 'profil' => '/profil'];

return redirect($destinations[$request->query('next')] ?? '/');
```

Bila URL memang diperlukan, bandingkan host dengan daftar pasti:

```php
$host = parse_url($url, PHP_URL_HOST);

if (! in_array($host, ['app.contoh.id'], true)) {
    abort(400);
}
```

Tolak juga nilai yang diawali `//` atau memuat garis miring terbalik, karena browser menganggapnya alamat luar.
