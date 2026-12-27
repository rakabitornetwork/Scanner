Tanpa kebijakan eksplisit, perilaku bergantung pada browser, dan URL yang memuat token atau data pribadi dapat bocor ke situs lain.

### Nginx

```nginx
add_header Referrer-Policy "strict-origin-when-cross-origin" always;
```

### Apache

```apache
Header always set Referrer-Policy "strict-origin-when-cross-origin"
```

Pakai `same-origin` untuk aplikasi internal. Jangan menaruh token atau data pribadi di URL.
