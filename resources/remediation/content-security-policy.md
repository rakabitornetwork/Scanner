Content-Security-Policy (CSP) membatasi asal skrip dan sumber daya, sehingga celah XSS jauh lebih sulit dimanfaatkan.

### Langkah

1. Mulai dengan mode laporan agar tidak merusak halaman: `Content-Security-Policy-Report-Only`.
2. Pindahkan skrip inline ke berkas, atau beri nonce acak per respons.
3. Setelah laporan bersih, terapkan kebijakan sesungguhnya. Hindari `'unsafe-inline'`, `*`, `https:`, dan `data:` pada `script-src`.

### Nginx

```nginx
add_header Content-Security-Policy "default-src 'self'; script-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'self'" always;
```

### Apache

```apache
Header always set Content-Security-Policy "default-src 'self'; script-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'self'"
```
