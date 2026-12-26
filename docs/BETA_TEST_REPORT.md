# Beta verification report

## Local regression on 2026-12-26

- PHP 8.5.13 and MariaDB 10.11.19 ran all 123 PHPUnit tests with 679 assertions and no skips. PHP syntax checks passed for 62 changed or new PHP files. Node syntax checks passed for both modified JavaScript files.
- An isolated database installed with zero users by default. A second installation using `--demo` loaded six accounts. An upgrade from version 052 applied 053 and 054 once and skipped both on the next run.
- Checkout contention used two PDO connections with the second request entering during the first simulated Stripe call. Tests covered a timeout, duplicate webhook delivery, refund retries, late payments, voucher credit, manual confirmation, and migration recovery.
- The email and Stripe tests used test doubles. Some tests deliberately log failed delivery and a failed refund before retry. Live SMTP, live Stripe and paid assistant calls remain unverified.

### Chrome at 375 px

The local preview used HTML rendered by the PHP application against demo data, with project styles and scripts in 375 × 710 CSS px frames. Chrome reported 360 px of page content plus its 15 px scrollbar. No page-level horizontal overflow appeared in these views.

| Area | Checks |
| --- | --- |
| Reservations | Search controls, confirmation actions, translated dates and status badges, narrow table cards |
| Payments | Reception payment form, guest invoice, Stripe button and voucher form |
| Events | Empty queue, populated pending event, date and status filters, calendar with horizontal scrolling inside the calendar |
| Administration and account | Expanded staff editor, financial report table and guest history |

This was a visual inspection of rendered pages. It did not submit payments, modify accounts through the browser or test a physical phone.

## Earlier run on 2026-12-08

### Automated checks

- PHPUnit: passed locally with PHP 8.5.13 — 103 tests, 250 assertions, 39 skipped.
- Local PHP server: started with `php -S 127.0.0.1:8765 -t public`.

### Checks blocked in the earlier run

- HTTPS staging/production smoke test: not completed because no domain,
  server, certificate, or deployment credentials were supplied.
- Clean-server smoke test: CI configuration exists, but a separate clean
  server/database was not available in this run.
- KJF07 benchmark rerun: not completed because the local MySQL/MariaDB service
  was not running. The benchmark remains isolated by requiring a `_benchmark`
  database name.

### Staging requirements

Provide a staging URL, test accounts, deployment
server access, TLS certificate or ACME authority, and an available disposable
MySQL/MariaDB instance before marking the blocked checks as passed.
