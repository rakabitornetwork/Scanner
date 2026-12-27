Bangun aplikasi web **Web Vulnerability Scanner** bergaya Acunetix dengan antarmuka **dark-mode SaaS dashboard** (sidebar navigasi, tabel hasil audit, filter severity, diff antar-scan, dan panduan remedi) untuk mendeteksi celah keamanan aplikasi web secara aman dan terstruktur.

### 1. Stack & Deployment (Zero-Build di VPS)
- **Backend & Web App:** Laravel, PHP 8.4+, **SQLite (mode WAL)**, Blade templates, **Tailwind CSS CDN**, **Alpine.js CDN**, dan Chart.js CDN — **tanpa `npm run build` / Vite di server produksi**.
- **Engine Scanner & Queue:** Jalankan proses scan di *background worker* (`php artisan queue:work` atau CLI daemon terpisah) agar request HTTP UI tidak *timeout*.
- **Opsional Headless Worker (DOM XSS / SPA):** Pisahkan sebagai layanan opsional (bukan syarat wajib di VPS kecil) untuk memverifikasi *DOM reflection* setelah *passive/active check* lulus.
- **Keamanan Kredensial & Akun Awal:** Simpan kredensial target (*cookie/Bearer/custom header*) terenkripsi di database (bukan plaintext); siapkan akun admin awal dengan email `amon@teslatech.my.id` dan kata sandi yang wajib diganti saat produksi.

### 2. Guardrail Legal, Scope Lock & Anti-SSRF (Wajib)
- Wajibkan *disclaimer* dan **checkbox konfirmasi izin tertulis** sebelum scan dimulai.
- Terapkan **allowlist / verifikasi kepemilikan** (DNS TXT / file verifikasi atau *flag* eksplisit `LAB_MODE=true` untuk target lokal).
- Blokir otomatis IP *loopback*, *link-local/cloud metadata* (`127.0.0.0/8`, `169.254.169.254`, `::1`), dan rentang privat RFC1918 kecuali diizinkan eksplisit di profil lab.
- Sertakan *concurrency limit*, *per-host rate limiter*, *request timeout*, *circuit breaker* saat target down, serta tombol **Pause / Stop / Abort Scan**.

### 3. Pemisahan Mode Scan (Akurasi vs Keamanan)
- **Passive Scan (Cepat & Default):** Analisis *response header* (`CSP`, `HSTS`, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`), atribut *cookie* (`HttpOnly`, `Secure`, `SameSite`), TLS/sertifikat, *CORS* misconfig, *server banner/fingerprint*, dan *verbose error/stack trace* tanpa *payload* mutasi.
- **Active Scan (Terjadwal & Terbatas):** *Crawler* link/form/parameter + *robots.txt/sitemap.xml*, pengecekan *sensitive exposure* (`.env`, `.git/HEAD`, backup archive), dan *safe non-destructive probes* (Reflected XSS *canary*, SQLi *error/boolean* indikasi awal, Open Redirect, Path Traversal dasar, SSRF *parameter* indikasi).
- **Deduplication & Confidence Score:** Gabungkan temuan berulang berdasarkan `endpoint + parameter + rule_code`, tampilkan `confidence` (`High/Medium/Low`) untuk menekan *false positive* akibat WAF.

### 4. Remediation Engine & Workflow
Setiap temuan wajib menyertakan:
- Level risiko (`Critical`, `High`, `Medium`, `Low`, `Info`), skor risiko, dan referensi CWE / OWASP Top 10.
- Bukti tersanitasi (*request/response snippet* tanpa membocorkan *secret* penuh).
- **Langkah perbaikan konkret** (contoh *directive* Nginx/Apache, *header* HTTP, *prepared statement*, *output encoding*).
- Status **Re-test & Diff**: `Open`, `In Progress`, `Accepted Risk`, `Fixed (Verified)` + perbandingan otomatis terhadap scan sebelumnya (temuan baru, tetap ada, dan teratasi).

### 5. Skema Database SQLite (WAL)
- `targets`: `id`, `name`, `base_url`, `scope_regex`, `auth_encrypted`, `lab_mode`, `created_at`
- `scans`: `id`, `target_id`, `mode` (`passive`|`active`|`full`), `status`, `progress`, `security_score`, `started_at`, `finished_at`
- `endpoints`: `id`, `scan_id`, `method`, `url`, `params_hash`, `status_code`, `tech_fingerprint`
- `findings`: `id`, `scan_id`, `endpoint_id`, `rule_code`, `title`, `severity`, `confidence`, `cwe`, `evidence_sanitized`, `remediation_md`, `status`, `fingerprint_hash`
- `audit_logs`: `id`, `user_email`, `action`, `target_id`, `ip_address`, `created_at`

### 6. Pelaporan & Tahapan Implementasi
- **Ekspor:** Laporan cetak HTML/PDF, JSON, dan CSV.
- **Tahap 1:** Migrasi SQLite WAL, login admin, CRUD target + *scope/SSRF guard*, *crawler* + *passive scan*.
- **Tahap 2:** Queue worker, *active safe probes*, deduplikasi `fingerprint_hash`, dan *dark-mode dashboard*.
- **Tahap 3:** *Remediation knowledge base*, *diff* antar-scan, *single-finding re-test*, dan ekspor laporan.
- **Tahap 4:** Uji coba pada lab lokal (DVWA / OWASP Juice Shop) + *audit log* operator.

### 7. Output yang Diminta
Sertakan struktur direktori, migrasi SQLite, *service* `PassiveScanner` & `ActiveScanner` beserta *SSRF guard*, *queue job*, kamus *remediation* awal, dan panduan systemd/Supervisor untuk VPS.