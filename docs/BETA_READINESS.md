# Beta readiness checklist

## Implemented and repeatable checks

- The staff dashboard shows current operational counts, this month's collected revenue, and a six-month revenue series.
- The Postman v2.1 collection is `docs/HotelHub.postman_collection.json` (32 requests). Set `baseUrl`, run `Auth / CSRF token`, then choose the login matching the role needed by each protected request. Postman retains the session cookie and the collection updates the CSRF token after login.
- PHPUnit unit and MySQL integration tests run with `composer test`. Integration tests recreate only the database in `TEST_DB_DATABASE`; its name must end with `_test`.
- GitHub Actions runs the clean installer against a new MySQL database and then runs the PHPUnit suite against a separate disposable `_test` database.
- Responsive CSS includes breakpoints for 600 px, 480 px, and 375 px. Use the viewport checklist below before each beta release; CSS rules alone are not a substitute for a visual check.

## 375 px visual regression checklist

Use browser DevTools at exactly 375 x 812 CSS pixels, 100% zoom. Check both Albanian and English where the page has translated content. Verify there is no horizontal page scroll, clipped text, hidden primary action, overlapping controls, or unreadable table data.

1. Public home, room list/detail, availability results, reservation form, FAQ/contact.
2. Sign-in, registration, account, guest reservations, invoices and guest experience.
3. Admin dashboard, reservations/list/detail, rooms/types, staff, reports and settings.
4. Reception dashboard, arrivals/departures, reservation payment and check-in/check-out.
5. Housekeeping room list, maintenance tickets and task detail.
6. Finance dashboard, invoices, payments, reports and exports.
7. Operations pages for parking, events/offers, shifts, stock and utilities.

Record browser, route, role, language, viewport and pass/fail for each page group. Fix the page-level issue before marking the beta check complete.

## Availability scale benchmark (KJF07)

The benchmark creates a disposable schema from current migrations and synthetic data (exactly 200 physical rooms and 10,000 reservations), warms the availability query, then reports median and P95 for 30 searches. It never uses `DB_DATABASE`; the separate name must end in `_benchmark`.

PowerShell example:

```powershell
$env:BENCH_DB_DATABASE = 'hotelhub_beta_benchmark'
C:\xampp11\php\php.exe bin\benchmark_availability.php
```

The first run refuses an existing database. Rebuild it only with `--reset`, which drops only the explicitly named `_benchmark` schema:

```powershell
C:\xampp11\php\php.exe bin\benchmark_availability.php --reset
```

Save the output together with the MySQL/MariaDB version and machine details. Compare medians/P95 across changes; do not treat a result from one local machine as a production SLA.

Baseline captured on 2026-12-05 with PHP 8.5.13 and MariaDB 10.11.19: 200 rooms, 10,000 reservations, 30 searches, median 5.92 ms and P95 35.06 ms. Hardware was the local XAMPP machine; repeat on staging before setting a release target.

## HTTPS deployment (KJF13)

Set the web server document root to the project's `public/` directory. Keep `src/`, `config/`, `database/`, `storage/`, `.env`, and `vendor/` outside the web root. Use a valid TLS certificate and redirect HTTP to HTTPS at the virtual-host/load-balancer layer. Apache must have `mod_rewrite` enabled and allow the `public/.htaccess` rules.

Example Apache virtual hosts (replace paths, host and certificate paths):

```apache
<VirtualHost *:80>
    ServerName hotel.example.com
    Redirect permanent / https://hotel.example.com/
</VirtualHost>

<VirtualHost *:443>
    ServerName hotel.example.com
    DocumentRoot /var/www/hotelhub/public
    SSLEngine on
    SSLCertificateFile /etc/letsencrypt/live/hotel.example.com/fullchain.pem
    SSLCertificateKeyFile /etc/letsencrypt/live/hotel.example.com/privkey.pem
    <Directory /var/www/hotelhub/public>
        AllowOverride All
        Require all granted
    </Directory>
    Header always set Strict-Transport-Security "max-age=31536000"
    ErrorLog ${APACHE_LOG_DIR}/hotelhub-error.log
    CustomLog ${APACHE_LOG_DIR}/hotelhub-access.log combined
</VirtualHost>
```

Before opening the beta, set `APP_ENV=production`, `APP_DEBUG=false`, and `APP_URL=https://hotel.example.com`; configure database credentials and only the integrations in use. Run `composer install --no-dev --classmap-authoritative`. Apply pending migrations only after taking a database backup and reviewing the migration list.

The CI clean-install job verifies the install path on MySQL 8.0. A real deployment still needs a staging HTTPS smoke test, backup/restore rehearsal, and the 375 px visual checklist above.
