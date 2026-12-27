Nilai parameter tampaknya menjadi bagian dari perintah SQL. Bila benar, penyerang dapat membaca atau mengubah basis data. Konfirmasikan lewat tinjauan kode.

### Gunakan prepared statement

PDO:

```php
$statement = $pdo->prepare('SELECT * FROM products WHERE id = :id');
$statement->execute(['id' => $id]);
```

Laravel:

```php
Product::where('id', $id)->first();
DB::select('SELECT * FROM products WHERE id = ?', [$id]);
```

### Langkah lain

- Nama kolom dan arah pengurutan tidak dapat di-bind. Cocokkan dengan daftar nilai yang diizinkan.
- Validasi tipe masukan, misalnya bilangan bulat untuk ID.
- Beri akun basis data aplikasi hak akses minimum.
- Matikan pesan galat basis data di produksi.

Escaping manual dan WAF bukan pengganti prepared statement.
