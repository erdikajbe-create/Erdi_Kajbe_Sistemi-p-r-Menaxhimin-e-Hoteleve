# HotelHub production deployment

Production must point the web server document root to `public/`. The project
root, `.env`, `src/`, `config/`, `database/`, `storage/`, and `vendor/` must
remain outside the web root.

Before go-live:

```text
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.example
```

Install dependencies with `composer install --no-dev --classmap-authoritative`,
review and apply pending migrations after a database backup, and configure the
database with a least-privilege application user.

Apache must have `mod_rewrite`, `mod_headers`, and SSL enabled. The HTTP
virtual host should permanently redirect to HTTPS. The HTTPS virtual host
should use `public/` as `DocumentRoot`, allow overrides for that directory,
and configure a valid certificate and private key. The application `.htaccess`
adds security headers and HSTS only on HTTPS requests.

This repository contains deployment configuration and a smoke-test checklist;
a real HTTPS deployment still requires a domain, server access, certificate,
database credentials, and an operator with deployment authority.
