TLS 1.0 dan 1.1 sudah usang (RFC 8996) dan memakai algoritma lemah. Terima hanya TLS 1.2 dan 1.3.

### Nginx

```nginx
ssl_protocols TLSv1.2 TLSv1.3;
```

### Apache

```apache
SSLProtocol -all +TLSv1.2 +TLSv1.3
```

Bila memakai CDN atau load balancer, ubah versi minimum TLS di sana juga.
