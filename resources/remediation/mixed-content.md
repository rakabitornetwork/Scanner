Sumber daya HTTP di halaman HTTPS dapat diganti penyerang di jaringan. Skrip yang diganti berarti kendali penuh atas halaman.

### Langkah

1. Ganti URL `http://` menjadi `https://` atau URL relatif di templat dan basis data.
2. Pindahkan sumber daya yang tidak mendukung HTTPS ke server sendiri.
3. Sebagai pengaman tambahan, minta browser menaikkan sisanya:

```nginx
add_header Content-Security-Policy "upgrade-insecure-requests" always;
```
