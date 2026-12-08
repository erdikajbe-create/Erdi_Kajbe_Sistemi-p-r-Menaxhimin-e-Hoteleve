# Beta verification report

Date: 2026-12-08

## Automated checks

- PHPUnit: passed locally with PHP 8.5.13 — 103 tests, 250 assertions, 39 skipped.
- Local PHP server: started with `php -S 127.0.0.1:8765 -t public`.

## Blocked checks

- 375 px browser regression: not completed in this run because the browser
  automation host was unavailable. No claim of visual pass is made.
- HTTPS staging/production smoke test: not completed because no domain,
  server, certificate, or deployment credentials were supplied.
- Clean-server smoke test: CI configuration exists, but a separate clean
  server/database was not available in this run.
- KJF07 benchmark rerun: not completed because the local MySQL/MariaDB service
  was not running. The benchmark remains isolated by requiring a `_benchmark`
  database name.

## Required handoff inputs

Provide a staging URL, test accounts, viewport/browser access, deployment
server access, TLS certificate or ACME authority, and an available disposable
MySQL/MariaDB instance before marking the blocked checks as passed.
