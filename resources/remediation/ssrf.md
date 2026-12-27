Server tampaknya mengambil URL yang diberikan pengguna. Penyerang dapat memakainya untuk menjangkau layanan internal atau metadata cloud (`169.254.169.254`). Ini indikasi; konfirmasikan lewat tinjauan kode.

### Langkah

1. Batasi tujuan dengan daftar host yang diizinkan.
2. Bila host bebas memang diperlukan, resolve nama lebih dulu, tolak alamat loopback, privat, dan link-local, lalu sambungkan ke alamat yang sudah diperiksa itu.
3. Izinkan hanya `http` dan `https`, dan jangan mengikuti redirect tanpa pemeriksaan ulang.
4. Jangan menampilkan galat koneksi mentah kepada pengguna.

```php
$allowedHosts = ['api.mitra.example'];

abort_unless(in_array(parse_url($url, PHP_URL_HOST), $allowedHosts, true), 422);

$response = Http::withoutRedirecting()->timeout(5)->get($url);
```

### Pertahanan jaringan

Batasi koneksi keluar server lewat firewall, dan wajibkan IMDSv2 bila memakai AWS.
