JavaScript di halaman mengubah bagian URL menjadi HTML. Server tidak melihat serangannya, sehingga WAF dan encoding di server tidak menolong.

### Ganti penulisan HTML mentah

```js
// Rentan
element.innerHTML = new URLSearchParams(location.search).get('q');

// Aman
element.textContent = new URLSearchParams(location.search).get('q');
```

### Langkah lain

- Cari pemakaian `innerHTML`, `outerHTML`, `insertAdjacentHTML`, `document.write`, `eval`, `v-html`, dan `dangerouslySetInnerHTML`.
- Bila HTML memang diperlukan, bersihkan dengan DOMPurify: `element.innerHTML = DOMPurify.sanitize(html)`.
- Terapkan CSP dengan `require-trusted-types-for 'script'`.
