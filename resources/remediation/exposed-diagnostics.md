Halaman diagnostik dan log membocorkan konfigurasi, jalur berkas, alamat internal, dan kadang data pengguna.

### Langkah

1. Hapus `phpinfo.php`, `info.php`, dan sejenisnya dari server.
2. Batasi halaman status ke alamat internal.
3. Simpan log di luar document root.

### Apache

```apache
<Location "/server-status">
    Require local
</Location>
```

### Nginx

```nginx
location ^~ /storage/logs/ { deny all; }
```
